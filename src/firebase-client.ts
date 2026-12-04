import { initializeApp, getApps, getApp } from 'firebase/app';
import {
  getAuth,
  GoogleAuthProvider,
  signInWithPopup,
  signOut,
  onAuthStateChanged,
  User,
} from 'firebase/auth';
import {
  getFirestore,
  doc,
  getDoc,
  getDocFromServer,
  setDoc,
  updateDoc,
  serverTimestamp,
} from 'firebase/firestore';
import firebaseConfig from '../firebase-applet-config.json';

const app = getApps().length ? getApp() : initializeApp(firebaseConfig);
const auth = getAuth(app);
const db = getFirestore(app, firebaseConfig.firestoreDatabaseId);

export const SCOPES = [
  // Workspace APIs use dedicated server credentials; do not request broad browser scopes.
];

// Kept strictly in memory — never persisted to localStorage or sessionStorage
let cachedAccessToken: string | null = null;
let cachedWorkspaceEmail: string | null = null;

export enum OperationType {
  CREATE = 'create',
  UPDATE = 'update',
  DELETE = 'delete',
  LIST = 'list',
  GET = 'get',
  WRITE = 'write',
}

export interface FirestoreErrorInfo {
  error: string;
  operationType: OperationType;
  path: string | null;
  authInfo: {
    userId: string | undefined;
    email: string | null | undefined;
    emailVerified: boolean | undefined;
    isAnonymous: boolean | undefined;
    tenantId: string | null | undefined;
    providerInfo: {
      providerId: string;
      displayName: string | null;
      email: string | null;
      photoUrl: string | null;
    }[];
  };
}

export function handleFirestoreError(
  error: unknown,
  operationType: OperationType,
  path: string | null
): never {
  const currentUser = auth.currentUser;
  const errInfo: FirestoreErrorInfo = {
    error: error instanceof Error ? error.message : String(error),
    authInfo: {
      userId: currentUser?.uid,
      email: currentUser?.email,
      emailVerified: currentUser?.emailVerified,
      isAnonymous: currentUser?.isAnonymous,
      tenantId: currentUser?.tenantId,
      providerInfo:
        currentUser?.providerData.map((provider) => ({
          providerId: provider.providerId,
          displayName: provider.displayName,
          email: provider.email,
          photoUrl: provider.photoURL,
        })) || [],
    },
    operationType,
    path,
  };
  console.error('Firestore Error:', JSON.stringify(errInfo));
  throw new Error(JSON.stringify(errInfo));
}

async function testConnection(): Promise<void> {
  try {
    await getDocFromServer(doc(db, 'test', 'connection'));
  } catch (error) {
    if (error instanceof Error && error.message.includes('the client is offline')) {
      console.error('Please check your Firebase configuration.');
    }
  }
}

void testConnection();

async function ensureUserProfile(user: User): Promise<void> {
  if (!user.emailVerified || !user.email) return;
  const profilePath = `user_profiles/${user.uid}`;
  const profileRef = doc(db, 'user_profiles', user.uid);
  const displayName = (user.displayName || user.email.split('@')[0] || 'Patient')
    .trim()
    .slice(0, 120);
  const safeName = displayName.length >= 2 ? displayName : 'VR Patient';

  try {
    const snap = await getDoc(profileRef);
    if (!snap.exists()) {
      await setDoc(profileRef, {
        uid: user.uid,
        fullName: safeName,
        email: user.email.toLowerCase(),
        role: 'customer',
        active: true,
        createdAt: serverTimestamp(),
        updatedAt: serverTimestamp(),
      });
    } else {
      const data = snap.data();
      if (data && data.fullName !== safeName) {
        await updateDoc(profileRef, {
          fullName: safeName,
          updatedAt: serverTimestamp(),
        });
      }
    }
  } catch (error) {
    handleFirestoreError(error, OperationType.WRITE, profilePath);
  }
}

function showAuthError(message: string): void {
  const errEl = document.getElementById('firebase-auth-error');
  if (errEl) {
    errEl.textContent = message;
    errEl.hidden = false;
  } else {
    console.error(message);
  }
}

function vrConfirmAction(title: string, description: string, proceedLabel = 'Confirm'): Promise<boolean> {
  return new Promise((resolve) => {
    const existing = document.getElementById('vr-confirm-modal');
    if (existing) existing.remove();

    const backdrop = document.createElement('div');
    backdrop.id = 'vr-confirm-modal';
    backdrop.className = 'vr-confirm-backdrop';
    backdrop.setAttribute('role', 'dialog');
    backdrop.setAttribute('aria-modal', 'true');

    const dialog = document.createElement('div');
    dialog.className = 'vr-confirm-dialog';

    const heading = document.createElement('h3');
    heading.textContent = title;

    const body = document.createElement('p');
    body.textContent = description;

    const actions = document.createElement('div');
    actions.className = 'vr-confirm-actions';

    const cancelBtn = document.createElement('button');
    cancelBtn.type = 'button';
    cancelBtn.className = 'button-secondary vr-confirm-cancel';
    cancelBtn.textContent = 'Cancel';

    const confirmBtn = document.createElement('button');
    confirmBtn.type = 'button';
    confirmBtn.className = 'vr-confirm-proceed';
    confirmBtn.textContent = proceedLabel;

    const close = (result: boolean) => {
      document.removeEventListener('keydown', onKeyDown);
      backdrop.remove();
      resolve(result);
    };

    const onKeyDown = (ev: KeyboardEvent) => {
      if (ev.key === 'Escape') close(false);
    };

    cancelBtn.addEventListener('click', () => close(false));
    confirmBtn.addEventListener('click', () => close(true));
    backdrop.addEventListener('click', (ev) => {
      if (ev.target === backdrop) close(false);
    });
    document.addEventListener('keydown', onKeyDown);

    actions.append(cancelBtn, confirmBtn);
    dialog.append(heading, body, actions);
    backdrop.append(dialog);
    document.body.append(backdrop);
    confirmBtn.focus();
  });
}

function formatWorkspacePopupError(error: unknown): string {
  const code = (error as { code?: string } | null)?.code || '';
  if (code === 'auth/popup-closed-by-user' || code === 'auth/cancelled-popup-request') {
    return 'Google sign-in window was closed before completing authorization.';
  }
  if (code === 'auth/popup-blocked') {
    return 'Pop-up was blocked by your browser. Please allow pop-ups and try again.';
  }
  if (code === 'auth/unauthorized-domain') {
    return 'This preview domain is not yet authorized in Firebase Authentication.';
  }
  if (error instanceof Error && error.message) {
    return error.message;
  }
  return 'Google Workspace authorization could not be completed.';
}

async function connectWorkspaceScopes(): Promise<string> {
  const workspaceProvider = new GoogleAuthProvider();
  SCOPES.forEach((scope) => workspaceProvider.addScope(scope));
  workspaceProvider.setCustomParameters({
    prompt: 'consent select_account',
    access_type: 'online',
  });
  const result = await signInWithPopup(auth, workspaceProvider);
  const cred = GoogleAuthProvider.credentialFromResult(result);
  const accessToken = cred?.accessToken || null;
  if (!accessToken) {
    throw new Error('Google did not return a Workspace access token. Please try again and grant access.');
  }
  cachedAccessToken = accessToken;
  cachedWorkspaceEmail = result.user?.email || null;
  return accessToken;
}

function getAdminCsrf(): string {
  return document.querySelector<HTMLElement>('main.main[data-admin-csrf]')?.dataset.adminCsrf || '';
}

async function workspaceFetch(url: string, init: RequestInit = {}): Promise<Response> {
  const headers = new Headers(init.headers || {});
  headers.set('X-Requested-With', 'VRPathlabsAdmin');
  const csrf = getAdminCsrf();
  if (csrf && !headers.has('X-CSRF-Token')) {
    headers.set('X-CSRF-Token', csrf);
  }
  if (cachedAccessToken && !headers.has('Authorization')) {
    headers.set('Authorization', `Bearer ${cachedAccessToken}`);
  }
  return fetch(url, {
    ...init,
    credentials: 'same-origin',
    headers,
  });
}

interface DriveStatusPayload {
  ok?: boolean;
  connected?: boolean;
  serverConfigured?: boolean;
  serverGmailConfigured?: boolean;
  senderEmail?: string;
  user?: { displayName?: string; emailAddress?: string } | null;
  folders?: Record<string, { id?: string | null; exists?: boolean }>;
  error?: string;
}

async function fetchDriveStatus(): Promise<DriveStatusPayload> {
  const res = await workspaceFetch('/api/workspace/drive/status');
  return (await res.json().catch(() => ({}))) as DriveStatusPayload;
}

function setBanner(el: HTMLElement | null, message: string): void {
  if (!el) return;
  el.textContent = message;
  el.hidden = !message;
}

async function refreshAdminDrivePanel(): Promise<DriveStatusPayload | null> {
  const panel = document.getElementById('vr-drive-panel');
  if (!panel) return null;
  const statusEl = document.getElementById('vr-drive-status-text');
  const data = await fetchDriveStatus();

  if (statusEl) {
    if (data.connected) {
      const account = data.user?.emailAddress || cachedWorkspaceEmail || 'Configured Workspace Account';
      statusEl.textContent = `Connected to Google Drive as ${account}.`;
    } else if (data.error) {
      statusEl.textContent = `Google Drive check returned an error: ${data.error}`;
    } else {
      statusEl.textContent =
        'Not connected yet. Click "Connect Google Drive & Gmail" to authorize private lab report storage.';
    }
  }

  panel.querySelectorAll<HTMLElement>('.workspace-folder-card[data-folder]').forEach((card) => {
    const folderName = card.dataset.folder || '';
    const info = data.folders?.[folderName];
    const label = card.querySelector('span');
    if (info?.exists && info.id) {
      card.classList.add('is-ready');
      if (label) label.textContent = 'Ready in Google Drive';
    } else {
      card.classList.remove('is-ready');
      if (label) label.textContent = data.connected ? 'Not created yet' : 'Pending connection';
    }
  });

  return data;
}

async function refreshWorkspaceSettingsPanel(): Promise<DriveStatusPayload | null> {
  const statusEl = document.getElementById('vr-workspace-settings-status');
  const uploadStatusEl = document.getElementById('vr-upload-drive-status');
  if (!statusEl && !uploadStatusEl) return null;

  const data = await fetchDriveStatus();
  const gmailReady = Boolean(cachedAccessToken || data.serverGmailConfigured);
  const driveReady = Boolean(data.connected);

  if (statusEl) {
    const who = data.user?.emailAddress || cachedWorkspaceEmail || data.senderEmail || 'vrpathlabs.official@gmail.com';
    statusEl.textContent =
      `Gmail delivery: ${gmailReady ? 'Connected' : 'Click Connect to authorize Gmail'} · ` +
      `Google Drive: ${driveReady ? `Connected (${who})` : 'Not connected'}`;
  }
  if (uploadStatusEl) {
    uploadStatusEl.textContent = driveReady
      ? `Connected (${data.user?.emailAddress || cachedWorkspaceEmail || 'Google Drive ready'}).`
      : 'Optional: connect Google Drive to store a private copy and backup.';
  }
  return data;
}

async function handleGoogleSignIn(targetRole: 'customer' | 'admin', button: HTMLButtonElement): Promise<void> {
  const labelEl = button.querySelector<HTMLElement>('.vr-google-label') || button;
  const originalText = labelEl.textContent || 'Continue with Google';
  button.disabled = true;
  labelEl.textContent = 'Signing in...';
  const errEl = document.getElementById('firebase-auth-error');
  if (errEl) errEl.hidden = true;
  let navigating = false;

  try {
    const provider = new GoogleAuthProvider();
    provider.setCustomParameters({ prompt: 'select_account' });
    const credential = await signInWithPopup(auth, provider);
    const user = credential.user;

    await ensureUserProfile(user);
    const idToken = await user.getIdToken();

    const response = await fetch('/api/auth/firebase-session', {
      method: 'POST',
      headers: { 'Content-Type': 'application/json' },
      credentials: 'same-origin',
      body: JSON.stringify({ idToken, targetRole }),
    });

    const rawText = await response.text();
    let payload: { ok?: boolean; error?: string; redirectUrl?: string } = {};
    try {
      payload = JSON.parse(rawText);
    } catch {
      payload = {};
    }
    if (!response.ok || !payload.ok) {
      throw new Error(payload.error || `Could not establish a verified session (HTTP ${response.status}).`);
    }

    navigating = true;
    window.location.href = payload.redirectUrl || (targetRole === 'admin' ? '/admin/index.php' : '/index.php');
  } catch (error) {
    showAuthError(formatWorkspacePopupError(error));
  } finally {
    if (!navigating) {
      button.disabled = false;
      labelEl.textContent = originalText;
    }
  }
}

async function syncPendingRecordsToFirestore(user: User): Promise<void> {
  if (!user.emailVerified) return;

  const bookingNode = document.getElementById('vr-booking-firestore-sync');
  if (bookingNode && bookingNode.textContent) {
    try {
      const b = JSON.parse(bookingNode.textContent);
      if (b && b.reference && b.name && b.phone && b.test && b.type && b.collection && b.date && b.time && b.address) {
        const path = `bookings/${b.reference}`;
        const ref = doc(db, 'bookings', String(b.reference));
        try {
          const existing = await getDoc(ref);
          if (!existing.exists()) {
            const docData: Record<string, unknown> = {
              bookingReference: String(b.reference),
              ownerUid: user.uid,
              fullName: String(b.name).slice(0, 120),
              phone: String(b.phone),
              patientCount: Number(b.patients),
              testType: String(b.type),
              testName: String(b.test).slice(0, 180),
              collectionType: String(b.collection),
              preferredDate: String(b.date),
              preferredTime: String(b.time),
              address: String(b.address).slice(0, 3000),
              status: 'pending',
              paymentStatus: 'unpaid',
              createdAt: serverTimestamp(),
              updatedAt: serverTimestamp(),
            };
            if (b.message && String(b.message).trim()) {
              docData.additionalMessage = String(b.message).trim().slice(0, 3000);
            }
            if (b.method === 'demo_online') {
              docData.paymentReference = 'DEMO-ONLY';
            }
            await setDoc(ref, docData);
          }
        } catch (err) {
          handleFirestoreError(err, OperationType.CREATE, path);
        }
      }
    } catch {
      // Ignore malformed sync payload
    }
  }

  const enquiryNode = document.getElementById('vr-enquiry-firestore-sync');
  if (enquiryNode && enquiryNode.textContent) {
    try {
      const e = JSON.parse(enquiryNode.textContent);
      if (e && e.id && e.full_name && e.phone && e.subject && e.message) {
        const docId = `enquiry_${e.id}`;
        const path = `contact_enquiries/${docId}`;
        const ref = doc(db, 'contact_enquiries', docId);
        try {
          const existing = await getDoc(ref);
          if (!existing.exists()) {
            const docData: Record<string, unknown> = {
              ownerUid: user.uid,
              fullName: String(e.full_name).slice(0, 120),
              phone: String(e.phone),
              subject: String(e.subject).slice(0, 120),
              message: String(e.message).slice(0, 5000),
              status: 'new',
              createdAt: serverTimestamp(),
              updatedAt: serverTimestamp(),
            };
            if (e.email && String(e.email).trim()) {
              docData.email = String(e.email).trim().slice(0, 254);
            }
            await setDoc(ref, docData);
          }
        } catch (err) {
          handleFirestoreError(err, OperationType.CREATE, path);
        }
      }
    } catch {
      // Ignore malformed sync payload
    }
  }
}

document.addEventListener('DOMContentLoaded', () => {
  const googleButtons = document.querySelectorAll<HTMLButtonElement>('button[data-firebase-google]');
  googleButtons.forEach((button) => {
    button.addEventListener('click', () => {
      const targetRole = button.dataset.firebaseGoogle === 'admin' ? 'admin' : 'customer';
      void handleGoogleSignIn(targetRole, button);
    });
  });

  // Connect Google Workspace OAuth scopes on demand
  document.querySelectorAll<HTMLButtonElement>('[data-workspace-connect]').forEach((btn) => {
    btn.addEventListener('click', async () => {
      const orig = btn.textContent || 'Connect Google Workspace';
      btn.disabled = true;
      btn.textContent = 'Connecting...';
      setBanner(document.getElementById('vr-drive-error'), '');
      setBanner(document.getElementById('vr-gmail-test-error'), '');
      setBanner(document.getElementById('vr-upload-error'), '');
      try {
        await connectWorkspaceScopes();
        await Promise.all([refreshAdminDrivePanel(), refreshWorkspaceSettingsPanel()]);
        setBanner(document.getElementById('vr-drive-feedback'), 'Google Workspace connected for this browser session.');
        setBanner(document.getElementById('vr-gmail-test-notice'), 'Google Workspace connected for this browser session.');
      } catch (err) {
        const msg = formatWorkspacePopupError(err);
        setBanner(document.getElementById('vr-drive-error'), msg);
        setBanner(document.getElementById('vr-gmail-test-error'), msg);
        setBanner(document.getElementById('vr-upload-error'), msg);
      } finally {
        btn.disabled = false;
        btn.textContent = orig;
      }
    });
  });

  // Initial Workspace diagnostics on admin pages
  void refreshAdminDrivePanel().catch(() => undefined);
  void refreshWorkspaceSettingsPanel().catch(() => undefined);

  // Admin Reports: Verify / Create Drive folders
  const initFoldersBtn = document.getElementById('vr-drive-init-btn') as HTMLButtonElement | null;
  if (initFoldersBtn) {
    initFoldersBtn.addEventListener('click', async () => {
      const ok = await vrConfirmAction(
        'Verify or Create Drive Folders',
        'Verify or create the private VR Pathlabs folder hierarchy (VR Pathlabs, Lab Reports, Archived Reports, Backup, Temporary Uploads) in Google Drive?'
      );
      if (!ok) return;

      const feedback = document.getElementById('vr-drive-feedback');
      const errBox = document.getElementById('vr-drive-error');
      setBanner(feedback, '');
      setBanner(errBox, '');
      initFoldersBtn.disabled = true;
      try {
        const status = await fetchDriveStatus();
        if (!status.connected && !cachedAccessToken) {
          await connectWorkspaceScopes();
        }
        const res = await workspaceFetch('/api/workspace/drive/init-folders', { method: 'POST' });
        const payload = (await res.json().catch(() => ({}))) as { ok?: boolean; error?: string };
        if (!res.ok || !payload.ok) {
          throw new Error(payload.error || 'Could not initialize Drive folders.');
        }
        await refreshAdminDrivePanel();
        setBanner(feedback, 'All 5 VR Pathlabs Google Drive folders are verified and ready.');
      } catch (err) {
        setBanner(errBox, formatWorkspacePopupError(err));
      } finally {
        initFoldersBtn.disabled = false;
      }
    });
  }

  // Admin Reports: Archive expired (>6 month) reports in Google Drive
  const archiveBtn = document.getElementById('vr-drive-archive-btn') as HTMLButtonElement | null;
  if (archiveBtn) {
    archiveBtn.addEventListener('click', async () => {
      const ok = await vrConfirmAction(
        'Archive Expired Reports in Google Drive',
        'Move synced reports older than 6 months from Lab Reports to Archived Reports? Private backup copies will remain intact.'
      );
      if (!ok) return;

      const feedback = document.getElementById('vr-drive-feedback');
      const errBox = document.getElementById('vr-drive-error');
      setBanner(feedback, '');
      setBanner(errBox, '');
      archiveBtn.disabled = true;
      try {
        const status = await fetchDriveStatus();
        if (!status.connected && !cachedAccessToken) {
          await connectWorkspaceScopes();
        }
        const res = await workspaceFetch('/api/workspace/drive/archive-expired', { method: 'POST' });
        const payload = (await res.json().catch(() => ({}))) as { ok?: boolean; movedCount?: number; error?: string };
        if (!res.ok || !payload.ok) {
          throw new Error(payload.error || 'Archiving expired reports failed.');
        }
        const moved = Number(payload.movedCount || 0);
        setBanner(
          feedback,
          moved > 0
            ? `Moved ${moved} expired report(s) to Archived Reports in Google Drive.`
            : 'No expired Drive-synced reports needed archiving.'
        );
        if (moved > 0) {
          window.setTimeout(() => window.location.reload(), 900);
        }
      } catch (err) {
        setBanner(errBox, formatWorkspacePopupError(err));
      } finally {
        archiveBtn.disabled = false;
      }
    });
  }

  // Admin Reports: Per-report Sync to Google Drive
  document.querySelectorAll<HTMLButtonElement>('.vr-drive-sync-btn[data-report-id]').forEach((btn) => {
    btn.addEventListener('click', async () => {
      const reportId = Number(btn.dataset.reportId || 0);
      if (!reportId) return;
      const ok = await vrConfirmAction(
        'Sync Report to Google Drive',
        'Upload this validated PDF report privately to Google Drive (Lab Reports/Archived Reports and Backup)?'
      );
      if (!ok) return;

      const feedback = document.getElementById('vr-drive-feedback');
      const errBox = document.getElementById('vr-drive-error');
      setBanner(feedback, '');
      setBanner(errBox, '');
      btn.disabled = true;
      btn.textContent = 'Syncing...';
      try {
        const status = await fetchDriveStatus();
        if (!status.connected && !cachedAccessToken) {
          await connectWorkspaceScopes();
        }
        const res = await workspaceFetch('/api/workspace/drive/sync-report', {
          method: 'POST',
          headers: { 'Content-Type': 'application/json' },
          body: JSON.stringify({ reportId }),
        });
        const payload = (await res.json().catch(() => ({}))) as {
          ok?: boolean;
          drive_folder?: string;
          error?: string;
        };
        if (!res.ok || !payload.ok) {
          throw new Error(payload.error || 'Report sync failed.');
        }
        const cell = btn.closest('.vr-drive-cell');
        if (cell) {
          cell.innerHTML = '';
          const pill = document.createElement('span');
          pill.className = 'pill';
          pill.textContent = payload.drive_folder || 'Lab Reports';
          const small = document.createElement('small');
          small.textContent = 'Backed up privately';
          cell.append(pill, small);
        }
        setBanner(feedback, `Report #${reportId} uploaded privately to Google Drive and Backup.`);
      } catch (err) {
        setBanner(errBox, formatWorkspacePopupError(err));
        btn.disabled = false;
        btn.textContent = 'Sync to Drive';
      }
    });
  });

  // Admin Report Upload: Intercept when Drive sync is requested
  const uploadForm = document.getElementById('vr-admin-report-upload-form') as HTMLFormElement | null;
  if (uploadForm) {
    uploadForm.addEventListener('submit', async (ev) => {
      const syncCheckbox = document.getElementById('sync_to_drive') as HTMLInputElement | null;
      if (!syncCheckbox?.checked) return;

      ev.preventDefault();
      const errBox = document.getElementById('vr-upload-error');
      setBanner(errBox, '');
      const ok = await vrConfirmAction(
        'Upload & Sync Lab Report',
        'Upload this PDF report privately to VR Pathlabs and Google Drive (Lab Reports and Backup folders)?'
      );
      if (!ok) return;

      const submitBtn = uploadForm.querySelector<HTMLButtonElement>('button[type="submit"]');
      const origLabel = submitBtn?.textContent || 'Upload securely';
      if (submitBtn) {
        submitBtn.disabled = true;
        submitBtn.textContent = 'Uploading...';
      }

      try {
        const status = await fetchDriveStatus();
        if (!status.connected && !cachedAccessToken) {
          await connectWorkspaceScopes();
        }
        const formData = new FormData(uploadForm);
        const headers: Record<string, string> = {
          'X-Requested-With': 'VRPathlabsAdmin',
        };
        if (cachedAccessToken) {
          headers['X-Workspace-Token'] = cachedAccessToken;
        }
        const res = await fetch(uploadForm.action, {
          method: 'POST',
          credentials: 'same-origin',
          headers,
          body: formData,
        });
        const payload = (await res.json().catch(() => ({}))) as {
          ok?: boolean;
          redirectUrl?: string;
          error?: string;
        };
        if (!res.ok || !payload.ok) {
          throw new Error(payload.error || 'Could not upload report.');
        }
        window.location.href = payload.redirectUrl || '/admin/reports.php';
      } catch (err) {
        setBanner(errBox, formatWorkspacePopupError(err));
        if (submitBtn) {
          submitBtn.disabled = false;
          submitBtn.textContent = origLabel;
        }
      }
    });
  }

  // Admin Settings: Send Gmail test email
  const gmailTestForm = document.getElementById('vr-gmail-test-form') as HTMLFormElement | null;
  if (gmailTestForm) {
    gmailTestForm.addEventListener('submit', async (ev) => {
      ev.preventDefault();
      const emailInput = document.getElementById('vr-gmail-test-email') as HTMLInputElement | null;
      const toEmail = String(emailInput?.value || '').trim();
      const noticeEl = document.getElementById('vr-gmail-test-notice');
      const errorEl = document.getElementById('vr-gmail-test-error');
      setBanner(noticeEl, '');
      setBanner(errorEl, '');
      if (!toEmail) {
        setBanner(errorEl, 'Enter a valid recipient email address.');
        return;
      }

      const ok = await vrConfirmAction(
        'Send Gmail Connectivity Test',
        `Send a test notification email to ${toEmail} via the connected Gmail API?`
      );
      if (!ok) return;

      const submitBtn = gmailTestForm.querySelector<HTMLButtonElement>('button[type="submit"]');
      const origText = submitBtn?.textContent || 'Send test OTP delivery email';
      if (submitBtn) {
        submitBtn.disabled = true;
        submitBtn.textContent = 'Sending...';
      }

      try {
        const status = await fetchDriveStatus();
        if (!status.serverGmailConfigured && !cachedAccessToken) {
          await connectWorkspaceScopes();
        }
        const res = await workspaceFetch('/api/workspace/gmail/send-test', {
          method: 'POST',
          headers: { 'Content-Type': 'application/json' },
          body: JSON.stringify({ toEmail }),
        });
        const payload = (await res.json().catch(() => ({}))) as {
          ok?: boolean;
          messageId?: string | null;
          error?: string;
        };
        if (!res.ok || !payload.ok) {
          throw new Error(payload.error || 'Gmail delivery failed.');
        }
        setBanner(
          noticeEl,
          `Test email sent to ${toEmail}${payload.messageId ? ` (Gmail ID: ${payload.messageId})` : ''}.`
        );
      } catch (err) {
        setBanner(errorEl, formatWorkspacePopupError(err));
      } finally {
        if (submitBtn) {
          submitBtn.disabled = false;
          submitBtn.textContent = origText;
        }
      }
    });
  }

  // Forgot Password: Send OTP via connected Gmail OAuth session
  const sendOtpBtn = document.getElementById('vr-gmail-send-otp-btn') as HTMLButtonElement | null;
  if (sendOtpBtn) {
    sendOtpBtn.addEventListener('click', async () => {
      const feedbackEl = document.getElementById('vr-gmail-otp-feedback');
      const csrf = sendOtpBtn.dataset.otpCsrf || '';
      const origText = sendOtpBtn.textContent || 'Send OTP via Connected Gmail';
      setBanner(feedbackEl, '');

      const confirmed = await vrConfirmAction(
        'Deliver OTP via Gmail',
        'Authorize Gmail and dispatch a fresh 6-digit password reset code to the verification inbox?'
      );
      if (!confirmed) return;

      sendOtpBtn.disabled = true;
      sendOtpBtn.textContent = 'Sending OTP...';
      try {
        if (!cachedAccessToken) {
          await connectWorkspaceScopes();
        }
        const res = await fetch('/api/workspace/gmail/send-otp', {
          method: 'POST',
          credentials: 'same-origin',
          headers: {
            'Content-Type': 'application/json',
            'X-CSRF-Token': csrf,
            Authorization: `Bearer ${cachedAccessToken}`,
          },
          body: JSON.stringify({ csrf_token: csrf }),
        });
        const payload = (await res.json().catch(() => ({}))) as {
          ok?: boolean;
          message?: string;
          error?: string;
        };
        if (!res.ok || !payload.ok) {
          throw new Error(payload.error || 'Could not send OTP via Gmail.');
        }
        if (feedbackEl) {
          feedbackEl.style.color = '#146c43';
          setBanner(feedbackEl, payload.message || 'Verification code dispatched via Gmail.');
        }
      } catch (err) {
        if (feedbackEl) {
          feedbackEl.style.color = '#a12626';
          setBanner(feedbackEl, formatWorkspacePopupError(err));
        }
      } finally {
        sendOtpBtn.disabled = false;
        sendOtpBtn.textContent = origText;
      }
    });
  }

  // Keep Firebase Auth signed out and clear in-memory Workspace tokens when user logs out
  document.querySelectorAll('a[href="/logout.php"], form[action="/admin/logout.php"]').forEach((el) => {
    el.addEventListener('click', () => {
      cachedAccessToken = null;
      cachedWorkspaceEmail = null;
      void signOut(auth).catch(() => undefined);
    });
    el.addEventListener('submit', () => {
      cachedAccessToken = null;
      cachedWorkspaceEmail = null;
      void signOut(auth).catch(() => undefined);
    });
  });
});

onAuthStateChanged(auth, (user) => {
  if (user) {
    void syncPendingRecordsToFirestore(user).catch(() => undefined);
  } else {
    cachedAccessToken = null;
    cachedWorkspaceEmail = null;
  }
});

