# SmartAttend Android Build and Deployment

## Backend variants

The Android project builds two alternative backend variants:

- **PHP:** `https://smartattend.xyz`
- **Cloudflare:** `https://smartattend-api.mainul-ru-ac-bd.workers.dev`

Both variants intentionally use the same Android application ID, `com.smartattendance`, and the same Firebase Android client. They are alternative builds and cannot be installed side by side. Installing one over the other replaces the existing app.

For Google Play, choose one backend for a given Play Store listing and release. Do not upload both AAB files as separate releases of the same package/version. If separate Play Store listings are required later, register separate Firebase Android clients and change the application IDs deliberately.

## Android and Play Store target

The project targets Android API 36, which is required for new Google Play apps and app updates from 31 August 2026. See the [Google Play target API requirements](https://support.google.com/googleplay/android-developer/answer/11926878).

## Build locally

With JDK 17, Android SDK platform 36, and Gradle 8.11.1 installed:

```bash
gradle --no-daemon test assemblePhpDebug assembleCloudflareDebug
```

Debug APK outputs:

- `app/build/outputs/apk/php/debug/app-php-debug.apk`
- `app/build/outputs/apk/cloudflare/debug/app-cloudflare-debug.apk`

Debug APKs are signed with the standard Android debug key. They are for installation and testing, not Google Play submission.

## GitHub Actions

Workflow: `.github/workflows/android-apk.yml`

Normal push or manual run with **Release Build = false** creates the two debug APKs.

To create signed release APKs and AABs, run the workflow manually and set **Release Build = true**. Configure these repository Actions secrets first:

| Secret | Value |
|---|---|
| `GOOGLE_SERVICES_JSON_BASE64` | Base64-encoded Firebase `google-services.json` |
| `ANDROID_KEYSTORE_BASE64` | Base64-encoded private release keystore |
| `ANDROID_KEYSTORE_PASSWORD` | Keystore password |
| `ANDROID_KEY_ALIAS` | Key alias |
| `ANDROID_KEY_PASSWORD` | Key password |

Never commit the keystore or passwords to the repository or paste them into chat. Keep a secure offline backup of the keystore. Losing the signing key can prevent future app updates unless Play App Signing recovery is available and correctly configured.

Windows PowerShell commands to encode local files:

```powershell
[Convert]::ToBase64String([IO.File]::ReadAllBytes(".\google-services.json")) | Set-Clipboard
[Convert]::ToBase64String([IO.File]::ReadAllBytes(".\smartattend-release.jks")) | Set-Clipboard
```

Create the keystore locally with the JDK `keytool` command and keep it private. Add each secret in GitHub: **Settings → Secrets and variables → Actions → New repository secret**.

Release outputs:

- `app/build/outputs/apk/php/release/*.apk`
- `app/build/outputs/apk/cloudflare/release/*.apk`
- `app/build/outputs/bundle/phpRelease/*.aab`
- `app/build/outputs/bundle/cloudflareRelease/*.aab`

Choose the AAB matching the backend configured for the Play Store listing. Upload only that selected AAB to the corresponding Play Console app.

## Pre-release verification

Before public release, test on physical Android devices:

1. Install the PHP APK and verify login, logout, QR camera permission, QR scan, attendance success, and the resulting MySQL row.
2. Uninstall it, install the Cloudflare APK, and verify the same flows against the Worker and D1 database.
3. Verify network failure, denied camera permission, back navigation, and session expiry.
4. Confirm Firebase package registration, privacy policy, Data safety declarations, app access instructions, screenshots, icon, and Play Console testing requirements.

The GitHub Actions build does not prove that the live PHP server, Worker, MySQL, D1, QR camera, or attendance workflow works on a physical phone. Production deployment must wait until those checks pass.

## Deployment safety

- Do not run Cloudflare remote D1 migrations until the existing remote migration history and a recoverable backup have been checked.
- The PHP Cloud Run workflow is not the same as deploying the PHP app to HostCloud/cPanel. Do not assume a successful Android build deploys the website.
- Debug builds are not production releases.
- A successful signed AAB build is a build artifact, not an approval or publication on Google Play.
