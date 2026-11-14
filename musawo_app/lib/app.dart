import 'package:flutter/material.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';

import 'core/l10n/strings.dart';
import 'core/theme/app_theme.dart';
import 'features/auth/auth_controller.dart';
import 'router.dart';
import 'services/heartbeat_service.dart';
import 'services/push_service.dart';

class MusawoApp extends ConsumerStatefulWidget {
  const MusawoApp({super.key});

  @override
  ConsumerState<MusawoApp> createState() => _MusawoAppState();
}

class _MusawoAppState extends ConsumerState<MusawoApp> {
  late final PushService _push;

  @override
  void initState() {
    super.initState();
    _push = ref.read(pushServiceProvider);
    _push.pendingRoute.addListener(_openDeepLink);
  }

  /// Push or notification tap -> navigate once the user is signed in.
  void _openDeepLink() {
    final route = _push.pendingRoute.value;
    if (route == null) return;
    if (ref.read(authControllerProvider).status != AuthStatus.signedIn) return;
    _push.pendingRoute.value = null;
    ref.read(routerProvider).push(route);
  }

  @override
  void dispose() {
    _push.pendingRoute.removeListener(_openDeepLink);
    super.dispose();
  }

  @override
  Widget build(BuildContext context) {
    ref.listen<AuthState>(authControllerProvider, (previous, next) {
      final heartbeat = ref.read(heartbeatServiceProvider);
      if (next.status == AuthStatus.signedIn && previous?.status != AuthStatus.signedIn) {
        heartbeat.start();
        WidgetsBinding.instance.addPostFrameCallback((_) => _openDeepLink());
      } else if (next.status == AuthStatus.signedOut) {
        heartbeat.stop();
      }
    });
    return MaterialApp.router(
      title: S.appName,
      debugShowCheckedModeBanner: false,
      theme: AppTheme.light(),
      routerConfig: ref.watch(routerProvider),
      // Large fonts are supported; very large factors are capped so emergency layouts stay usable.
      builder: (context, child) {
        final media = MediaQuery.of(context);
        final scale = media.textScaler.clamp(maxScaleFactor: 1.6);
        return MediaQuery(data: media.copyWith(textScaler: scale), child: child ?? const SizedBox.shrink());
      },
    );
  }
}
