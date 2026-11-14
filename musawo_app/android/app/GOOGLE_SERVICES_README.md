# google-services.json

This file is not committed. Download it from the Firebase console:

1. Firebase console → your project → Project settings → General → "Your apps" → Add app → Android.
2. Android package name: `ug.ac.must.musawo` (must match `applicationId` in `android/app/build.gradle`).
3. Download `google-services.json` and place it here: `android/app/google-services.json`.
4. Rebuild the app. Without the file the Gradle build fails; remove the
   `com.google.gms.google-services` plugin line only if you want to build without push.

See `docs/DEPLOYMENT.md` (section "Firebase setup") in the server repository for the full steps,
including the service-account JSON the PHP server uses to send pushes.
