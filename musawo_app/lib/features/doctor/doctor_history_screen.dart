import 'package:flutter/material.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:go_router/go_router.dart';

import '../../core/api/musawo_api.dart';
import '../../core/utils/format.dart';
import '../../core/widgets/common.dart';
import '../../models/emergency_case.dart';
import '../../models/paginated.dart';

final _historyProvider = FutureProvider.autoDispose<Paginated<CaseSummary>>((ref) => ref.read(apiProvider).doctorHistory());

class DoctorHistoryScreen extends ConsumerWidget {
  const DoctorHistoryScreen({super.key});

  @override
  Widget build(BuildContext context, WidgetRef ref) {
    final history = ref.watch(_historyProvider);
    return Scaffold(
      appBar: AppBar(title: const Text('Case history')),
      body: history.when(
        loading: () => const LoadingView(),
        error: (e, _) => ErrorView(message: '$e', onRetry: () => ref.invalidate(_historyProvider)),
        data: (p) => p.items.isEmpty
            ? const EmptyView(message: 'No closed cases yet.', icon: Icons.history)
            : ListView.separated(
                padding: const EdgeInsets.all(16),
                itemCount: p.items.length,
                separatorBuilder: (_, __) => const SizedBox(height: 8),
                itemBuilder: (_, i) {
                  final c = p.items[i];
                  return Card(
                    child: ListTile(
                      leading: SeverityChip(c.severity),
                      title: Text(c.category),
                      subtitle: Text('${c.caseRef} - closed ${formatDateTime(c.closedAt)}'),
                      onTap: () => context.push('/doctor/case/${c.id}'),
                    ),
                  );
                },
              ),
      ),
    );
  }
}
