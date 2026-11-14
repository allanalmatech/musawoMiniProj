import 'package:flutter/material.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:latlong2/latlong.dart';

import '../../core/api/api_exception.dart';
import '../../core/api/musawo_api.dart';
import '../../core/l10n/strings.dart';
import '../../core/theme/app_theme.dart';
import '../../core/utils/format.dart';
import '../../core/utils/launcher.dart';
import '../../core/widgets/case_map.dart';
import '../../core/widgets/common.dart';
import '../../core/widgets/timeline.dart';
import '../../models/emergency_case.dart';
import 'doctor_providers.dart';

final _caseProvider = FutureProvider.autoDispose.family<EmergencyCase, int>((ref, id) => ref.read(apiProvider).caseDetail(id));

/// The clinician's case: full report, patient contact, map and directions,
/// and the status buttons en route -> arrived -> in treatment -> closed (+ notes).
class ActiveCaseScreen extends ConsumerStatefulWidget {
  const ActiveCaseScreen({super.key, required this.caseId});
  final int caseId;

  @override
  ConsumerState<ActiveCaseScreen> createState() => _ActiveCaseScreenState();
}

class _ActiveCaseScreenState extends ConsumerState<ActiveCaseScreen> {
  final _notes = TextEditingController();
  bool _busy = false;

  @override
  void dispose() {
    _notes.dispose();
    super.dispose();
  }

  Future<void> _update(String status) async {
    if (status == 'closed' && !await confirmDialog(context, 'Close this case?', confirm: S.closeCase)) return;
    setState(() => _busy = true);
    try {
      await ref.read(apiProvider).updateCaseStatus(widget.caseId, status, notes: _notes.text.trim());
      _notes.clear();
      ref.invalidate(_caseProvider(widget.caseId));
      ref.invalidate(doctorCasesProvider);
      ref.invalidate(availabilityProvider);
    } on ApiException catch (e) {
      if (mounted) showSnack(context, e.message, error: true);
    } finally {
      if (mounted) setState(() => _busy = false);
    }
  }

  @override
  Widget build(BuildContext context) {
    final async = ref.watch(_caseProvider(widget.caseId));
    return Scaffold(
      appBar: AppBar(title: Text(async.valueOrNull?.caseRef ?? S.activeCase)),
      body: async.when(
        loading: () => const LoadingView(),
        error: (e, _) => ErrorView(message: '$e', onRetry: () => ref.invalidate(_caseProvider(widget.caseId))),
        data: (c) => RefreshIndicator(
          onRefresh: () async => ref.invalidate(_caseProvider(widget.caseId)),
          child: ListView(padding: const EdgeInsets.all(16), children: [
            Row(children: [SeverityChip(c.severity), const SizedBox(width: 8), Expanded(child: Text(c.categoryName, style: Theme.of(context).textTheme.titleLarge)), StatusChip(c.status)]),
            const SizedBox(height: 4),
            Text('Reported ${formatDateTime(c.createdAt)} - patient: ${c.patientType == 'self' ? 'the reporting student' : 'someone else'}'),
            if (c.studentName != null) ...[
              const SectionTitle('Patient contact'),
              Card(
                child: Column(children: [
                  ListTile(
                    leading: const Icon(Icons.person),
                    title: Text(c.studentName!),
                    subtitle: Text(c.studentPhone ?? ''),
                    trailing: IconButton(icon: const Icon(Icons.call, color: AppTheme.teal), onPressed: c.studentPhone == null ? null : () => Launcher.call(c.studentPhone!)),
                  ),
                  if (c.emergencyContact != null && c.emergencyContact!.isNotEmpty) ListTile(leading: const Icon(Icons.contact_phone), title: const Text('Emergency contact'), subtitle: Text(c.emergencyContact!)),
                ]),
              ),
            ],
            const SectionTitle('Report'),
            Card(
              child: Padding(
                padding: const EdgeInsets.all(14),
                child: Column(crossAxisAlignment: CrossAxisAlignment.start, children: [
                  Text(c.description?.isNotEmpty == true ? c.description! : 'No description given.'),
                  const Divider(),
                  for (final a in c.answers)
                    Padding(
                      padding: const EdgeInsets.symmetric(vertical: 2),
                      child: Row(children: [
                        Expanded(child: Text(a.question)),
                        Text(a.answer ? 'YES' : 'no', style: TextStyle(fontWeight: FontWeight.bold, color: a.answer ? AppTheme.emergency : null)),
                      ]),
                    ),
                  const Divider(),
                  for (final line in c.triageSummary) Text('- $line', style: Theme.of(context).textTheme.bodySmall),
                ]),
              ),
            ),
            const SectionTitle('Location'),
            CaseMap(patient: LatLng(c.lat, c.lng), facility: c.facility != null ? LatLng(c.facility!.lat, c.facility!.lng) : null),
            const SizedBox(height: 8),
            OutlinedButton.icon(onPressed: () => Launcher.directions(c.lat, c.lng, label: c.caseRef), icon: const Icon(Icons.directions), label: const Text('Directions to the patient')),
            if (c.isMine && c.nextStatuses.isNotEmpty) ...[
              const SectionTitle(S.updateStatus),
              TextField(controller: _notes, maxLines: 3, decoration: const InputDecoration(labelText: S.notes, hintText: 'Saved as closing notes when you close the case')),
              const SizedBox(height: 10),
              for (final s in c.nextStatuses)
                Padding(
                  padding: const EdgeInsets.only(bottom: 8),
                  child: s == 'closed'
                      ? FilledButton.icon(style: FilledButton.styleFrom(backgroundColor: AppTheme.markerGreen), onPressed: _busy ? null : () => _update(s), icon: const Icon(Icons.task_alt), label: const Text(S.closeCase))
                      : OutlinedButton(onPressed: _busy ? null : () => _update(s), child: Text(humanize(s))),
                ),
            ],
            if (c.closingNotes != null) ...[const SectionTitle('Closing notes'), Text(c.closingNotes!)],
            const SectionTitle('Timeline'),
            CaseTimeline(c.timeline),
          ]),
        ),
      ),
    );
  }
}
