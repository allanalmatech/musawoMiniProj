# Musawo app (Flutter)

The student and clinician app for Musawo. One app, two modes chosen by the account's roles:

- **Student mode:** big *Report Emergency* button (category → red-flag questions → who / details → GPS or map pin),
  live case tracking (5-second polling, timeline, facility, call buttons, map), case history, facilities map
  (OpenStreetMap, green / amber / grey markers, list view, service filter), profile with emergency contact,
  **offline**: banner, *Send report by SMS* (category + GPS link) and direct call buttons, even before signing in.
- **Clinician mode:** one-tap availability (available / on call / off duty), incoming alerts with a full-screen,
  high-priority notification and **Accept / Decline** buttons that work from the notification, active case with
  status updates and notes, history, weekly shifts, verification-pending screen for unverified clinicians.
- Notification inbox, role switcher for accounts that are both student and clinician, heartbeat every 10 minutes
  and on resume, automatic token refresh.

Stack: Flutter 3.22+ / Dart 3, Riverpod, go_router, dio, flutter_secure_storage, Firebase Messaging,
flutter_local_notifications, flutter_map + latlong2, geolocator, permission_handler, url_launcher, intl,
connectivity_plus, shared_preferences, and file_picker (licence document, see the server's `docs/DECISIONS.md` D59).

## Set up

```bash
cd musawo_app
flutter create --platforms=android,ios --org ug.ac.must --project-name musawo .   # adds the generated platform files; keeps the files in this repo
flutter pub get
```

1. **Firebase:** put `google-services.json` in `android/app/` (see `android/app/GOOGLE_SERVICES_README.md`).
   Without it the Gradle build stops at the google-services plugin. The app itself also starts without Firebase
   (push is then disabled), which is handy for UI work.
2. **Server:** run the Musawo server locally (`php -S 127.0.0.1:8000 -t public cli/dev_router.php` in `musawo-server`).

## Run

```bash
# Android emulator against the local server (10.0.2.2 is the host machine)
flutter run --dart-define=API_BASE_URL=http://10.0.2.2:8000/api/v1 --dart-define=APP_ENV=dev

# Physical phone on the same Wi-Fi as your computer
flutter run --dart-define=API_BASE_URL=http://192.168.1.20:8000/api/v1 --dart-define=APP_ENV=dev
```

Plain HTTP is allowed only for `10.0.2.2`, `localhost` and `127.0.0.1`
(`android/app/src/main/res/xml/network_security_config.xml`). For a phone on your LAN, add its server IP there or
use an HTTPS tunnel.

`--dart-define` values:

| Name | Meaning | Default |
|---|---|---|
| `API_BASE_URL` | Server API including `/api/v1` | `http://10.0.2.2:8000/api/v1` |
| `APP_ENV` | `dev`, `staging` or `prod` | `dev` |
| `CAMPUS_EMERGENCY_NUMBER` | Fallback before the first server contact | empty |
| `MUSAWO_SMS_NUMBER` | Fallback number for offline SMS reports | empty |

Demo accounts are listed in the server README.

## Test

```bash
flutter analyze
flutter test
```

Tests: models (`fromJson` / `toJson`), the API client (bearer header, envelope, refresh on 401, one shared refresh for
parallel requests, logout on failed refresh, field errors, network errors), the role-based router rules, and widget
tests for the login screen and the report-emergency flow.

## Release build

```bash
cp android/key.properties.example android/key.properties   # fill in your keystore
flutter build apk --release --dart-define=API_BASE_URL=https://musawo.example.com/api/v1 --dart-define=APP_ENV=prod
flutter build appbundle --release --dart-define=API_BASE_URL=https://musawo.example.com/api/v1 --dart-define=APP_ENV=prod
```

Full steps (keystore, Firebase, Play Store notes): server `docs/DEPLOYMENT.md`, section F.

## Android notes

- Permissions (in `AndroidManifest.xml`): internet, network state, fine / coarse location, notifications (13+),
  full-screen intent (14+ asks the clinician), vibrate, wake lock, boot completed.
- Channel `case_alerts`: maximum importance, custom sound `res/raw/case_alert.wav`, full-screen intent, shown over
  the lock screen (`showWhenLocked`, `turnScreenOn`). Other messages use `musawo_general`.
- The server sends `case_new` as a data-only high-priority FCM message so the app builds the alert itself, also
  from the background isolate. *Decline* on the notification calls the API in the background; *Accept* opens the app,
  accepts and shows the case.
- Ask clinicians to set the battery mode to *Unrestricted* on phones that kill background apps.

## iOS notes (prepared, not yet configured)

The Dart code supports iOS (notification categories with Accept / Decline, time-sensitive alerts). To ship on iOS:
add `GoogleService-Info.plist`, enable *Push Notifications* and *Background Modes → Remote notifications* in Xcode,
upload an APNs key to Firebase, add `NSLocationWhenInUseUsageDescription` to `Info.plist`
("Musawo uses your location to find the nearest facility and guide the clinician to you."), and add a
`case_alert.caf` sound to the Runner target.

## Translation

All English UI text is in `lib/core/l10n/strings.dart` (class `S`). To add Runyankore or Luganda, move these strings
to ARB files with `flutter_localizations` and replace `S.xxx` with the generated getters.
