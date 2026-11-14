import 'dart:async';

import 'package:flutter/material.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:go_router/go_router.dart';

import '../../core/api/musawo_api.dart';
import '../../core/l10n/strings.dart';
import '../auth/auth_controller.dart';

/// Unread notification count, refreshed every minute and after pushes.
final unreadCountProvider = StreamProvider.autoDispose<int>((ref) async* {
  final api = ref.read(apiProvider);
  while (true) {
    try {
      yield await api.unreadCount();
    } catch (_) {}
    await Future<void>.delayed(const Duration(seconds: 60));
  }
});

/// App-bar actions shared by the student and clinician shells:
/// notifications (with unread badge) and a menu with profile, mode switch and sign-out.
List<Widget> appBarActions(BuildContext context, WidgetRef ref) {
  final auth = ref.watch(authControllerProvider);
  final unread = ref.watch(unreadCountProvider).valueOrNull ?? 0;
  final user = auth.user;
  return [
    IconButton(
      tooltip: S.notifications,
      onPressed: () => context.push('/notifications'),
      icon: Badge(isLabelVisible: unread > 0, label: Text(unread > 99 ? '99+' : '$unread'), child: const Icon(Icons.notifications_outlined)),
    ),
    PopupMenuButton<String>(
      onSelected: (v) async {
        final notifier = ref.read(authControllerProvider.notifier);
        switch (v) {
          case 'profile':
            context.push('/profile');
          case 'student':
            await notifier.switchMode(AppMode.student);
            if (context.mounted) context.go('/student');
          case 'doctor':
            await notifier.switchMode(AppMode.doctor);
            if (context.mounted) context.go('/doctor');
          case 'logout':
            await notifier.logout();
        }
      },
      itemBuilder: (_) => [
        const PopupMenuItem(value: 'profile', child: ListTile(leading: Icon(Icons.person_outline), title: Text(S.profile))),
        if (user != null && user.hasBothRoles && auth.mode == AppMode.doctor)
          const PopupMenuItem(value: 'student', child: ListTile(leading: Icon(Icons.school_outlined), title: Text(S.switchToStudent))),
        if (user != null && user.hasBothRoles && auth.mode == AppMode.student)
          const PopupMenuItem(value: 'doctor', child: ListTile(leading: Icon(Icons.medical_services_outlined), title: Text(S.switchToDoctor))),
        const PopupMenuItem(value: 'logout', child: ListTile(leading: Icon(Icons.logout), title: Text(S.signOut))),
      ],
    ),
  ];
}
