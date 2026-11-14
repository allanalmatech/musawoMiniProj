import 'package:intl/intl.dart';

/// "mental_health" -> "Mental health"
String humanize(String? key) {
  if (key == null || key.isEmpty) return '';
  final s = key.replaceAll('_', ' ');
  return s[0].toUpperCase() + s.substring(1);
}

/// Server times are local Africa/Kampala times without an offset ("2026-11-14 06:15:10").
DateTime? parseServerTime(dynamic value) {
  if (value == null) return null;
  return DateTime.tryParse('$value'.replaceFirst(' ', 'T'));
}

String formatDateTime(dynamic value) {
  final d = value is DateTime ? value : parseServerTime(value);
  return d == null ? '-' : DateFormat('d MMM yyyy, HH:mm').format(d);
}

String formatTime(dynamic value) {
  final d = value is DateTime ? value : parseServerTime(value);
  return d == null ? '-' : DateFormat('HH:mm').format(d);
}

String timeAgo(dynamic value) {
  final d = value is DateTime ? value : parseServerTime(value);
  if (d == null) return '-';
  final diff = DateTime.now().difference(d);
  if (diff.inSeconds < 60) return 'just now';
  if (diff.inMinutes < 60) return '${diff.inMinutes} min ago';
  if (diff.inHours < 24) return '${diff.inHours} h ago';
  return '${diff.inDays} d ago';
}

String formatDistance(num? km) {
  if (km == null) return '-';
  if (km < 1) return '${(km * 1000 / 10).round() * 10} m';
  return '${km.toStringAsFixed(1)} km';
}

double toDouble(dynamic v, [double fallback = 0]) {
  if (v is num) return v.toDouble();
  return double.tryParse('$v') ?? fallback;
}

int toInt(dynamic v, [int fallback = 0]) {
  if (v is int) return v;
  if (v is num) return v.toInt();
  return int.tryParse('$v') ?? fallback;
}

bool toBool(dynamic v) => v == true || v == 1 || v == '1' || v == 'true';
