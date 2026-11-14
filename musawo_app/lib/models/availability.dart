import '../core/utils/format.dart';

class Availability {
  const Availability({required this.status, this.expiresAt, this.lastHeartbeatAt, this.timeoutHours = 4, this.facilityName});
  final String status;
  final DateTime? expiresAt;
  final DateTime? lastHeartbeatAt;
  final int timeoutHours;
  final String? facilityName;

  factory Availability.fromJson(Map<String, dynamic> j) => Availability(
        status: '${j['status'] ?? 'off_duty'}',
        expiresAt: parseServerTime(j['expires_at']),
        lastHeartbeatAt: parseServerTime(j['last_heartbeat_at']),
        timeoutHours: toInt(j['timeout_hours'], 4),
        facilityName: j['facility'] is Map ? '${(j['facility'] as Map)['name']}' : null,
      );

  Map<String, dynamic> toJson() => {'status': status, 'expires_at': expiresAt?.toIso8601String(), 'timeout_hours': timeoutHours};
}

class Shift {
  const Shift({required this.weekday, required this.startsAt, required this.endsAt, this.isActive = true});
  final int weekday; // 1 = Monday ... 7 = Sunday
  final String startsAt; // HH:MM
  final String endsAt;
  final bool isActive;

  static const weekdays = ['Monday', 'Tuesday', 'Wednesday', 'Thursday', 'Friday', 'Saturday', 'Sunday'];
  String get dayName => weekdays[(weekday - 1).clamp(0, 6)];

  factory Shift.fromJson(Map<String, dynamic> j) => Shift(weekday: toInt(j['weekday'], 1), startsAt: '${j['starts_at']}', endsAt: '${j['ends_at']}', isActive: j['is_active'] == null ? true : toBool(j['is_active']));
  Map<String, dynamic> toJson() => {'weekday': weekday, 'starts_at': startsAt, 'ends_at': endsAt, 'is_active': isActive};

  Shift copyWith({int? weekday, String? startsAt, String? endsAt, bool? isActive}) =>
      Shift(weekday: weekday ?? this.weekday, startsAt: startsAt ?? this.startsAt, endsAt: endsAt ?? this.endsAt, isActive: isActive ?? this.isActive);
}
