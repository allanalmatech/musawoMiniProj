import 'dart:async';

import 'package:flutter/material.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:go_router/go_router.dart';
import 'package:latlong2/latlong.dart';

import '../../core/api/api_exception.dart';
import '../../core/api/musawo_api.dart';
import '../../core/l10n/strings.dart';
import '../../core/theme/app_theme.dart';
import '../../core/utils/format.dart';
import '../../core/widgets/case_map.dart';
import '../../core/widgets/common.dart';
import '../../models/emergency_case.dart';
import 'doctor_providers.dart';

/// Full-screen alert for a new case: severity, category, distance, countdown and
/// big Accept / Decline buttons. Opened from the full-screen notification.
class IncomingCaseScreen extends ConsumerStatefulWidget {
  const IncomingCaseScreen({super.key, required this.caseId});
  final int caseId;

  @override
  ConsumerState<IncomingCaseScreen> createState() => _IncomingCaseScreenState();
}

class _IncomingCaseScreenState extends ConsumerState<IncomingCaseScreen> {
  EmergencyCase? _case;
  String? _error;
  bool _busy = false;
  Timer? _tick;
  int _secondsLeft = 0;
  bool _reloadedAtZero = false;

  @override
  void initState() {
    super.initState();
    _load();
    _tick = Timer.periodic(const Duration(seconds: 1), (_) => _updateCountdown());
  }

  @override
  void dispose() {
    _tick?.cancel();
    super.dispose();
  }

  void _updateCountdown() {
    final by = _case?.respondBy;
    if (by == null || !mounted) return;
    setState(() => _secondsLeft = by.difference(DateTime.now()).inSeconds.clamp(0, 3600));
    if (_secondsLeft == 0 && !_reloadedAtZero) {
      _reloadedAtZero = true; // the round has timed out: reload once to show that the case moved on
      _load();
    }
  }

  Future<void> _load() async {
    try {
      final c = await ref.read(apiProvider).caseDetail(widget.caseId);
      if (!mounted) return;
      if (c.isMine) {
        context.pushReplacement('/doctor/case/${c.id}');
        return;
      }
      setState(() => _case = c);
      _updateCountdown();
    } on ApiException catch (e) {
      if (mounted) setState(() => _error = e.statusCode == 404 ? S.caseTaken : e.message);
    }
  }

  Future<void> _accept() async {
    setState(() => _busy = true);
    try {
      final c = await ref.read(apiProvider).acceptCase(widget.caseId);
      ref.invalidate(doctorCasesProvider);
      if (mounted) context.pushReplacement('/doctor/case/${c.id}');
    } on ApiException catch (e) {
      if (mounted) {
        showSnack(context, e.message, error: true);
        setState(() => _error = e.message);
      }
    } finally {
      if (mounted) setState(() => _busy = false);
    }
  }

  Future<void> _decline() async {
    final reason = await promptText(context, S.declineReason, confirm: S.decline);
    if (reason == null) return;
    setState(() => _busy = true);
    try {
      await ref.read(apiProvider).declineCase(widget.caseId, reason: reason);
      ref.invalidate(doctorCasesProvider);
      if (mounted) context.go('/doctor');
    } on ApiException catch (e) {
      if (mounted) showSnack(context, e.message, error: true);
    } finally {
      if (mounted) setState(() => _busy = false);
    }
  }

  @override
  Widget build(BuildContext context) {
    final c = _case;
    final color = AppTheme.severityColor(c?.severity);
    return Scaffold(
      backgroundColor: c == null ? null : color,
      appBar: AppBar(backgroundColor: c == null ? null : color, title: const Text('New emergency'), elevation: 0),
      body: c == null
          ? (_error != null ? ErrorView(message: _error!, onRetry: () => context.go('/doctor')) : const LoadingView())
          : !c.awaitingMyResponse
              ? Center(
                  child: Padding(
                    padding: const EdgeInsets.all(24),
                    child: Column(mainAxisSize: MainAxisSize.min, children: [
                      const Icon(Icons.info_outline, color: Colors.white, size: 56),
                      const SizedBox(height: 12),
                      Text(_error ?? S.caseTaken, textAlign: TextAlign.center, style: const TextStyle(color: Colors.white, fontSize: 20)),
                      const SizedBox(height: 20),
                      FilledButton(style: FilledButton.styleFrom(backgroundColor: Colors.white, foregroundColor: color), onPressed: () => context.go('/doctor'), child: const Text(S.close)),
                    ]),
                  ),
                )
              : SafeArea(
                  child: ListView(padding: const EdgeInsets.all(20), children: [
                    Text(c.severity.toUpperCase(), style: const TextStyle(color: Colors.white, fontSize: 18, fontWeight: FontWeight.w900, letterSpacing: 2)),
                    Text(c.categoryName, style: const TextStyle(color: Colors.white, fontSize: 32, fontWeight: FontWeight.w900)),
                    const SizedBox(height: 6),
                    Text('${c.caseRef} - patient: ${c.patientType == 'self' ? 'the reporting student' : 'someone else'}', style: const TextStyle(color: Colors.white, fontSize: 16)),
                    if (c.facility?.distanceKm != null) Text('About ${formatDistance(c.facility!.distanceKm)} from ${c.facility!.name}', style: const TextStyle(color: Colors.white, fontSize: 16)),
                    const SizedBox(height: 16),
                    Card(
                      child: Padding(
                        padding: const EdgeInsets.all(14),
                        child: Column(crossAxisAlignment: CrossAxisAlignment.start, children: [
                          const Text('Triage', style: TextStyle(fontWeight: FontWeight.bold)),
                          for (final line in c.triageSummary) Text('- $line'),
                          const SizedBox(height: 6),
                          const Text('The description and the student\'s details are shown once you accept.', style: TextStyle(fontStyle: FontStyle.italic)),
                        ]),
                      ),
                    ),
                    const SizedBox(height: 12),
                    CaseMap(patient: LatLng(c.lat, c.lng), facility: c.facility != null ? LatLng(c.facility!.lat, c.facility!.lng) : null, height: 180),
                    const SizedBox(height: 16),
                    if (c.respondBy != null) Text('${S.respondWithin} ${_secondsLeft}s', textAlign: TextAlign.center, style: const TextStyle(color: Colors.white, fontSize: 20, fontWeight: FontWeight.bold)),
                    const SizedBox(height: 12),
                    SizedBox(
                      height: 72,
                      child: FilledButton.icon(
                        key: const Key('accept_case'),
                        style: FilledButton.styleFrom(backgroundColor: AppTheme.markerGreen, textStyle: const TextStyle(fontSize: 24, fontWeight: FontWeight.w900)),
                        onPressed: _busy ? null : _accept,
                        icon: const Icon(Icons.check_circle, size: 32),
                        label: const Text(S.accept),
                      ),
                    ),
                    const SizedBox(height: 12),
                    OutlinedButton(
                      key: const Key('decline_case'),
                      style: OutlinedButton.styleFrom(foregroundColor: Colors.white, side: const BorderSide(color: Colors.white, width: 2)),
                      onPressed: _busy ? null : _decline,
                      child: const Text(S.decline),
                    ),
                  ]),
                ),
    );
  }
}
