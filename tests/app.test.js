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
  } finally {
    await new Promise((resolve) => server.close(resolve));
  }
});
