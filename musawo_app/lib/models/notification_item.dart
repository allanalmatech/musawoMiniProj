import '../core/utils/format.dart';

class NotificationItem {
  const NotificationItem({required this.id, required this.type, required this.title, required this.body, this.data = const {}, this.caseId, this.read = false, this.createdAt});
  final int id;
  final String type;
  final String title;
  final String body;
  final Map<String, dynamic> data;
  final int? caseId;
  final bool read;
  final DateTime? createdAt;

  factory NotificationItem.fromJson(Map<String, dynamic> j) => NotificationItem(
        id: toInt(j['id']),
        type: '${j['type']}',
        title: '${j['title']}',
        body: '${j['body']}',
        data: j['data'] is Map ? Map<String, dynamic>.from(j['data'] as Map) : const {},
        caseId: j['case_id'] == null ? null : toInt(j['case_id']),
        read: toBool(j['read']),
        createdAt: parseServerTime(j['created_at']),
      );

  NotificationItem markRead() => NotificationItem(id: id, type: type, title: title, body: body, data: data, caseId: caseId, read: true, createdAt: createdAt);

  Map<String, dynamic> toJson() => {'id': id, 'type': type, 'title': title, 'body': body, 'data': data, 'case_id': caseId, 'read': read, 'created_at': createdAt?.toIso8601String()};
}
