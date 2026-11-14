import 'package:flutter/material.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:go_router/go_router.dart';

import '../../core/api/musawo_api.dart';
import '../../core/l10n/strings.dart';
import '../../core/theme/app_theme.dart';
import '../../core/utils/format.dart';
import '../../core/widgets/common.dart';
import '../../models/notification_item.dart';
import '../../models/paginated.dart';
import '../../services/push_service.dart';
import '../auth/auth_controller.dart';
import '../common/app_menu.dart';

final inboxProvider = FutureProvider.autoDispose<Paginated<NotificationItem>>((ref) => ref.read(apiProvider).notifications());

/// The in-app inbox: the same notifications the dashboard shows. Opening one marks it read.
class InboxScreen extends ConsumerWidget {
  const InboxScreen({super.key});

  IconData _icon(String type) => switch (type) {
        'case_new' => Icons.emergency,
        'case_escalated' => Icons.trending_up,
        'unassigned_alert' => Icons.warning_amber,
        'case_assigned' => Icons.check_circle,
        'case_cancelled' => Icons.cancel_outlined,
        'doctor_verified' => Icons.verified,
        'doctor_rejected' => Icons.gpp_bad_outlined,
        'availability_expiry_warning' => Icons.timer_outlined,
        _ => Icons.notifications_outlined,
      };

  @override
  Widget build(BuildContext context, WidgetRef ref) {
    final inbox = ref.watch(inboxProvider);
    return Scaffold(
      appBar: AppBar(title: const Text(S.notifications), actions: [
        TextButton(
          style: TextButton.styleFrom(foregroundColor: Colors.white),
          onPressed: () async {
            await ref.read(apiProvider).markAllRead();
            ref.invalidate(inboxProvider);
            ref.invalidate(unreadCountProvider);
          },
          child: const Text(S.markAllRead),
        ),
      ]),
      body: inbox.when(
        loading: () => const LoadingView(),
        error: (e, _) => ErrorView(message: '$e', onRetry: () => ref.invalidate(inboxProvider)),
        data: (p) => p.items.isEmpty
            ? const EmptyView(message: S.noNotifications, icon: Icons.notifications_none)
            : RefreshIndicator(
                onRefresh: () async => ref.invalidate(inboxProvider),
                child: ListView.separated(
                  itemCount: p.items.length,
                  separatorBuilder: (_, __) => const Divider(height: 1),
                  itemBuilder: (_, i) {
                    final n = p.items[i];
                    return ListTile(
                      tileColor: n.read ? null : const Color(0xFFE6F4F1),
                      leading: Icon(_icon(n.type), color: n.type == 'case_new' || n.type == 'unassigned_alert' ? AppTheme.emergency : AppTheme.teal),
                      title: Text(n.title, style: TextStyle(fontWeight: n.read ? FontWeight.normal : FontWeight.bold)),
                      subtitle: Text('${n.body}\n${timeAgo(n.createdAt)}'),
                      isThreeLine: true,
                      onTap: () async {
                        if (!n.read) {
                          await ref.read(apiProvider).markRead(n.id);
                          ref.invalidate(unreadCountProvider);
                          ref.invalidate(inboxProvider);
                        }
                        if (!context.mounted) return;
                        final route = deepLinkFor({...n.data, 'type': n.type, if (n.caseId != null) 'case_id': n.caseId}, ref.read(authControllerProvider).mode);
                        if (route != '/notifications') context.push(route);
                      },
                    );
                  },
                ),
              ),
      ),
    );
  }
}
