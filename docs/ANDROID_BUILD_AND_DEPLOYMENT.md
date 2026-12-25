# SmartAttend Android Build and Deployment Preparation

## Backend variants

The Android WebView client is built in two variants from the same source:

| Variant | Start URL | Intended deployment |
| --- | --- | --- |
| PHP | https://smartattend.xyz/ | Existing PHP/MySQL application |
| Cloudflare | https://smartattend-api.mainul-ru-ac-bd.workers.dev/ | Cloudflare Worker and web application |

Both variants keep the registered Firebase Android application ID `com.smartattendance`, so the existing Firebase Android client configuration can be reused. The two APKs cannot be installed side by side on one device because they share the same application ID. Install one variant at a time.

## Build locally

Requirements: JDK 17, Android SDK, and Gradle 8.9.

Place the Firebase Android configuration at `app/google-services.json`. Its Android client must be registered for package `com.smartattendance`.

Run:

```bash
gradle --no-daemon assemblePhpDebug assembleCloudflareDebug
```

Expected outputs:

- `app/build/outputs/apk/php/debug/app-php-debug.apk`
- `app/build/outputs/apk/cloudflare/debug/app-cloudflare-debug.apk`

The GitHub Actions workflow `.github/workflows/android-apk.yml` builds and uploads both debug APK artifacts. It requires the repository secret `GOOGLE_SERVICES_JSON_BASE64`, containing the base64-encoded Firebase `google-services.json`.

## Camera permissions

The Android manifest requests camera permission. The WebView now grants camera capture only to HTTPS origins under `smartattend.xyz` or `workers.dev`, and asks Android for runtime camera permission before granting the WebView request.

## Required verification before release

1. Confirm both backend URLs load successfully from a normal browser.
2. Install and launch each APK on a physical Android device.
3. Test login, logout, page navigation, and session persistence.
4. Test QR camera access and attendance submission.
5. Test Firebase sign-in and any required redirect/deep-link behavior.
6. Verify attendance records and reports against the correct backend database.
7. Test camera denial and network-loss recovery.
8. Build and sign a release APK/AAB with a protected signing key before public distribution.

## Deployment safeguards

The Android workflow creates debug APKs for testing; they are not signed production releases. Do not publish them to Google Play.

The PHP and Cloudflare deployment workflows are configured to run from `main`. The Cloudflare workflow applies remote D1 migrations before deployment. Review and back up the target database before merging any change that triggers it.

The PHP Cloud Run workflow deploys to Google Cloud Run and uses Cloud SQL. It does not deploy the PHP app to the HostCloud/cPanel account for `smartattend.xyz`. That hosting deployment requires a separate verified cPanel deployment procedure.

Do not report production deployment as complete until the actual hosting target, secrets, database backup, migrations, HTTPS, and smoke tests have been verified.
