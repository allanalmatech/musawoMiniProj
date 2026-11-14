import 'package:flutter_test/flutter_test.dart';
import 'package:musawo/features/auth/auth_controller.dart';
import 'package:musawo/models/user.dart';
import 'package:musawo/router.dart';

AppUser _user({List<String> roles = const ['student'], String? doctorStatus, bool mustChange = false}) => AppUser.fromJson({
      'id': 1,
      'roles': roles,
      'permissions': const [],
      'must_change_password': mustChange,
      if (doctorStatus != null)
        'doctor': {'facility_id': 1, 'facility_name': 'F', 'cadre': 'doctor', 'specialty': {'name': 'General'}, 'licence_number': 'L', 'verification_status': doctorStatus},
    });

void main() {
  test('signed-out users only reach public screens', () {
    const auth = AuthState(status: AuthStatus.signedOut);
    expect(authRedirect(auth, '/student'), '/login');
    expect(authRedirect(auth, '/register/doctor'), isNull);
  });

  test('students land on the student shell and cannot open clinician screens', () {
    final auth = AuthState(status: AuthStatus.signedIn, user: _user());
    expect(authRedirect(auth, '/login'), '/student');
    expect(authRedirect(auth, '/doctor'), '/student');
    expect(authRedirect(auth, '/student/report'), isNull);
  });

  test('a pending clinician sees only the status screen', () {
    final auth = AuthState(status: AuthStatus.signedIn, user: _user(roles: ['doctor'], doctorStatus: 'pending_verification'), mode: AppMode.doctor);
    expect(authRedirect(auth, '/login'), '/doctor');
    expect(authRedirect(auth, '/doctor'), '/doctor/pending');
    expect(authRedirect(auth, '/doctor/incoming/5'), '/doctor/pending');
    expect(authRedirect(auth, '/doctor/pending'), isNull);
    expect(authRedirect(auth, '/profile'), isNull);
  });

  test('a verified clinician reaches clinician screens', () {
    final auth = AuthState(status: AuthStatus.signedIn, user: _user(roles: ['doctor'], doctorStatus: 'verified'), mode: AppMode.doctor);
    expect(authRedirect(auth, '/doctor/incoming/5'), isNull);
    expect(authRedirect(auth, '/doctor/pending'), '/doctor');
  });

  test('forced password change comes first', () {
    final auth = AuthState(status: AuthStatus.signedIn, user: _user(mustChange: true));
    expect(authRedirect(auth, '/student'), '/change-password');
  });

  test('administrators are sent to the dashboard notice', () {
    final auth = AuthState(status: AuthStatus.signedIn, user: _user(roles: ['facility_admin']));
    expect(authRedirect(auth, '/student'), '/staff');
  });
}
