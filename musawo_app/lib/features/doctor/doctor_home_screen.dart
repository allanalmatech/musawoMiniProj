import 'dart:async';

import 'package:flutter/material.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:go_router/go_router.dart';

import '../../core/api/api_exception.dart';
import '../../core/api/musawo_api.dart';
import '../../core/l10n/strings.dart';
import '../../core/theme/app_theme.dart';
import '../../core/utils/format.dart';
import '../../core/widgets/common.dart';
import '../../models/emergency_case.dart';
import '../../services/push_service.dart';
import '../auth/auth_controller.dart';
import '../common/app_menu.dart';
import 'doctor_providers.dart';

/// Clinician home: one-tap availability, incoming alerts, the active case and shortcuts.
/// Refreshes every 15 seconds and whenever a push arrives.
class DoctorHomeScreen extends ConsumerStatefulWidget {
  const DoctorHomeScreen({super.key});

  @override
  ConsumerState<DoctorHomeScreen> createState() => _DoctorHomeScreenState();
}

class _DoctorHomeScreenState extends ConsumerState<DoctorHomeScreen> {
  Timer? _timer;
  bool _saving = false;
  late final PushService _push;

  @override
  void initState() {
    super.initState();
    _push = ref.read(pushServiceProvider);
    _push.caseUpdates.addListener(_refresh);
    _timer = Timer.periodic(const Duration(seconds: 15), (_) => _refresh());
  }

  @override
  void dispose() {
    _timer?.cancel();
    _push.caseUpdates.removeListener(_refresh);
    super.dispose();
  }

  void _refresh() {
    if (!mounted) return;
    ref.invalidate(doctorCasesProvider);
    ref.invalidate(availabilityProvider);
  }

  Future<void> _setStatus(String status) async {
    setState(() => _saving = true);
    try {
      await ref.read(apiProvider).setAvailability(status);
      ref.invalidate(availabilityProvider);
      ref.read(authControllerProvider.notifier).refreshUser();
    } on ApiException catch (e) {
      if (mounted) showSnack(context, e.message, error: true);
    } finally {
      if (mounted) setState(() => _saving = false);
    }
  }

  @override
  Widget build(BuildContext context) {
    final user = ref.watch(authControllerProvider).user!;
    final availability = ref.watch(availabilityProvider);
    final cases = ref.watch(doctorCasesProvider);
    final status = availability.valueOrNull?.status ?? user.doctor?.availability ?? 'off_duty';
    return Scaffold(
      appBar: AppBar(title: Text(user.doctor?.facilityName ?? S.appName), actions: appBarActions(context, ref)),
      body: Column(children: [
        const OfflineBanner(),
        Expanded(
          child: RefreshIndicator(
            onRefresh: () async => _refresh(),
            child: ListView(padding: const EdgeInsets.all(16), children: [
              Card(
                child: Padding(
                  padding: const EdgeInsets.all(16),
                  child: Column(crossAxisAlignment: CrossAxisAlignment.stretch, children: [
                    Row(children: [
                      const Text(S.myStatus, style: TextStyle(fontWeight: FontWeight.bold, fontSize: 16)),
                      const Spacer(),
                      Chip(
                        backgroundColor: AppTheme.availabilityColor(status),
                        label: Text(humanize(status), style: const TextStyle(color: Colors.white, fontWeight: FontWeight.bold)),
                      ),
                    ]),
                    if (status == 'unknown') const Padding(padding: EdgeInsets.symmetric(vertical: 6), child: Text(S.unknownStatusWarning, style: TextStyle(color: AppTheme.emergency))),
                    if (status == 'busy') const Padding(padding: EdgeInsets.symmetric(vertical: 6), child: Text('You are busy with a case. Your status comes back when you close it.')),
                    const SizedBox(height: 8),
                    Row(children: [
                      for (final s in const [('available', S.available, Icons.check_circle), ('on_call', S.onCallStatus, Icons.phone_in_talk), ('off_duty', S.offDuty, Icons.bedtime)])
                        Expanded(
                          child: Padding(
                            padding: const EdgeInsets.symmetric(horizontal: 4),
                            child: _StatusButton(
                              key: Key('status_${s.$1}'),
                              label: s.$2,
                              icon: s.$3,
                              color: AppTheme.availabilityColor(s.$1),
                              selected: status == s.$1,
                              onTap: _saving || status == 'busy' ? null : () => _setStatus(s.$1),
                            ),
                          ),
                        ),
                    ]),
                    if (availability.valueOrNull?.expiresAt != null)
                      Padding(
                        padding: const EdgeInsets.only(top: 8),
                        child: Text('Keep the app open: without activity your status becomes Unknown at ${formatTime(availability.value!.expiresAt)}.', style: Theme.of(context).textTheme.bodySmall),
                      ),
                  ]),
                ),
              ),
              cases.when(
                loading: () => const Padding(padding: EdgeInsets.all(24), child: LoadingView()),
                error: (e, _) => ErrorView(message: '$e', onRetry: _refresh),
                data: (d) => Column(crossAxisAlignment: CrossAxisAlignment.stretch, children: [
                  SectionTitle(S.incomingCases, trailing: d.incoming.isNotEmpty ? Badge(label: Text('${d.incoming.length}')) : null),
                  if (d.incoming.isEmpty) const Card(child: ListTile(leading: Icon(Icons.check), title: Text(S.noIncoming))),
                  for (final c in d.incoming) _CaseCard(c: c, incoming: true, onTap: () => context.push('/doctor/incoming/${c.id}')),
                  if (d.active.isNotEmpty) const SectionTitle(S.activeCase),
                  for (final c in d.active) _CaseCard(c: c, incoming: false, onTap: () => context.push('/doctor/case/${c.id}')),
                ]),
              ),
              const SizedBox(height: 16),
              Row(children: [
                Expanded(child: OutlinedButton.icon(onPressed: () => context.push('/doctor/history'), icon: const Icon(Icons.history), label: const Text('History'))),
                const SizedBox(width: 12),
                Expanded(child: OutlinedButton.icon(onPressed: () => context.push('/doctor/shifts'), icon: const Icon(Icons.calendar_month), label: const Text(S.shifts))),
              ]),
            ]),
          ),
        ),
      ]),
    );
  }
}

class _StatusButton extends StatelessWidget {
  const _StatusButton({super.key, required this.label, required this.icon, required this.color, required this.selected, required this.onTap});
  final String label;
  final IconData icon;
  final Color color;
  final bool selected;
  final VoidCallback? onTap;

  @override
  Widget build(BuildContext context) => Semantics(
        selected: selected,
        button: true,
        child: Material(
          color: selected ? color : Colors.white,
          shape: RoundedRectangleBorder(borderRadius: BorderRadius.circular(14), side: BorderSide(color: color, width: 2)),
          child: InkWell(
            borderRadius: BorderRadius.circular(14),
            onTap: onTap,
            child: Padding(
              padding: const EdgeInsets.symmetric(vertical: 14),
              child: Column(children: [
                Icon(icon, color: selected ? Colors.white : color, size: 30),
                const SizedBox(height: 4),
                Text(label, textAlign: TextAlign.center, style: TextStyle(color: selected ? Colors.white : color, fontWeight: FontWeight.bold)),
              ]),
            ),
          ),
        ),
      );
}

class _CaseCard extends StatelessWidget {
  const _CaseCard({required this.c, required this.incoming, required this.onTap});
  final CaseSummary c;
  final bool incoming;
  final VoidCallback onTap;

  @override
  Widget build(BuildContext context) => Padding(
        padding: const EdgeInsets.only(bottom: 8),
        child: Card(
          color: incoming ? const Color(0xFFFFF1F2) : null,
          child: ListTile(
            leading: SeverityChip(c.severity),
            title: Text(c.category, style: const TextStyle(fontWeight: FontWeight.bold)),
            subtitle: Text('${c.caseRef} - ${formatDistance(c.distanceKm)} from the facility${incoming && c.respondBy != null ? '\nRespond by ${formatTime(c.respondBy)}' : ''}'),
            isThreeLine: incoming && c.respondBy != null,
            trailing: incoming ? const Icon(Icons.notifications_active, color: AppTheme.emergency) : StatusChip(c.status),
            onTap: onTap,
          ),
        ),
      );
}
