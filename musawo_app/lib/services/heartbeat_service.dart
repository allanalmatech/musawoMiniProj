import 'dart:async';

import 'package:flutter/widgets.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';

import '../core/api/musawo_api.dart';
import '../features/auth/auth_controller.dart';

/// Tells the server the app is alive: every 10 minutes while the app is in the
/// foreground and immediately when it is resumed. For clinicians this keeps
/// "available" / "on call" from expiring to "unknown".
class HeartbeatService with WidgetsBindingObserver {
  HeartbeatService(this.ref);
  final Ref ref;
  Timer? _timer;
  static const interval = Duration(minutes: 10);

  void start() {
    stop();
    WidgetsBinding.instance.addObserver(this);
    beat();
    _timer = Timer.periodic(interval, (_) => beat());
  }

  void stop() {
    _timer?.cancel();
    _timer = null;
    WidgetsBinding.instance.removeObserver(this);
  }

  Future<void> beat() async {
    if (ref.read(authControllerProvider).status != AuthStatus.signedIn) return;
    try {
      await ref.read(apiProvider).heartbeat();
    } catch (_) {
      // Offline: the next beat will try again.
    }
  }

  @override
  void didChangeAppLifecycleState(AppLifecycleState state) {
    if (state == AppLifecycleState.resumed) {
      beat();
      _timer?.cancel();
      _timer = Timer.periodic(interval, (_) => beat());
    } else if (state == AppLifecycleState.paused) {
      _timer?.cancel();
    }
  }
}

final heartbeatServiceProvider = Provider<HeartbeatService>((ref) {
  final service = HeartbeatService(ref);
  ref.onDispose(service.stop);
  return service;
});
