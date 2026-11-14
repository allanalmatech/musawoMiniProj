import 'package:flutter/material.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';

import '../../core/config/env.dart';
import '../../core/l10n/strings.dart';
import '../../core/storage/cache.dart';
import '../../core/theme/app_theme.dart';
import '../../core/utils/launcher.dart';
import '../../core/widgets/common.dart';
import '../../models/triage.dart';
import '../../services/location_service.dart';

/// Cached triage config (categories, emergency numbers, SMS number) for offline use.
final cachedTriageProvider = FutureProvider<TriageConfig?>((ref) => LocalCache.loadTriage());

/// Numbers to call: from the server (cached), else from the build configuration.
List<EmergencyNumber> emergencyNumbersFrom(TriageConfig? config) {
  if (config != null && config.emergencyNumbers.isNotEmpty) return config.emergencyNumbers;
  return [if (Env.campusEmergencyNumber.isNotEmpty) const EmergencyNumber(label: 'Campus emergency line', number: Env.campusEmergencyNumber)];
}

String smsNumberFrom(TriageConfig? config) => config != null && config.smsNumber.isNotEmpty ? config.smsNumber : Env.smsNumber;

/// Text of the SMS report: short enough for one or two SMS parts, readable by a person.
String buildSmsReport({required String category, required double? lat, required double? lng, required String patient, String? name, String? phone, String? details}) {
  final location = lat != null && lng != null ? '${lat.toStringAsFixed(5)},${lng.toStringAsFixed(5)} https://maps.google.com/?q=${lat.toStringAsFixed(5)},${lng.toStringAsFixed(5)}' : 'unknown';
  final parts = <String>[
    'MUSAWO EMERGENCY',
    'Category: $category',
    'Patient: $patient',
    'Location: $location',
    if (name != null && name.isNotEmpty) 'Name: $name',
    if (phone != null && phone.isNotEmpty) 'Phone: $phone',
    if (details != null && details.isNotEmpty) 'Details: ${details.length > 120 ? details.substring(0, 120) : details}',
  ];
  return parts.join('\n');
}

/// Opens the SMS app with a pre-filled report. Returns false when no number is configured.
Future<bool> sendSmsReport(BuildContext context, {required TriageConfig? config, required String body}) async {
  final number = smsNumberFrom(config);
  if (number.isEmpty) {
    showSnack(context, S.smsNotConfigured, error: true);
    return false;
  }
  final ok = await Launcher.sms(number, body);
  if (!ok && context.mounted) showSnack(context, 'No SMS app found on this phone.', error: true);
  return ok;
}

/// Emergency card that works without signing in or internet: call buttons and an SMS report with GPS.
class OfflineEmergencyCard extends ConsumerWidget {
  const OfflineEmergencyCard({super.key});

  @override
  Widget build(BuildContext context, WidgetRef ref) {
    final config = ref.watch(cachedTriageProvider).valueOrNull;
    final numbers = emergencyNumbersFrom(config);
    return Card(
      color: const Color(0xFFFFF1F2),
      child: Padding(
        padding: const EdgeInsets.all(14),
        child: Column(crossAxisAlignment: CrossAxisAlignment.stretch, children: [
          const Text('Emergency right now?', style: TextStyle(fontWeight: FontWeight.bold, fontSize: 16, color: AppTheme.emergency)),
          const SizedBox(height: 8),
          for (final n in numbers) Padding(padding: const EdgeInsets.only(bottom: 8), child: CallButton(label: n.label, number: n.number, danger: true)),
          OutlinedButton.icon(
            icon: const Icon(Icons.sms_outlined),
            label: const Text(S.sendBySms),
            onPressed: () async {
              final loc = await ref.read(locationServiceProvider).current();
              if (!context.mounted) return;
              await sendSmsReport(context,
                  config: config,
                  body: buildSmsReport(category: 'Not specified', lat: loc.position?.latitude, lng: loc.position?.longitude, patient: 'unknown'));
            },
          ),
        ]),
      ),
    );
  }
}
