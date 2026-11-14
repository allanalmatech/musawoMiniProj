import 'package:flutter/material.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:go_router/go_router.dart';

import '../../core/api/musawo_api.dart';
import '../../core/l10n/strings.dart';
import '../../core/theme/app_theme.dart';
import '../../core/utils/format.dart';
import '../../core/widgets/common.dart';
import '../../models/emergency_case.dart';
import '../../models/paginated.dart';
import '../auth/auth_controller.dart';
import '../common/app_menu.dart';
import 'offline_report.dart';

final myCasesProvider = FutureProvider.autoDispose<Paginated<CaseSummary>>((ref) => ref.read(apiProvider).myCases());

class StudentHomeScreen extends ConsumerWidget {
  const StudentHomeScreen({super.key});

  @override
  Widget build(BuildContext context, WidgetRef ref) {
    final user = ref.watch(authControllerProvider).user;
    final cases = ref.watch(myCasesProvider);
    final open = cases.valueOrNull?.items.where((c) => c.isOpen).toList() ?? const <CaseSummary>[];
    return Scaffold(
      appBar: AppBar(title: const Text(S.appName), actions: appBarActions(context, ref)),
      body: Column(children: [
        const OfflineBanner(),
        Expanded(
          child: RefreshIndicator(
            onRefresh: () async => ref.invalidate(myCasesProvider),
            child: ListView(padding: const EdgeInsets.all(16), children: [
              Text('Hello ${user?.fullName.split(' ').first ?? ''}', style: Theme.of(context).textTheme.titleLarge),
              const SizedBox(height: 16),
              Semantics(
                button: true,
                label: 'Report an emergency',
                child: Material(
                  color: AppTheme.emergency,
                  borderRadius: BorderRadius.circular(24),
                  elevation: 4,
                  child: InkWell(
                    key: const Key('report_emergency_button'),
                    borderRadius: BorderRadius.circular(24),
                    onTap: () => context.push('/student/report'),
                    child: const Padding(
                      padding: EdgeInsets.symmetric(vertical: 40, horizontal: 16),
                      child: Column(children: [
                        Icon(Icons.emergency, color: Colors.white, size: 72),
                        SizedBox(height: 10),
                        Text(S.reportEmergency, textAlign: TextAlign.center, style: TextStyle(color: Colors.white, fontSize: 28, fontWeight: FontWeight.w900, letterSpacing: 1)),
                        Text(S.reportEmergencySub, style: TextStyle(color: Colors.white, fontSize: 16)),
                      ]),
                    ),
                  ),
                ),
              ),
              if (open.isNotEmpty) ...[
                const SectionTitle('Open case'),
                for (final c in open)
                  Card(
                    child: ListTile(
                      leading: const Icon(Icons.emergency_outlined, color: AppTheme.emergency),
                      title: Text('${c.caseRef} - ${c.category}'),
                      subtitle: Text(humanize(c.status == 'unassigned_alert' ? 'no clinician yet' : c.status)),
                      trailing: const Icon(Icons.chevron_right),
                      onTap: () => context.push('/student/case/${c.id}'),
                    ),
                  ),
              ],
              const SizedBox(height: 16),
              Row(children: [
                Expanded(child: _Tile(icon: Icons.map_outlined, label: S.facilitiesMap, onTap: () => context.push('/student/map'))),
                const SizedBox(width: 12),
                Expanded(child: _Tile(icon: Icons.history, label: S.caseHistory, onTap: () => context.push('/student/history'))),
              ]),
              const SizedBox(height: 20),
              const OfflineEmergencyCard(),
            ]),
          ),
        ),
      ]),
    );
  }
}

class _Tile extends StatelessWidget {
  const _Tile({required this.icon, required this.label, required this.onTap});
  final IconData icon;
  final String label;
  final VoidCallback onTap;

  @override
  Widget build(BuildContext context) => Card(
        child: InkWell(
          borderRadius: BorderRadius.circular(14),
          onTap: onTap,
          child: Padding(
            padding: const EdgeInsets.symmetric(vertical: 22),
            child: Column(children: [Icon(icon, size: 36, color: AppTheme.teal), const SizedBox(height: 8), Text(label, textAlign: TextAlign.center, style: const TextStyle(fontWeight: FontWeight.w600))]),
          ),
        ),
      );
}
