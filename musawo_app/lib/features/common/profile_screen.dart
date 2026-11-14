import 'package:flutter/material.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:go_router/go_router.dart';

import '../../core/api/api_exception.dart';
import '../../core/api/musawo_api.dart';
import '../../core/l10n/strings.dart';
import '../../core/utils/format.dart';
import '../../core/widgets/common.dart';
import '../auth/auth_controller.dart';
import '../auth/form_helpers.dart';

/// Own profile: name, phone, (students) registration number and emergency contact,
/// clinician details, password change, role switch and sign-out.
class ProfileScreen extends ConsumerStatefulWidget {
  const ProfileScreen({super.key});

  @override
  ConsumerState<ProfileScreen> createState() => _ProfileScreenState();
}

class _ProfileScreenState extends ConsumerState<ProfileScreen> {
  final _form = GlobalKey<FormState>();
  late final Map<String, TextEditingController> _c;
  Map<String, String> _errors = {};
  bool _busy = false;

  @override
  void initState() {
    super.initState();
    final u = ref.read(authControllerProvider).user!;
    _c = {
      'full_name': TextEditingController(text: u.fullName),
      'phone': TextEditingController(text: u.phone),
      'student_reg_no': TextEditingController(text: u.student?.regNo ?? ''),
      'emergency_contact_name': TextEditingController(text: u.student?.emergencyContactName ?? ''),
      'emergency_contact_phone': TextEditingController(text: u.student?.emergencyContactPhone ?? ''),
    };
  }

  @override
  void dispose() {
    for (final c in _c.values) {
      c.dispose();
    }
    super.dispose();
  }

  Future<void> _save() async {
    setState(() => _errors = {});
    if (!_form.currentState!.validate()) return;
    setState(() => _busy = true);
    try {
      final user = await ref.read(apiProvider).updateMe({for (final e in _c.entries) e.key: e.value.text.trim()});
      ref.read(authControllerProvider.notifier).updateUser(user);
      if (mounted) showSnack(context, 'Saved.');
    } on ApiException catch (e) {
      setState(() => _errors = e.fields);
      if (mounted) showSnack(context, e.message, error: true);
    } finally {
      if (mounted) setState(() => _busy = false);
    }
  }

  @override
  Widget build(BuildContext context) {
    final auth = ref.watch(authControllerProvider);
    final user = auth.user!;
    final doctor = user.doctor;
    return Scaffold(
      appBar: AppBar(title: const Text(S.profile)),
      body: Form(
        key: _form,
        child: ListView(padding: const EdgeInsets.all(20), children: [
          Text(user.email, style: Theme.of(context).textTheme.titleMedium),
          Text(user.emailVerified ? 'Email confirmed' : 'Email not confirmed yet: check your inbox', style: Theme.of(context).textTheme.bodySmall),
          const SizedBox(height: 16),
          field(_c['full_name']!, S.fullName, _errors['full_name'], validator: requiredMin(3)),
          field(_c['phone']!, S.phone, _errors['phone'], keyboard: TextInputType.phone, validator: phoneValidator),
          if (user.isStudent) ...[
            field(_c['student_reg_no']!, S.regNo, _errors['student_reg_no']),
            field(_c['emergency_contact_name']!, S.emergencyContactName, _errors['emergency_contact_name']),
            field(_c['emergency_contact_phone']!, S.emergencyContactPhone, _errors['emergency_contact_phone'], keyboard: TextInputType.phone, validator: optionalPhone),
          ],
          FilledButton(onPressed: _busy ? null : _save, child: const Text(S.save)),
          if (doctor != null) ...[
            const SectionTitle('Clinician'),
            Card(
              child: Column(children: [
                ListTile(title: const Text(S.facility), subtitle: Text(doctor.facilityName)),
                ListTile(title: const Text(S.cadre), subtitle: Text(humanize(doctor.cadre))),
                ListTile(title: const Text(S.specialty), subtitle: Text(doctor.specialtyName)),
                ListTile(title: const Text(S.licenceNumber), subtitle: Text('${doctor.licenceNumber} ${doctor.licensingCouncil ?? ''}')),
                ListTile(title: const Text('Verification'), subtitle: Text(humanize(doctor.verificationStatus))),
              ]),
            ),
          ],
          const SectionTitle('Account'),
          if (user.hasBothRoles)
            OutlinedButton.icon(
              onPressed: () async {
                final next = auth.mode == AppMode.doctor ? AppMode.student : AppMode.doctor;
                await ref.read(authControllerProvider.notifier).switchMode(next);
                if (context.mounted) context.go(next == AppMode.doctor ? '/doctor' : '/student');
              },
              icon: const Icon(Icons.swap_horiz),
              label: Text(auth.mode == AppMode.doctor ? S.switchToStudent : S.switchToDoctor),
            ),
          const SizedBox(height: 10),
          OutlinedButton.icon(onPressed: () => context.push('/change-password'), icon: const Icon(Icons.lock_outline), label: const Text(S.changePassword)),
          const SizedBox(height: 10),
          OutlinedButton.icon(onPressed: () => ref.read(authControllerProvider.notifier).logout(), icon: const Icon(Icons.logout), label: const Text(S.signOut)),
          const SectionTitle(S.privacyTitle),
          const Text(S.privacyNotice),
        ]),
      ),
    );
  }
}
