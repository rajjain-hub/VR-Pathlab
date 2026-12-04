import test from 'node:test';
import assert from 'node:assert/strict';
import {
  app,
  computeReportExpiry,
  isReportVisibleToCustomer,
  calculateBookingTotal,
  parsePackageTestGroups,
} from '../server.js';
import { store } from '../data/store.js';
import {
  buildRawEmail,
  sanitizeHeader,
  isSafeDriveId,
  VR_DRIVE_FOLDERS,
} from '../lib/google_workspace.js';

function extractCookie(setCookieHeader, existingCookie = '') {
  if (!setCookieHeader) return existingCookie;
  const part = setCookieHeader.split(';')[0];
  return part || existingCookie;
}

function extractCsrf(html, fieldName) {
  const regex = new RegExp(`name="${fieldName}" value="([^"]+)"`);
  const match = regex.exec(html);
  return match ? match[1] : '';
}

test('6-month report expiry handles month-end and leap-year clamping', () => {
  const aug31_2023 = new Date('2023-08-31T10:00:00Z');
  assert.equal(computeReportExpiry(aug31_2023).toISOString(), '2024-02-29T10:00:00.000Z');

  const aug31_2024 = new Date('2024-08-31T10:00:00Z');
  assert.equal(computeReportExpiry(aug31_2024).toISOString(), '2025-02-28T10:00:00.000Z');

  const report = { created_at: '2025-01-15 12:00:00' };
  assert.equal(isReportVisibleToCustomer(report, new Date('2025-07-15T11:59:59Z')), true);
  assert.equal(isReportVisibleToCustomer(report, new Date('2025-07-15T12:00:00Z')), false);
});

test('Booking total calculation includes Rs. 50 home visit charge only for home collection', () => {
  assert.equal(calculateBookingTotal(999, 2, 'centre'), 1998);
  assert.equal(calculateBookingTotal(999, 2, 'home'), 2048);
});

test('Package test groups parser handles headings and items', () => {
  const groups = parsePackageTestGroups('Metabolic:\nBlood Sugar\nHbA1c\nOrgan:\nLFT');
  assert.equal(groups.length, 2);
  assert.equal(groups[0].heading, 'Metabolic');
  assert.deepEqual(groups[0].tests, ['Blood Sugar', 'HbA1c']);
  assert.equal(groups[1].heading, 'Organ');
  assert.deepEqual(groups[1].tests, ['LFT']);
});

test('Public pages, customer/admin auth, booking, enquiry, and report access control work end-to-end', async () => {
  const server = app.listen(0, '127.0.0.1');
  await new Promise((resolve) => server.once('listening', resolve));
  const { port } = server.address();
  const baseUrl = `http://127.0.0.1:${port}`;

  try {
    // Public pages render
    for (const route of ['/', '/about.php', '/test.php', '/booking.php', '/contact.php', '/login.php', '/signup.php', '/forgot-password.php', '/privacy.html', '/terms.html']) {
      const r = await fetch(`${baseUrl}${route}`);
      assert.equal(r.status, 200, `Expected 200 for ${route}`);
    }

    // Unauthenticated protection
    const myBookingsRes = await fetch(`${baseUrl}/mybookings.php`, { redirect: 'manual' });
    assert.equal(myBookingsRes.status, 302);
    assert.equal(myBookingsRes.headers.get('location'), '/login.php');

    const reportRes = await fetch(`${baseUrl}/report-download.php?id=1`);
    assert.equal(reportRes.status, 404);

    const adminRes = await fetch(`${baseUrl}/admin/index.php`, { redirect: 'manual' });
    assert.equal(adminRes.status, 302);
    assert.equal(adminRes.headers.get('location'), '/admin/login.php');

    assert.equal((await fetch(`${baseUrl}/server.js`)).status, 404);

    // Customer login
    const loginPage = await fetch(`${baseUrl}/login.php`);
    let customerCookie = extractCookie(loginPage.headers.get('set-cookie'));
    const loginCsrf = extractCsrf(await loginPage.text(), 'csrf_token');
    assert.ok(loginCsrf);

    const loginPost = await fetch(`${baseUrl}/login.php`, {
      method: 'POST',
      redirect: 'manual',
      headers: {
        'Content-Type': 'application/x-www-form-urlencoded',
        Cookie: customerCookie,
      },
      body: new URLSearchParams({
        csrf_token: loginCsrf,
        email: 'patient@vrpathlabs.com',
        password: 'Patient@123',
      }),
    });
    assert.equal(loginPost.status, 303);
    customerCookie = extractCookie(loginPost.headers.get('set-cookie'), customerCookie);

    // Customer cannot access admin dashboard
    const forbiddenAdmin = await fetch(`${baseUrl}/admin/index.php`, {
      headers: { Cookie: customerCookie },
      redirect: 'manual',
    });
    assert.equal(forbiddenAdmin.status, 403);

    // Customer can access own bookings & download own report
    const myBookingsAuth = await fetch(`${baseUrl}/mybookings.php`, {
      headers: { Cookie: customerCookie },
    });
    assert.equal(myBookingsAuth.status, 200);
    const bookingsHtml = await myBookingsAuth.text();
    assert.match(bookingsHtml, /VR1000000000000001/);

    const myReport = await fetch(`${baseUrl}/report-download.php?id=1`, {
      headers: { Cookie: customerCookie },
    });
    assert.equal(myReport.status, 200);
    assert.equal(myReport.headers.get('content-type'), 'application/pdf');
    assert.match(myReport.headers.get('content-disposition') || '', /^attachment;/);

    // Admin login & dashboard
    const adminLoginPage = await fetch(`${baseUrl}/admin/login.php`);
    let adminCookie = extractCookie(adminLoginPage.headers.get('set-cookie'));
    const adminCsrf = extractCsrf(await adminLoginPage.text(), 'csrf');

    const adminLoginPost = await fetch(`${baseUrl}/admin/login.php`, {
      method: 'POST',
      redirect: 'manual',
      headers: {
        'Content-Type': 'application/x-www-form-urlencoded',
        Cookie: adminCookie,
      },
      body: new URLSearchParams({
        csrf: adminCsrf,
        email: 'admin@vrpathlabs.com',
        password: 'Admin@123456',
      }),
    });
    assert.equal(adminLoginPost.status, 303);
    adminCookie = extractCookie(adminLoginPost.headers.get('set-cookie'), adminCookie);

    for (const adminRoute of ['/admin/index.php', '/admin/bookings.php', '/admin/customers.php', '/admin/enquiries.php', '/admin/tests.php', '/admin/packages.php', '/admin/reports.php', '/admin/audit-logs.php', '/admin/settings.php']) {
      const r = await fetch(`${baseUrl}${adminRoute}`, { headers: { Cookie: adminCookie } });
      assert.equal(r.status, 200, `Expected 200 for ${adminRoute}`);
    }

    assert.equal(store.healthPackages.length >= 8, true);
    assert.equal(store.labTests.length >= 20, true);

    // Public footer and login do not expose Admin Panel links; Admin dashboard renders responsive nav toggle
    const homeHtml = await (await fetch(`${baseUrl}/index.php`)).text();
    assert.doesNotMatch(homeHtml, /href="\/admin\/login\.php"/);
    assert.match(homeHtml, /id="homePackageSlider"/);
    assert.match(homeHtml, /Senior Citizen Health Checkup/);

    // HTTPS proxy requests get SameSite=None; Secure so iframe login cookies persist
    const httpsLoginPage = await fetch(`${baseUrl}/admin/login.php`, {
      headers: { 'X-Forwarded-Proto': 'https' },
    });
    const httpsSetCookie = httpsLoginPage.headers.get('set-cookie') || '';
    assert.match(httpsSetCookie, /SameSite=None/i);
    assert.match(httpsSetCookie, /;\s*Secure/i);

    const loginHtml = await (await fetch(`${baseUrl}/login.php`)).text();
    assert.doesNotMatch(loginHtml, /Staff member\?/);

    const adminDashHtml = await (await fetch(`${baseUrl}/admin/index.php`, { headers: { Cookie: adminCookie } })).text();
    assert.match(adminDashHtml, /id="admin-nav-toggle"/);

    const uploadPageHtml = await (await fetch(`${baseUrl}/admin/report-upload.php`, { headers: { Cookie: adminCookie } })).text();
    assert.match(uploadPageHtml, /<select name="booking_id" required>/);
    assert.match(uploadPageHtml, /VR1000000000000001/);

    // Firebase Auth session endpoint rejects missing / invalid tokens
    const missingTokenRes = await fetch(`${baseUrl}/api/auth/firebase-session`, {
      method: 'POST',
      headers: { 'Content-Type': 'application/json' },
      body: JSON.stringify({}),
    });
    assert.equal(missingTokenRes.status, 400);

    const invalidTokenRes = await fetch(`${baseUrl}/api/auth/firebase-session`, {
      method: 'POST',
      headers: { 'Content-Type': 'application/json' },
      body: JSON.stringify({ idToken: 'not-a-valid-firebase-jwt', targetRole: 'customer' }),
    });
    assert.equal(invalidTokenRes.status, 401);

    // Workspace API routes enforce admin authentication & CSRF
    assert.equal((await fetch(`${baseUrl}/api/workspace/drive/status`)).status, 401);
    assert.equal((await fetch(`${baseUrl}/api/workspace/drive/status`, { headers: { Cookie: customerCookie } })).status, 403);
    assert.equal((await fetch(`${baseUrl}/api/workspace/drive/init-folders`, { method: 'POST', headers: { Cookie: customerCookie } })).status, 403);
    assert.equal((await fetch(`${baseUrl}/api/workspace/gmail/send-test`, { method: 'POST', headers: { Cookie: customerCookie } })).status, 403);

    const adminDriveStatus = await fetch(`${baseUrl}/api/workspace/drive/status`, {
      headers: { Cookie: adminCookie },
    });
    assert.equal(adminDriveStatus.status, 200);
    const drivePayload = await adminDriveStatus.json();
    assert.equal(drivePayload.ok, true);
    assert.equal(drivePayload.connected, false);
    assert.equal(drivePayload.senderEmail, 'vrpathlabs.official@gmail.com');

    const badCsrfDriveInit = await fetch(`${baseUrl}/api/workspace/drive/init-folders`, {
      method: 'POST',
      headers: { Cookie: adminCookie, 'X-CSRF-Token': 'invalid-csrf' },
    });
    assert.equal(badCsrfDriveInit.status, 419);

    const badCsrfSendOtp = await fetch(`${baseUrl}/api/workspace/gmail/send-otp`, {
      method: 'POST',
      headers: { 'Content-Type': 'application/json', 'X-CSRF-Token': 'invalid-csrf' },
      body: JSON.stringify({}),
    });
    assert.equal(badCsrfSendOtp.status, 419);
  } finally {
    await new Promise((resolve) => server.close(resolve));
  }
});

test('Google Workspace email sanitization and Drive ID validation prevent injection', () => {
  assert.equal(sanitizeHeader('user@example.com\r\nBcc: evil@attacker.com'), 'user@example.com Bcc: evil@attacker.com');
  assert.equal(isSafeDriveId('1AbC_dEf-123456789'), true);
  assert.equal(isSafeDriveId('../etc/passwd'), false);
  assert.equal(isSafeDriveId("bad' or trashed=false"), false);
  assert.equal(VR_DRIVE_FOLDERS.ROOT, 'VR Pathlabs');

  const raw = buildRawEmail({
    fromEmail: 'vrpathlabs.official@gmail.com',
    toEmail: 'patient@example.com\r\nCc: leak@example.com',
    subject: 'OTP\nInjected-Header: 1',
    textBody: 'Your code is 123456',
  });
  const decoded = Buffer.from(raw.replace(/-/g, '+').replace(/_/g, '/'), 'base64').toString('utf8');
  assert.match(decoded, /^From: VR Pathlabs <vrpathlabs\.official@gmail\.com>\r\n/);
  assert.doesNotMatch(decoded, /\r\nCc:/);
  assert.doesNotMatch(decoded, /\r\nInjected-Header:/);
});

