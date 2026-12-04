import crypto from 'node:crypto';

export const VR_DRIVE_FOLDERS = {
  ROOT: 'VR Pathlabs',
  LAB_REPORTS: 'Lab Reports',
  ARCHIVED_REPORTS: 'Archived Reports',
  BACKUP: 'Backup',
  TEMPORARY_UPLOADS: 'Temporary Uploads',
};

export function isSafeDriveId(id) {
  return typeof id === 'string' && /^[a-zA-Z0-9_-]{5,128}$/.test(id);
}

export function sanitizeHeader(value) {
  return String(value ?? '').replace(/[\r\n\0]+/g, ' ').trim();
}

export function extractBearerToken(req) {
  const auth = String(req.headers.authorization || '').trim();
  if (/^Bearer\s+/i.test(auth)) {
    const token = auth.replace(/^Bearer\s+/i, '').trim();
    return token.length >= 20 && token.length <= 4096 ? token : '';
  }
  const alt = String(req.headers['x-workspace-token'] || '').trim();
  return alt.length >= 20 && alt.length <= 4096 ? alt : '';
}

export async function exchangeRefreshToken({ clientId, clientSecret, refreshToken }) {
  if (!clientId || !clientSecret || !refreshToken) return null;
  const body = new URLSearchParams({
    client_id: clientId,
    client_secret: clientSecret,
    refresh_token: refreshToken,
    grant_type: 'refresh_token',
  });
  const res = await fetch('https://oauth2.googleapis.com/token', {
    method: 'POST',
    headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
    body,
  });
  if (!res.ok) {
    const text = await res.text().catch(() => '');
    throw new Error(`OAuth token refresh failed (${res.status}): ${text.slice(0, 160)}`);
  }
  const data = await res.json();
  if (!data?.access_token) throw new Error('OAuth refresh response did not include an access token.');
  return data.access_token;
}

export async function resolveServerGmailToken(explicitBearer = '') {
  // Only use the dedicated server OAuth credentials; browser tokens are not trusted for storage or mail.
  const clientId = process.env.GMAIL_CLIENT_ID || '';
  const clientSecret = process.env.GMAIL_CLIENT_SECRET || '';
  const refreshToken = process.env.GMAIL_REFRESH_TOKEN || '';
  if (!clientId || !clientSecret || !refreshToken) return '';
  return exchangeRefreshToken({ clientId, clientSecret, refreshToken });
}

export async function resolveServerDriveToken(explicitBearer = '') {
  // Only use the dedicated server OAuth credentials; browser tokens are not trusted for storage or mail.
  const clientId = process.env.GOOGLE_CLIENT_ID || '';
  const clientSecret = process.env.GOOGLE_CLIENT_SECRET || '';
  const refreshToken = process.env.GOOGLE_REFRESH_TOKEN || '';
  if (!clientId || !clientSecret || !refreshToken) return '';
  return exchangeRefreshToken({ clientId, clientSecret, refreshToken });
}

export function buildRawEmail({ fromEmail, toEmail, subject, textBody }) {
  const safeFrom = sanitizeHeader(fromEmail || 'vrpathlabs.official@gmail.com');
  const safeTo = sanitizeHeader(toEmail);
  const safeSubject = sanitizeHeader(subject);
  const mime = [
    `From: VR Pathlabs <${safeFrom}>`,
    `To: ${safeTo}`,
    `Subject: ${safeSubject}`,
    'MIME-Version: 1.0',
    'Content-Type: text/plain; charset=UTF-8',
    'Content-Transfer-Encoding: 8bit',
    '',
    String(textBody || ''),
  ].join('\r\n');

  return Buffer.from(mime, 'utf8')
    .toString('base64')
    .replace(/\+/g, '-')
    .replace(/\//g, '_')
    .replace(/=+$/, '');
}

export async function sendGmailRawMessage({ accessToken, fromEmail, toEmail, subject, textBody }) {
  if (!accessToken) throw new Error('Missing Gmail access token.');
  const raw = buildRawEmail({ fromEmail, toEmail, subject, textBody });
  const res = await fetch('https://gmail.googleapis.com/gmail/v1/users/me/messages/send', {
    method: 'POST',
    headers: {
      Authorization: `Bearer ${accessToken}`,
      'Content-Type': 'application/json',
    },
    body: JSON.stringify({ raw }),
  });

  const data = await res.json().catch(() => ({}));
  if (!res.ok) {
    const errMsg = data?.error?.message || `Gmail API error (${res.status})`;
    throw new Error(errMsg);
  }
  if (!data.id) throw new Error('Gmail delivery not confirmed');
  return data;
}

export async function sendOtpEmail({ toEmail, otpCode, bearerToken = '' }) {
  const token = await resolveServerGmailToken(bearerToken);
  if (!token) {
    return { sent: false, mode: 'preview', reason: 'Gmail OAuth credentials are not connected.' };
  }
  const sender = process.env.GMAIL_SENDER_EMAIL || 'vrpathlabs.official@gmail.com';
  const subject = 'VR Pathlabs - Password Reset Verification Code';
  const textBody = [
    'Hello,',
    '',
    `Your 6-digit VR Pathlabs verification code is: ${otpCode}`,
    '',
    'This code expires in 5 minutes and can only be used once.',
    'If you did not request a password reset, you can safely ignore this email.',
    '',
    'Regards,',
    'VR Pathlabs Team',
  ].join('\n');

  const result = await sendGmailRawMessage({
    accessToken: token,
    fromEmail: sender,
    toEmail,
    subject,
    textBody,
  });
  return { sent: true, mode: bearerToken ? 'workspace_oauth' : 'server_refresh', messageId: result.id || null };
}

async function driveJson(url, accessToken, options = {}) {
  const res = await fetch(url, {
    ...options,
    headers: {
      Authorization: `Bearer ${accessToken}`,
      ...(options.headers || {}),
    },
  });
  const data = await res.json().catch(() => ({}));
  if (!res.ok) {
    const msg = data?.error?.message || `Google Drive API error (${res.status})`;
    throw new Error(msg);
  }
  return data;
}

async function findFolderByName(accessToken, folderName, parentId = null) {
  const escapedName = String(folderName).replace(/\\/g, '\\\\').replace(/'/g, "\\'");
  let q = `mimeType = 'application/vnd.google-apps.folder' and name = '${escapedName}' and trashed = false`;
  if (parentId && isSafeDriveId(parentId)) {
    q += ` and '${parentId}' in parents`;
  }
  const params = new URLSearchParams({
    q,
    fields: 'files(id,name,parents)',
    pageSize: '10',
    spaces: 'drive',
  });
  const data = await driveJson(`https://www.googleapis.com/drive/v3/files?${params.toString()}`, accessToken);
  return Array.isArray(data.files) && data.files.length > 0 ? data.files[0] : null;
}

async function createFolder(accessToken, folderName, parentId = null) {
  const body = {
    name: folderName,
    mimeType: 'application/vnd.google-apps.folder',
  };
  if (parentId && isSafeDriveId(parentId)) {
    body.parents = [parentId];
  }
  return driveJson('https://www.googleapis.com/drive/v3/files?fields=id,name,parents', accessToken, {
    method: 'POST',
    headers: { 'Content-Type': 'application/json' },
    body: JSON.stringify(body),
  });
}

export async function getDriveStatus(accessToken) {
  const about = await driveJson(
    'https://www.googleapis.com/drive/v3/about?fields=user(displayName,emailAddress)',
    accessToken
  );
  const envRootId = isSafeDriveId(process.env.GOOGLE_DRIVE_ROOT_FOLDER_ID) ? process.env.GOOGLE_DRIVE_ROOT_FOLDER_ID : '';
  const root = envRootId
    ? await driveJson(`https://www.googleapis.com/drive/v3/files/${encodeURIComponent(envRootId)}?fields=id,name,mimeType,trashed`, accessToken)
    : await findFolderByName(accessToken, VR_DRIVE_FOLDERS.ROOT);

  if (root && (root.name !== VR_DRIVE_FOLDERS.ROOT || root.trashed || (root.mimeType && root.mimeType !== 'application/vnd.google-apps.folder'))) throw new Error('Incorrect VR Pathlabs root folder');
  const folderNames = [
    VR_DRIVE_FOLDERS.LAB_REPORTS,
    VR_DRIVE_FOLDERS.ARCHIVED_REPORTS,
    VR_DRIVE_FOLDERS.BACKUP,
    VR_DRIVE_FOLDERS.TEMPORARY_UPLOADS,
  ];
  const folders = {
    [VR_DRIVE_FOLDERS.ROOT]: root ? { id: root.id, exists: true } : { id: null, exists: false },
  };
  for (const name of folderNames) {
    const found = root ? await findFolderByName(accessToken, name, root.id) : null;
    folders[name] = found ? { id: found.id, exists: true } : { id: null, exists: false };
  }

  return {
    connected: true,
    user: about.user || null,
    folders,
  };
}

export async function ensureDriveFolders(accessToken) {
  const envRootId = isSafeDriveId(process.env.GOOGLE_DRIVE_ROOT_FOLDER_ID) ? process.env.GOOGLE_DRIVE_ROOT_FOLDER_ID : '';
  let root = envRootId
    ? await driveJson(`https://www.googleapis.com/drive/v3/files/${encodeURIComponent(envRootId)}?fields=id,name,mimeType,trashed`, accessToken)
    : await findFolderByName(accessToken, VR_DRIVE_FOLDERS.ROOT);
  if (!root || root.name !== VR_DRIVE_FOLDERS.ROOT || (root.mimeType && root.mimeType !== 'application/vnd.google-apps.folder') || root.trashed) throw new Error('Configure an accessible VR Pathlabs root folder first.');

  const ensureChild = async (name) => {
    const existing = await findFolderByName(accessToken, name, root.id);
    return existing || createFolder(accessToken, name, root.id);
  };

  const [labReports, archivedReports, backup, temporaryUploads] = await Promise.all([
    ensureChild(VR_DRIVE_FOLDERS.LAB_REPORTS),
    ensureChild(VR_DRIVE_FOLDERS.ARCHIVED_REPORTS),
    ensureChild(VR_DRIVE_FOLDERS.BACKUP),
    ensureChild(VR_DRIVE_FOLDERS.TEMPORARY_UPLOADS),
  ]);

  return { root, labReports, archivedReports, backup, temporaryUploads };
}

export async function uploadPdfToDriveFolder({ accessToken, folderId, filename, buffer, description = '' }) {
  if (!isSafeDriveId(folderId)) throw new Error('Invalid target Google Drive folder ID.');
  const boundary = `vrpathlabs_${crypto.randomBytes(12).toString('hex')}`;
  const metadata = JSON.stringify({
    name: String(filename || 'report.pdf').slice(0, 255),
    mimeType: 'application/pdf',
    parents: [folderId],
    ...(description ? { description: String(description).slice(0, 500) } : {}),
  });

  const head = Buffer.from(
    `--${boundary}\r\nContent-Type: application/json; charset=UTF-8\r\n\r\n${metadata}\r\n` +
      `--${boundary}\r\nContent-Type: application/pdf\r\n\r\n`,
    'utf8'
  );
  const tail = Buffer.from(`\r\n--${boundary}--`, 'utf8');
  const multipartBody = Buffer.concat([head, buffer, tail]);

  const res = await fetch(
    'https://www.googleapis.com/upload/drive/v3/files?uploadType=multipart&fields=id,name,parents,size',
    {
      method: 'POST',
      headers: {
        Authorization: `Bearer ${accessToken}`,
        'Content-Type': `multipart/related; boundary=${boundary}`,
        'Content-Length': String(multipartBody.length),
      },
      body: multipartBody,
    }
  );
  const data = await res.json().catch(() => ({}));
  if (!res.ok || !data?.id) {
    throw new Error(data?.error?.message || `Google Drive upload failed (${res.status})`);
  }
  return data;
}

export async function moveDriveFile({ accessToken, fileId, addParentId, removeParentId }) {
  if (!isSafeDriveId(fileId) || !isSafeDriveId(addParentId)) {
    throw new Error('Invalid Google Drive file or folder ID.');
  }
  const params = new URLSearchParams({
    addParents: addParentId,
    fields: 'id,parents',
  });
  if (isSafeDriveId(removeParentId)) {
    params.set('removeParents', removeParentId);
  }
  return driveJson(`https://www.googleapis.com/drive/v3/files/${encodeURIComponent(fileId)}?${params.toString()}`, accessToken, {
    method: 'PATCH',
    headers: { 'Content-Type': 'application/json' },
    body: JSON.stringify({}),
  });
}

export async function downloadDriveFile({ accessToken, fileId }) {
  if (!isSafeDriveId(fileId)) throw new Error('Invalid Google Drive file ID.');
  const res = await fetch(`https://www.googleapis.com/drive/v3/files/${encodeURIComponent(fileId)}?alt=media`, {
    headers: { Authorization: `Bearer ${accessToken}` },
  });
  if (!res.ok) {
    throw new Error(`Could not download file from Google Drive (${res.status})`);
  }
  return Buffer.from(await res.arrayBuffer());
}

export async function deleteDriveFile({ accessToken, fileId }) {
  if (!isSafeDriveId(fileId)) return;
  await fetch(`https://www.googleapis.com/drive/v3/files/${encodeURIComponent(fileId)}`, {
    method: 'DELETE',
    headers: { Authorization: `Bearer ${accessToken}` },
  }).catch(() => undefined);
}
