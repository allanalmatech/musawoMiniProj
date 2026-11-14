import '../core/utils/format.dart';
import 'triage.dart';

class CaseFacility {
  const CaseFacility({required this.id, required this.name, required this.lat, required this.lng, required this.emergencyPhone, this.type, this.address, this.distanceKm});
  final int id;
  final String name;
  final String? type;
  final String? address;
  final double lat;
  final double lng;
  final String emergencyPhone;
  final double? distanceKm;

  factory CaseFacility.fromJson(Map<String, dynamic> j) => CaseFacility(
        id: toInt(j['id']),
        name: '${j['name'] ?? ''}',
        type: j['type'] as String?,
        address: j['address'] as String?,
        lat: toDouble(j['lat']),
        lng: toDouble(j['lng']),
        emergencyPhone: '${j['emergency_phone'] ?? ''}',
        distanceKm: j['distance_km'] == null ? null : toDouble(j['distance_km']),
      );

  Map<String, dynamic> toJson() => {'id': id, 'name': name, 'type': type, 'address': address, 'lat': lat, 'lng': lng, 'emergency_phone': emergencyPhone, 'distance_km': distanceKm};
}

class TimelineEntry {
  const TimelineEntry({required this.event, this.from, this.to, this.facility, this.createdAt});
  final String event;
  final String? from;
  final String? to;
  final String? facility;
  final DateTime? createdAt;

  factory TimelineEntry.fromJson(Map<String, dynamic> j) => TimelineEntry(
        event: '${j['event']}',
        from: j['from'] as String?,
        to: j['to'] as String?,
        facility: j['facility'] as String?,
        createdAt: parseServerTime(j['created_at']),
      );

  /// Short human-readable line for the tracking timeline.
  String get label {
    switch (event) {
      case 'created':
        return 'Report received';
      case 'routed':
        return 'Clinicians alerted${facility != null ? ' at $facility' : ''}';
      case 'escalated':
        return 'Moved to ${facility ?? 'the next facility'}';
      case 'declined':
        return 'A clinician could not take it';
      case 'accepted':
        return 'Accepted${facility != null ? ' by $facility' : ''}';
      case 'reassigned':
        return 'Sent to ${facility ?? 'another facility'} by an administrator';
      case 'unassigned_alert':
        return 'No clinician available: administrators alerted';
      case 'cancelled':
        return 'Cancelled';
      case 'status_changed':
        return humanize(to);
      case 'note':
        return 'Note added';
      default:
        return humanize(event);
    }
  }

  Map<String, dynamic> toJson() => {'event': event, 'from': from, 'to': to, 'facility': facility, 'created_at': createdAt?.toIso8601String()};
}

class CaseAnswer {
  const CaseAnswer({required this.question, required this.answer});
  final String question;
  final bool answer;
  factory CaseAnswer.fromJson(Map<String, dynamic> j) => CaseAnswer(question: '${j['question']}', answer: toBool(j['answer']));
}

/// An emergency case as the API returns it. Optional fields depend on who is asking
/// (the student never gets the clinician's identity; a notified clinician gets no free text).
class EmergencyCase {
  const EmergencyCase({
    required this.id,
    required this.caseRef,
    required this.status,
    required this.severity,
    required this.categoryName,
    required this.lat,
    required this.lng,
    this.categoryKey = '',
    this.triageScore = 0,
    this.requiredService = '',
    this.triageSummary = const [],
    this.patientType = 'self',
    this.escalationRound = 0,
    this.facility,
    this.createdAt,
    this.assignedAt,
    this.closedAt,
    this.canCancel = false,
    this.showCallButtons = false,
    this.emergencyNumbers = const [],
    this.timeline = const [],
    this.description,
    this.answers = const [],
    this.studentName,
    this.studentPhone,
    this.emergencyContact,
    this.closingNotes,
    this.awaitingMyResponse = false,
    this.respondBy,
    this.isMine = false,
    this.nextStatuses = const [],
    this.clinicianCadre,
  });

  final int id;
  final String caseRef;
  final String status;
  final String severity;
  final String categoryKey;
  final String categoryName;
  final int triageScore;
  final String requiredService;
  final List<String> triageSummary;
  final String patientType;
  final double lat;
  final double lng;
  final int escalationRound;
  final CaseFacility? facility;
  final DateTime? createdAt;
  final DateTime? assignedAt;
  final DateTime? closedAt;
  final bool canCancel;
  final bool showCallButtons;
  final List<EmergencyNumber> emergencyNumbers;
  final List<TimelineEntry> timeline;
  final String? description;
  final List<CaseAnswer> answers;
  final String? studentName;
  final String? studentPhone;
  final String? emergencyContact;
  final String? closingNotes;
  final bool awaitingMyResponse;
  final DateTime? respondBy;
  final bool isMine;
  final List<String> nextStatuses;
  final String? clinicianCadre;

  bool get isOpen => !['closed', 'cancelled'].contains(status);
  bool get isUnassigned => status == 'unassigned_alert';
  bool get isPending => status == 'pending';

  factory EmergencyCase.fromJson(Map<String, dynamic> j) {
    final category = j['category'] is Map ? Map<String, dynamic>.from(j['category'] as Map) : <String, dynamic>{'name': '${j['category'] ?? ''}'};
    final student = j['student'] is Map ? Map<String, dynamic>.from(j['student'] as Map) : null;
    String? contact;
    if (student != null && (student['emergency_contact_name'] != null || student['emergency_contact_phone'] != null)) {
      contact = '${student['emergency_contact_name'] ?? ''} ${student['emergency_contact_phone'] ?? ''}'.trim();
    }
    return EmergencyCase(
      id: toInt(j['id']),
      caseRef: '${j['case_ref'] ?? ''}',
      status: '${j['status'] ?? 'pending'}',
      severity: '${j['severity'] ?? 'low'}',
      categoryKey: '${category['key'] ?? ''}',
      categoryName: '${category['name'] ?? ''}',
      triageScore: toInt(j['triage_score']),
      requiredService: j['required_service'] is Map ? '${(j['required_service'] as Map)['name']}' : '${j['required_service'] ?? ''}',
      triageSummary: (j['triage_summary'] as List? ?? (j['triage'] is Map ? (j['triage']['explanation'] as List? ?? const []) : const [])).map((e) => '$e').toList(),
      patientType: '${j['patient_type'] ?? 'self'}',
      lat: toDouble(j['lat']),
      lng: toDouble(j['lng']),
      escalationRound: toInt(j['escalation_round']),
      facility: j['facility'] is Map ? CaseFacility.fromJson(Map<String, dynamic>.from(j['facility'] as Map)) : null,
      createdAt: parseServerTime(j['created_at']),
      assignedAt: parseServerTime(j['assigned_at']),
      closedAt: parseServerTime(j['closed_at']),
      canCancel: toBool(j['can_cancel']),
      showCallButtons: toBool(j['show_call_buttons']),
      emergencyNumbers: (j['emergency_numbers'] as List? ?? const []).map((n) => EmergencyNumber.fromJson(Map<String, dynamic>.from(n as Map))).toList(),
      timeline: (j['timeline'] as List? ?? const []).map((t) => TimelineEntry.fromJson(Map<String, dynamic>.from(t as Map))).toList(),
      description: j['description'] as String?,
      answers: (j['answers'] as List? ?? const []).map((a) => CaseAnswer.fromJson(Map<String, dynamic>.from(a as Map))).toList(),
      studentName: student?['full_name'] as String?,
      studentPhone: student?['phone'] as String?,
      emergencyContact: contact,
      closingNotes: j['closing_notes'] as String?,
      awaitingMyResponse: toBool(j['awaiting_my_response']),
      respondBy: parseServerTime(j['respond_by']),
      isMine: toBool(j['is_mine']),
      nextStatuses: (j['next_statuses'] as List? ?? const []).map((e) => '$e').toList(),
      clinicianCadre: j['assigned_clinician'] is Map ? (j['assigned_clinician'] as Map)['cadre'] as String? : null,
    );
  }

  Map<String, dynamic> toJson() => {
        'id': id,
        'case_ref': caseRef,
        'status': status,
        'severity': severity,
        'category': {'key': categoryKey, 'name': categoryName},
        'triage_score': triageScore,
        'required_service': {'name': requiredService},
        'triage_summary': triageSummary,
        'patient_type': patientType,
        'lat': lat,
        'lng': lng,
        'escalation_round': escalationRound,
        'facility': facility?.toJson(),
        'created_at': createdAt?.toIso8601String(),
        'can_cancel': canCancel,
        'show_call_buttons': showCallButtons,
        'emergency_numbers': emergencyNumbers.map((n) => n.toJson()).toList(),
        'timeline': timeline.map((t) => t.toJson()).toList(),
        'description': description,
        'awaiting_my_response': awaitingMyResponse,
        'is_mine': isMine,
        'next_statuses': nextStatuses,
      };
}

/// Row of a case list (student history or clinician lists).
class CaseSummary {
  const CaseSummary({
    required this.id,
    required this.caseRef,
    required this.status,
    required this.severity,
    required this.category,
    this.facility,
    this.createdAt,
    this.closedAt,
    this.distanceKm,
    this.respondBy,
    this.patientType,
    this.lat,
    this.lng,
  });

  final int id;
  final String caseRef;
  final String status;
  final String severity;
  final String category;
  final String? facility;
  final DateTime? createdAt;
  final DateTime? closedAt;
  final double? distanceKm;
  final DateTime? respondBy;
  final String? patientType;
  final double? lat;
  final double? lng;

  bool get isOpen => !['closed', 'cancelled'].contains(status);

  factory CaseSummary.fromJson(Map<String, dynamic> j) => CaseSummary(
        id: toInt(j['id']),
        caseRef: '${j['case_ref'] ?? ''}',
        status: '${j['status'] ?? ''}',
        severity: '${j['severity'] ?? 'low'}',
        category: '${j['category'] ?? ''}',
        facility: j['facility'] as String?,
        createdAt: parseServerTime(j['created_at']),
        closedAt: parseServerTime(j['closed_at']),
        distanceKm: j['distance_km'] == null ? null : toDouble(j['distance_km']),
        respondBy: parseServerTime(j['respond_by']),
        patientType: j['patient_type'] as String?,
        lat: j['lat'] == null ? null : toDouble(j['lat']),
        lng: j['lng'] == null ? null : toDouble(j['lng']),
      );

  Map<String, dynamic> toJson() => {
        'id': id,
        'case_ref': caseRef,
        'status': status,
        'severity': severity,
        'category': category,
        'facility': facility,
        'created_at': createdAt?.toIso8601String(),
        'distance_km': distanceKm,
      };
}
