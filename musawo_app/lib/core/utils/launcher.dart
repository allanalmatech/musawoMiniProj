import 'package:url_launcher/url_launcher.dart';

/// Phone calls, SMS and directions through the platform apps.
class Launcher {
  Launcher._();

  static Future<bool> call(String number) async {
    final clean = number.replaceAll(RegExp(r'[^0-9+]'), '');
    if (clean.isEmpty) return false;
    return launchUrl(Uri(scheme: 'tel', path: clean));
  }

  /// Opens the SMS app with a pre-filled message. Returns false if no SMS app is available.
  static Future<bool> sms(String number, String body) async {
    final clean = number.replaceAll(RegExp(r'[^0-9+]'), '');
    // Built by hand: Uri(queryParameters:) would encode spaces as "+", which SMS apps show literally.
    final uri = Uri.parse('sms:$clean?body=${Uri.encodeComponent(body)}');
    return launchUrl(uri);
  }

  /// Google Maps directions, falling back to the geo: intent understood by any maps app.
  static Future<bool> directions(double lat, double lng, {String? label}) async {
    final google = Uri.parse('https://www.google.com/maps/dir/?api=1&destination=$lat,$lng&travelmode=driving');
    if (await canLaunchUrl(google)) {
      return launchUrl(google, mode: LaunchMode.externalApplication);
    }
    final geo = Uri.parse('geo:$lat,$lng?q=$lat,$lng${label != null ? '(${Uri.encodeComponent(label)})' : ''}');
    return launchUrl(geo, mode: LaunchMode.externalApplication);
  }

  static Future<bool> web(String url) => launchUrl(Uri.parse(url), mode: LaunchMode.externalApplication);
}
