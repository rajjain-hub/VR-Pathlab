# VR Pathlabs V2 migration
The current PHP application still uses MySQL. Do not deploy it as a working Firebase application until all SQL-dependent pages are migrated and tested.

The server-only Firestore REST transport in includes/firebase_server.php uses the existing FIREBASE_PROJECT_ID, FIREBASE_CLIENT_EMAIL and FIREBASE_PRIVATE_KEY environment variables. Its service-account token is privileged; every caller must enforce user and admin authorization before using it. The supplied firestore.rules deny all direct client reads and writes. They are a local reference, not automatically deployed.

Remaining: Firebase Auth integration and migration of accounts, catalogue, bookings, inquiries, reports, password recovery, admin operations and audit records; persistent sessions; secure Vercel routing; OAuth production publishing and specific folder access; end-to-end testing with synthetic records. Do not expose actual patient information during testing. No secrets belong in GitHub.
