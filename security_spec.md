# Security Specification — VR Pathlabs Firestore Rules

## 1. Data Invariants
1. Every document ID in single-document operations must match `^[a-zA-Z0-9_\-]+$` and be at most 128 characters.
2. Customers cannot self-assign `role: "admin"` or modify `role`, `active`, `uid`, `email`, or `createdAt` on `/user_profiles/{uid}`.
3. PII (`user_profiles`, `bookings`, `contact_enquiries`, `lab_reports`) is never readable by arbitrary signed-in users—only the document owner (`ownerUid == request.auth.uid`) or a verified admin.
4. `bookings` created by customers must start with `status == "pending"`, `paymentStatus == "unpaid"`, and `ownerUid == request.auth.uid`. Terminal booking states (`completed`, `cancelled`) cannot be modified by non-admins.
5. `contact_enquiries` created by customers must start with `status == "new"` and `ownerUid == request.auth.uid`. Only admins can update status or add `adminReply`.
6. Catalog collections (`health_packages`, `lab_tests`, `category_bundles`) are readable publicly and writable only by verified admins.
7. `admin_audit_logs` are readable and creatable only by verified admins, and immutable (no updates or deletes).

## 2. "Dirty Dozen" Adversarial Payloads (Must Return PERMISSION_DENIED)
1. **Privilege Escalation on Signup**: Customer creates `/user_profiles/{uid}` with `{ uid, fullName: "Attacker", email: "a@b.com", role: "admin", active: true, createdAt: request.time, updatedAt: request.time }`.
2. **Role Promotion via Update**: Customer updates own `/user_profiles/{uid}` changing `role` from `"customer"` to `"admin"`.
3. **Ghost / Shadow Field Injection**: Customer creates booking with extra field `{ isPaidOverride: true }`.
4. **Email Spoofing Admin Bypass**: Unverified Auth token (`email_verified: false`) with bootstrapped admin email attempts to read `/bookings`.
5. **PII Cross-User Read**: Customer A attempts `get` on Customer B's `/user_profiles/{uidB}`.
6. **Blanket List Query Scraping**: Customer A runs un-filtered `list` on `/bookings` without `where("ownerUid", "==", uidA)`.
7. **Booking Ownership Forgery**: Customer A creates a booking setting `ownerUid: uidB`.
8. **Payment Tampering**: Customer creates or updates a booking setting `paymentStatus: "paid"`.
9. **Terminal State Bypass**: Customer updates a `completed` booking back to `pending`.
10. **Timestamp Spoofing**: Client submits `createdAt` in the past instead of `request.time`.
11. **ID Poisoning**: Client writes to `/bookings/${"x".repeat(500)}`.
12. **Audit Log Tampering**: Any user attempts to update or delete `/admin_audit_logs/{logId}`.
