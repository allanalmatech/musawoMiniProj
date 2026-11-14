import 'package:flutter/material.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:go_router/go_router.dart';

import '../../core/l10n/strings.dart';
import '../../core/utils/format.dart';
import '../../core/widgets/common.dart';
import 'student_home_screen.dart';

class CaseHistoryScreen extends ConsumerWidget {
  const CaseHistoryScreen({super.key});

  @override
  Widget build(BuildContext context, WidgetRef ref) {
    final cases = ref.watch(myCasesProvider);
    return Scaffold(
      appBar: AppBar(title: const Text(S.caseHistory)),
      body: cases.when(
        loading: () => const LoadingView(),
        error: (e, _) => ErrorView(message: '$e', onRetry: () => ref.invalidate(myCasesProvider)),
        data: (page) => page.items.isEmpty
            ? const EmptyView(message: S.noCases, icon: Icons.history)
            : RefreshIndicator(
                onRefresh: () async => ref.invalidate(myCasesProvider),
                child: ListView.separated(
                  padding: const EdgeInsets.all(16),
                  itemCount: page.items.length,
                  separatorBuilder: (_, __) => const SizedBox(height: 8),
                  itemBuilder: (_, i) {
                    final c = page.items[i];
                    return Card(
                      child: ListTile(
                        title: Text('${c.category} - ${c.caseRef}'),
                        subtitle: Text('${formatDateTime(c.createdAt)}${c.facility != null ? '\n${c.facility}' : ''}'),
                        isThreeLine: c.facility != null,
                        leading: SeverityChip(c.severity),
                        trailing: StatusChip(c.status),
                        onTap: () => context.push('/student/case/${c.id}'),
                      ),
                    );
                  },
                ),
              ),
      ),
    );
  }
}
