# Smart Attendance: Firebase + Cloudflare migration

Target branch: `preview/android-webview`  
Protected destination: `main` (do not merge without explicit approval)

## Target architecture

- Firebase Authentication: identity and sign-in; Cloudflare API verifies Firebase ID tokens.
- Firebase Storage: private face-photo objects; no public student photo URLs.
- Cloudflare Workers: API edge runtime.
- Cloudflare D1: relational user, attendance, and audit data.
- Cloudflare Pages: static web client after PHP pages are migrated to a browser application.
- Face verification: separate Python runtime (Cloud Run or another secured container host). Workers/Pages do not execute Flask or arbitrary Python packages.
- Android: WebView points to the same deployed preview web client; GitHub Actions builds the APK.

## Work completed in this branch

- Added initial Worker API scaffold with Firebase ID-token verification.
- Added initial D1 schema for users, attendance, and audit events.
- Added private-by-default Firebase Storage rules example.
- Added placeholder Firebase web configuration (no credentials).
- This is a migration foundation, not a completed replacement of the existing PHP application.

## Required deployment configuration

1. Create a Firebase project and enable Email/Password (or the chosen sign-in provider).
2. Create a Cloudflare D1 database and replace the placeholder database ID in `cloudflare/wrangler.toml`.
3. Set Worker secret/variable `FIREBASE_PROJECT_ID` to the real Firebase project ID.
4. Apply D1 migration with Wrangler.
5. Deploy the Worker and test `/health` and authenticated `/api/me`.
6. Configure Firebase Storage rules and test authenticated uploads.
7. Migrate each PHP page and workflow to the new client/API before routing the live preview to it.
8. Deploy a secured Python face-verification service and integrate challenge/verification/consume endpoints.
9. Set the final HTTPS preview URL as the GitHub Actions repository variable `WEB_APP_URL`, then run the Android workflow.

## Security blockers before public preview

- The current repository contains student face images and SQL dumps. Remove them from the preview branch immediately and clean Git history before considering the repository safe to publish. Deleting current files alone does not erase previous commits.
- Rotate any passwords, API credentials, or personal data exposed in repository history.
- Use synthetic preview users only. Never import real student data into a public demo.
- The current PHP scanner uses localhost Flask URLs and a PHP attendance endpoint; those are not compatible with a hosted static preview.
- The existing Android workflow still requires `WEB_APP_URL`; it must only be set after the migrated client is deployed.

## Current status

Backend migration: scaffold started; endpoint and schema tests pending.  
Frontend migration: not started.  
Face verification migration: not started.  
Cloudflare deployment: not configured.  
Firebase project binding: not configured.  
Android APK: not built; requires the final deployed preview URL.
