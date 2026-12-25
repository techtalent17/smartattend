# SmartAttend Android Update Management

## Install the backend
1. Back up the production database.
2. Import `database/app_updates.sql` into the same MySQL database used by SmartAttend.
3. Deploy `api/app-version.php` and `admin/app_updates.php`.
4. Sign in as an administrator and open `/admin/app_updates.php`.

## Publish a release
1. Build a release APK and upload it to a stable HTTPS download location.
2. Enter its version name, monotonically increasing version code, direct APK URL and release notes.
3. Set the minimum supported version code. Older installations below this value are blocked when the release is marked Force Update.
4. Publish the release as active.

The API endpoint is `/api/app-version.php`. It returns the active release as JSON.

## Android update behavior
The Android client checks the endpoint on launch. Optional updates can be postponed. A forced update blocks app use when the installed version code is below the configured minimum. The Update action opens the HTTPS APK link using Android's browser/download handler; the user completes installation through Android's package installer.

## Critical signing and account safety
- Keep the existing `applicationId` unchanged.
- Preserve the original release signing keystore and alias. A different signing key cannot update an existing installation.
- Increase `versionCode` for every release.
- Do not clear app data or uninstall the app as part of an update.
- User accounts and attendance records remain on the server-side database; a normal in-place APK update does not recreate them.
- Back up the keystore securely. Never commit keystore files or passwords to GitHub.

## Current repository note
The checked-in Android Gradle configuration currently uses versionCode 3 and versionName 1.2.0. Treat these as the current client values unless a newer signed build has already been distributed.
