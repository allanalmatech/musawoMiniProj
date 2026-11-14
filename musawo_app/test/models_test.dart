import 'package:flutter_test/flutter_test.dart';
import 'package:musawo/models/availability.dart';
import 'package:musawo/models/emergency_case.dart';
import 'package:musawo/models/facility.dart';
import 'package:musawo/models/notification_item.dart';
import 'package:musawo/models/paginated.dart';
import 'package:musawo/models/triage.dart';
import 'package:musawo/models/user.dart';

void main() {
  group('AppUser', () {
    final json = {
      'id': 6,
      'full_name': 'DEMO Dr. Amanya Brian',
      'email': 'doctor1@musawo.test',
      'phone': '+256700000021',
      'status': 'active',
      'email_verified': true,
      'must_change_password': false,
      'roles': ['doctor', 'student'],
      'permissions': ['case.accept', 'case.create'],
      'facility_id': 1,
      'student': {'student_reg_no': 'X/1', 'emergency_contact_name': 'Mum', 'emergency_contact_phone': '+256700000051'},
      'doctor': {
        'facility_id': 1,
        'facility_name': 'DEMO - Campus Referral Hospital',
        'cadre': 'doctor',
        'specialty': {'id': 3, 'key': 'trauma', 'name': 'Trauma'},
        'licence_number': 'DEMO-UMDPC-0001',
        'licensing_council': 'UMDPC',
        'verification_status': 'verified',
        'availability': 'available',
      },
    };

    test('parses roles, doctor and student details', () {
      final u = AppUser.fromJson(json);
      expect(u.id, 6);
      expect(u.isDoctor, isTrue);
      expect(u.isStudent, isTrue);
      expect(u.hasBothRoles, isTrue);
      expect(u.doctor!.isVerified, isTrue);
      expect(u.doctor!.specialtyName, 'Trauma');
      expect(u.student!.emergencyContactName, 'Mum');
      expect(u.can('case.accept'), isTrue);
      expect(u.can('settings.manage'), isFalse);
    });

    test('round-trips through toJson', () {
      final again = AppUser.fromJson(AppUser.fromJson(json).toJson());
      expect(again.email, 'doctor1@musawo.test');
      expect(again.doctor!.verificationStatus, 'verified');
      expect(again.roles, ['doctor', 'student']);
    });

    test('pending clinician is not verified', () {
      final u = AppUser.fromJson({...json, 'roles': ['doctor'], 'doctor': {...(json['doctor'] as Map), 'verification_status': 'pending_verification'}});
      expect(u.isDoctor, isTrue);
      expect(u.doctor!.isVerified, isFalse);
      expect(u.hasBothRoles, isFalse);
    });
  });

  test('Facility parses counts, marker and services but no clinician names', () {
    final f = Facility.fromJson({
      'id': 1, 'name': 'DEMO - Campus Referral Hospital', 'type': 'hospital', 'lat': -0.6168, 'lng': '30.6589', 'emergency_phone': '+256700000101',
      'is_open': true, 'is_24_7': true, 'emergency_unit_open': true, 'available_doctors': 2, 'on_call_doctors': 1, 'distance_km': 0.19,
      'marker': 'green', 'services': [{'key': 'general', 'name': 'General'}, {'key': 'trauma', 'name': 'Trauma'}],
    });
    expect(f.lng, closeTo(30.6589, 1e-9));
    expect(f.marker, 'green');
    expect(f.services, ['General', 'Trauma']);
    expect(Facility.fromJson(f.toJson()).availableDoctors, 2);
  });

  test('TriageConfig round-trips for the offline cache', () {
    final c = TriageConfig.fromJson({
      'categories': [
        {'id': 3, 'key': 'chest_pain', 'name': 'Chest Pain', 'questions': [{'id': 11, 'key': 'pain_spreading', 'text': 'Spreading?'}]},
      ],
      'emergency_numbers': [{'label': 'Campus emergency line', 'number': '+256700000999'}],
      'sms_number': '+256700000998',
    });
    final again = TriageConfig.fromJson(c.toJson());
    expect(again.categories.single.questions.single.id, 11);
    expect(again.emergencyNumbers.single.number, '+256700000999');
    expect(again.smsNumber, '+256700000998');
  });

  test('EmergencyCase parses facility, timeline and clinician-only fields', () {
    final c = EmergencyCase.fromJson({
      'id': 7, 'case_ref': 'MSW-20261114-0007', 'status': 'assigned', 'severity': 'critical', 'triage_score': 85,
      'category': {'id': 2, 'key': 'breathing_difficulty', 'name': 'Breathing Difficulty'},
      'required_service': {'key': 'general', 'name': 'General'}, 'triage_summary': ['Category: Breathing (base score 50)'],
      'patient_type': 'other', 'lat': -0.6152, 'lng': 30.6582, 'escalation_round': 2,
      'facility': {'id': 1, 'name': 'H', 'lat': -0.6168, 'lng': 30.6589, 'emergency_phone': '+256700000101', 'distance_km': 0.19},
      'created_at': '2026-11-14 06:15:10', 'can_cancel': false, 'show_call_buttons': true,
      'emergency_numbers': [{'label': 'Campus', 'number': '+256700000999'}],
      'timeline': [{'event': 'created', 'to': 'pending', 'created_at': '2026-11-14 06:15:10'}, {'event': 'accepted', 'facility': 'H', 'created_at': '2026-11-14 06:15:40'}],
      'student': {'full_name': 'DEMO Student One', 'phone': '+256700000041', 'emergency_contact_name': 'Mum', 'emergency_contact_phone': '+256700000051'},
      'is_mine': true, 'next_statuses': ['en_route', 'closed'],
    });
    expect(c.isOpen, isTrue);
    expect(c.facility!.distanceKm, 0.19);
    expect(c.timeline.length, 2);
    expect(c.timeline.last.label, 'Accepted by H');
    expect(c.createdAt, DateTime(2026, 11, 14, 6, 15, 10));
    expect(c.studentName, 'DEMO Student One');
    expect(c.emergencyContact, 'Mum +256700000051');
    expect(c.nextStatuses, ['en_route', 'closed']);
    expect(EmergencyCase.fromJson(c.toJson()).caseRef, 'MSW-20261114-0007');
  });

  test('Paginated, NotificationItem, Availability and Shift', () {
    final p = Paginated<NotificationItem>.fromJson({
      'items': [{'id': 1, 'type': 'case_assigned', 'title': 'Help confirmed', 'body': 'b', 'data': {'case_id': 7}, 'case_id': 7, 'read': false, 'created_at': '2026-11-14 06:15:40'}],
      'pagination': {'page': 1, 'per_page': 30, 'total': 31, 'total_pages': 2},
    }, NotificationItem.fromJson);
    expect(p.items.single.caseId, 7);
    expect(p.hasMore, isTrue);
    expect(p.items.single.markRead().read, isTrue);

    final a = Availability.fromJson({'status': 'available', 'expires_at': '2026-11-14 10:15:00', 'timeout_hours': 4, 'facility': {'name': 'H'}});
    expect(a.facilityName, 'H');
    expect(a.expiresAt!.hour, 10);

    final s = Shift.fromJson({'weekday': 7, 'starts_at': '22:00', 'ends_at': '06:00', 'is_active': true});
    expect(s.dayName, 'Sunday');
    expect(s.copyWith(isActive: false).toJson()['is_active'], isFalse);
  });
}
