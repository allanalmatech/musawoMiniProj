import 'package:dio/dio.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:musawo/core/api/api_exception.dart';
import 'package:musawo/core/api/dio_client.dart';
import 'package:musawo/core/api/musawo_api.dart';

import 'helpers.dart';

void main() {
  late FakeTokenStorage storage;

  ApiClient build(Handler handler, {FakeAdapter? refreshAdapter, void Function()? onExpired}) {
    final dio = Dio()..httpClientAdapter = FakeAdapter(handler);
    final refreshDio = Dio()..httpClientAdapter = (refreshAdapter ?? FakeAdapter((_) => (500, err('x', 'no refresh configured'))));
    return ApiClient(storage: storage, baseUrl: 'https://musawo.test/api/v1', dio: dio, refreshDio: refreshDio, onSessionExpired: onExpired);
  }

  setUp(() => storage = FakeTokenStorage(access: 'old-access', refresh: 'old-refresh'));

  test('adds the bearer token and unwraps the envelope', () async {
    final client = build((o) {
      expect(o.headers['Authorization'], 'Bearer old-access');
      return (200, ok({'unread': 3}));
    });
    final data = await client.get('/notifications/unread-count');
    expect(data['unread'], 3);
  });

  test('no Authorization header on login', () async {
    final client = build((o) {
      expect(o.headers.containsKey('Authorization'), isFalse);
      return (200, ok({'tokens': {'access_token': 'a1', 'refresh_token': 'r1', 'expires_in': 900}, 'user': {'id': 16, 'roles': ['student']}}));
    });
    final (tokens, user) = await MusawoApi(client).login('student1@musawo.test', 'pw');
    expect(tokens.accessToken, 'a1');
    expect(await storage.refreshToken, 'r1');
    expect(user.isStudent, isTrue);
  });

  test('refreshes once on token_expired, then retries the request', () async {
    var calls = 0;
    final refresh = FakeAdapter((o) {
      expect(o.path, '/auth/refresh');
      expect((o.data as Map)['refresh_token'], 'old-refresh');
      return (200, ok({'tokens': {'access_token': 'new-access', 'refresh_token': 'new-refresh'}}));
    });
    final client = build((o) {
      calls++;
      if (o.headers['Authorization'] == 'Bearer old-access') return (401, err('token_expired', 'expired'));
      return (200, ok({'id': 1}));
    }, refreshAdapter: refresh);
    final data = await client.get('/me');
    expect(data['id'], 1);
    expect(calls, 2);
    expect(refresh.requests.length, 1);
    expect(await storage.accessToken, 'new-access');
    expect(await storage.refreshToken, 'new-refresh');
  });

  test('parallel 401s share a single refresh', () async {
    final refresh = FakeAdapter((_) => (200, ok({'tokens': {'access_token': 'new-access', 'refresh_token': 'new-refresh'}})));
    final client = build((o) => o.headers['Authorization'] == 'Bearer new-access' ? (200, ok({'path': o.path})) : (401, err('token_expired', 'expired')), refreshAdapter: refresh);
    final results = await Future.wait([client.get('/me'), client.get('/notifications'), client.get('/doctor/cases')]);
    expect(results.map((r) => r['path']), ['/me', '/notifications', '/doctor/cases']);
    expect(refresh.requests.length, 1);
  });

  test('failed refresh clears tokens and ends the session', () async {
    var expired = false;
    final refresh = FakeAdapter((_) => (401, err('refresh_reused', 'Sign in again')));
    final client = build((_) => (401, err('token_expired', 'expired')), refreshAdapter: refresh, onExpired: () => expired = true);
    await expectLater(client.get('/me'), throwsA(isA<ApiException>().having((e) => e.statusCode, 'status', 401)));
    expect(expired, isTrue);
    expect(await storage.accessToken, isNull);
    expect(await storage.refreshToken, isNull);
  });

  test('validation errors keep the field messages', () async {
    final client = build((_) => (422, err('validation_failed', 'Please correct the highlighted fields.', {'email': 'This email address is already registered.'})));
    try {
      await client.post('/auth/register/student', {'email': 'x'});
      fail('should throw');
    } on ApiException catch (e) {
      expect(e.code, 'validation_failed');
      expect(e.statusCode, 422);
      expect(e.fields['email'], contains('already registered'));
    }
  });

  test('a 409 on accept is reported, not retried', () async {
    var calls = 0;
    final client = build((_) {
      calls++;
      return (409, err('already_taken', 'This case is no longer available.'));
    });
    await expectLater(MusawoApi(client).acceptCase(5), throwsA(isA<ApiException>().having((e) => e.code, 'code', 'already_taken')));
    expect(calls, 1);
  });

  test('connection errors become network errors (offline SMS path)', () {
    final e = ApiException.fromDio(DioException(requestOptions: RequestOptions(path: '/cases'), type: DioExceptionType.connectionError));
    expect(e.isNetwork, isTrue);
  });
}
