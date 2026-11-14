import '../core/utils/format.dart';

class StudentInfo {
  const StudentInfo({this.regNo, this.emergencyContactName, this.emergencyContactPhone});
  final String? regNo;
  final String? emergencyContactName;
  final String? emergencyContactPhone;

  factory StudentInfo.fromJson(Map<String, dynamic> j) => StudentInfo(
        regNo: j['student_reg_no'] as String?,
        emergencyContactName: j['emergency_contact_name'] as String?,
        emergencyContactPhone: j['emergency_contact_phone'] as String?,
      );

  Map<String, dynamic> toJson() => {
        'student_reg_no': regNo,
        'emergency_contact_name': emergencyContactName,
        'emergency_contact_phone': emergencyContactPhone,
      };
}

class DoctorInfo {
  const DoctorInfo({
    required this.facilityId,
    required this.facilityName,
    required this.cadre,
    required this.specialtyName,
    required this.licenceNumber,
    required this.verificationStatus,
    this.licensingCouncil,
    this.rejectionReason,
    this.availability = 'off_duty',
  });

  final int facilityId;
  final String facilityName;
  final String cadre;
  final String specialtyName;
  final String licenceNumber;
  final String? licensingCouncil;
  final String verificationStatus;
  final String? rejectionReason;
  final String availability;

  bool get isVerified => verificationStatus == 'verified';

  factory DoctorInfo.fromJson(Map<String, dynamic> j) => DoctorInfo(
        facilityId: toInt(j['facility_id']),
        facilityName: '${j['facility_name'] ?? ''}',
        cadre: '${j['cadre'] ?? ''}',
        specialtyName: j['specialty'] is Map ? '${(j['specialty'] as Map)['name']}' : '',
        licenceNumber: '${j['licence_number'] ?? ''}',
        licensingCouncil: j['licensing_council'] as String?,
        verificationStatus: '${j['verification_status'] ?? 'pending_verification'}',
        rejectionReason: j['rejection_reason'] as String?,
        availability: '${j['availability'] ?? 'off_duty'}',
      );

  Map<String, dynamic> toJson() => {
        'facility_id': facilityId,
        'facility_name': facilityName,
        'cadre': cadre,
        'specialty': {'name': specialtyName},
        'licence_number': licenceNumber,
        'licensing_council': licensingCouncil,
        'verification_status': verificationStatus,
        'rejection_reason': rejectionReason,
        'availability': availability,
      };
}

class AppUser {
  const AppUser({
    required this.id,
    required this.fullName,
    required this.email,
    required this.phone,
    required this.status,
    required this.roles,
    required this.permissions,
    this.emailVerified = false,
    this.mustChangePassword = false,
    this.student,
    this.doctor,
  });

  final int id;
  final String fullName;
  final String email;
  final String phone;
  final String status;
  final List<String> roles;
  final List<String> permissions;
  final bool emailVerified;
  final bool mustChangePassword;
  final StudentInfo? student;
  final DoctorInfo? doctor;

  bool get isStudent => roles.contains('student');
  bool get isDoctor => roles.contains('doctor') && doctor != null;
  bool get hasBothRoles => isStudent && isDoctor;
  bool can(String permission) => permissions.contains(permission);

  factory AppUser.fromJson(Map<String, dynamic> j) => AppUser(
        id: toInt(j['id']),
        fullName: '${j['full_name'] ?? ''}',
        email: '${j['email'] ?? ''}',
        phone: '${j['phone'] ?? ''}',
        status: '${j['status'] ?? 'active'}',
        roles: (j['roles'] as List? ?? const []).map((e) => '$e').toList(),
        permissions: (j['permissions'] as List? ?? const []).map((e) => '$e').toList(),
        emailVerified: toBool(j['email_verified']),
        mustChangePassword: toBool(j['must_change_password']),
        student: j['student'] is Map ? StudentInfo.fromJson(Map<String, dynamic>.from(j['student'] as Map)) : null,
        doctor: j['doctor'] is Map ? DoctorInfo.fromJson(Map<String, dynamic>.from(j['doctor'] as Map)) : null,
      );

  Map<String, dynamic> toJson() => {
        'id': id,
        'full_name': fullName,
        'email': email,
        'phone': phone,
        'status': status,
        'roles': roles,
        'permissions': permissions,
        'email_verified': emailVerified,
        'must_change_password': mustChangePassword,
        'student': student?.toJson(),
        'doctor': doctor?.toJson(),
      };
}

class AuthTokens {
  const AuthTokens({required this.accessToken, required this.refreshToken, this.expiresIn = 900});
  final String accessToken;
  final String refreshToken;
  final int expiresIn;

  factory AuthTokens.fromJson(Map<String, dynamic> j) => AuthTokens(
        accessToken: '${j['access_token']}',
        refreshToken: '${j['refresh_token']}',
        expiresIn: toInt(j['expires_in'], 900),
      );

  Map<String, dynamic> toJson() => {'access_token': accessToken, 'refresh_token': refreshToken, 'expires_in': expiresIn};
}
