# Smart Attendance migration status

Target branch: `main` (user explicitly requested work on main).

## Target architecture

- Firebase Authentication: identity and sign-in; Worker verifies Firebase ID tokens.
- Cloudflare Workers: API runtime.
- Cloudflare D1: relational student, attendance, and audit data.
- Object/face-photo storage: deferred; no R2 binding is enabled in this card-free phase.
- Browser frontend: PHP pages will be migrated incrementally after API contracts stabilize.
- Face verification: not available in Workers by itself; requires a separately hosted and secured inference service or a redesigned on-device flow.
- Android: WebView URL will be updated only after a working migrated frontend is deployed.

## Completed in this phase

- Existing Firebase ID-token verification retained and hardened.
- Added authenticated profile resolution by Firebase UID or verified email.
- Added admin-only student listing and student-profile creation endpoints.
- Added attendance listing for a student's own records or admin queries.
- Added admin attendance recording against the selected student (not the admin account).
- Added audit events for student creation and attendance recording.
- Corrected Wrangler D1 migration scripts to use the configured `smartattend-db` database name.
- Added API and deployment notes in `cloudflare/README.md`.

## Not completed

- PHP frontend migration and UI.
- Student edit/deactivate, admin management, reports, export, and full QR workflow.
- Face verification / liveness service and secure single-use token flow.
- Image storage integration.
- Android WebView URL update and final APK validation.
- Automated Worker/D1 integration tests.

## Deployment blockers / safety

- Confirm the D1 database ID in `cloudflare/wrangler.toml` is the intended database in the linked Cloudflare account before applying remote migrations.
- Set `FIREBASE_PROJECT_ID` in Worker configuration and restrict `ALLOWED_ORIGIN` to the final frontend origin before browser release.
- Bootstrap the first admin manually in D1 after confirming their Firebase UID and verified email. Never expose public admin self-registration.
- Use synthetic preview users only. Do not commit real student records, face images, tokens, passwords, or service-account files.
- Existing PHP scanner references localhost Flask endpoints; it is not compatible with a hosted Worker until the face flow is redesigned and deployed.
- Existing PHP application remains unchanged and must not be considered replaced by this API scaffold.

## Current status

Worker API: first student/attendance endpoints implemented; deployment and live tests pending.  
D1 schema: initial migration exists; remote apply must be verified.  
Frontend: not migrated.  
Face verification: not migrated.  
R2: deferred to preserve card-free setup.  
Android: not ready; requires deployed frontend URL.
