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
      backgroundColor: Colors.white,
      body: Column(children: [
        const OfflineBanner(),
        Expanded(
          child: SingleChildScrollView(
            child: Column(crossAxisAlignment: CrossAxisAlignment.stretch, children: [
              const _LoginHeader(),
              Transform.translate(
                // The form sheet overlaps the photo slightly, as in the Doop design.
                offset: const Offset(0, -28),
                child: Container(
                  decoration: const BoxDecoration(
                    color: Colors.white,
                    borderRadius: BorderRadius.vertical(top: Radius.circular(24)),
                  ),
                  padding: const EdgeInsets.fromLTRB(24, 26, 24, 0),
                  child: Center(
                    child: ConstrainedBox(
                      constraints: const BoxConstraints(maxWidth: 440),
                      child: Form(
                        key: _form,
                        child: Column(crossAxisAlignment: CrossAxisAlignment.stretch, children: [
                          Text(S.signIn, style: Theme.of(context).textTheme.titleLarge?.copyWith(fontWeight: FontWeight.w800)),
                          const SizedBox(height: 16),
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
                          const SizedBox(height: 12),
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
                          const SizedBox(height: 16),
                          FilledButton(
                            key: const Key('login_submit'),
                            style: FilledButton.styleFrom(minimumSize: const Size.fromHeight(52), shape: RoundedRectangleBorder(borderRadius: BorderRadius.circular(12))),
                            onPressed: _busy ? null : _submit,
                            child: Text(_busy ? S.loading : S.signIn, style: const TextStyle(fontSize: 16, fontWeight: FontWeight.w700)),
                          ),
                          TextButton(onPressed: () => context.push('/forgot-password'), child: const Text(S.forgotPassword)),
                          const SizedBox(height: 8),
                          Row(children: [
                            Expanded(
                              child: OutlinedButton.icon(
                                onPressed: () => context.push('/register/student'),
                                icon: const Icon(Icons.school_outlined, size: 18),
                                label: const Text(S.createStudentAccount, textAlign: TextAlign.center),
                              ),
                            ),
                            const SizedBox(width: 10),
                            Expanded(
                              child: OutlinedButton.icon(
                                onPressed: () => context.push('/register/doctor'),
                                icon: const Icon(Icons.badge_outlined, size: 18),
                                label: const Text(S.signUpAsClinician, textAlign: TextAlign.center),
                              ),
                            ),
                          ]),
                          const SizedBox(height: 20),
                          // Emergencies must never wait for a sign-in.
                          const OfflineEmergencyCard(),
                          const SizedBox(height: 24),
                        ]),
                      ),
                    ),
                  ),
                ),
              ),
            ]),
          ),
        ),
      ]),
    );
  }
}

/// Photo header: students on campus under a deep-teal gradient, with the Musawo mark.
/// Falls back to plain teal if assets/images/login_header.jpg has not been downloaded yet
/// (run `php cli/fetch_landing_images.php` in musawo-server).
class _LoginHeader extends StatelessWidget {
  const _LoginHeader();

  @override
  Widget build(BuildContext context) {
    final topInset = MediaQuery.of(context).padding.top;
    return SizedBox(
      height: 320 + topInset,
      child: Stack(fit: StackFit.expand, children: [
        Image.asset(
          'assets/images/login_header.jpg',
          fit: BoxFit.cover,
          alignment: const Alignment(0.2, -0.2),
          semanticLabel: 'University students studying together on the grass',
          errorBuilder: (_, __, ___) => const ColoredBox(color: AppTheme.tealDark),
        ),
        const DecoratedBox(
          decoration: BoxDecoration(
            gradient: LinearGradient(
              begin: Alignment.topCenter,
              end: Alignment.bottomCenter,
              colors: [Color(0x40093E3A), Color(0x8C093E3A), Color(0xF2093E3A)],
              stops: [0, 0.55, 1],
            ),
          ),
        ),
        Positioned(
          left: 24,
          right: 24,
          bottom: 52,
          child: Column(crossAxisAlignment: CrossAxisAlignment.start, children: [
            Row(children: [
              Container(
                width: 36,
                height: 36,
                decoration: BoxDecoration(color: Colors.white, borderRadius: BorderRadius.circular(9)),
                child: const Icon(Icons.local_hospital, color: AppTheme.teal, size: 24),
              ),
              const SizedBox(width: 10),
              const Text(S.appName, style: TextStyle(color: Colors.white, fontSize: 28, fontWeight: FontWeight.w800, letterSpacing: -0.5)),
            ]),
            const SizedBox(height: 8),
            const Text(S.tagline, style: TextStyle(color: Colors.white, fontSize: 15, height: 1.4)),
          ]),
        ),
      ]),
    );
  }
}
