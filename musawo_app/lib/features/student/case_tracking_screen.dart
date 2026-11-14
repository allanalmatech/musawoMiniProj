import 'dart:async';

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
import '../../services/push_service.dart';

/// Live tracking of the student's case. Polls GET /cases/{id}/status every
/// 5 seconds while open (the poll also drives escalation on the server).
class CaseTrackingScreen extends ConsumerStatefulWidget {
  const CaseTrackingScreen({super.key, required this.caseId});
  final int caseId;

  @override
  ConsumerState<CaseTrackingScreen> createState() => _CaseTrackingScreenState();
}

class _CaseTrackingScreenState extends ConsumerState<CaseTrackingScreen> {
  static const pollEvery = Duration(seconds: 5);
  EmergencyCase? _case;
  String? _error;
  Timer? _timer;
  bool _offline = false;
  late final PushService _push;

  @override
  void initState() {
    super.initState();
    _push = ref.read(pushServiceProvider);
    _push.caseUpdates.addListener(_poll);
    _loadFull();
    _timer = Timer.periodic(pollEvery, (_) => _poll());
  }

  @override
  void dispose() {
    _timer?.cancel();
    _push.caseUpdates.removeListener(_poll);
    super.dispose();
  }

  Future<void> _loadFull() async {
    try {
      final c = await ref.read(apiProvider).caseDetail(widget.caseId);
      if (mounted) setState(() => _case = c);
    } on ApiException catch (e) {
      if (mounted) setState(() => _error = e.message);
    }
  }

  Future<void> _poll() async {
    try {
      final s = await ref.read(apiProvider).caseStatus(widget.caseId);
      if (!mounted) return;
      setState(() {
        _offline = false;
        _error = null;
        _case = s;
      });
      if (!s.isOpen) _timer?.cancel();
    } on ApiException catch (e) {
      if (mounted) setState(() => _offline = e.isNetwork);
    }
  }

  Future<void> _cancel() async {
    if (!await confirmDialog(context, S.cancelConfirm, confirm: S.cancelCase, danger: true)) return;
    try {
      final c = await ref.read(apiProvider).cancelCase(widget.caseId, reason: 'Cancelled by the student');
      if (mounted) setState(() => _case = c);
    } on ApiException catch (e) {
      if (mounted) showSnack(context, e.message, error: true);
    }
  }

  @override
  Widget build(BuildContext context) {
    final c = _case;
    return Scaffold(
      appBar: AppBar(title: Text(c?.caseRef ?? S.caseTracking)),
      body: Column(children: [
        const OfflineBanner(),
        if (_offline) Container(width: double.infinity, color: AppTheme.urgent, padding: const EdgeInsets.all(8), child: const Text('Connection lost. Retrying every 5 seconds...', textAlign: TextAlign.center)),
        Expanded(
          child: c == null
              ? (_error != null ? ErrorView(message: _error!, onRetry: _loadFull) : const LoadingView())
              : RefreshIndicator(onRefresh: _poll, child: _body(context, c)),
        ),
      ]),
    );
  }

  Widget _body(BuildContext context, EmergencyCase c) {
    final facility = c.facility;
    final showNumbers = c.isUnassigned || c.severity == 'critical' || c.showCallButtons;
    final headline = switch (c.status) {
      'pending' => S.findingHelp,
      'unassigned_alert' => S.unassignedTitle,
      'assigned' || 'en_route' || 'patient_arrived' || 'in_treatment' => S.helpConfirmed,
      'closed' => 'Case closed',
      'cancelled' => 'Report cancelled',
      _ => humanize(c.status),
    };
    final color = c.isUnassigned ? AppTheme.emergency : (c.isPending ? AppTheme.urgent : (c.isOpen ? AppTheme.teal : AppTheme.low));
    return ListView(padding: const EdgeInsets.all(16), children: [
      Card(
        color: color,
        child: Padding(
          padding: const EdgeInsets.all(18),
          child: Column(crossAxisAlignment: CrossAxisAlignment.start, children: [
            Row(children: [
              if (c.isPending) const SizedBox(width: 22, height: 22, child: CircularProgressIndicator(strokeWidth: 3, color: Colors.white)),
              if (c.isPending) const SizedBox(width: 12),
              Expanded(child: Text(headline, style: const TextStyle(color: Colors.white, fontSize: 22, fontWeight: FontWeight.bold))),
            ]),
            const SizedBox(height: 6),
            Text(
              c.isUnassigned
                  ? S.unassignedBody
                  : c.isPending
                      ? 'Clinicians${facility != null ? ' at ${facility.name}' : ''} have been alerted${c.escalationRound > 1 ? ' (attempt ${c.escalationRound})' : ''}. Stay where you are if it is safe.'
                      : facility != null && c.isOpen
                          ? 'A ${humanize(c.clinicianCadre ?? 'clinician').toLowerCase()} at ${facility.name} has your case. Status: ${humanize(c.status)}.'
                          : '',
              style: const TextStyle(color: Colors.white, fontSize: 16),
            ),
          ]),
        ),
      ),
      const SizedBox(height: 12),
      Row(children: [SeverityChip(c.severity), const SizedBox(width: 8), Expanded(child: Text(c.categoryName, style: const TextStyle(fontWeight: FontWeight.w600))), StatusChip(c.status)]),
      if (showNumbers && c.isOpen) ...[
        const SectionTitle('Call now'),
        if (c.severity == 'critical' && !c.isUnassigned) const Padding(padding: EdgeInsets.only(bottom: 8), child: Text(S.criticalCallNow)),
        if (facility != null) Padding(padding: const EdgeInsets.only(bottom: 8), child: CallButton(label: S.callFacility, number: facility.emergencyPhone, danger: true)),
        for (final n in c.emergencyNumbers) Padding(padding: const EdgeInsets.only(bottom: 8), child: CallButton(label: n.label, number: n.number, danger: true)),
      ],
      if (facility != null) ...[
        const SectionTitle(S.facility),
        Card(
          child: ListTile(
            leading: const Icon(Icons.local_hospital, color: AppTheme.teal),
            title: Text(facility.name),
            subtitle: Text('${facility.address ?? ''}${facility.distanceKm != null ? ' - ${formatDistance(facility.distanceKm)} away' : ''}'),
            trailing: IconButton(icon: const Icon(Icons.call, color: AppTheme.teal), onPressed: () => Launcher.call(facility.emergencyPhone)),
          ),
        ),
        const SizedBox(height: 10),
        CaseMap(patient: LatLng(c.lat, c.lng), facility: LatLng(facility.lat, facility.lng), facilityName: facility.name),
        const SizedBox(height: 8),
        OutlinedButton.icon(onPressed: () => Launcher.directions(facility.lat, facility.lng, label: facility.name), icon: const Icon(Icons.directions), label: const Text(S.directions)),
      ] else
        CaseMap(patient: LatLng(c.lat, c.lng)),
      const SectionTitle('Progress'),
      CaseTimeline(c.timeline),
      if (c.canCancel) ...[
        const SizedBox(height: 16),
        OutlinedButton.icon(
          style: OutlinedButton.styleFrom(foregroundColor: AppTheme.emergency),
          onPressed: _cancel,
          icon: const Icon(Icons.cancel_outlined),
          label: const Text(S.cancelCase),
        ),
      ],
      const SizedBox(height: 24),
    ]);
  }
}
