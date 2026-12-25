# SmartAttend Android 1.3.0 Release and Update Guide

## Current Android configuration

- Application ID: `com.smartattendance`
- Version name: `1.3.0`
- Version code: `4`
- Minimum Android: API 23 (Android 6.0)
- Compile SDK / target SDK: API 36 (Android 16)
- Backend: `https://smartattend.xyz` (PHP/MySQL authentication)
- Android launcher icon and Android 12+ splash branding are included.

The Cloudflare Worker is not configured as an Android login backend in this release. Keep the Android app on the PHP/MySQL backend until Cloudflare authentication, student sessions, and attendance endpoints are fully verified.

## Two distribution channels

### Direct APK

The `direct` flavor enables the SmartAttend update API. It checks `/api/app-version.php` at launch and shows an optional or mandatory update prompt.

1. Build `assembleDirectRelease` with the direct-distribution signing key.
2. Upload `app-direct-release.apk` to a stable HTTPS URL.
3. Import `database/app_updates.sql` into the production MySQL database after taking a backup.
4. Deploy `api/app-version.php` and `admin/app_updates.php`.
5. Open `/admin/app_updates.php` as an administrator.
6. Publish the version name, increasing version code, direct APK HTTPS URL, release notes, and minimum supported version code.

The Android installer always asks the user to confirm installation. Android does not allow an ordinary app to silently install its own APK.

### Google Play Store

The `playStore` flavor disables the self-hosted APK updater. Google Play manages installs and app updates for this variant.

Build `bundlePlayStoreRelease` and upload the resulting AAB to Play Console. Google Play App Signing should be enabled. Do not use the admin panel's direct APK link to update a Play Store installation: Google Play signs delivered APKs with the Play app-signing key, which is different from the developer upload key.

## Signing secrets for GitHub Actions

The workflow always builds debug APKs. It builds a signed direct APK and Play Store AAB only when all four repository secrets are configured:

- `ANDROID_KEYSTORE_BASE64`
- `ANDROID_KEYSTORE_PASSWORD`
- `ANDROID_KEY_ALIAS`
- `ANDROID_KEY_PASSWORD`

Create a dedicated release keystore locally and keep a secure offline backup. Example command:

```powershell
keytool -genkeypair -v -keystore smartattend-release.jks -alias smartattend -keyalg RSA -keysize 4096 -validity 10000
```

Convert it to Base64 in PowerShell without printing the secret in ChatGPT:

```powershell
[Convert]::ToBase64String([IO.File]::ReadAllBytes("smartattend-release.jks")) | Set-Clipboard
```

Add the four values under GitHub repository Settings -> Secrets and variables -> Actions. Never commit the keystore or its passwords.

The same direct-distribution keystore and alias must sign every direct APK update. Changing the signing key prevents Android from updating an existing installation. Debug APKs use a separate debug application ID and cannot update the production release.

## Version publishing rules

- Increase `versionCode` for every published release. The admin panel rejects a code that is not greater than all previously published versions.
- Publishing a new active release deactivates the previous active release in the same database transaction.
- Set `min_supported_version_code` to the oldest version that can still be used.
- Enable Force Update only when versions below that minimum must be blocked.
- Keep APK links HTTPS and publicly downloadable by the Android package installer.
- User accounts and attendance data remain in the server database. A normal in-place app update does not create a new account or delete attendance history.

If the update endpoint is unavailable, the app continues to the portal. A forced update therefore requires a reachable update API and a valid APK link.

## Production deployment safety

1. Back up the production MySQL database.
2. Review the existing schema and import `database/app_updates.sql` once.
3. Deploy `api/app-version.php` and `admin/app_updates.php`.
4. Test the API response before publishing a release.
5. Publish a low-risk optional update first; verify on a real Android device.
6. Enable Force Update only after the direct APK has been tested and is available.

Do not run database migrations or change the production website merely because an Android build succeeds. PHP login, camera permission, QR scanning, attendance writes, and database records still require real-device and production-environment verification.

## Google Play release checklist

- Upload the signed Play Store AAB, not the debug APK.
- Complete the Play Console store listing, screenshots, app icon, support contact, and privacy policy.
- Complete the Data safety form accurately for the data actually collected by the website and app.
- Declare camera usage and explain its attendance purpose in the privacy policy and in-app disclosures where required.
- Test login, registration, camera permission, QR attendance, logout, network failure, and update behavior on supported Android devices.
- Review Play Console policy notices and complete the required testing track before production rollout.

New apps and app updates submitted from 31 August 2026 must target Android 16 (API 36) or higher. See the official [Google Play target API requirements](https://support.google.com/googleplay/android-developer/answer/11926878) and [Android Gradle Plugin compatibility table](https://developer.android.com/build/releases/about-agp).
