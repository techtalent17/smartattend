# SmartAttend repository audit

Audit date: 2026-12-24
Base branch: main
Working branch: update/full-project-audit-2026-12-24

## Scope and safety

This audit covers the PHP/MySQL application, Cloudflare Worker and D1 migration, Firebase authentication, Android WebView wrapper, deployment workflows, and face-verification integration.

All findings below were confirmed by reading files on the main branch. This document is an audit record, not a claim that the application has passed runtime or end-to-end tests. The main branch is intentionally unchanged. Changes are being prepared on the working branch.

## Architecture found

The repository currently contains two application tracks:

1. Existing PHP/MySQL application: PHP pages, PHP sessions, MySQL users and attendance tables, QR scanner, admin and student dashboards.
2. Migration track: Cloudflare Worker API, D1 migrations, Firebase Authentication, static web frontend, and Android WebView wrapper.

The Cloudflare README and MIGRATION_STATUS explicitly say the Worker is an incremental backend slice and does not yet replace the PHP application. The two tracks must not be treated as one completed deployment.

## Confirmed findings

### P0: Attendance denominator is not based on scheduled classes
- File: `user/dashboard.php`
- The total class count is derived from distinct dates already present in the attendance table.
- A class date with no attendance rows is therefore invisible to the denominator. This can inflate attendance percentages.
- Correct fix: introduce a class-session/calendar source of truth, then calculate each student's missing attendance against scheduled sessions only. Do not infer class dates from student attendance rows.

### P0: Face registration and the PHP schema disagree
- Files: `admin/face_registration.php`, `database.sql`
- The face registration page updates `users.face_data`, but the committed MySQL schema does not define a `face_data` column.
- The page conditionally calls `verify_csrf()` and `csrf_token()`, but neither helper exists in `includes/functions.php`; as written, the optional check is bypassed and no token is emitted by those helpers.
- The student registration flow instead stores a face-photo filename in `users.face_photo`, and the student dashboard reads `face_photo`. These are two incompatible face-registration paths.
- Correct fix: choose one storage contract, keep image bytes out of SQL where possible, add a real CSRF helper, and test registration, retrieval, replacement, and deletion. Do not silently add a `face_data` field without reconciling all consumers.

### P1: PHP name validation and MySQL column sizes disagree
- Files: `register.php`, `database.sql`
- Registration validation accepts names up to 30 characters, while `first_name` and `last_name` columns are limited to 15 and 9 characters.
- Correct fix: use a versioned migration to enlarge columns and align validation. Back up the database before applying the migration.

### P1: Face engine is not present in the tracked repository
- Files: `face_service` (one-byte placeholder), `face-service/README.md`, `attendance/api/verify_face.php`, `assets/js/qr-scanner.js`
- The root README describes `face_service/app.py` and related Python files, but those files are not present in the repository tree.
- `face-service/README.md` says the old `face_service` entry is an empty placeholder and the hosted face engine is not implemented.
- The current `qr-scanner.js` identifies itself as QR-only and posts to the QR attendance API. The PHP bridge still calls a localhost Flask endpoint, which is not a production service URL.
- Correct fix: recover and review the known-good local Flask implementation, add its source and pinned requirements to a deliberate service directory, document local setup, then build and test a private hosted service and signed single-use verification contract. Until then, do not advertise face/liveness attendance as deployed.

### P1: Worker student tokens have no revocation endpoint
- Files: `cloudflare/src/index.js`, `web/app.js`, `cloudflare/migrations/0003_student_password_login.sql`
- Student login issues a random bearer token, stores only its SHA-256 hash in D1, and returns the raw token to the browser.
- The frontend stores it in `sessionStorage`. The token has a seven-day expiry.
- The Worker code has no logout/revoke route. Frontend logout removes the browser copy but leaves the server-side session valid until expiry or password reset.
- Correct fix: add authenticated session revocation and call it before clearing the browser token. Consider shorter expiry and rotation policy. Keep tokens out of logs.

### P1: Deployment workflows target production branches directly
- Files: `.github/workflows/deploy-cloudflare.yml`, `.github/workflows/deploy-cloud-run.yml`
- Cloudflare workflow applies remote D1 migrations and deploys when changes are pushed to `main`.
- Cloud Run workflow deploys the PHP container from `main` when PHP/application files change.
- Correct fix: add validation CI for feature branches and pull requests. Keep production deployment restricted to reviewed merges and ensure database migrations are reviewed separately.

### P1: Cloudflare origin restriction is not configured in Wrangler
- Files: `cloudflare/src/index.js`, `cloudflare/wrangler.toml`, `cloudflare/README.md`
- Worker CORS falls back to `*` when `ALLOWED_ORIGIN` is unset. The README says this must be restricted before browser release.
- Correct fix: configure the exact production HTTPS origin per environment before public release. CORS is not a substitute for authentication or authorization.

### P1: Cloud Run storage/session assumptions are not production-ready
- Files: `CLOUD_RUN_SETUP.md`, `Dockerfile`, `.dockerignore`
- The setup guide correctly warns that PHP sessions and uploaded files are local to disposable/scalable Cloud Run instances. The Docker ignore file also excludes uploaded face images.
- Correct fix: do not deploy this as a fully functional production PHP application until shared session storage and durable private file storage are implemented and tested.

### P2: Documentation is inconsistent
- Files: `README.md`, `face-service/README.md`, `MIGRATION_STATUS.md`, `cloudflare/README.md`
- The root README describes a local Flask implementation that is not tracked. The face-service migration guide says it is not implemented. The migration status also records that the PHP frontend and face service have not migrated.
- Correct fix: make the root README accurately describe the two tracks and clearly separate working local PHP/QR features from incomplete migration/face features.

### P2: D1 migration numbering is ambiguous
- Files: `cloudflare/migrations/0002_legacy_student_compatibility.sql`, `cloudflare/migrations/0002_qr_sessions.sql`
- Two migration files share the same numeric prefix.
- Correct fix: verify Wrangler's applied migration history before renaming or changing any migration. Never rewrite migrations that have already been applied remotely; add a new forward-only migration if needed.

## Existing protections to preserve

- PHP user and admin logins use prepared statements, `password_verify()`, and regenerate the session ID after successful login.
- PHP attendance API checks admin role and a session-bound CSRF token using `hash_equals()`.
- MySQL attendance has a unique constraint for one record per student per date.
- D1 attendance has a unique constraint for one record per user per date.
- Worker verifies Firebase ID-token issuer and audience and requires a verified email.
- Student bearer tokens are generated from cryptographically secure random bytes and only their SHA-256 hashes are stored in D1.
- Uploaded face directory has a rule blocking PHP-family script execution.
- Android WebView disables file access and mixed content.

## Phased implementation plan

1. Add CI-only syntax checks and an audit record. No production code changes.
2. Fix PHP data-contract issues: class-session model and attendance denominator, schema/name validation migration, face-registration contract and CSRF helpers.
3. Harden PHP and Worker security: session cookies/timeouts, rate limits, student token revocation, CORS environment configuration, upload access.
4. Restore and integrate the known-good local Flask face engine. Do not replace the working QR-only path until end-to-end face tests pass.
5. Reconcile Cloudflare/D1 migration state and frontend API contracts. Add Worker/D1 integration tests before any remote migration.
6. Validate Android URL/configuration and test the WebView against the selected production frontend.
7. Update setup guides, architecture diagrams, API docs, and release checklist.

## Changes made on the working branch

The following changes have been committed without touching `main`:

- Added this repository audit and phased plan.
- Added GitHub Actions CI for PHP syntax validation and JavaScript syntax checks.
- Fixed Markdown fences accidentally embedded in `admin/delete_attendance.php` and `admin/edit_user.php`; these caused real PHP parse errors.
- Added session-bound `csrf_token()` and `verify_csrf()` helpers in `includes/functions.php`. The existing CSRF checks and hidden form fields in student edit, attendance edit, and face registration now become active instead of being silently skipped.
- Updated `admin/face_registration.php` to save validated JPEG files under `uploads/faces` and store the filename in the existing `users.face_photo` field. It no longer writes to the nonexistent `users.face_data` column.
- Updated the fresh-install `database.sql` name columns to 30 characters and added `database/migrations/001_expand_student_name_columns.sql` for existing MySQL installations. Apply this migration manually after a database backup; it has not been run against any live database.

The first CI run correctly failed on the two malformed PHP files. After fixing them, both PHP lint and JavaScript syntax checks passed in CI run 3. The CI run for the subsequent schema/migration commits is pending at the time of this audit update.

## Validation status

- Repository metadata and branch state: inspected.
- Main-branch files and tracked tree: inspected.
- Runtime PHP/MySQL integration tests: not run in this environment.
- GitHub Actions syntax CI: PHP lint and JavaScript syntax checks passed on commit `cb1b748c85b5fd1af0ec4363ab017dbf3fa9443c`; later schema changes have a separate CI run pending.
- Cloudflare remote D1 state: not changed or queried.
- Cloud Run or Cloudflare production deployment: not triggered.
- Face recognition end-to-end: not testable from the tracked repository because the Python engine source is absent.


## Phase 2: Class schedule and attendance calculation

Implemented on the working branch:

- Added `class_sessions` as the source of truth for official class dates. The schema allows one class session per date, matching the current `attendance` unique key of one record per student per date.
- Added `admin/class_sessions.php` so administrators can add, cancel, and restore class dates. All write actions require the shared CSRF token.
- Added migration `database/migrations/002_create_class_sessions.sql`. It imports distinct dates already present in `attendance` to preserve known history. Dates with no attendance records cannot be reconstructed and must be entered by an administrator.
- Updated `database.sql` for fresh installations.
- Updated the student dashboard so Total Classes, Absent, and Attendance Rate use scheduled class dates. Present and Late are treated as attended; a scheduled date without a Present/Late record contributes to Absent.
- Updated the admin dashboard's today summary to count missing student records as Absent only when today is an active scheduled class date.
- Added Class Schedule to the admin dashboard navigation.

Deployment note: back up the database and run the migration before deploying these PHP changes. Do not run the migration against production until the existing migration history and database backup have been checked. This change does not create a weekly timetable automatically. Administrators must enter the actual class dates. The current data model supports one class session per date.


- Updated admin attendance reports to calculate expected attendance as scheduled class dates multiplied by the selected student population. Missing Present/Late entries are counted as Absent, and Late is included in the attendance rate to match the student dashboard. Detailed records now join on the actual attendance key `users.user_id = attendance.user_id`, and only scheduled, past/current dates are included.
