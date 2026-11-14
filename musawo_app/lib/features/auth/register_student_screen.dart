import 'package:flutter/material.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';

import '../../core/api/api_exception.dart';
import '../../core/l10n/strings.dart';
import '../../core/widgets/common.dart';
import 'auth_controller.dart';
import 'form_helpers.dart';

class RegisterStudentScreen extends ConsumerStatefulWidget {
  const RegisterStudentScreen({super.key});

  @override
  ConsumerState<RegisterStudentScreen> createState() => _RegisterStudentScreenState();
}

class _RegisterStudentScreenState extends ConsumerState<RegisterStudentScreen> {
  final _form = GlobalKey<FormState>();
  final _c = {for (final k in ['full_name', 'email', 'phone', 'student_reg_no', 'emergency_contact_name', 'emergency_contact_phone', 'password', 'password2']) k: TextEditingController()};
  bool _consent = false;
  bool _busy = false;
  Map<String, String> _serverErrors = {};

  @override
  void dispose() {
    for (final c in _c.values) {
      c.dispose();
    }
    super.dispose();
  }

  Future<void> _submit() async {
    setState(() => _serverErrors = {});
    if (!_form.currentState!.validate()) return;
    if (!_consent) {
      showSnack(context, 'Accept the privacy notice to continue.', error: true);
      return;
    }
    setState(() => _busy = true);
    try {
      await ref.read(authControllerProvider.notifier).registerStudent({
        'full_name': _c['full_name']!.text.trim(),
        'email': _c['email']!.text.trim(),
        'phone': _c['phone']!.text.trim(),
        'password': _c['password']!.text,
        'student_reg_no': _c['student_reg_no']!.text.trim(),
        'emergency_contact_name': _c['emergency_contact_name']!.text.trim(),
        'emergency_contact_phone': _c['emergency_contact_phone']!.text.trim(),
        'consent': true,
      });
    } on ApiException catch (e) {
      setState(() => _serverErrors = e.fields);
      if (mounted) showSnack(context, e.message, error: true);
    } finally {
      if (mounted) setState(() => _busy = false);
    }
  }

  @override
  Widget build(BuildContext context) {
    return Scaffold(
      appBar: AppBar(title: const Text(S.registerStudent)),
      body: Form(
        key: _form,
        child: ListView(padding: const EdgeInsets.all(20), children: [
          field(_c['full_name']!, S.fullName, _serverErrors['full_name'], validator: requiredMin(3)),
          field(_c['email']!, S.email, _serverErrors['email'], keyboard: TextInputType.emailAddress, validator: emailValidator),
          field(_c['phone']!, S.phone, _serverErrors['phone'], keyboard: TextInputType.phone, hint: '07XX XXX XXX', validator: phoneValidator),
          field(_c['student_reg_no']!, S.regNo, _serverErrors['student_reg_no'], hint: 'e.g. 2023/BSE/151/PS'),
          field(_c['emergency_contact_name']!, S.emergencyContactName, _serverErrors['emergency_contact_name']),
          field(_c['emergency_contact_phone']!, S.emergencyContactPhone, _serverErrors['emergency_contact_phone'], keyboard: TextInputType.phone, validator: optionalPhone),
          field(_c['password']!, S.password, _serverErrors['password'], obscure: true, validator: passwordValidator),
          field(_c['password2']!, S.repeatPassword, null, obscure: true, validator: (v) => v != _c['password']!.text ? 'The passwords do not match.' : null),
          Card(
            child: Padding(
              padding: const EdgeInsets.all(14),
              child: Column(crossAxisAlignment: CrossAxisAlignment.start, children: [
                Text(S.privacyTitle, style: Theme.of(context).textTheme.titleMedium?.copyWith(fontWeight: FontWeight.bold)),
                const SizedBox(height: 6),
                const Text(S.privacyNotice),
                CheckboxListTile(
                  key: const Key('consent_checkbox'),
                  contentPadding: EdgeInsets.zero,
                  value: _consent,
                  onChanged: (v) => setState(() => _consent = v ?? false),
                  title: const Text(S.privacyConsent),
                  controlAffinity: ListTileControlAffinity.leading,
                ),
                if (_serverErrors['consent'] != null) Text(_serverErrors['consent']!, style: const TextStyle(color: Colors.red)),
              ]),
            ),
          ),
          const SizedBox(height: 20),
          FilledButton(onPressed: _busy ? null : _submit, child: Text(_busy ? S.loading : S.createStudentAccount)),
        ]),
      ),
    );
  }
}
