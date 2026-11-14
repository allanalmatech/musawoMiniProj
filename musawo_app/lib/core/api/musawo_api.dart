import 'package:dio/dio.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';

import '../../models/availability.dart';
import '../../models/emergency_case.dart';
import '../../models/facility.dart';
import '../../models/notification_item.dart';
import '../../models/paginated.dart';
import '../../models/triage.dart';
import '../../models/user.dart';
import 'dio_client.dart';
import 'providers.dart';

/// Typed access to every /api/v1 endpoint used by the app.
class MusawoApi {
  MusawoApi(this.client);
  final ApiClient client;

  Map<String, dynamic> _map(dynamic v) => Map<String, dynamic>.from(v as Map);

  // ---- Auth ---------------------------------------------------------------
  Future<(AuthTokens, AppUser)> _session(dynamic data) async {
    final m = _map(data);
    final tokens = AuthTokens.fromJson(_map(m['tokens']));
    await client.storage.saveTokens(tokens.accessToken, tokens.refreshToken);
    return (tokens, AppUser.fromJson(_map(m['user'])));
  }

  Future<(AuthTokens, AppUser)> login(String email, String password) async =>
      _session(await client.post('/auth/login', {'email': email, 'password': password, 'device_label': 'Musawo app'}));

  Future<(AuthTokens, AppUser)> registerStudent(Map<String, dynamic> body) async => _session(await client.post('/auth/register/student', body));

  /// Multipart sign-up with an optional licence document.
  Future<(AuthTokens, AppUser)> registerDoctor(Map<String, dynamic> fields, {String? filePath, String? fileName}) async {
    final form = FormData.fromMap({
      ...fields.map((k, v) => MapEntry(k, '$v')),
      if (filePath != null) 'licence_document': await MultipartFile.fromFile(filePath, filename: fileName),
    });
    return _session(await client.post('/auth/register/doctor', form));
  }

  Future<void> logout({String? fcmToken}) async {
    final refresh = await client.storage.refreshToken;
    try {
      await client.post('/auth/logout', {'refresh_token': refresh ?? '', if (fcmToken != null) 'fcm_token': fcmToken});
    } finally {
      await client.storage.clear();
    }
  }

  Future<String> forgotPassword(String email) async => '${_map(await client.post('/auth/forgot-password', {'email': email}))['message']}';

  Future<AppUser> me() async => AppUser.fromJson(_map(await client.get('/me')));
  Future<AppUser> updateMe(Map<String, dynamic> body) async => AppUser.fromJson(_map(await client.put('/me', body)));
  Future<AppUser> changePassword(String current, String next) async => (await _session(await client.post('/me/change-password', {'current_password': current, 'new_password': next}))).$2;

  // ---- Devices -------------------------------------------------------------
  Future<void> registerDevice(String token, String platform) => client.post('/devices', {'token': token, 'platform': platform, 'device_name': 'Musawo app'});
  Future<void> unregisterDevice(String token) => client.delete('/devices/${Uri.encodeComponent(token)}');
  Future<Map<String, dynamic>> heartbeat() async => _map(await client.post('/heartbeat'));

  // ---- Public data ---------------------------------------------------------
  Future<List<Facility>> facilities({double? lat, double? lng, String? service, double? radiusKm}) async {
    final data = _map(await client.get('/facilities', query: {
      if (lat != null) 'lat': lat,
      if (lng != null) 'lng': lng,
      if (service != null && service.isNotEmpty) 'service': service,
      if (radiusKm != null) 'radius_km': radiusKm,
      'per_page': 200,
    }));
    return Paginated<Facility>.fromJson(data, Facility.fromJson).items;
  }

  Future<List<FacilityOption>> approvedFacilities() async =>
      Paginated<FacilityOption>.fromJson(_map(await client.get('/facilities/approved-list', query: {'per_page': 500})), FacilityOption.fromJson).items;

  Future<List<ServiceItem>> services() async => (await client.get('/services') as List).map((s) => ServiceItem.fromJson(_map(s))).toList();
  Future<TriageConfig> triageConfig() async => TriageConfig.fromJson(_map(await client.get('/triage/categories')));

  // ---- Student cases -------------------------------------------------------
  Future<EmergencyCase> createCase(Map<String, dynamic> body) async => EmergencyCase.fromJson(_map(await client.post('/cases', body)));
  Future<Paginated<CaseSummary>> myCases({int page = 1}) async => Paginated<CaseSummary>.fromJson(_map(await client.get('/cases/mine', query: {'page': page, 'per_page': 20})), CaseSummary.fromJson);
  Future<EmergencyCase> caseDetail(int id) async => EmergencyCase.fromJson(_map(await client.get('/cases/$id')));
  Future<EmergencyCase> caseStatus(int id) async => EmergencyCase.fromJson(_map(await client.get('/cases/$id/status')));
  Future<EmergencyCase> cancelCase(int id, {String? reason}) async => EmergencyCase.fromJson(_map(await client.post('/cases/$id/cancel', {'reason': reason})));

  // ---- Clinician -----------------------------------------------------------
  Future<Availability> availability() async => Availability.fromJson(_map(await client.get('/doctor/availability')));
  Future<Availability> setAvailability(String status) async => Availability.fromJson(_map(await client.put('/doctor/availability', {'status': status})));
  Future<List<Shift>> shifts() async => (_map(await client.get('/doctor/shifts'))['shifts'] as List).map((s) => Shift.fromJson(_map(s))).toList();
  Future<List<Shift>> saveShifts(List<Shift> shifts) async =>
      (_map(await client.put('/doctor/shifts', {'shifts': shifts.map((s) => s.toJson()).toList()}))['shifts'] as List).map((s) => Shift.fromJson(_map(s))).toList();

  /// Incoming alerts, active cases and the first page of history in one call.
  Future<DoctorCases> doctorCases() async {
    final d = _map(await client.get('/doctor/cases'));
    List<CaseSummary> list(dynamic v) => (v as List? ?? const []).map((e) => CaseSummary.fromJson(_map(e))).toList();
    return DoctorCases(incoming: list(d['incoming']), active: list(d['active']), history: list(_map(d['history'])['items']));
  }

  Future<Paginated<CaseSummary>> doctorHistory({int page = 1}) async =>
      Paginated<CaseSummary>.fromJson(_map(await client.get('/doctor/cases', query: {'status': 'history', 'page': page})), CaseSummary.fromJson);
  Future<EmergencyCase> acceptCase(int id) async => EmergencyCase.fromJson(_map(await client.post('/doctor/cases/$id/accept')));
  Future<bool> declineCase(int id, {String? reason}) async => _map(await client.post('/doctor/cases/$id/decline', {'reason': reason}))['escalated'] == true;
  Future<EmergencyCase> updateCaseStatus(int id, String status, {String? notes}) async =>
      EmergencyCase.fromJson(_map(await client.post('/doctor/cases/$id/status', {'status': status, if (notes != null && notes.isNotEmpty) 'notes': notes})));

  // ---- Notifications -------------------------------------------------------
  Future<Paginated<NotificationItem>> notifications({int page = 1}) async =>
      Paginated<NotificationItem>.fromJson(_map(await client.get('/notifications', query: {'page': page, 'per_page': 30})), NotificationItem.fromJson);
  Future<int> unreadCount() async => (_map(await client.get('/notifications/unread-count'))['unread'] as num).toInt();
  Future<void> markRead(int id) => client.post('/notifications/$id/read');
  Future<void> markAllRead() => client.post('/notifications/read-all');
}

class DoctorCases {
  const DoctorCases({required this.incoming, required this.active, required this.history});
  final List<CaseSummary> incoming;
  final List<CaseSummary> active;
  final List<CaseSummary> history;
}

final apiProvider = Provider<MusawoApi>((ref) => MusawoApi(ref.watch(apiClientProvider)));
