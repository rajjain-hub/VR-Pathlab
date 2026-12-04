import express from 'express';
import session from 'express-session';
import bcrypt from 'bcryptjs';
import multer from 'multer';
import crypto from 'node:crypto';
import fs from 'node:fs';
import path from 'node:path';
import { fileURLToPath } from 'node:url';
import { initializeApp as initAdminApp, getApps as getAdminApps, getApp as getAdminApp, cert } from 'firebase-admin/app';
import { getAuth as getAdminAuth } from 'firebase-admin/auth';
import { store, saveStore, saveReportFile, readReportFile } from './data/store.js';
import {
  VR_DRIVE_FOLDERS,
  extractBearerToken,
  resolveServerGmailToken,
  resolveServerDriveToken,
  sendOtpEmail,
  sendGmailRawMessage,
  getDriveStatus,
  ensureDriveFolders,
  uploadPdfToDriveFolder,
  moveDriveFile,
  downloadDriveFile,
  deleteDriveFile,
} from './lib/google_workspace.js';

const __filename = fileURLToPath(import.meta.url);
const __dirname = path.dirname(__filename);

const firebaseConfigPath = path.join(__dirname, 'firebase-applet-config.json');
const firebaseConfig = fs.existsSync(firebaseConfigPath)
  ? JSON.parse(fs.readFileSync(firebaseConfigPath, 'utf8'))
  : null;
const projectId = process.env.FIREBASE_PROJECT_ID || firebaseConfig?.projectId;
if (projectId !== firebaseConfig?.projectId) throw new Error('Firebase project configuration mismatch');
const clientEmail = process.env.FIREBASE_CLIENT_EMAIL;
const privateKey = process.env.FIREBASE_PRIVATE_KEY?.replace(/\\n/g, '\n');
if (Boolean(clientEmail) !== Boolean(privateKey)) throw new Error('Incomplete Firebase service account configuration');
const firebaseAdminOptions = { projectId, ...(clientEmail && privateKey ? { credential: cert({projectId, clientEmail, privateKey}) } : {}) };
const firebaseAdminApp = projectId ? (getAdminApps().length ? getAdminApp() : initAdminApp(firebaseAdminOptions)) : null;
const firebaseAdminAuth = firebaseAdminApp ? getAdminAuth(firebaseAdminApp) : null;
const BOOTSTRAPPED_ADMIN_EMAIL = 'rajj42502@gmail.com';

export const app = express();
app.set('trust proxy', 1);
app.set('view engine', 'ejs');
app.set('views', path.join(__dirname, 'views'));

// Security headers across all responses
app.use((req, res, next) => {
  res.setHeader('X-Content-Type-Options', 'nosniff');
  res.setHeader('Referrer-Policy', 'same-origin');
  next();
});

app.use(express.urlencoded({ extended: false, limit: '256kb' }));
app.use(express.json({ limit: '256kb' }));

function isHttpsRequest(req) {
  return Boolean(
    req.secure ||
    String(req.headers['x-forwarded-proto'] || '').split(',')[0].trim().toLowerCase() === 'https'
  );
}

const isProduction = process.env.NODE_ENV === 'production' || Boolean(process.env.VERCEL);
if (isProduction && (!process.env.SESSION_SECRET || process.env.SESSION_SECRET.length < 32 || process.env.SESSION_SECRET === 'change-this-session-secret')) throw new Error('A strong SESSION_SECRET is required');
const sessionSecret = process.env.SESSION_SECRET || crypto.randomBytes(32).toString('hex');
app.use(
  session({
    name: 'vr_pathlabs_sid',
    secret: sessionSecret,
    resave: false,
    saveUninitialized: false,
    cookie: {
      httpOnly: true,
      sameSite: 'lax',
      secure: false,
      maxAge: 2 * 60 * 60 * 1000,
    },
  })
);

// Use first-party cookies; production requires HTTPS.
app.use((req, res, next) => {
  if (req.session && req.session.cookie) {
    const isHttps = isHttpsRequest(req);
    req.session.cookie.sameSite = 'lax';
    req.session.cookie.secure = isProduction || isHttps;
  }
  next();
});

// Serve only safe public asset directories & static HTML policies
app.use('/css', express.static(path.join(__dirname, 'css')));
app.use('/img', express.static(path.join(__dirname, 'img')));
app.use('/js', express.static(path.join(__dirname, 'js')));
app.get('/privacy.html', (req, res) => res.sendFile(path.join(__dirname, 'privacy.html')));
app.get('/terms.html', (req, res) => res.sendFile(path.join(__dirname, 'terms.html')));

// ---------------- Helper Functions ----------------

export function escapeHtml(value) {
  return String(value ?? '')
    .replace(/&/g, '&amp;')
    .replace(/</g, '&lt;')
    .replace(/>/g, '&gt;')
    .replace(/"/g, '&quot;')
    .replace(/'/g, '&#039;');
}

export function parsePackageTestGroups(text) {
  const groups = [];
  let current = { heading: '', tests: [] };
  for (const rawLine of String(text ?? '').split(/\r\n|\r|\n/)) {
    const line = rawLine.trim();
    if (!line) continue;
    if (line.endsWith(':')) {
      if (current.tests.length) groups.push(current);
      current = { heading: line.replace(/[:\s]+$/, ''), tests: [] };
    } else {
      current.tests.push(line);
    }
  }
  if (current.tests.length) groups.push(current);
  return groups;
}

export function packageAnchor(pkg) {
  const slug = String(pkg.slug || '');
  return /^[a-z0-9]+(?:-[a-z0-9]+)*$/.test(slug) ? slug : `package-${Number(pkg.id)}`;
}

// Calendar-month expiry clamped to end of destination month (e.g. Aug 31 + 6 months -> Feb 28/29)
export function computeReportExpiry(uploadedDate) {
  const d = new Date(uploadedDate.getTime());
  const origDay = d.getUTCDate();
  const targetMonth = d.getUTCMonth() + 6;
  const targetYear = d.getUTCFullYear() + Math.floor(targetMonth / 12);
  const normMonth = ((targetMonth % 12) + 12) % 12;
  const daysInTargetMonth = new Date(Date.UTC(targetYear, normMonth + 1, 0)).getUTCDate();
  const clampedDay = Math.min(origDay, daysInTargetMonth);
  return new Date(
    Date.UTC(
      targetYear,
      normMonth,
      clampedDay,
      d.getUTCHours(),
      d.getUTCMinutes(),
      d.getUTCSeconds(),
      d.getUTCMilliseconds()
    )
  );
}

export function parseSqlTimestampUtc(ts) {
  if (ts instanceof Date) return ts;
  const s = String(ts || '').trim();
  if (/^\d{4}-\d{2}-\d{2} \d{2}:\d{2}:\d{2}$/.test(s)) {
    return new Date(s.replace(' ', 'T') + 'Z');
  }
  return new Date(s);
}

export function isReportVisibleToCustomer(report, now = new Date()) {
  const uploaded = parseSqlTimestampUtc(report.created_at);
  if (Number.isNaN(uploaded.getTime())) return false;
  const expiry = computeReportExpiry(uploaded);
  return uploaded <= now && now < expiry;
}

export function calculateBookingTotal(unitPrice, patientCount, collectionType) {
  return unitPrice * patientCount + (collectionType === 'home' ? 50 : 0);
}

function getOrCreateCsrf(sessionObj, key) {
  if (!sessionObj[key]) {
    sessionObj[key] = crypto.randomBytes(32).toString('hex');
  }
  return sessionObj[key];
}

function verifyCsrf(expected, actual) {
  if (typeof expected !== 'string' || typeof actual !== 'string' || !expected || expected.length !== actual.length) {
    return false;
  }
  return crypto.timingSafeEqual(Buffer.from(expected), Buffer.from(actual));
}

function getClientIp(req) {
  const raw = String(req.ip || req.socket?.remoteAddress || 'unknown');
  return raw.slice(0, 45);
}

function getCustomerNotifications(userId) {
  const customer = store.users.find((u) => u.id === userId && u.role === 'customer' && u.is_active === 1);
  if (!customer) return [];

  const notifications = [];
  const enquiryRows = store.contactEnquiries
    .filter((e) => e.user_id === userId && (e.replied_at || e.status !== 'new'))
    .sort((a, b) => String(b.updated_at).localeCompare(String(a.updated_at)))
    .slice(0, 5);

  for (const item of enquiryRows) {
    const reply = String(item.admin_reply || '').trim();
    notifications.push({
      text: reply ? 'Admin replied to your enquiry' : 'Enquiry status updated',
      detail: String(item.subject || 'Enquiry'),
      reply,
      status: String(item.status || '').replace(/_/g, ' ').replace(/\b\w/g, (c) => c.toUpperCase()),
      url: '/myenquiries.php',
      date: String(item.replied_at || item.updated_at),
    });
  }

  const bookingRows = store.bookings
    .filter((b) => b.user_id === userId && b.status !== 'pending')
    .sort((a, b) => String(b.updated_at).localeCompare(String(a.updated_at)))
    .slice(0, 5);

  for (const item of bookingRows) {
    notifications.push({
      text: 'Booking ' + String(item.status).replace(/_/g, ' '),
      detail: String(item.booking_reference),
      reply: '',
      status: '',
      url: '/mybookings.php',
      date: String(item.updated_at),
    });
  }

  notifications.sort((a, b) => String(b.date).localeCompare(String(a.date)));
  return notifications.slice(0, 6);
}

function displayBookingDate(dateStr) {
  const match = /^(\d{4})-(\d{2})-(\d{2})$/.exec(String(dateStr));
  if (!match) return dateStr;
  const d = new Date(Date.UTC(Number(match[1]), Number(match[2]) - 1, Number(match[3])));
  return d.toLocaleDateString('en-GB', { day: '2-digit', month: 'short', year: 'numeric', timeZone: 'UTC' });
}

function displayBookingTime(timeStr) {
  const match = /^(\d{2}):(\d{2})/.exec(String(timeStr));
  if (!match) return timeStr;
  let h = Number(match[1]);
  const m = match[2];
  const suffix = h >= 12 ? 'PM' : 'AM';
  h = h % 12 || 12;
  return `${h}:${m} ${suffix}`;
}

function getActiveBookingCatalog() {
  const catalog = { packages: {}, individual: {}, categories: {} };
  for (const p of store.healthPackages.filter((x) => x.is_active === 1).sort((a, b) => a.name.localeCompare(b.name))) {
    catalog.packages[p.name] = Number(p.price);
  }
  for (const t of store.labTests.filter((x) => x.is_active === 1).sort((a, b) => a.name.localeCompare(b.name))) {
    catalog.individual[t.name] = Number(t.price);
  }
  for (const c of store.categoryBundles.filter((x) => x.is_active === 1).sort((a, b) => a.name.localeCompare(b.name))) {
    catalog.categories[c.name] = Number(c.price);
  }
  return catalog;
}

function getIstNow() {
  const istStr = new Date().toLocaleString('sv-SE', { timeZone: 'Asia/Kolkata' }); // YYYY-MM-DD HH:MM:SS
  return {
    date: istStr.slice(0, 10),
    time: istStr.slice(11, 16),
    full: istStr.slice(0, 16),
  };
}

function regenerateSession(req, updates) {
  return new Promise((resolve, reject) => {
    const { cookie: _ignoredCookie, ...oldData } = req.session || {};
    const isHttps = isHttpsRequest(req);
    req.session.regenerate((err) => {
      if (err) return reject(err);
      Object.assign(req.session, oldData, updates);
      req.session.cookie.sameSite = 'lax';
      req.session.cookie.secure = isHttps;
      req.session.save((saveErr) => (saveErr ? reject(saveErr) : resolve()));
    });
  });
}

// Inject shared view locals for public pages
app.use((req, res, next) => {
  const userId = Number(req.session?.user_id || 0);
  const activeUser = userId > 0 ? store.users.find((u) => u.id === userId && u.is_active === 1) : null;
  res.locals.isLoggedIn = Boolean(activeUser);
  res.locals.currentUser = activeUser || null;
  res.locals.notifications = activeUser && activeUser.role === 'customer' ? getCustomerNotifications(activeUser.id) : [];
  res.locals.escapeHtml = escapeHtml;
  next();
});

// ---------------- Public Customer Routes ----------------

app.get(['/', '/index.php'], (req, res) => {
  const packages = store.healthPackages.filter((p) => p.is_active === 1).sort((a, b) => a.id - b.id);
  res.render('index', { packages });
});

app.get(['/about', '/about.php'], (req, res) => {
  res.render('about');
});

app.get(['/tests', '/test.php'], (req, res) => {
  const activePackages = store.healthPackages
    .filter((p) => p.is_active === 1)
    .sort((a, b) => a.id - b.id)
    .map((p) => {
      const testGroups = parsePackageTestGroups(p.included_tests);
      const testCount = testGroups.reduce((sum, g) => sum + g.tests.length, 0);
      return { ...p, anchor: packageAnchor(p), testGroups, testCount };
    });

  const activeLabTests = store.labTests
    .filter((t) => t.is_active === 1)
    .sort((a, b) => a.category.localeCompare(b.category) || a.name.localeCompare(b.name));

  const activeCategoryBundles = store.categoryBundles
    .filter((b) => b.is_active === 1)
    .sort((a, b) => a.id - b.id);

  res.render('test', { activePackages, activeLabTests, activeCategoryBundles });
});

app.get(['/booking', '/booking.php'], (req, res) => {
  const bookingCsrf = getOrCreateCsrf(req.session, 'booking_csrf');
  const bookingPrices = getActiveBookingCatalog();
  let bookingSuccess = null;
  if (req.query.booked && req.session.booking_last) {
    bookingSuccess = {
      ...req.session.booking_last,
      displayDate: displayBookingDate(req.session.booking_last.date),
      displayTime: displayBookingTime(req.session.booking_last.time),
    };
    delete req.session.booking_last;
  }
  res.render('booking', {
    bookingCsrf,
    bookingPrices,
    bookingError: '',
    bookingSuccess,
  });
});

app.post(['/booking', '/booking.php'], (req, res) => {
  const bookingCsrf = getOrCreateCsrf(req.session, 'booking_csrf');
  const bookingPrices = getActiveBookingCatalog();

  const token = String(req.body.csrf_token || '');
  const name = String(req.body.fullname || '').trim();
  const phone = String(req.body.phone || '').trim();
  const countNum = Number(req.body.patients);
  const validCount = Number.isInteger(countNum) && countNum >= 1 && countNum <= 20;
  const type = String(req.body.testtype || '');
  const test = String(req.body.testname || '');
  const collection = String(req.body.collection || '');
  const date = String(req.body.date || '');
  const time = String(req.body.time || '');
  let address = String(req.body.address || '').trim();
  if (collection === 'centre' && address === '') {
    address = 'Visit Centre';
  }
  const message = String(req.body.message || '').trim();
  const method = String(req.body.demo_payment_method || '');

  const validTimes = [];
  for (let h = 10; h <= 17; h++) {
    for (const m of ['00', '30']) {
      if (h === 17 && m === '30') continue;
      validTimes.push(`${String(h).padStart(2, '0')}:${m}`);
    }
  }

  let validDate = false;
  let validAppointment = false;
  const ist = getIstNow();
  if (/^\d{4}-\d{2}-\d{2}$/.test(date)) {
    const [y, m, d] = date.split('-').map(Number);
    const parsed = new Date(Date.UTC(y, m - 1, d));
    const roundTrip = parsed.toISOString().slice(0, 10);
    if (roundTrip === date && date >= ist.date && parsed.getUTCDay() !== 0) {
      validDate = true;
      if (validTimes.includes(time) && `${date} ${time}` > ist.full) {
        validAppointment = true;
      }
    }
  }

  const unitPrice = bookingPrices[type]?.[test];
  let bookingError = '';

  if (!verifyCsrf(bookingCsrf, token)) {
    bookingError = 'Your booking session expired. Refresh the page and try again.';
  } else if (
    name.length < 2 ||
    name.length > 120 ||
    !/^[\p{L} .'-]+$/u.test(name) ||
    !/^[1-9][0-9]{9}$/.test(phone) ||
    !validCount ||
    typeof unitPrice !== 'number' ||
    !['centre', 'home'].includes(collection) ||
    !validDate ||
    !validAppointment ||
    address.length < 5 ||
    address.length > 3000 ||
    message.length > 3000 ||
    !req.body.terms ||
    !['later', 'demo_online'].includes(method)
  ) {
    bookingError = 'Please check all booking details and review the payment choice.';
  } else {
    const fingerprint = crypto
      .createHash('sha256')
      .update(JSON.stringify([name, phone, countNum, type, test, collection, date, time, address, message, method]))
      .digest('hex');

    const lastSubmission = req.session.booking_last_submission;
    if (
      lastSubmission &&
      lastSubmission.fingerprint === fingerprint &&
      Date.now() - lastSubmission.timestamp < 60000
    ) {
      bookingError = 'This booking was just submitted. Please check your booking confirmation before trying again.';
    } else {
      const amount = calculateBookingTotal(unitPrice, countNum, collection);
      const reference = 'VR' + crypto.randomBytes(8).toString('hex').toUpperCase();
      const userId = req.session.user_id ? Number(req.session.user_id) : null;
      const now = store.nowIso();

      store.bookings.push({
        id: store.nextIds.booking(),
        booking_reference: reference,
        user_id: userId,
        full_name: name,
        phone,
        patient_count: countNum,
        test_type: type,
        test_name: test,
        collection_type: collection,
        preferred_date: date,
        preferred_time: time,
        address,
        additional_message: message || null,
        status: 'pending',
        payment_status: 'unpaid',
        payment_reference: method === 'demo_online' ? 'DEMO-ONLY' : null,
        created_at: now,
        updated_at: now,
      });
      saveStore();

      req.session.booking_last = {
        reference,
        name,
        phone,
        type,
        test,
        address,
        message,
        total: amount,
        method,
        patients: countNum,
        date,
        time,
        collection,
        status: 'pending',
        payment_status: 'unpaid',
      };
      req.session.booking_last_submission = { fingerprint, timestamp: Date.now() };
      req.session.booking_csrf = crypto.randomBytes(32).toString('hex');
      return res.redirect(303, '/booking.php?booked=1');
    }
  }

  return res.render('booking', {
    bookingCsrf,
    bookingPrices,
    bookingError,
    bookingSuccess: null,
  });
});

const contactSubjects = {
  tests: 'Tests and Packages',
  collection: 'Home Sample Collection',
  reports: 'Report Assistance',
  other: 'Other Enquiry',
};

app.get(['/contact', '/contact.php'], (req, res) => {
  const contactCsrf = getOrCreateCsrf(req.session, 'contact_csrf_token');
  const contactSuccess = Boolean(req.session.contact_success);
  const contactLast = req.session.contact_last || null;
  delete req.session.contact_success;
  delete req.session.contact_last;
  res.render('contact', {
    contactCsrf,
    contactSuccess,
    contactLast,
    contactErrors: [],
    contactValues: { fullname: '', phone: '', email: '', enquirytype: '', message: '' },
  });
});

app.post(['/contact', '/contact.php'], (req, res) => {
  const contactCsrf = getOrCreateCsrf(req.session, 'contact_csrf_token');
  const contactValues = {
    fullname: String(req.body.fullname || '').trim(),
    phone: String(req.body.phone || '').trim(),
    email: String(req.body.email || '').trim(),
    enquirytype: String(req.body.enquirytype || '').trim(),
    message: String(req.body.message || '').trim(),
  };

  const contactErrors = [];
  if (!verifyCsrf(contactCsrf, String(req.body.contact_csrf_token || ''))) {
    contactErrors.push('Your session expired. Refresh the page and try again.');
  }
  if (
    contactValues.fullname.length < 2 ||
    contactValues.fullname.length > 120 ||
    !/^[a-zA-Z]+(?: +[a-zA-Z]+)*$/.test(contactValues.fullname)
  ) {
    contactErrors.push('Enter a valid full name.');
  }
  if (!/^[1-9][0-9]{9}$/.test(contactValues.phone)) {
    contactErrors.push('Enter a valid 10-digit phone number.');
  }
  if (
    contactValues.email !== '' &&
    (contactValues.email.length > 254 || !/^[^\s@]+@[^\s@]+\.[^\s@]+$/.test(contactValues.email))
  ) {
    contactErrors.push('Enter a valid email address.');
  }
  if (!Object.prototype.hasOwnProperty.call(contactSubjects, contactValues.enquirytype)) {
    contactErrors.push('Choose an enquiry type.');
  }
  if (contactValues.message === '' || contactValues.message.length > 5000) {
    contactErrors.push('Enter a message of up to 5000 characters.');
  }

  if (contactErrors.length === 0) {
    let customerId = null;
    let customerEmail = null;
    if (req.session.user_id) {
      const account = store.users.find(
        (u) => u.id === Number(req.session.user_id) && u.role === 'customer' && u.is_active === 1
      );
      if (account) {
        customerId = account.id;
        customerEmail = account.email;
      }
    }
    const now = store.nowIso();
    const enquiryRecord = {
      id: store.nextIds.enquiry(),
      user_id: customerId,
      full_name: contactValues.fullname,
      email: customerEmail ?? contactValues.email,
      phone: contactValues.phone,
      subject: contactSubjects[contactValues.enquirytype],
      message: contactValues.message,
      status: 'new',
      admin_reply: null,
      replied_at: null,
      created_at: now,
      updated_at: now,
    };
    store.contactEnquiries.push(enquiryRecord);
    saveStore();
    req.session.contact_success = true;
    req.session.contact_last = {
      id: enquiryRecord.id,
      full_name: enquiryRecord.full_name,
      email: enquiryRecord.email,
      phone: enquiryRecord.phone,
      subject: enquiryRecord.subject,
      message: enquiryRecord.message,
    };
    req.session.contact_csrf_token = crypto.randomBytes(32).toString('hex');
    return res.redirect(303, '/contact.php?sent=1');
  }

  return res.render('contact', {
    contactCsrf,
    contactSuccess: false,
    contactLast: null,
    contactErrors,
    contactValues,
  });
});

app.post('/api/auth/firebase-session', async (req, res) => {
  res.setHeader('Cache-Control', 'no-store, private, max-age=0');
  if (!firebaseAdminAuth) {
    return res.status(503).json({ ok: false, error: 'Firebase authentication is not configured.' });
  }
  const idToken = typeof req.body?.idToken === 'string' ? req.body.idToken.trim() : '';
  const targetRole = req.body?.targetRole === 'admin' ? 'admin' : 'customer';
  if (!idToken || idToken.length > 8192) {
    return res.status(400).json({ ok: false, error: 'Missing Firebase ID token.' });
  }

  try {
    const decoded = await firebaseAdminAuth.verifyIdToken(idToken, true);
    const email = String(decoded.email || '').trim().toLowerCase();
    if (!email || decoded.email_verified !== true) {
      return res.status(403).json({ ok: false, error: 'A verified email address is required.' });
    }

    let user = store.users.find((u) => (u.firebase_uid && u.firebase_uid === decoded.uid) || u.email === email);
    const isBootstrappedAdmin = email === BOOTSTRAPPED_ADMIN_EMAIL;

    if (targetRole === 'admin') {
      const hasAdminAccess = isBootstrappedAdmin
        ? !user || user.is_active === 1
        : Boolean(user && user.role === 'admin' && user.is_active === 1);
      if (!hasAdminAccess) {
        return res.status(403).json({ ok: false, error: 'Administrator access is not granted for this Google account.' });
      }
    }

    if (!user) {
      const displayName = String(decoded.name || email.split('@')[0] || 'VR User').trim().slice(0, 120);
      user = {
        id: store.nextIds.user(),
        firebase_uid: decoded.uid,
        full_name: displayName.length >= 2 ? displayName : 'VR User',
        email,
        phone: null,
        password_hash: '',
        role: isBootstrappedAdmin ? 'admin' : 'customer',
        is_active: 1,
        created_at: store.nowIso(),
      };
      store.users.push(user);
      saveStore();
    } else {
      if (user.firebase_uid && user.firebase_uid !== decoded.uid) return res.status(403).json({ok:false,error:'Account identity mismatch.'});
      if (user.is_active !== 1) {
        return res.status(403).json({ ok: false, error: 'This account has been deactivated.' });
      }
      let dirty = false;
      if (!user.firebase_uid) {
        user.firebase_uid = decoded.uid;
        dirty = true;
      }
      if (isBootstrappedAdmin && user.role !== 'admin') {
        user.role = 'admin';
        dirty = true;
      }
      if (dirty) saveStore();
    }

    await regenerateSession(req, {
      user_id: user.id,
      user_name: user.full_name,
      user_email: user.email,
      user_role: user.role,
    });

    const redirectUrl = targetRole === 'admin' && user.role === 'admin' ? '/admin/index.php' : '/index.php';
    return res.json({ ok: true, role: user.role, redirectUrl });
  } catch (err) {
    const code = String(err?.code || '');
    console.error('firebase-session error:', code || err?.message || err);
    if (code.startsWith('auth/')) {
      return res.status(401).json({ ok: false, error: 'Invalid or expired Firebase ID token.' });
    }
    return res.status(500).json({ ok: false, error: 'Server session error while signing in.' });
  }
});

app.get(['/login', '/login.php'], (req, res) => {
  res.setHeader('Cache-Control', 'no-store, private, max-age=0');
  if (res.locals.currentUser) {
    return res.redirect(302, '/index.php');
  }
  const loginCsrf = getOrCreateCsrf(req.session, 'login_csrf');
  res.render('login', { loginCsrf, loginError: '', loginEmail: '' });
});

app.post(['/login', '/login.php'], async (req, res) => {
  res.setHeader('Cache-Control', 'no-store, private, max-age=0');
  const loginCsrf = getOrCreateCsrf(req.session, 'login_csrf');
  const loginEmail = String(req.body.email || '').trim().toLowerCase();
  const password = String(req.body.password || '');
  const token = String(req.body.csrf_token || '');
  let loginError = '';

  if (!verifyCsrf(loginCsrf, token)) {
    loginError = 'Your session expired. Refresh the page and try again.';
  } else if (!/^[^\s@]+@[^\s@]+\.[^\s@]+$/.test(loginEmail) || loginEmail.length > 254 || !password || password.length > 1024) {
    loginError = 'Please enter a valid email and password.';
  } else {
    const ip = getClientIp(req);
    const cutoff = Date.now() - 15 * 60 * 1000;
    store.customerLoginAttempts = store.customerLoginAttempts.filter((a) => a.ts > cutoff);
    const emailCount = store.customerLoginAttempts.filter((a) => a.email === loginEmail).length;
    const ipCount = store.customerLoginAttempts.filter((a) => a.ip === ip).length;

    if (emailCount >= 5 || ipCount >= 20) {
      loginError = 'Too many login attempts. Please try again later.';
    } else {
      const user = store.users.find((u) => u.email === loginEmail);
      if (user && user.is_active === 1 && bcrypt.compareSync(password, user.password_hash)) {
        store.customerLoginAttempts = store.customerLoginAttempts.filter((a) => a.email !== loginEmail);
        await regenerateSession(req, {
          user_id: user.id,
          user_name: user.full_name,
          user_email: user.email,
          user_role: user.role,
          login_csrf: undefined,
        });
        return res.redirect(303, '/index.php');
      }
      store.customerLoginAttempts.push({ email: loginEmail, ip, ts: Date.now() });
      loginError = 'Incorrect email or password.';
    }
  }

  return res.render('login', { loginCsrf, loginError, loginEmail });
});

app.get(['/signup', '/signup.php'], (req, res) => {
  const signupCsrf = getOrCreateCsrf(req.session, 'signup_csrf');
  res.render('signup', { signupCsrf, errors: [], success: false, name: '', email: '' });
});

app.post(['/signup', '/signup.php'], (req, res) => {
  const signupCsrf = getOrCreateCsrf(req.session, 'signup_csrf');
  let name = String(req.body.name || '').trim();
  let email = String(req.body.email || '').trim();
  const password = String(req.body.password || '');
  const confirmPassword = String(req.body.confirmpassword || '');
  const csrf = String(req.body.csrf_token || '');

  const errors = [];
  if (!verifyCsrf(signupCsrf, csrf)) {
    errors.push('Your session expired. Refresh the page and try again.');
  }
  if (name.length < 2 || name.length > 120) {
    errors.push('Enter a name between 2 and 120 characters.');
  }
  if (!/^[^\s@]+@[^\s@]+\.[^\s@]+$/.test(email) || email.length > 254) {
    errors.push('Enter a valid email address.');
  }
  if (password.length < 8 || !/[A-Z]/.test(password) || !/[0-9]/.test(password) || !/[^A-Za-z0-9]/.test(password)) {
    errors.push('Password needs 8 characters, one uppercase letter, one number and one special character.');
  }
  if (password !== confirmPassword) {
    errors.push('Passwords do not match.');
  }

  if (errors.length === 0) {
    const ipHash = crypto.createHash('sha256').update(getClientIp(req)).digest('hex');
    const now = Date.now();
    store.signupAttempts = store.signupAttempts.filter((a) => a.ts >= now - 86400000);
    const recent15 = store.signupAttempts.filter((a) => a.ipHash === ipHash && a.ts >= now - 15 * 60000).length;
    const recentDay = store.signupAttempts.filter((a) => a.ipHash === ipHash).length;

    if (recent15 >= 10) {
      errors.push('Too many registration attempts. Please try again in 15 minutes.');
    } else if (recentDay >= 30) {
      errors.push('Registration limit reached. Please try again tomorrow.');
    } else {
      store.signupAttempts.push({ ipHash, ts: now });
      const normalizedEmail = email.toLowerCase();
      if (store.users.some((u) => u.email === normalizedEmail)) {
        errors.push('This email is already registered. Please log in.');
      } else {
        store.users.push({
          id: store.nextIds.user(),
          firebase_uid: null,
          full_name: name,
          email: normalizedEmail,
          phone: null,
          password_hash: bcrypt.hashSync(password, 10),
          role: 'customer',
          is_active: 1,
          created_at: store.nowIso(),
        });
        saveStore();
        req.session.signup_csrf = crypto.randomBytes(32).toString('hex');
        return res.render('signup', {
          signupCsrf: req.session.signup_csrf,
          errors: [],
          success: true,
          name: '',
          email: '',
        });
      }
    }
  }

  return res.render('signup', { signupCsrf, errors, success: false, name, email });
});

app.get(['/logout', '/logout.php'], (req, res) => {
  const isHttps = isHttpsRequest(req);
  req.session.destroy(() => {
    res.clearCookie('vr_pathlabs_sid', { path: '/', httpOnly: true, sameSite: isHttps ? 'none' : 'lax', secure: isHttps });
    res.redirect(303, '/index.php');
  });
});

app.get(['/forgot-password', '/forgot-password.php'], (req, res) => {
  res.setHeader('Cache-Control', 'no-store, private');
  delete req.session.otp_stage;
  delete req.session.otp_email;
  delete req.session.otp_verified_token;
  delete req.session.otp_preview_code;
  const otpCsrf = getOrCreateCsrf(req.session, 'otp_csrf');
  res.render('forgot-password', { stage: 'email', error: '', notice: '', previewOtpCode: '', otpCsrf });
});

app.post(['/forgot-password', '/forgot-password.php'], async (req, res) => {
  res.setHeader('Cache-Control', 'no-store, private');
  const otpCsrf = getOrCreateCsrf(req.session, 'otp_csrf');
  let stage = ['email', 'verify', 'reset', 'done'].includes(req.session.otp_stage) ? req.session.otp_stage : 'email';
  const action = String(req.body.action || '');
  const token = String(req.body.csrf_token || '');
  let error = '';
  let notice = '';
  const isDevPreview = !isProduction && process.env.NODE_ENV === 'test' && process.env.VR_ALLOW_TEST_OTP === '1';

  if (!verifyCsrf(otpCsrf, token)) {
    error = 'Session expired. Refresh the page and try again.';
  } else if (action === 'start' && stage === 'email') {
    const email = String(req.body.email || '').trim().toLowerCase();
    if (!/^[^\s@]+@[^\s@]+\.[^\s@]+$/.test(email) || email.length > 254) {
      error = 'Enter a valid email address.';
    } else if (req.session.otp_last_send && Date.now() - req.session.otp_last_send < 60000) {
      error = 'Please wait 60 seconds before requesting another OTP.';
    } else {
      req.session.otp_last_send = Date.now();
      delete req.session.otp_verified_token;
      delete req.session.otp_preview_code;
      req.session.otp_email = email;
      req.session.otp_stage = stage = 'verify';

      const user = store.users.find((u) => u.email === email && u.role === 'customer' && u.is_active === 1);
      if (user) {
        const recentOtp = store.passwordResetOtps.find(
          (o) => o.user_id === user.id && o.created_at_ms > Date.now() - 60000
        );
        if (!recentOtp) {
          const code = String(crypto.randomInt(100000, 1000000));
          for (const o of store.passwordResetOtps) {
            if (o.user_id === user.id && !o.used_at_ms) o.used_at_ms = Date.now();
          }
          store.passwordResetOtps.push({
            id: store.nextIds.otp(),
            user_id: user.id,
            otp_hash: bcrypt.hashSync(code, 10),
            attempts: 0,
            verified_at_ms: null,
            verified_token_hash: null,
            used_at_ms: null,
            expires_at_ms: Date.now() + 5 * 60 * 1000,
            created_at_ms: Date.now(),
          });

          let emailDelivered = false;
          try {
            const mailResult = await sendOtpEmail({ toEmail: user.email, otpCode: code });
            emailDelivered = Boolean(mailResult?.sent);
          } catch (mailErr) {
            console.error('OTP email delivery failed:', mailErr?.message || mailErr);
          }
          if (emailDelivered) {
            delete req.session.otp_preview_code;
          } else if (isDevPreview) {
            req.session.otp_preview_code = code;
          }
        }
      }
      notice = 'If this email has an active account, an OTP has been sent. Check inbox and spam.';
    }
  } else if (action === 'verify' && stage === 'verify') {
    const code = String(req.body.otp || '').trim();
    if (!/^[0-9]{6}$/.test(code)) {
      error = 'Enter the 6-digit OTP.';
    } else {
      const email = String(req.session.otp_email || '');
      const user = store.users.find((u) => u.email === email && u.role === 'customer' && u.is_active === 1);
      const otpRow = user
        ? [...store.passwordResetOtps]
            .reverse()
            .find((o) => o.user_id === user.id && !o.used_at_ms && !o.verified_at_ms && o.expires_at_ms > Date.now())
        : null;
      if (!otpRow || otpRow.attempts >= 5) {
        error = 'Invalid or expired OTP. Request a new code.';
      } else {
        otpRow.attempts += 1;
        if (bcrypt.compareSync(code, otpRow.otp_hash)) {
          const proof = crypto.randomBytes(32).toString('hex');
          otpRow.verified_at_ms = Date.now();
          otpRow.verified_token_hash = crypto.createHash('sha256').update(proof).digest('hex');
          delete req.session.otp_preview_code;
          await regenerateSession(req, {
            otp_verified_token: proof,
            otp_stage: 'reset',
          });
          stage = 'reset';
          notice = 'Email verified. Choose a new password.';
        } else {
          error = 'Invalid or expired OTP. Please try again.';
        }
      }
    }
  } else if (action === 'reset' && stage === 'reset') {
    const password = String(req.body.password || '');
    const confirm = String(req.body.confirm_password || '');
    if (password.length < 8 || password.length > 128) {
      error = 'Password must be 8-128 characters.';
    } else if (password !== confirm) {
      error = 'Passwords do not match.';
    } else {
      const proof = String(req.session.otp_verified_token || '');
      const proofHash = proof ? crypto.createHash('sha256').update(proof).digest('hex') : '';
      const email = String(req.session.otp_email || '');
      const user = store.users.find((u) => u.email === email && u.role === 'customer' && u.is_active === 1);
      const otpRow =
        user && proofHash
          ? store.passwordResetOtps.find(
              (o) =>
                o.user_id === user.id &&
                o.verified_token_hash === proofHash &&
                o.verified_at_ms &&
                !o.used_at_ms &&
                o.expires_at_ms > Date.now()
            )
          : null;
      if (!otpRow) {
        delete req.session.otp_stage;
        delete req.session.otp_email;
        delete req.session.otp_verified_token;
        req.session.otp_stage = stage = 'email';
        error = 'Verification expired. Please request a new OTP.';
      } else {
        user.password_hash = bcrypt.hashSync(password, 10);
        for (const o of store.passwordResetOtps) {
          if (o.user_id === user.id && !o.used_at_ms) o.used_at_ms = Date.now();
        }
        saveStore();
        await regenerateSession(req, {
          otp_verified_token: undefined,
          otp_email: undefined,
          otp_preview_code: undefined,
          otp_stage: 'done',
        });
        stage = 'done';
        notice = 'Password changed successfully. You can log in now.';
      }
    }
  } else if (action === 'resend' && stage === 'verify') {
    const email = String(req.session.otp_email || '');
    if (!/^[^\s@]+@[^\s@]+\.[^\s@]+$/.test(email)) {
      req.session.otp_stage = stage = 'email';
      error = 'Session expired. Enter your email again.';
    } else if (req.session.otp_last_send && Date.now() - req.session.otp_last_send < 60000) {
      const wait = Math.ceil((60000 - (Date.now() - req.session.otp_last_send)) / 1000);
      error = `Please wait ${wait} seconds before resending OTP.`;
    } else {
      req.session.otp_last_send = Date.now();
      const user = store.users.find((u) => u.email === email && u.role === 'customer' && u.is_active === 1);
      if (user) {
        const code = String(crypto.randomInt(100000, 1000000));
        for (const o of store.passwordResetOtps) {
          if (o.user_id === user.id && !o.used_at_ms) o.used_at_ms = Date.now();
        }
        store.passwordResetOtps.push({
          id: store.nextIds.otp(),
          user_id: user.id,
          otp_hash: bcrypt.hashSync(code, 10),
          attempts: 0,
          verified_at_ms: null,
          verified_token_hash: null,
          used_at_ms: null,
          expires_at_ms: Date.now() + 5 * 60 * 1000,
          created_at_ms: Date.now(),
        });

        let emailDelivered = false;
        try {
          const mailResult = await sendOtpEmail({ toEmail: user.email, otpCode: code });
          emailDelivered = Boolean(mailResult?.sent);
        } catch (mailErr) {
          console.error('OTP email resend failed:', mailErr?.message || mailErr);
        }
        if (emailDelivered) {
          delete req.session.otp_preview_code;
        } else if (isDevPreview) {
          req.session.otp_preview_code = code;
        }
      }
      notice = 'If this email has an active account, a new OTP has been sent.';
    }
  } else {
    error = 'Invalid step. Start again.';
  }

  return res.render('forgot-password', {
    stage,
    error,
    notice,
    previewOtpCode: stage === 'verify' && isDevPreview ? String(req.session.otp_preview_code || '') : '',
    otpCsrf,
  });
});

app.post('/api/workspace/gmail/send-otp', async (req, res) => {
  res.setHeader('Cache-Control', 'no-store, private, max-age=0');
  const csrfHeader = String(req.headers['x-csrf-token'] || req.body?.csrf_token || '');
  if (!verifyCsrf(req.session?.otp_csrf, csrfHeader)) {
    return res.status(419).json({ ok: false, error: 'Session expired. Reload the page and try again.' });
  }
  if (req.session?.otp_stage !== 'verify' || !req.session?.otp_email) {
    return res.status(400).json({ ok: false, error: 'Start a password reset first to request an OTP email.' });
  }
  if (req.session.otp_workspace_last_send && Date.now() - req.session.otp_workspace_last_send < 60000) {
    const wait = Math.ceil((60000 - (Date.now() - req.session.otp_workspace_last_send)) / 1000);
    return res.status(429).json({ ok: false, error: `Please wait ${wait} seconds before sending another Gmail OTP.` });
  }

  const bearer = '';
  let token = '';
  try {
    token = await resolveServerGmailToken();
  } catch (err) {
    return res.status(502).json({ ok: false, error: err instanceof Error ? err.message : 'Unable to obtain Gmail token.' });
  }
  if (!token) {
    return res.status(401).json({ ok: false, error: 'Connect your Google account with Gmail permission first.' });
  }

  const email = String(req.session.otp_email).trim().toLowerCase();
  const user = store.users.find((u) => u.email === email && u.role === 'customer' && u.is_active === 1);
  req.session.otp_workspace_last_send = Date.now();

  if (user) {
    const code = String(crypto.randomInt(100000, 1000000));
    for (const o of store.passwordResetOtps) {
      if (o.user_id === user.id && !o.used_at_ms) o.used_at_ms = Date.now();
    }
    store.passwordResetOtps.push({
      id: store.nextIds.otp(),
      user_id: user.id,
      otp_hash: bcrypt.hashSync(code, 10),
      attempts: 0,
      verified_at_ms: null,
      verified_token_hash: null,
      used_at_ms: null,
      expires_at_ms: Date.now() + 5 * 60 * 1000,
      created_at_ms: Date.now(),
    });
    try {
      await sendOtpEmail({ toEmail: user.email, otpCode: code, bearerToken: bearer || token });
      delete req.session.otp_preview_code;
    } catch (mailErr) {
      console.error('Workspace Gmail OTP error:', mailErr?.message || mailErr);
      return res.status(502).json({
        ok: false,
        error: mailErr instanceof Error ? mailErr.message : 'Gmail API delivery failed.',
      });
    }
  }

  return res.json({
    ok: true,
    message: 'If this email has an active customer account, a fresh verification code has been sent via Gmail.',
  });
});

app.get(['/mybookings', '/mybookings.php'], (req, res) => {
  res.setHeader('Cache-Control', 'private, no-store, max-age=0');
  res.setHeader('Referrer-Policy', 'no-referrer');
  const userId = Number(req.session?.user_id || 0);
  if (userId < 1) return res.redirect('/login.php');

  const user = store.users.find((u) => u.id === userId && u.is_active === 1);
  if (!user) return res.redirect('/login.php');

  const bookings = store.bookings
    .filter((b) => b.user_id === userId)
    .sort((a, b) =>
      b.preferred_date.localeCompare(a.preferred_date) ||
      b.preferred_time.localeCompare(a.preferred_time) ||
      b.booking_reference.localeCompare(a.booking_reference)
    )
    .map((b) => ({
      ...b,
      display_date: displayBookingDate(b.preferred_date),
      display_time: displayBookingTime(b.preferred_time),
    }));

  const reportsByBooking = {};
  if (user.role !== 'admin') {
    for (const r of [...store.labReports].sort((a, b) => b.id - a.id)) {
      const booking = store.bookings.find((b) => b.id === r.booking_id && b.user_id === userId);
      if (booking && isReportVisibleToCustomer(r)) {
        reportsByBooking[booking.booking_reference] = reportsByBooking[booking.booking_reference] || [];
        reportsByBooking[booking.booking_reference].push(r.id);
      }
    }
  }

  res.render('mybookings', { bookings, reportsByBooking, loadError: '' });
});

app.get(['/myinquiries', '/myenquiries', '/myinquiries.php', '/myenquiries.php'], (req, res) => {
  const userId = Number(req.session?.user_id || 0);
  if (userId < 1) return res.redirect('/login.php');
  const user = store.users.find((u) => u.id === userId && u.role === 'customer' && u.is_active === 1);
  if (!user) return res.status(403).send('Customer account access required.');

  const enquiries = store.contactEnquiries
    .filter((e) => e.user_id === userId)
    .sort((a, b) => b.id - a.id);

  res.render('myinquiries', { enquiries });
});

app.get('/report-download.php', (req, res) => {
  res.setHeader('Cache-Control', 'private, no-store, max-age=0');
  res.setHeader('Referrer-Policy', 'no-referrer');
  const userId = Number(req.session?.user_id || 0);
  const reportId = Number(req.query.id || 0);
  if (userId < 1 || !Number.isInteger(reportId) || reportId < 1) {
    return res.status(404).send('Report not found');
  }

  const user = store.users.find((u) => u.id === userId && u.is_active === 1 && u.role !== 'admin');
  const report = store.labReports.find((r) => r.id === reportId);
  const booking = report ? store.bookings.find((b) => b.id === report.booking_id && b.user_id === userId) : null;

  const buffer = readReportFile(report);
  if (!user || !report || !booking || !buffer || !isReportVisibleToCustomer(report)) {
    return res.status(404).send('Report not found');
  }

  const actualHash = crypto.createHash('sha256').update(buffer).digest('hex');
  if (actualHash !== report.sha256_hash) {
    return res.status(503).send('Report integrity check failed');
  }

  res.setHeader('Content-Type', 'application/pdf');
  res.setHeader('Content-Security-Policy', 'sandbox');
  res.setHeader('Content-Disposition', `attachment; filename="report-${report.id}.pdf"`);
  res.setHeader('Content-Length', buffer.length);
  return res.send(buffer);
});

// ---------------- Admin Routes ----------------

function requireAdmin(req, res, next) {
  res.setHeader('Cache-Control', 'no-store, private, max-age=0');
  const userId = Number(req.session?.user_id || 0);
  if (userId < 1) return res.redirect('/admin/login.php');
  const admin = store.users.find((u) => u.id === userId && u.role === 'admin' && u.is_active === 1);
  if (!admin) return res.status(403).send('Administrator access required.');

  req.admin = admin;
  res.locals.admin = admin;
  res.locals.csrfToken = getOrCreateCsrf(req.session, 'admin_csrf');
  res.locals.flashMessage = req.session.admin_flash || '';
  delete req.session.admin_flash;
  next();
}

function requireAdminApi(req, res, next) {
  res.setHeader('Cache-Control', 'no-store, private, max-age=0');
  const userId = Number(req.session?.user_id || 0);
  if (userId < 1) {
    return res.status(401).json({ ok: false, error: 'Administrator sign-in required.' });
  }
  const admin = store.users.find((u) => u.id === userId && u.role === 'admin' && u.is_active === 1);
  if (!admin) {
    return res.status(403).json({ ok: false, error: 'Administrator access required.' });
  }
  req.admin = admin;
  req.adminCsrf = getOrCreateCsrf(req.session, 'admin_csrf');
  return next();
}

function addAudit(adminId, action, entityType, entityId = null) {
  store.adminAuditLogs.push({
    id: store.nextIds.audit(),
    admin_user_id: adminId,
    action,
    entity_type: entityType,
    entity_id: entityId || null,
    created_at: store.nowIso(),
  });
  saveStore();
}

app.get(['/admin/login', '/admin/login.php'], (req, res) => {
  res.setHeader('Cache-Control', 'no-store, private, max-age=0');
  if (res.locals.currentUser && res.locals.currentUser.role === 'admin') {
    return res.redirect(302, '/admin/index.php');
  }
  const csrfToken = getOrCreateCsrf(req.session, 'admin_csrf');
  res.render('admin/login', { error: '', csrfToken });
});

app.post(['/admin/login', '/admin/login.php'], async (req, res) => {
  res.setHeader('Cache-Control', 'no-store, private, max-age=0');
  const csrfToken = getOrCreateCsrf(req.session, 'admin_csrf');
  if (!verifyCsrf(csrfToken, String(req.body.csrf || ''))) {
    return res.status(419).render('admin/login', {
      error: 'Session token expired. Please submit again.',
      csrfToken,
    });
  }

  const email = String(req.body.email || '').trim().toLowerCase();
  const password = String(req.body.password || '');
  const ip = getClientIp(req);
  let error = '';

  if (!/^[^\s@]+@[^\s@]+\.[^\s@]+$/.test(email) || email.length > 254 || !password || password.length > 1024) {
    error = 'Invalid credentials.';
  } else {
    const cutoff = Date.now() - 15 * 60 * 1000;
    store.adminLoginAttempts = store.adminLoginAttempts.filter((a) => a.ts > cutoff);
    const emailFailures = store.adminLoginAttempts.filter((a) => a.email === email).length;
    const ipFailures = store.adminLoginAttempts.filter((a) => a.ip === ip).length;

    if (emailFailures >= 5 || ipFailures >= 20) {
      error = 'Too many login attempts. Please try again later.';
    } else {
      const user = store.users.find((u) => u.email === email && u.role === 'admin' && u.is_active === 1);
      if (user && bcrypt.compareSync(password, user.password_hash)) {
        store.adminLoginAttempts = store.adminLoginAttempts.filter((a) => a.email !== email);
        await regenerateSession(req, {
          user_id: user.id,
          user_name: user.full_name,
          user_email: email,
          user_role: 'admin',
        });
        return res.redirect(303, '/admin/index.php');
      }
      store.adminLoginAttempts.push({ email, ip, ts: Date.now() });
      error = 'Invalid credentials.';
    }
  }

  return res.render('admin/login', { error, csrfToken });
});

app.get(['/admin', '/admin/', '/admin/index.php'], requireAdmin, (req, res) => {
  const counts = {
    Bookings: store.bookings.length,
    'Pending bookings': store.bookings.filter((b) => b.status === 'pending').length,
    Customers: store.users.filter((u) => u.role === 'customer').length,
    'New enquiries': store.contactEnquiries.filter((e) => e.status === 'new').length,
    Reports: store.labReports.length,
  };
  const recent = [...store.bookings].sort((a, b) => b.id - a.id).slice(0, 8);
  res.render('admin/index', { counts, recent });
});

app.get('/admin/bookings.php', requireAdmin, (req, res) => {
  const allowed = ['pending', 'confirmed', 'completed', 'cancelled'];
  const status = String(req.query.status || '');
  const filtered = allowed.includes(status)
    ? store.bookings.filter((b) => b.status === status)
    : store.bookings;
  const rows = [...filtered].sort((a, b) => b.id - a.id).slice(0, 200);
  res.render('admin/bookings', { allowed, status, rows });
});

app.get('/admin/booking-details.php', requireAdmin, (req, res) => {
  const id = Number(req.query.id || 0);
  const r = Number.isInteger(id) && id > 0 ? store.bookings.find((b) => b.id === id) : null;
  if (!r) return res.status(404).send('Booking not found');
  const statuses = ['pending', 'confirmed', 'completed', 'cancelled'];
  res.render('admin/booking-details', { r, statuses });
});

app.post('/admin/booking-details.php', requireAdmin, (req, res) => {
  if (!verifyCsrf(res.locals.csrfToken, String(req.body.csrf || ''))) {
    return res.status(419).send('Invalid form token. Reload and try again.');
  }
  const id = Number(req.query.id || 0);
  const r = Number.isInteger(id) && id > 0 ? store.bookings.find((b) => b.id === id) : null;
  if (!r) return res.status(404).send('Booking not found');
  const statuses = ['pending', 'confirmed', 'completed', 'cancelled'];
  const status = String(req.body.status || '').trim();
  if (!statuses.includes(status)) return res.status(422).send('Invalid booking status');

  if (status !== r.status) {
    r.status = status;
    r.updated_at = store.nowIso();
    addAudit(req.admin.id, 'booking_status_updated', 'booking', r.id);
  }
  req.session.admin_flash = 'Booking status saved. Payment status was not changed.';
  return res.redirect(303, `/admin/booking-details.php?id=${r.id}`);
});

app.get('/admin/customers.php', requireAdmin, (req, res) => {
  const rows = store.users
    .filter((u) => u.role === 'customer')
    .sort((a, b) => b.id - a.id)
    .slice(0, 200)
    .map((u) => {
      const userBookings = store.bookings.filter((b) => b.user_id === u.id).sort((a, b) => b.id - a.id);
      const display_phone = (u.phone && u.phone.trim()) || (userBookings[0]?.phone || null);
      return { ...u, display_phone, booking_count: userBookings.length };
    });
  res.render('admin/customers', { rows });
});

app.get('/admin/enquiries.php', requireAdmin, (req, res) => {
  const allowed = ['new', 'in_progress', 'resolved'];
  const rows = [...store.contactEnquiries].sort((a, b) => b.id - a.id).slice(0, 200);
  res.render('admin/enquiries', { allowed, rows });
});

app.post('/admin/enquiries.php', requireAdmin, (req, res) => {
  if (!verifyCsrf(res.locals.csrfToken, String(req.body.csrf || ''))) {
    return res.status(419).send('Invalid form token. Reload and try again.');
  }
  const allowed = ['new', 'in_progress', 'resolved'];
  const id = Number(req.body.id || 0);
  const status = String(req.body.status || '').trim();
  const reply = String(req.body.admin_reply || '').trim();
  if (!Number.isInteger(id) || id < 1 || !allowed.includes(status) || reply.length > 5000) {
    return res.status(422).send('Invalid enquiry status or reply.');
  }
  const enquiry = store.contactEnquiries.find((e) => e.id === id);
  if (!enquiry) return res.status(404).send('Enquiry not found.');

  enquiry.status = status;
  enquiry.admin_reply = reply !== '' ? reply : null;
  enquiry.replied_at = reply !== '' ? store.nowIso() : null;
  enquiry.updated_at = store.nowIso();
  addAudit(req.admin.id, 'enquiry_updated', 'enquiry', id);
  req.session.admin_flash = 'Enquiry saved.';
  return res.redirect(303, '/admin/enquiries.php');
});

app.get('/admin/tests.php', requireAdmin, (req, res) => {
  const type = String(req.query.type || 'individual');
  if (!['individual', 'bundle'].includes(type)) return res.status(400).send('Invalid record type.');
  const label = type === 'individual' ? 'Individual Test' : 'Test Category Bundle';
  const redirect = `tests.php?type=${type}`;
  const list = type === 'individual' ? store.labTests : store.categoryBundles;
  const rows = [...list].sort((a, b) => b.id - a.id).slice(0, 200);
  const editId = Number(req.query.edit || 0);
  const edit = rows.find((r) => r.id === editId) || null;
  res.render('admin/tests', { type, label, redirect, rows, edit });
});

app.post('/admin/tests.php', requireAdmin, (req, res) => {
  if (!verifyCsrf(res.locals.csrfToken, String(req.body.csrf || ''))) {
    return res.status(419).send('Invalid form token. Reload and try again.');
  }
  const type = String(req.query.type || req.body.type || 'individual');
  if (!['individual', 'bundle'].includes(type)) return res.status(400).send('Invalid record type.');
  const redirect = `/admin/tests.php?type=${type}`;
  const id = Number(req.body.id || 0);
  const action = String(req.body.action || '').trim();
  const list = type === 'individual' ? store.labTests : store.categoryBundles;

  if (action === 'toggle' && id > 0) {
    const item = list.find((r) => r.id === id);
    if (item) {
      item.is_active = 1 - item.is_active;
      addAudit(req.admin.id, `${type}_toggled`, type, id);
    }
    req.session.admin_flash = 'Availability updated.';
    return res.redirect(303, redirect);
  }

  if (action === 'save') {
    const name = String(req.body.name || '').trim();
    const description = String(req.body.description || '').trim();
    const priceNum = Number(req.body.price);
    if (
      !name ||
      name.length > (type === 'bundle' ? 100 : 180) ||
      description.length > 5000 ||
      !Number.isFinite(priceNum) ||
      priceNum < 0 ||
      priceNum > 99999999
    ) {
      return res.status(422).send('Invalid name, description or price.');
    }

    if (type === 'individual') {
      const category = String(req.body.category || '').trim();
      if (!category || category.length > 100) return res.status(422).send('Invalid category.');
      let savedId = id;
      if (id > 0) {
        const item = store.labTests.find((r) => r.id === id);
        if (item) Object.assign(item, { name, category, description, price: priceNum });
      } else {
        savedId = store.nextIds.labTest();
        store.labTests.push({ id: savedId, name, category, description, price: priceNum, is_active: 1 });
      }
      addAudit(req.admin.id, 'individual_saved', 'individual', savedId);
    } else {
      const included = String(req.body.included_tests || '').trim();
      if (included.length > 65000) return res.status(422).send('Included tests are too long.');
      let savedId = id;
      if (id > 0) {
        const item = store.categoryBundles.find((r) => r.id === id);
        if (item) Object.assign(item, { name, included_tests: included, description, price: priceNum });
      } else {
        savedId = store.nextIds.bundle();
        store.categoryBundles.push({ id: savedId, name, included_tests: included, description, price: priceNum, is_active: 1 });
      }
      addAudit(req.admin.id, 'bundle_saved', 'bundle', savedId);
    }

    req.session.admin_flash = 'Saved successfully.';
    return res.redirect(303, redirect);
  }

  return res.status(400).send('Invalid action.');
});

app.get('/admin/packages.php', requireAdmin, (req, res) => {
  const rows = [...store.healthPackages].sort((a, b) => b.id - a.id).slice(0, 200);
  const editId = Number(req.query.edit || 0);
  const edit = rows.find((r) => r.id === editId) || null;
  res.render('admin/packages', { rows, edit });
});

app.post('/admin/packages.php', requireAdmin, (req, res) => {
  if (!verifyCsrf(res.locals.csrfToken, String(req.body.csrf || ''))) {
    return res.status(419).send('Invalid form token. Reload and try again.');
  }
  const id = Number(req.body.id || 0);
  const action = String(req.body.action || '').trim();

  if (action === 'toggle' && id > 0) {
    const pkg = store.healthPackages.find((p) => p.id === id);
    if (pkg) {
      pkg.is_active = 1 - pkg.is_active;
      addAudit(req.admin.id, 'package_toggled', 'package', id);
    }
    req.session.admin_flash = 'Availability updated.';
    return res.redirect(303, '/admin/packages.php');
  }

  if (action === 'save') {
    const name = String(req.body.name || '').trim();
    let slug = String(req.body.slug || '').trim();
    const description = String(req.body.description || '').trim();
    const priceNum = Number(req.body.price);
    const imagePath = String(req.body.image_path || '').trim();
    const includedTests = String(req.body.included_tests || '').trim();
    const sampleRequired = String(req.body.sample_required || '').trim();
    const fastingInstructions = String(req.body.fasting_instructions || '').trim();
    const homeCollection = String(req.body.home_collection || '').trim();
    const reportAvailability = String(req.body.report_availability || '').trim();

    if (
      !name ||
      name.length > 180 ||
      description.length > 5000 ||
      !Number.isFinite(priceNum) ||
      priceNum < 0 ||
      priceNum > 99999999 ||
      slug.length > 100 ||
      imagePath.length > 255 ||
      includedTests.length > 30000 ||
      sampleRequired.length > 255 ||
      fastingInstructions.length > 10000 ||
      homeCollection.length > 10000 ||
      reportAvailability.length > 10000
    ) {
      return res.status(422).send('Invalid package details. Please check field lengths and price.');
    }

    if (!slug) {
      slug = name.toLowerCase().replace(/[^a-z0-9]+/g, '-').replace(/^-|-$/g, '');
    }
    if (!/^[a-z0-9]+(?:-[a-z0-9]+)*$/.test(slug)) {
      return res.status(422).send('Slug must contain lowercase letters, numbers and hyphens only.');
    }
    if (imagePath && (!/^img\/[a-zA-Z0-9 _./-]+\.(?:png|jpg|jpeg|webp)$/i.test(imagePath) || imagePath.includes('..'))) {
      return res.status(422).send('Image path must point to an image inside the img/ folder.');
    }

    let savedId = id;
    if (id > 0) {
      const existing = store.healthPackages.find((p) => p.id === id);
      if (!existing) return res.status(404).send('Package not found.');
      Object.assign(existing, {
        name,
        slug,
        description,
        price: priceNum,
        image_path: imagePath || null,
        included_tests: includedTests,
        sample_required: sampleRequired,
        fasting_instructions: fastingInstructions,
        home_collection: homeCollection,
        report_availability: reportAvailability,
      });
    } else {
      savedId = store.nextIds.package();
      store.healthPackages.push({
        id: savedId,
        name,
        slug,
        detail: description.slice(0, 60),
        description,
        price: priceNum,
        image_path: imagePath || null,
        included_tests: includedTests,
        sample_required: sampleRequired,
        fasting_instructions: fastingInstructions,
        home_collection: homeCollection,
        report_availability: reportAvailability,
        is_active: 1,
      });
    }

    addAudit(req.admin.id, 'package_saved', 'package', savedId);
    req.session.admin_flash = 'Package saved successfully.';
    return res.redirect(303, '/admin/packages.php');
  }

  return res.status(400).send('Invalid action.');
});

app.get('/admin/reports.php', requireAdmin, (req, res) => {
  const rows = [...store.labReports]
    .sort((a, b) => b.id - a.id)
    .slice(0, 200)
    .map((r) => {
      const booking = store.bookings.find((b) => b.id === r.booking_id);
      return {
        ...r,
        booking_reference: booking?.booking_reference || '',
        full_name: booking?.full_name || '',
        archived: !isReportVisibleToCustomer(r),
      };
    });
  res.render('admin/reports', { rows });
});

const upload = multer({
  storage: multer.memoryStorage(),
  limits: { fileSize: 4 * 1024 * 1024 },
});

app.get('/admin/report-upload.php', requireAdmin, (req, res) => {
  const bookingsList = [...store.bookings].sort((a, b) => b.id - a.id).slice(0, 200);
  res.render('admin/report-upload', { error: '', bookingsList });
});

app.post('/admin/report-upload.php', requireAdmin, (req, res) => {
  const bookingsList = [...store.bookings].sort((a, b) => b.id - a.id).slice(0, 200);
  upload.single('report')(req, res, async (uploadErr) => {
    const isAjax = req.headers['x-requested-with'] === 'VRPathlabsAdmin';
    const fail = (status, msg) =>
      isAjax ? res.status(status).json({ ok: false, error: msg }) : res.status(status).render('admin/report-upload', { error: msg, bookingsList });

    if (uploadErr) {
      return fail(400, 'Upload a PDF of 4 MB or less.');
    }
    if (!verifyCsrf(res.locals.csrfToken, String(req.body.csrf || req.headers['x-csrf-token'] || ''))) {
      return isAjax
        ? res.status(419).json({ ok: false, error: 'Invalid form token. Reload and try again.' })
        : res.status(419).send('Invalid form token. Reload and try again.');
    }

    const bookingId = Number(req.body.booking_id || 0);
    const file = req.file;
    const booking = Number.isInteger(bookingId) && bookingId > 0 ? store.bookings.find((b) => b.id === bookingId) : null;

    if (!booking) {
      return fail(404, 'Booking not found.');
    }
    if (!file || file.size < 1 || file.size > 4 * 1024 * 1024) {
      return fail(400, 'Upload a PDF of 4 MB or less.');
    }
    if (file.mimetype !== 'application/pdf' || !file.buffer.subarray(0, 5).equals(Buffer.from('%PDF-'))) {
      return fail(422, 'Only valid PDF files are accepted.');
    }

    const sha256Hash = crypto.createHash('sha256').update(file.buffer).digest('hex');
    const duplicate = store.labReports.find((r) => r.booking_id === bookingId && r.sha256_hash === sha256Hash);
    if (duplicate) {
      return fail(409, 'This exact report has already been uploaded for this booking.');
    }

    const key = crypto.randomBytes(24).toString('hex') + '.pdf';
    const safeName = path.basename(String(file.originalname || 'report.pdf').replace(/\\/g, '/')).slice(0, 255);
    const newId = store.nextIds.report();

    const wantDriveSync = String(req.body.sync_to_drive || '') === '1' || Boolean(process.env.GOOGLE_REFRESH_TOKEN);
    const bearer = extractBearerToken(req);
    let driveToken = '';
    let driveFileId = null;
    let driveBackupFileId = null;
    let driveFolder = null;

    if (wantDriveSync) {
      try {
        driveToken = await resolveServerDriveToken(bearer);
        if (!driveToken && String(req.body.sync_to_drive || '') === '1') {
          return fail(401, 'Connect Google Drive before uploading with Google Drive sync enabled.');
        }
        if (driveToken) {
          const folders = await ensureDriveFolders(driveToken);
          const driveFilename = `${booking.booking_reference}_${safeName}`;
          const uploadedPrimary = await uploadPdfToDriveFolder({
            accessToken: driveToken,
            folderId: folders.labReports.id,
            filename: driveFilename,
            buffer: file.buffer,
            description: `VR Pathlabs Report #${newId} for ${booking.booking_reference}`,
          });
          driveFileId = uploadedPrimary.id;
          const uploadedBackup = await uploadPdfToDriveFolder({
            accessToken: driveToken,
            folderId: folders.backup.id,
            filename: driveFilename,
            buffer: file.buffer,
            description: `VR Pathlabs Backup Copy #${newId} for ${booking.booking_reference}`,
          });
          driveBackupFileId = uploadedBackup.id;
          driveFolder = VR_DRIVE_FOLDERS.LAB_REPORTS;
        }
      } catch (driveErr) {
        if (driveToken && driveFileId) await deleteDriveFile({ accessToken: driveToken, fileId: driveFileId });
        if (driveToken && driveBackupFileId) await deleteDriveFile({ accessToken: driveToken, fileId: driveBackupFileId });
        return fail(502, driveErr instanceof Error ? driveErr.message : 'Google Drive upload failed.');
      }
    }

    try {
      saveReportFile(key, file.buffer);
      store.labReports.push({
        id: newId,
        booking_id: bookingId,
        uploaded_by: req.admin.id,
        original_filename: safeName,
        storage_key: key,
        mime_type: 'application/pdf',
        file_size_bytes: file.buffer.length,
        sha256_hash: sha256Hash,
        drive_file_id: driveFileId,
        drive_backup_file_id: driveBackupFileId,
        drive_folder: driveFolder,
        buffer: file.buffer,
        created_at: store.nowIso(),
      });
      addAudit(req.admin.id, driveFileId ? 'report_uploaded_and_synced' : 'report_uploaded', 'report', newId);
    } catch (persistErr) {
      if (driveToken && driveFileId) await deleteDriveFile({ accessToken: driveToken, fileId: driveFileId });
      if (driveToken && driveBackupFileId) await deleteDriveFile({ accessToken: driveToken, fileId: driveBackupFileId });
      return fail(500, 'Could not save uploaded report.');
    }

    req.session.admin_flash = driveFileId
      ? 'Report uploaded and synced privately to Google Drive (Lab Reports & Backup).'
      : 'Report uploaded.';
    if (isAjax) {
      return res.json({ ok: true, redirectUrl: '/admin/reports.php', driveSynced: Boolean(driveFileId) });
    }
    return res.redirect(303, '/admin/reports.php');
  });
});

app.get('/admin/report-download.php', requireAdmin, async (req, res) => {
  res.setHeader('Referrer-Policy', 'no-referrer');
  const id = Number(req.query.id || 0);
  const preview = req.query.preview === '1';
  const report = Number.isInteger(id) && id > 0 ? store.labReports.find((r) => r.id === id) : null;
  let buffer = readReportFile(report);
  if (!buffer && report && report.drive_file_id) {
    try {
      const driveToken = await resolveServerDriveToken(extractBearerToken(req));
      if (driveToken) {
        buffer = await downloadDriveFile({ accessToken: driveToken, fileId: report.drive_file_id });
      }
    } catch (err) {
      console.error('Drive fallback download error:', err?.message || err);
    }
  }
  if (!report || !buffer) return res.status(404).send('Report not found');

  const actualHash = crypto.createHash('sha256').update(buffer).digest('hex');
  if (actualHash !== report.sha256_hash) {
    return res.status(503).send('Report integrity check failed');
  }

  res.setHeader('Content-Type', 'application/pdf');
  res.setHeader('Content-Security-Policy', 'sandbox');
  res.setHeader('Content-Disposition', `${preview ? 'inline' : 'attachment'}; filename="report-${report.id}.pdf"`);
  res.setHeader('Content-Length', buffer.length);
  return res.send(buffer);
});

app.get('/api/workspace/drive/status', requireAdminApi, async (req, res) => {
  const bearer = extractBearerToken(req);
  const serverConfigured = Boolean(
    process.env.GOOGLE_CLIENT_ID && process.env.GOOGLE_CLIENT_SECRET && process.env.GOOGLE_REFRESH_TOKEN
  );
  const serverGmailConfigured = Boolean(
    process.env.GMAIL_CLIENT_ID &&
      process.env.GMAIL_CLIENT_SECRET &&
      process.env.GMAIL_REFRESH_TOKEN
  );
  const senderEmail = process.env.GMAIL_SENDER_EMAIL || 'vrpathlabs.official@gmail.com';
  try {
    const token = await resolveServerDriveToken(bearer);
    if (!token) {
      return res.json({
        ok: true,
        connected: false,
        serverConfigured,
        serverGmailConfigured,
        senderEmail,
        folders: {},
      });
    }
    const status = await getDriveStatus(token);
    return res.json({
      ok: true,
      ...status,
      serverConfigured,
      serverGmailConfigured,
      senderEmail,
    });
  } catch (err) {
    return res.json({
      ok: true,
      connected: false,
      serverConfigured,
      serverGmailConfigured,
      senderEmail,
      folders: {},
      error: err instanceof Error ? err.message : 'Unable to check Google Drive status.',
    });
  }
});

app.post('/api/workspace/drive/init-folders', requireAdminApi, async (req, res) => {
  const csrf = String(req.headers['x-csrf-token'] || req.body?.csrf || '');
  if (!verifyCsrf(req.adminCsrf, csrf)) {
    return res.status(419).json({ ok: false, error: 'Session expired. Reload and try again.' });
  }
  const bearer = extractBearerToken(req);
  try {
    const token = await resolveServerDriveToken(bearer);
    if (!token) {
      return res.status(401).json({ ok: false, error: 'Connect Google Drive first.' });
    }
    const folders = await ensureDriveFolders(token);
    addAudit(req.admin.id, 'drive_folders_initialized', 'drive', req.admin.id);
    return res.json({ ok: true, folders });
  } catch (err) {
    return res.status(502).json({ ok: false, error: err instanceof Error ? err.message : 'Folder setup failed.' });
  }
});

app.post('/api/workspace/drive/sync-report', requireAdminApi, async (req, res) => {
  const csrf = String(req.headers['x-csrf-token'] || req.body?.csrf || '');
  if (!verifyCsrf(req.adminCsrf, csrf)) {
    return res.status(419).json({ ok: false, error: 'Session expired. Reload and try again.' });
  }
  const reportId = Number(req.body?.reportId || 0);
  const report = Number.isInteger(reportId) && reportId > 0 ? store.labReports.find((r) => r.id === reportId) : null;
  if (!report) return res.status(404).json({ ok: false, error: 'Report not found.' });

  const buffer = readReportFile(report);
  if (!buffer) return res.status(404).json({ ok: false, error: 'Local PDF file is unavailable.' });
  const actualHash = crypto.createHash('sha256').update(buffer).digest('hex');
  if (actualHash !== report.sha256_hash) {
    return res.status(503).json({ ok: false, error: 'Report integrity check failed.' });
  }

  const bearer = extractBearerToken(req);
  try {
    const token = await resolveServerDriveToken(bearer);
    if (!token) {
      return res.status(401).json({ ok: false, error: 'Connect Google Drive first.' });
    }
    const folders = await ensureDriveFolders(token);
    const booking = store.bookings.find((b) => b.id === report.booking_id);
    const driveFilename = `${booking?.booking_reference || `REPORT-${report.id}`}_${report.original_filename}`;
    const visible = isReportVisibleToCustomer(report);
    const targetFolder = visible ? folders.labReports : folders.archivedReports;
    const targetLabel = visible ? VR_DRIVE_FOLDERS.LAB_REPORTS : VR_DRIVE_FOLDERS.ARCHIVED_REPORTS;

    if (!report.drive_file_id) {
      const primary = await uploadPdfToDriveFolder({
        accessToken: token,
        folderId: targetFolder.id,
        filename: driveFilename,
        buffer,
        description: `VR Pathlabs Report #${report.id}`,
      });
      report.drive_file_id = primary.id;
      report.drive_folder = targetLabel;
    }
    if (!report.drive_backup_file_id) {
      const backup = await uploadPdfToDriveFolder({
        accessToken: token,
        folderId: folders.backup.id,
        filename: driveFilename,
        buffer,
        description: `VR Pathlabs Backup #${report.id}`,
      });
      report.drive_backup_file_id = backup.id;
    }
    saveStore();
    addAudit(req.admin.id, 'report_synced_to_drive', 'report', report.id);
    return res.json({
      ok: true,
      reportId: report.id,
      drive_file_id: report.drive_file_id,
      drive_backup_file_id: report.drive_backup_file_id,
      drive_folder: report.drive_folder,
    });
  } catch (err) {
    return res.status(502).json({ ok: false, error: err instanceof Error ? err.message : 'Report sync failed.' });
  }
});

app.post('/api/workspace/drive/archive-expired', requireAdminApi, async (req, res) => {
  const csrf = String(req.headers['x-csrf-token'] || req.body?.csrf || '');
  if (!verifyCsrf(req.adminCsrf, csrf)) {
    return res.status(419).json({ ok: false, error: 'Session expired. Reload and try again.' });
  }
  const bearer = extractBearerToken(req);
  try {
    const token = await resolveServerDriveToken(bearer);
    if (!token) {
      return res.status(401).json({ ok: false, error: 'Connect Google Drive first.' });
    }
    const folders = await ensureDriveFolders(token);
    let movedCount = 0;
    for (const report of store.labReports) {
      if (
        !isReportVisibleToCustomer(report) &&
        report.drive_file_id &&
        report.drive_folder !== VR_DRIVE_FOLDERS.ARCHIVED_REPORTS
      ) {
        await moveDriveFile({
          accessToken: token,
          fileId: report.drive_file_id,
          addParentId: folders.archivedReports.id,
          removeParentId: folders.labReports.id,
        });
        report.drive_folder = VR_DRIVE_FOLDERS.ARCHIVED_REPORTS;
        movedCount += 1;
      }
    }
    saveStore();
    addAudit(req.admin.id, 'drive_expired_reports_archived', 'drive', movedCount);
    return res.json({ ok: true, movedCount });
  } catch (err) {
    return res.status(502).json({ ok: false, error: err instanceof Error ? err.message : 'Archiving expired reports failed.' });
  }
});

app.post('/api/workspace/gmail/send-test', requireAdminApi, async (req, res) => {
  const csrf = String(req.headers['x-csrf-token'] || req.body?.csrf || '');
  if (!verifyCsrf(req.adminCsrf, csrf)) {
    return res.status(419).json({ ok: false, error: 'Session expired. Reload and try again.' });
  }
  const toEmail = String(req.body?.toEmail || '').trim().toLowerCase();
  if (!/^[^\s@]+@[^\s@]+\.[^\s@]+$/.test(toEmail) || toEmail.length > 254) {
    return res.status(422).json({ ok: false, error: 'Enter a valid recipient email address.' });
  }
  const bearer = extractBearerToken(req);
  try {
    const token = await resolveServerGmailToken(bearer);
    if (!token) {
      return res.status(401).json({ ok: false, error: 'Connect Google Workspace with Gmail permission first.' });
    }
    const sender = process.env.GMAIL_SENDER_EMAIL || 'vrpathlabs.official@gmail.com';
    const result = await sendGmailRawMessage({
      accessToken: token,
      fromEmail: sender,
      toEmail,
      subject: 'VR Pathlabs - Gmail API Connectivity Test',
      textBody: [
        'Hello,',
        '',
        'This is an administrator connectivity verification email from VR Pathlabs.',
        'Gmail API OTP delivery is connected and ready.',
        '',
        'Regards,',
        'VR Pathlabs Team',
      ].join('\n'),
    });
    addAudit(req.admin.id, 'gmail_test_sent', 'settings', req.admin.id);
    return res.json({ ok: true, messageId: result.id || null });
  } catch (err) {
    return res.status(502).json({ ok: false, error: err instanceof Error ? err.message : 'Gmail test delivery failed.' });
  }
});

app.get('/admin/audit-logs.php', requireAdmin, (req, res) => {
  const rows = [...store.adminAuditLogs]
    .sort((a, b) => b.id - a.id)
    .slice(0, 200)
    .map((a) => {
      const adminUser = store.users.find((u) => u.id === a.admin_user_id);
      return { ...a, full_name: adminUser?.full_name || 'Admin' };
    });
  res.render('admin/audit-logs', { rows });
});

app.get('/admin/settings.php', requireAdmin, (req, res) => {
  res.render('admin/settings', { error: '' });
});

app.post('/admin/settings.php', requireAdmin, async (req, res) => {
  if (!verifyCsrf(res.locals.csrfToken, String(req.body.csrf || ''))) {
    return res.status(419).send('Invalid form token. Reload and try again.');
  }
  const oldPw = String(req.body.current_password || '');
  const newPw = String(req.body.new_password || '');
  const confirmPw = String(req.body.confirm_password || '');
  let error = '';

  if (!bcrypt.compareSync(oldPw, req.admin.password_hash)) {
    error = 'Current password incorrect.';
  } else if (newPw.length < 12 || newPw.length > 128 || newPw !== confirmPw) {
    error = 'New password must be 12–128 characters and match confirmation.';
  } else {
    req.admin.password_hash = bcrypt.hashSync(newPw, 10);
    addAudit(req.admin.id, 'password_changed', 'admin', req.admin.id);
    await regenerateSession(req, {
      user_id: req.admin.id,
      user_name: req.admin.full_name,
      user_email: req.admin.email,
      user_role: 'admin',
      admin_flash: 'Password changed.',
    });
    return res.redirect(303, '/admin/settings.php');
  }

  return res.render('admin/settings', { error });
});

app.get('/admin/logout.php', requireAdmin, (req, res) => {
  res.render('admin/logout');
});

app.post('/admin/logout.php', requireAdmin, (req, res) => {
  if (!verifyCsrf(res.locals.csrfToken, String(req.body.csrf || ''))) {
    return res.status(419).send('Invalid form token. Reload and try again.');
  }
  const isHttps = isHttpsRequest(req);
  req.session.destroy(() => {
    res.clearCookie('vr_pathlabs_sid', { path: '/', httpOnly: true, sameSite: isHttps ? 'none' : 'lax', secure: isHttps });
    res.redirect(303, '/admin/login.php');
  });
});

// Fallback 404
app.use((req, res) => {
  res.status(404).send('Page not found');
});

const isMainModule = process.argv[1] && path.resolve(process.argv[1]) === path.resolve(__filename);
if (isMainModule) {
  const port = Number(process.env.PORT || 3000);
  app.listen(port, '0.0.0.0', () => {
    console.log(`VR Pathlabs server listening on http://0.0.0.0:${port}`);
  });
}
