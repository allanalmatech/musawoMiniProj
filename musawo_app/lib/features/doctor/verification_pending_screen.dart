import 'package:flutter/material.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:go_router/go_router.dart';

import '../../core/l10n/strings.dart';
import '../../core/theme/app_theme.dart';
import '../../core/utils/format.dart';
import '../auth/auth_controller.dart';

/// Shown to clinicians who are not verified: only this status and their profile are available.
class VerificationPendingScreen extends ConsumerWidget {
  const VerificationPendingScreen({super.key});

  @override
  Widget build(BuildContext context, WidgetRef ref) {
    final user = ref.watch(authControllerProvider).user!;
    final doctor = user.doctor!;
    final status = doctor.verificationStatus;
    final title = status == 'rejected' ? S.rejectedTitle : (status == 'suspended' ? S.suspendedTitle : S.pendingVerificationTitle);
    return Scaffold(
      appBar: AppBar(title: const Text(S.appName), actions: [
        IconButton(icon: const Icon(Icons.person_outline), tooltip: S.profile, onPressed: () => context.push('/profile')),
      ]),
      body: ListView(padding: const EdgeInsets.all(24), children: [
        Icon(status == 'pending_verification' ? Icons.hourglass_top : Icons.block, size: 72, color: status == 'pending_verification' ? AppTheme.urgent : AppTheme.emergency),
        const SizedBox(height: 16),
        Text(title, textAlign: TextAlign.center, style: Theme.of(context).textTheme.headlineSmall?.copyWith(fontWeight: FontWeight.bold)),
        const SizedBox(height: 12),
        Text(status == 'pending_verification' ? S.pendingVerificationBody : 'Contact the administrator of ${doctor.facilityName}.', textAlign: TextAlign.center, style: const TextStyle(fontSize: 16)),
        if (doctor.rejectionReason != null) Padding(padding: const EdgeInsets.only(top: 12), child: Text('Reason: ${doctor.rejectionReason}', textAlign: TextAlign.center)),
        const SizedBox(height: 20),
        Card(
          child: Column(children: [
            ListTile(title: const Text(S.facility), subtitle: Text(doctor.facilityName)),
            ListTile(title: const Text(S.cadre), subtitle: Text(humanize(doctor.cadre))),
            ListTile(title: const Text(S.licenceNumber), subtitle: Text('${doctor.licenceNumber} ${doctor.licensingCouncil ?? ''}')),
          ]),
        ),
        const SizedBox(height: 20),
        FilledButton.icon(onPressed: () => ref.read(authControllerProvider.notifier).refreshUser(), icon: const Icon(Icons.refresh), label: const Text(S.checkAgain)),
        const SizedBox(height: 8),
        if (user.isStudent)
          OutlinedButton(onPressed: () async {
            await ref.read(authControllerProvider.notifier).switchMode(AppMode.student);
            if (context.mounted) context.go('/student');
          }, child: const Text(S.switchToStudent)),
        TextButton(onPressed: () => ref.read(authControllerProvider.notifier).logout(), child: const Text(S.signOut)),
      ]),
    );
  }
}
