import 'package:flutter/foundation.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';

import '../../core/api/api_exception.dart';
import '../../core/api/musawo_api.dart';
import '../../core/api/providers.dart';
import '../../models/user.dart';
import '../../services/push_service.dart';

enum AuthStatus { unknown, signedOut, signedIn }

/// Which side of the app is shown: the student or the clinician shell.
enum AppMode { student, doctor }

@immutable
class AuthState {
  const AuthState({this.status = AuthStatus.unknown, this.user, this.mode = AppMode.student, this.message});
  final AuthStatus status;
  final AppUser? user;
  final AppMode mode;
  final String? message;

  AuthState copyWith({AuthStatus? status, AppUser? user, AppMode? mode, String? message, bool clearUser = false}) => AuthState(
        status: status ?? this.status,
        user: clearUser ? null : (user ?? this.user),
        mode: mode ?? this.mode,
        message: message,
      );
}

class AuthController extends Notifier<AuthState> {
  MusawoApi get _api => ref.read(apiProvider);

  @override
  AuthState build() {
    ref.read(apiClientProvider).onSessionExpired = () {
      if (state.status == AuthStatus.signedIn) {
        state = const AuthState(status: AuthStatus.signedOut, message: 'Your session has ended. Please sign in again.');
      }
    };
    Future.microtask(_restore);
    return const AuthState();
  }

  /// On start-up: a stored refresh token means the user stays signed in.
  Future<void> _restore() async {
    final storage = ref.read(tokenStorageProvider);
    final refresh = await storage.refreshToken;
    if (refresh == null || refresh.isEmpty) {
      state = const AuthState(status: AuthStatus.signedOut);
      return;
    }
    try {
      final user = await _api.me();
      await _signedIn(user);
    } on ApiException catch (e) {
      if (e.isNetwork) {
        // Offline at start-up: keep the session; screens retry when the network returns.
        state = const AuthState(status: AuthStatus.signedOut, message: 'No internet connection. Sign in again when you are online, or use the SMS option.');
      } else {
        await storage.clear();
        state = const AuthState(status: AuthStatus.signedOut);
      }
    }
  }

  Future<void> _signedIn(AppUser user) async {
    final storage = ref.read(tokenStorageProvider);
    final saved = await storage.activeRole;
    AppMode mode;
    if (user.hasBothRoles) {
      mode = saved == 'doctor' ? AppMode.doctor : AppMode.student;
    } else {
      mode = user.isDoctor ? AppMode.doctor : AppMode.student;
    }
    state = AuthState(status: AuthStatus.signedIn, user: user, mode: mode);
    ref.read(pushServiceProvider).registerToken();
  }

  Future<void> login(String email, String password) async {
    final (_, user) = await _api.login(email.trim(), password);
    await _signedIn(user);
  }

  Future<void> registerStudent(Map<String, dynamic> body) async {
    final (_, user) = await _api.registerStudent(body);
    await _signedIn(user);
  }

  Future<void> registerDoctor(Map<String, dynamic> fields, {String? filePath, String? fileName}) async {
    final (_, user) = await _api.registerDoctor(fields, filePath: filePath, fileName: fileName);
    await _signedIn(user);
  }

  /// Reload the profile (verification status, availability...).
  Future<void> refreshUser() async {
    if (state.status != AuthStatus.signedIn) return;
    try {
      final user = await _api.me();
      state = state.copyWith(user: user);
    } on ApiException catch (_) {}
  }

  void updateUser(AppUser user) => state = state.copyWith(user: user);

  Future<void> switchMode(AppMode mode) async {
    await ref.read(tokenStorageProvider).saveActiveRole(mode == AppMode.doctor ? 'doctor' : 'student');
    state = state.copyWith(mode: mode);
  }

  Future<void> logout() async {
    final push = ref.read(pushServiceProvider);
    final token = await push.currentToken();
    try {
      await _api.logout(fcmToken: token);
    } catch (_) {
      await ref.read(tokenStorageProvider).clear();
    }
    state = const AuthState(status: AuthStatus.signedOut);
  }
}

final authControllerProvider = NotifierProvider<AuthController, AuthState>(AuthController.new);
