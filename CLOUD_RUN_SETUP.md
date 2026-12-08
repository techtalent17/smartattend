# Google Cloud Run deployment setup

This branch contains the PHP/Apache container and GitHub Actions deployment workflow.
It does not create a Cloud SQL instance or migrate data automatically.

## Required Google Cloud resources

Use the Firebase project `smart-attendance-903ed` only if that is the intended billing/project owner.

1. Enable billing and APIs: Cloud Run, Cloud Build, Artifact Registry/Container Registry, Secret Manager, and Cloud SQL Admin.
2. Create a Cloud SQL **MySQL** instance in `asia-south1`, create a database and a dedicated DB user.
3. Import the existing `database.sql` schema and approved data into that database. Do not import real student face images into a public preview.
4. Create Secret Manager secret `SMARTATTEND_DB_PASS` containing the MySQL user's password.
5. Create a service account for GitHub Actions with permissions to build images, deploy Cloud Run, use the service account, access the Cloud SQL instance, and access the DB password secret. Grant the Cloud Run runtime service account Cloud SQL Client and Secret Manager Secret Accessor.
6. Add these GitHub repository Actions secrets on branch `preview/android-webview`:
   - `GCP_PROJECT_ID`: Google Cloud project ID
   - `GCP_SA_KEY`: service-account JSON key
   - `CLOUD_SQL_CONNECTION_NAME`: `project-id:asia-south1:instance-name`
   - `DB_NAME`: MySQL database name
   - `DB_USER`: dedicated MySQL username
   - `DB_PASS`: not needed as a GitHub secret; create Secret Manager secret `SMARTATTEND_DB_PASS` and grant access
7. Ensure the Cloud Run runtime service account can connect to Cloud SQL and access `SMARTATTEND_DB_PASS`.

The deploy workflow currently expects `DB_PASS` as a GitHub secret only as a setup check; the actual password is read from Secret Manager. Remove that check if you prefer to keep the password exclusively in Secret Manager.

## Important application limitations

- PHP sessions and uploaded files currently use local container storage. Cloud Run instances are disposable and may scale; production use needs shared session storage and Firebase/Cloud Storage for uploads.
- The face-verification code uses a localhost Flask service and is not migrated to Cloud Run yet.
- The app's MySQL schema must be imported separately. This workflow does not migrate Firestore collections or D1 data.
- Do not put service-account JSON, database passwords, student data, or face photos in Git.
