import 'package:flutter/material.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:go_router/go_router.dart';

import '../../core/api/api_exception.dart';
import '../../core/l10n/strings.dart';
import '../../core/theme/app_theme.dart';
import '../../core/widgets/common.dart';
import '../student/offline_report.dart';
import 'auth_controller.dart';

class LoginScreen extends ConsumerStatefulWidget {
  const LoginScreen({super.key});

  @override
  ConsumerState<LoginScreen> createState() => _LoginScreenState();
}

class _LoginScreenState extends ConsumerState<LoginScreen> {
  final _form = GlobalKey<FormState>();
  final _email = TextEditingController();
  final _password = TextEditingController();
  bool _busy = false;
  bool _obscure = true;
  String? _error;

  @override
  void dispose() {
    _email.dispose();
    _password.dispose();
    super.dispose();
  }

  Future<void> _submit() async {
    if (!_form.currentState!.validate()) return;
    setState(() {
      _busy = true;
      _error = null;
    });
    try {
      await ref.read(authControllerProvider.notifier).login(_email.text, _password.text);
    } on ApiException catch (e) {
      setState(() => _error = e.message);
    } finally {
      if (mounted) setState(() => _busy = false);
    }
  }

  @override
  Widget build(BuildContext context) {
    final message = ref.watch(authControllerProvider).message;
    return Scaffold(
      body: Column(children: [
        const OfflineBanner(),
        Expanded(
          child: SafeArea(
            child: Center(
              child: SingleChildScrollView(
                padding: const EdgeInsets.all(24),
                child: ConstrainedBox(
                  constraints: const BoxConstraints(maxWidth: 440),
                  child: Form(
                    key: _form,
                    child: Column(crossAxisAlignment: CrossAxisAlignment.stretch, children: [
                      const Icon(Icons.local_hospital, size: 64, color: AppTheme.teal),
                      const SizedBox(height: 8),
                      Text(S.appName, textAlign: TextAlign.center, style: Theme.of(context).textTheme.headlineMedium?.copyWith(fontWeight: FontWeight.w800, color: AppTheme.tealDark)),
                      const Text(S.tagline, textAlign: TextAlign.center),
                      const SizedBox(height: 28),
                      if (message != null || _error != null)
                        Padding(
                          padding: const EdgeInsets.only(bottom: 16),
                          child: Text(_error ?? message!, style: const TextStyle(color: AppTheme.emergency, fontWeight: FontWeight.w600)),
                        ),
                      TextFormField(
                        key: const Key('login_email'),
                        controller: _email,
                        keyboardType: TextInputType.emailAddress,
                        autofillHints: const [AutofillHints.email],
                        decoration: const InputDecoration(labelText: S.email, prefixIcon: Icon(Icons.email_outlined)),
                        validator: (v) => v == null || !v.contains('@') ? 'Enter your email address.' : null,
                      ),
                      const SizedBox(height: 14),
                      TextFormField(
                        key: const Key('login_password'),
                        controller: _password,
                        obscureText: _obscure,
                        autofillHints: const [AutofillHints.password],
                        decoration: InputDecoration(
                          labelText: S.password,
                          prefixIcon: const Icon(Icons.lock_outline),
                          suffixIcon: IconButton(icon: Icon(_obscure ? Icons.visibility : Icons.visibility_off), onPressed: () => setState(() => _obscure = !_obscure)),
                        ),
                        validator: (v) => v == null || v.isEmpty ? 'Enter your password.' : null,
                        onFieldSubmitted: (_) => _submit(),
                      ),
                      const SizedBox(height: 20),
                      FilledButton(key: const Key('login_submit'), onPressed: _busy ? null : _submit, child: Text(_busy ? S.loading : S.signIn)),
                      TextButton(onPressed: () => context.push('/forgot-password'), child: const Text(S.forgotPassword)),
                      const Divider(height: 32),
                      OutlinedButton(onPressed: () => context.push('/register/student'), child: const Text(S.createStudentAccount)),
                      const SizedBox(height: 10),
                      OutlinedButton(onPressed: () => context.push('/register/doctor'), child: const Text(S.signUpAsClinician)),
                      const SizedBox(height: 24),
                      // Emergencies must never wait for a sign-in.
                      const OfflineEmergencyCard(),
                    ]),
                  ),
                ),
              ),
            ),
          ),
        ),
      ]),
    );
  }
}
