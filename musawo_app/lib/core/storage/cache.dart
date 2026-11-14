import 'dart:convert';

import 'package:shared_preferences/shared_preferences.dart';

import '../../models/triage.dart';

/// Small on-device cache (non-secret data only) so the report form, the
/// emergency numbers and the SMS number work without internet.
class LocalCache {
  static const _triage = 'musawo_triage_config';
  static const _lastLat = 'musawo_last_lat';
  static const _lastLng = 'musawo_last_lng';

  static Future<void> saveTriage(TriageConfig config) async {
    final p = await SharedPreferences.getInstance();
    await p.setString(_triage, jsonEncode(config.toJson()));
  }

  static Future<TriageConfig?> loadTriage() async {
    final p = await SharedPreferences.getInstance();
    final raw = p.getString(_triage);
    if (raw == null) return null;
    try {
      return TriageConfig.fromJson(Map<String, dynamic>.from(jsonDecode(raw) as Map));
    } catch (_) {
      return null;
    }
  }

  static Future<void> saveLastLocation(double lat, double lng) async {
    final p = await SharedPreferences.getInstance();
    await p.setDouble(_lastLat, lat);
    await p.setDouble(_lastLng, lng);
  }

  static Future<(double, double)?> lastLocation() async {
    final p = await SharedPreferences.getInstance();
    final lat = p.getDouble(_lastLat);
    final lng = p.getDouble(_lastLng);
    return lat == null || lng == null ? null : (lat, lng);
  }
}
