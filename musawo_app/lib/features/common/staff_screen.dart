import 'package:flutter/material.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';

import '../../core/config/env.dart';
import '../../core/l10n/strings.dart';
import '../../core/utils/launcher.dart';
import '../auth/auth_controller.dart';

/// Administrators have no app mode: they use the web dashboard.
class StaffScreen extends ConsumerWidget {
  const StaffScreen({super.key});

  @override
  Widget build(BuildContext context, WidgetRef ref) => Scaffold(
        appBar: AppBar(title: const Text(S.appName)),
        body: Padding(
          padding: const EdgeInsets.all(24),
          child: Column(crossAxisAlignment: CrossAxisAlignment.stretch, children: [
            const Icon(Icons.dashboard_outlined, size: 64),
            const SizedBox(height: 16),
            const Text(S.staffUseDashboard, textAlign: TextAlign.center, style: TextStyle(fontSize: 16)),
            const SizedBox(height: 24),
            FilledButton(onPressed: () => Launcher.web('${Env.webBaseUrl}/dashboard/login.php'), child: const Text('Open the dashboard')),
            TextButton(onPressed: () => ref.read(authControllerProvider.notifier).logout(), child: const Text(S.signOut)),
          ]),
        ),
      );
}
