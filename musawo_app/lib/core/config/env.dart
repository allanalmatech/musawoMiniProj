/// Build-time configuration, passed with --dart-define (see README.md).
///
///   flutter run --dart-define=API_BASE_URL=http://10.0.2.2:8000/api/v1 --dart-define=APP_ENV=dev
///   flutter build apk --release --dart-define=API_BASE_URL=https://musawo.example.com/api/v1 --dart-define=APP_ENV=prod
class Env {
  Env._();

  /// Full URL of the REST API including /api/v1, no trailing slash.
  static const String apiBaseUrl = String.fromEnvironment('API_BASE_URL', defaultValue: 'http://10.0.2.2:8000/api/v1');

  /// dev | staging | prod
  static const String appEnv = String.fromEnvironment('APP_ENV', defaultValue: 'dev');

  /// Fallback number or shortcode for offline SMS reports. The server value
  /// (GET /triage/categories -> sms_number) is preferred once it has been cached.
  static const String smsNumber = String.fromEnvironment('MUSAWO_SMS_NUMBER', defaultValue: '');

  /// Fallback campus emergency number, used before the app has reached the server once.
  static const String campusEmergencyNumber = String.fromEnvironment('CAMPUS_EMERGENCY_NUMBER', defaultValue: '');

  /// Default map centre: MUST Mbarara campus.
  static const double defaultLat = -0.6152;
  static const double defaultLng = 30.6582;

  static bool get isProd => appEnv == 'prod';

  /// Root of the web dashboard (used for links such as "open in the dashboard").
  static String get webBaseUrl => apiBaseUrl.replaceFirst(RegExp(r'/api/v1/?$'), '');
}
