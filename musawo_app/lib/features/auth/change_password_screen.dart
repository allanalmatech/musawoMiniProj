import 'package:flutter/material.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:go_router/go_router.dart';

import '../../core/api/api_exception.dart';
import '../../core/api/musawo_api.dart';
import '../../core/l10n/strings.dart';
import '../../core/widgets/common.dart';
import 'auth_controller.dart';
import 'form_helpers.dart';

class ChangePasswordScreen extends ConsumerStatefulWidget {
  const ChangePasswordScreen({super.key});

  @override
  ConsumerState<ChangePasswordScreen> createState() => _ChangePasswordScreenState();
}

class _ChangePasswordScreenState extends ConsumerState<ChangePasswordScreen> {
  final _form = GlobalKey<FormState>();
  final _current = TextEditingController();
  final _next = TextEditingController();
  final _repeat = TextEditingController();
  Map<String, String> _errors = {};
  bool _busy = false;

  @override
  void dispose() {
    _current.dispose();
    _next.dispose();
    _repeat.dispose();
    super.dispose();
  }

  Future<void> _submit() async {
    setState(() => _errors = {});
    if (!_form.currentState!.validate()) return;
    setState(() => _busy = true);
    try {
      final user = await ref.read(apiProvider).changePassword(_current.text, _next.text);
      ref.read(authControllerProvider.notifier).updateUser(user);
      if (mounted) {
        showSnack(context, 'Your password was changed.');
        if (context.canPop()) context.pop();
      }
    } on ApiException catch (e) {
      setState(() => _errors = e.fields);
      if (mounted) showSnack(context, e.message, error: true);
    } finally {
      if (mounted) setState(() => _busy = false);
    }
  }

  @override
  Widget build(BuildContext context) {
    final forced = ref.watch(authControllerProvider).user?.mustChangePassword ?? false;
    return Scaffold(
      appBar: AppBar(title: const Text(S.changePassword), automaticallyImplyLeading: !forced),
      body: Form(
        key: _form,
        child: ListView(padding: const EdgeInsets.all(20), children: [
          if (forced) const Padding(padding: EdgeInsets.only(bottom: 16), child: Text(S.mustChangePassword, style: TextStyle(fontWeight: FontWeight.w600))),
          field(_current, S.currentPassword, _errors['current_password'], obscure: true, validator: (v) => v == null || v.isEmpty ? 'Enter your current password.' : null),
          field(_next, S.newPassword, _errors['new_password'], obscure: true, validator: passwordValidator),
          field(_repeat, S.repeatPassword, null, obscure: true, validator: (v) => v != _next.text ? 'The passwords do not match.' : null),
          FilledButton(onPressed: _busy ? null : _submit, child: const Text(S.save)),
          if (forced) TextButton(onPressed: () => ref.read(authControllerProvider.notifier).logout(), child: const Text(S.signOut)),
        ]),
      ),
    );
  }
}
