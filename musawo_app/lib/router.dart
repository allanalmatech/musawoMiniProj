import 'package:flutter/material.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:go_router/go_router.dart';

import 'features/auth/auth_controller.dart';
import 'features/auth/change_password_screen.dart';
import 'features/auth/forgot_password_screen.dart';
import 'features/auth/login_screen.dart';
import 'features/auth/register_doctor_screen.dart';
import 'features/auth/register_student_screen.dart';
import 'features/common/profile_screen.dart';
import 'features/common/splash_screen.dart';
import 'features/common/staff_screen.dart';
import 'features/doctor/active_case_screen.dart';
import 'features/doctor/doctor_history_screen.dart';
import 'features/doctor/doctor_home_screen.dart';
import 'features/doctor/incoming_case_screen.dart';
import 'features/doctor/shifts_screen.dart';
import 'features/doctor/verification_pending_screen.dart';
import 'features/notifications/inbox_screen.dart';
import 'features/student/case_history_screen.dart';
import 'features/student/case_tracking_screen.dart';
import 'features/student/facilities_map_screen.dart';
import 'features/student/report_emergency_screen.dart';
import 'features/student/student_home_screen.dart';

/// Re-runs the router's redirect whenever the auth state changes.
class _AuthListenable extends ChangeNotifier {
  _AuthListenable(Ref ref) {
    ref.listen<AuthState>(authControllerProvider, (_, __) => notifyListeners());
  }
}

const _publicPaths = ['/login', '/register/student', '/register/doctor', '/forgot-password'];

/// Role-based routing: students to the student shell, verified clinicians to the
/// clinician shell, unverified clinicians only to the status screen and profile.
String? authRedirect(AuthState auth, String location) {
  final isPublic = _publicPaths.contains(location);
  if (auth.status == AuthStatus.unknown) {
    return location == '/splash' ? null : '/splash';
  }
  if (auth.status == AuthStatus.signedOut) {
    return isPublic ? null : '/login';
  }
  final user = auth.user!;
  if (user.mustChangePassword) {
    return location == '/change-password' ? null : '/change-password';
  }
  if (!user.isStudent && !user.isDoctor) {
    return location == '/staff' ? null : '/staff';
  }
  final home = auth.mode == AppMode.doctor ? '/doctor' : '/student';
  if (isPublic || location == '/splash' || location == '/' || location == '/staff' || location == '/change-password') {
    return home;
  }
  if (location.startsWith('/doctor')) {
    if (!user.isDoctor) return '/student';
    if (!user.doctor!.isVerified) {
      return location == '/doctor/pending' ? null : '/doctor/pending';
    }
    if (location == '/doctor/pending') return '/doctor';
  }
  if (location.startsWith('/student') && !user.isStudent) {
    return '/doctor';
  }
  return null;
}

final routerProvider = Provider<GoRouter>((ref) {
  final listenable = _AuthListenable(ref);
  int id(GoRouterState s) => int.tryParse(s.pathParameters['id'] ?? '') ?? 0;
  return GoRouter(
    initialLocation: '/splash',
    refreshListenable: listenable,
    redirect: (context, state) => authRedirect(ref.read(authControllerProvider), state.matchedLocation),
    routes: [
      GoRoute(path: '/splash', builder: (_, __) => const SplashScreen()),
      GoRoute(path: '/login', builder: (_, __) => const LoginScreen()),
      GoRoute(path: '/register/student', builder: (_, __) => const RegisterStudentScreen()),
      GoRoute(path: '/register/doctor', builder: (_, __) => const RegisterDoctorScreen()),
      GoRoute(path: '/forgot-password', builder: (_, __) => const ForgotPasswordScreen()),
      GoRoute(path: '/change-password', builder: (_, __) => const ChangePasswordScreen()),
      GoRoute(path: '/staff', builder: (_, __) => const StaffScreen()),
      GoRoute(path: '/notifications', builder: (_, __) => const InboxScreen()),
      GoRoute(path: '/profile', builder: (_, __) => const ProfileScreen()),
      // Student
      GoRoute(path: '/student', builder: (_, __) => const StudentHomeScreen()),
      GoRoute(path: '/student/report', builder: (_, __) => const ReportEmergencyScreen()),
      GoRoute(path: '/student/case/:id', builder: (_, s) => CaseTrackingScreen(caseId: id(s))),
      GoRoute(path: '/student/history', builder: (_, __) => const CaseHistoryScreen()),
      GoRoute(path: '/student/map', builder: (_, __) => const FacilitiesMapScreen()),
      // Clinician
      GoRoute(path: '/doctor', builder: (_, __) => const DoctorHomeScreen()),
      GoRoute(path: '/doctor/pending', builder: (_, __) => const VerificationPendingScreen()),
      GoRoute(path: '/doctor/incoming/:id', builder: (_, s) => IncomingCaseScreen(caseId: id(s))),
      GoRoute(path: '/doctor/case/:id', builder: (_, s) => ActiveCaseScreen(caseId: id(s))),
      GoRoute(path: '/doctor/history', builder: (_, __) => const DoctorHistoryScreen()),
      GoRoute(path: '/doctor/shifts', builder: (_, __) => const ShiftsScreen()),
    ],
    errorBuilder: (_, __) => const SplashScreen(),
  );
});
