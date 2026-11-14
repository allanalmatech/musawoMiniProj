import 'package:flutter/material.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';

import '../../core/api/api_exception.dart';
import '../../core/api/musawo_api.dart';
import '../../core/l10n/strings.dart';
import '../../core/widgets/common.dart';
import 'form_helpers.dart';

/// Sends a reset link by email. The link opens the reset page of the web dashboard,
/// which works for app users too.
class ForgotPasswordScreen extends ConsumerStatefulWidget {
  const ForgotPasswordScreen({super.key});

  @override
  ConsumerState<ForgotPasswordScreen> createState() => _ForgotPasswordScreenState();
}

class _ForgotPasswordScreenState extends ConsumerState<ForgotPasswordScreen> {
  final _email = TextEditingController();
  final _form = GlobalKey<FormState>();
  bool _sent = false;
  bool _busy = false;

  @override
  void dispose() {
    _email.dispose();
    super.dispose();
  }

  Future<void> _submit() async {
    if (!_form.currentState!.validate()) return;
    setState(() => _busy = true);
    try {
      await ref.read(apiProvider).forgotPassword(_email.text.trim());
      setState(() => _sent = true);
    } on ApiException catch (e) {
      if (mounted) showSnack(context, e.message, error: true);
    } finally {
      if (mounted) setState(() => _busy = false);
    }
  }

  @override
  Widget build(BuildContext context) => Scaffold(
        appBar: AppBar(title: const Text(S.forgotPassword)),
        body: Padding(
          padding: const EdgeInsets.all(20),
          child: _sent
              ? const Text(S.resetSent, style: TextStyle(fontSize: 16))
              : Form(
                  key: _form,
                  child: Column(crossAxisAlignment: CrossAxisAlignment.stretch, children: [
                    field(_email, S.email, null, keyboard: TextInputType.emailAddress, validator: emailValidator),
                    FilledButton(onPressed: _busy ? null : _submit, child: const Text(S.sendResetLink)),
                  ]),
                ),
        ),
      );
}
