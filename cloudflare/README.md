# Smart Attendance Cloudflare Worker API

This is the first backend migration slice. It does not replace the PHP interface yet.

## Runtime

- Cloudflare Worker: `cloudflare/src/index.js`
- D1 binding: `DB` (database name configured in `wrangler.toml`)
- Firebase Authentication: clients send a Firebase ID token as `Authorization: Bearer <token>`
- Firebase project: set `FIREBASE_PROJECT_ID` in Worker variables.
- Optional CORS restriction: set `ALLOWED_ORIGIN` to the exact HTTPS frontend origin before publishing a browser client. It defaults to `*` for initial API development.

## Endpoints

All API endpoints except `GET /health` require a valid Firebase ID token.

| Method | Path | Access | Purpose |
| --- | --- | --- | --- |
| GET | `/health` | Public | Worker and configuration health |
| GET | `/api/me` | Signed-in user | Resolve the D1 profile by Firebase UID or verified email |
| GET | `/api/students?q=&limit=&offset=` | Admin | Search/list students |
| POST | `/api/students` | Admin | Create a student profile |
| GET | `/api/attendance?date=&from=&to=&student_id=` | Signed-in user | Own attendance; admins can query all students |
| POST | `/api/attendance` | Admin | Record Present/Absent/Late for a student |

### Create student

Send JSON:
```json
{
  "student_id": "STU-1001",
  "first_name": "Sample",
  "last_name": "Student",
  "email": "student@example.com"
}
```

The endpoint creates a D1 profile only. It does not create a Firebase Auth account or set a password. Create/activate the Firebase account separately and use the same verified email so `/api/me` can resolve the profile.

### Record attendance

Send JSON:
```json
{
  "student_id": "STU-1001",
  "date": "2026-12-09",
  "status": "Present"
}
```

Only one attendance row per student per date is allowed by the D1 unique constraint. Duplicate submissions return `recorded: false`.

## Initial admin bootstrap

Do not allow public users to choose their own admin role. After the intended administrator has signed in to Firebase and their verified email is known, create the matching admin profile through a controlled D1 console operation. Example (replace values in the Cloudflare dashboard; do not commit real personal data):

```sql
INSERT INTO users (id, student_id, first_name, last_name, email, role, active)
VALUES ('FIREBASE_UID_HERE', 'ADMIN-001', 'System', 'Administrator', 'ADMIN_EMAIL_HERE', 'admin', 1);
```

Use the Firebase Auth UID as `id` for the initial admin. Never put real credentials or student personal data in Git.

## Deploy steps

From the repository's `cloudflare` directory:

1. Install dependencies: `npm ci` (or `npm install` if no lockfile exists).
2. Confirm the D1 database ID in `wrangler.toml` belongs to the intended Cloudflare account.
3. Apply schema: `npx wrangler d1 migrations apply smartattend-db --remote`.
4. Set the Worker variable: `npx wrangler secret put FIREBASE_PROJECT_ID` is not required for a non-secret project ID; use the dashboard variable or `wrangler.toml`.
5. Deploy: `npm run deploy`.
6. Test `/health`, then test authenticated endpoints using a Firebase ID token.

No Cloudflare API token, Firebase private key, password, or service-account JSON belongs in source control or chat.

## Not migrated yet

The PHP pages, login UI, admin dashboard, student editing/deactivation, reports/export, QR scanner integration, face/liveness verification, image storage, and Android WebView URL are not yet migrated. The existing PHP application remains the current complete application until those parts are implemented and tested.
