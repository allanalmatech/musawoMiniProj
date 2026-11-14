import '../core/utils/format.dart';

class TriageQuestion {
  const TriageQuestion({required this.id, required this.key, required this.text});
  final int id;
  final String key;
  final String text;

  factory TriageQuestion.fromJson(Map<String, dynamic> j) => TriageQuestion(id: toInt(j['id']), key: '${j['key']}', text: '${j['text']}');
  Map<String, dynamic> toJson() => {'id': id, 'key': key, 'text': text};
}

class TriageCategory {
  const TriageCategory({required this.id, required this.key, required this.name, required this.questions, this.description, this.icon});
  final int id;
  final String key;
  final String name;
  final String? description;
  final String? icon;
  final List<TriageQuestion> questions;

  factory TriageCategory.fromJson(Map<String, dynamic> j) => TriageCategory(
        id: toInt(j['id']),
        key: '${j['key']}',
        name: '${j['name']}',
        description: j['description'] as String?,
        icon: j['icon'] as String?,
        questions: (j['questions'] as List? ?? const []).map((q) => TriageQuestion.fromJson(Map<String, dynamic>.from(q as Map))).toList(),
      );

  Map<String, dynamic> toJson() => {
        'id': id,
        'key': key,
        'name': name,
        'description': description,
        'icon': icon,
        'questions': questions.map((q) => q.toJson()).toList(),
      };
}

class EmergencyNumber {
  const EmergencyNumber({required this.label, required this.number});
  final String label;
  final String number;
  factory EmergencyNumber.fromJson(Map<String, dynamic> j) => EmergencyNumber(label: '${j['label']}', number: '${j['number']}');
  Map<String, dynamic> toJson() => {'label': label, 'number': number};
}

/// Response of GET /triage/categories, cached on the device for offline use.
class TriageConfig {
  const TriageConfig({required this.categories, required this.emergencyNumbers, required this.smsNumber});
  final List<TriageCategory> categories;
  final List<EmergencyNumber> emergencyNumbers;
  final String smsNumber;

  factory TriageConfig.fromJson(Map<String, dynamic> j) => TriageConfig(
        categories: (j['categories'] as List? ?? const []).map((c) => TriageCategory.fromJson(Map<String, dynamic>.from(c as Map))).toList(),
        emergencyNumbers: (j['emergency_numbers'] as List? ?? const []).map((n) => EmergencyNumber.fromJson(Map<String, dynamic>.from(n as Map))).toList(),
        smsNumber: '${j['sms_number'] ?? ''}',
      );

  Map<String, dynamic> toJson() => {
        'categories': categories.map((c) => c.toJson()).toList(),
        'emergency_numbers': emergencyNumbers.map((n) => n.toJson()).toList(),
        'sms_number': smsNumber,
      };
}
