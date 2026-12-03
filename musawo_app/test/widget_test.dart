import 'package:flutter/material.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:latlong2/latlong.dart';
import 'package:musawo/core/api/dio_client.dart';
import 'package:musawo/core/api/musawo_api.dart';
import 'package:musawo/core/api/providers.dart';
import 'package:musawo/core/theme/app_theme.dart';
import 'package:musawo/features/auth/login_screen.dart';
import 'package:musawo/features/student/offline_report.dart';
import 'package:musawo/features/student/report_emergency_screen.dart';
import 'package:musawo/models/triage.dart';
import 'package:musawo/services/connectivity_service.dart';
import 'package:musawo/services/location_service.dart';
import 'package:musawo/services/push_service.dart';

import 'helpers.dart';

class FakeLocation extends LocationService {
  @override
  Future<LocationResult> current({bool request = true}) async => const LocationResult(position: LatLng(-0.6152, 30.6582), accuracyM: 12);
}

class FakePush extends PushService {
  FakePush(super.ref);
  @override
  Future<void> registerToken() async {}
  @override
  Future<String?> currentToken() async => null;
}

const _config = TriageConfig(
  categories: [
    TriageCategory(id: 3, key: 'chest_pain', name: 'Chest Pain', questions: [
      TriageQuestion(id: 11, key: 'pain_spreading', text: 'Is the pain spreading to the arm, jaw, neck or back?'),
      TriageQuestion(id: 12, key: 'sweating_breathless', text: 'Are they sweating, feeling sick or short of breath?'),
    ]),
    TriageCategory(id: 11, key: 'fever_illness', name: 'Fever / Illness', questions: [TriageQuestion(id: 50, key: 'confused_drowsy', text: 'Confused?')]),
  ],
  emergencyNumbers: [EmergencyNumber(label: 'Campus emergency line', number: '+256700000999')],
  smsNumber: '+256700000998',
);

Widget _app(Widget child, List<Override> overrides) => ProviderScope(
      overrides: overrides,
      child: MaterialApp(theme: AppTheme.light(), home: child),
    );

void main() {
  group('Login screen', () {
    testWidgets('validates input before calling the API', (tester) async {
      final adapter = FakeAdapter((_) => (200, ok({})));
      await tester.pumpWidget(_app(const LoginScreen(), [
        tokenStorageProvider.overrideWithValue(FakeTokenStorage()),
        connectivityProvider.overrideWith((ref) => Stream.value(true)),
        cachedTriageProvider.overrideWith((ref) async => _config),
        apiClientProvider.overrideWithValue(ApiClient(storage: FakeTokenStorage(), baseUrl: 'https://x.test/api/v1', dio: _dio(adapter))),
      ]));
      await tester.pumpAndSettle();
      await tester.ensureVisible(find.byKey(const Key('login_submit')));
      await tester.tap(find.byKey(const Key('login_submit')));
      await tester.pump();
      expect(find.text('Enter your email address.'), findsOneWidget);
      expect(find.text('Enter your password.'), findsOneWidget);
      expect(adapter.requests, isEmpty);
    });

    testWidgets('shows the server error for wrong credentials', (tester) async {
      final adapter = FakeAdapter((o) => (401, err('invalid_credentials', 'Invalid email or password, or the account is temporarily locked.')));
      await tester.pumpWidget(_app(const LoginScreen(), [
        tokenStorageProvider.overrideWithValue(FakeTokenStorage()),
        connectivityProvider.overrideWith((ref) => Stream.value(true)),
        cachedTriageProvider.overrideWith((ref) async => _config),
        apiClientProvider.overrideWithValue(ApiClient(storage: FakeTokenStorage(), baseUrl: 'https://x.test/api/v1', dio: _dio(adapter))),
        pushServiceProvider.overrideWith((ref) => FakePush(ref)),
      ]));
      await tester.pumpAndSettle();
      await tester.enterText(find.byKey(const Key('login_email')), 'student1@musawo.test');
      await tester.enterText(find.byKey(const Key('login_password')), 'wrong-password1');
      await tester.ensureVisible(find.byKey(const Key('login_submit')));
      await tester.tap(find.byKey(const Key('login_submit')));
      await tester.pumpAndSettle();
      expect(adapter.requests.single.path, '/auth/login');
      expect(find.textContaining('Invalid email or password'), findsOneWidget);
    });

    testWidgets('offers emergency calls and SMS without signing in', (tester) async {
      await tester.pumpWidget(_app(const LoginScreen(), [
        tokenStorageProvider.overrideWithValue(FakeTokenStorage()),
        connectivityProvider.overrideWith((ref) => Stream.value(false)),
        cachedTriageProvider.overrideWith((ref) async => _config),
      ]));
      await tester.pumpAndSettle();
      expect(find.textContaining('You are offline'), findsOneWidget);
      await tester.scrollUntilVisible(find.text('Send report by SMS'), 200);
      expect(find.textContaining('+256700000999'), findsOneWidget);
      expect(find.text('Send report by SMS'), findsOneWidget);
    });
  });

  group('Report emergency', () {
    List<Override> overrides({required bool online}) => [
          triageConfigProvider.overrideWith((ref) async => _config),
          cachedTriageProvider.overrideWith((ref) async => _config),
          connectivityProvider.overrideWith((ref) => Stream.value(online)),
          locationServiceProvider.overrideWithValue(FakeLocation()),
        ];

    testWidgets('category then every red-flag question must be answered', (tester) async {
      await tester.pumpWidget(_app(const ReportEmergencyScreen(), overrides(online: true)));
      await tester.pumpAndSettle();
      expect(find.text('What is the emergency?'), findsOneWidget);
      await tester.tap(find.byKey(const Key('category_chest_pain')));
      await tester.pumpAndSettle();
      expect(find.textContaining('Quick questions: Chest Pain'), findsOneWidget);

      FilledButton next() => tester.widget<FilledButton>(find.byKey(const Key('next_button')));
      expect(next().onPressed, isNull, reason: 'cannot continue before answering');
      await tester.tap(find.byKey(const Key('answer_11_yes')));
      await tester.pump();
      expect(next().onPressed, isNull, reason: 'one question still open');
      await tester.tap(find.byKey(const Key('answer_12_no')));
      await tester.pump();
      expect(next().onPressed, isNotNull);

      await tester.tap(find.byKey(const Key('next_button')));
      await tester.pumpAndSettle();
      expect(find.text('Who needs help?'), findsOneWidget);
    });

    testWidgets('changing the category clears earlier answers', (tester) async {
      await tester.pumpWidget(_app(const ReportEmergencyScreen(), overrides(online: true)));
      await tester.pumpAndSettle();
      await tester.tap(find.byKey(const Key('category_chest_pain')));
      await tester.pumpAndSettle();
      await tester.tap(find.byKey(const Key('answer_11_yes')));
      await tester.tap(find.byKey(const Key('answer_12_yes')));
      await tester.pump();
      await tester.tap(find.text('Back'));
      await tester.pumpAndSettle();
      await tester.tap(find.byKey(const Key('category_fever_illness')));
      await tester.pumpAndSettle();
      expect(tester.widget<FilledButton>(find.byKey(const Key('next_button'))).onPressed, isNull);
    });

    testWidgets('shows the offline banner when there is no connection', (tester) async {
      await tester.pumpWidget(_app(const ReportEmergencyScreen(), overrides(online: false)));
      await tester.pumpAndSettle();
      expect(find.textContaining('You are offline'), findsOneWidget);
    });
  });

  test('SMS report contains the category, patient and GPS link', () {
    final body = buildSmsReport(category: 'Chest Pain', lat: -0.61523, lng: 30.65821, patient: 'the sender', name: 'Test', phone: '+256772000111');
    expect(body, contains('MUSAWO EMERGENCY'));
    expect(body, contains('Category: Chest Pain'));
    expect(body, contains('-0.61523,30.65821'));
    expect(body, contains('https://maps.google.com/?q=-0.61523,30.65821'));
    expect(body, contains('Phone: +256772000111'));
  });

  test('emergency numbers fall back to the build configuration when nothing is cached', () {
    expect(emergencyNumbersFrom(_config).single.number, '+256700000999');
    expect(smsNumberFrom(_config), '+256700000998');
  });

  test('MusawoApi is constructible from the provider', () {
    final container = ProviderContainer(overrides: [tokenStorageProvider.overrideWithValue(FakeTokenStorage())]);
    expect(container.read(apiProvider), isA<MusawoApi>());
    container.dispose();
  });
}

Dio _dio(FakeAdapter adapter) => Dio()..httpClientAdapter = adapter;
