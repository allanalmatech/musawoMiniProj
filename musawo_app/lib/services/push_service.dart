import 'dart:convert';
import 'dart:io' show Platform;

import 'package:firebase_core/firebase_core.dart';
import 'package:firebase_messaging/firebase_messaging.dart';
import 'package:flutter/foundation.dart';
import 'package:flutter/material.dart';
import 'package:flutter_local_notifications/flutter_local_notifications.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';
import 'package:permission_handler/permission_handler.dart';

import '../core/api/dio_client.dart';
import '../core/api/musawo_api.dart';
import '../core/storage/secure_storage.dart';
import '../core/utils/format.dart';
import '../features/auth/auth_controller.dart';

/// Android channel for new-case alerts: maximum importance, custom sound
/// (android/app/src/main/res/raw/case_alert.wav), full-screen intent.
const caseAlertsChannel = AndroidNotificationChannel(
  'case_alerts',
  'Emergency case alerts',
  description: 'New emergency cases waiting for your answer',
  importance: Importance.max,
  playSound: true,
  sound: RawResourceAndroidNotificationSound('case_alert'),
  enableVibration: true,
  enableLights: true,
  ledColor: Color(0xFFDC2626),
);

const generalChannel = AndroidNotificationChannel(
  'musawo_general',
  'Musawo updates',
  description: 'Case updates, account and availability messages',
  importance: Importance.high,
);

const _actionAccept = 'accept';
const _actionDecline = 'decline';
const _iosCaseCategory = 'case_new';

final FlutterLocalNotificationsPlugin localNotifications = FlutterLocalNotificationsPlugin();

/// Background isolate: Firebase delivers data-only messages here while the app
/// is in the background or terminated. case_new alerts are data-only (the server
/// sends no notification block) so this handler builds the full-screen alert.
@pragma('vm:entry-point')
Future<void> firebaseBackgroundHandler(RemoteMessage message) async {
  await Firebase.initializeApp();
  await initLocalNotifications(background: true);
  await showPushNotification(message.data, fallbackTitle: message.notification?.title, fallbackBody: message.notification?.body);
}

/// Background isolate: the user pressed Decline on the notification without opening the app.
@pragma('vm:entry-point')
Future<void> notificationActionBackground(NotificationResponse response) async {
  if (response.actionId != _actionDecline) return;
  final data = _decode(response.payload);
  final caseId = toInt(data['case_id']);
  if (caseId == 0) return;
  try {
    final api = MusawoApi(ApiClient(storage: TokenStorage()));
    await api.declineCase(caseId, reason: 'Declined from the notification');
  } catch (_) {
    // The case times out and escalates by itself if this call fails.
  }
}

Map<String, dynamic> _decode(String? payload) {
  if (payload == null || payload.isEmpty) return const {};
  try {
    return Map<String, dynamic>.from(jsonDecode(payload) as Map);
  } catch (_) {
    return const {};
  }
}

Future<void> initLocalNotifications({bool background = false, void Function(NotificationResponse)? onTap}) async {
  const android = AndroidInitializationSettings('@drawable/ic_notification');
  final ios = DarwinInitializationSettings(
    requestAlertPermission: false,
    requestBadgePermission: false,
    requestSoundPermission: false,
    notificationCategories: [
      DarwinNotificationCategory(_iosCaseCategory, actions: [
        DarwinNotificationAction.plain(_actionAccept, 'Accept', options: {DarwinNotificationActionOption.foreground}),
        DarwinNotificationAction.plain(_actionDecline, 'Decline', options: {DarwinNotificationActionOption.destructive}),
      ]),
    ],
  );
  await localNotifications.initialize(
    InitializationSettings(android: android, iOS: ios),
    onDidReceiveNotificationResponse: onTap,
    onDidReceiveBackgroundNotificationResponse: notificationActionBackground,
  );
  final androidPlugin = localNotifications.resolvePlatformSpecificImplementation<AndroidFlutterLocalNotificationsPlugin>();
  await androidPlugin?.createNotificationChannel(caseAlertsChannel);
  await androidPlugin?.createNotificationChannel(generalChannel);
}

/// Show a local notification for a push payload. case_new gets the
/// high-priority full-screen alert with Accept / Decline buttons.
Future<void> showPushNotification(Map<String, dynamic> data, {String? fallbackTitle, String? fallbackBody}) async {
  final type = '${data['type'] ?? ''}';
  final title = '${data['title'] ?? fallbackTitle ?? 'Musawo'}';
  final body = '${data['body'] ?? fallbackBody ?? ''}';
  final id = toInt(data['notification_id'], DateTime.now().millisecondsSinceEpoch % 100000);
  final payload = jsonEncode(data);

  if (type == 'case_new') {
    final timeout = toInt(data['timeout_seconds'], 90);
    final details = NotificationDetails(
      android: AndroidNotificationDetails(
        caseAlertsChannel.id,
        caseAlertsChannel.name,
        channelDescription: caseAlertsChannel.description,
        importance: Importance.max,
        priority: Priority.max,
        category: AndroidNotificationCategory.call,
        fullScreenIntent: true,
        visibility: NotificationVisibility.public,
        sound: const RawResourceAndroidNotificationSound('case_alert'),
        playSound: true,
        color: const Color(0xFFDC2626),
        colorized: true,
        autoCancel: true,
        timeoutAfter: timeout * 1000,
        ticker: title,
        styleInformation: BigTextStyleInformation(body),
        actions: const [
          AndroidNotificationAction(_actionAccept, 'ACCEPT', showsUserInterface: true, cancelNotification: true),
          AndroidNotificationAction(_actionDecline, 'Decline', showsUserInterface: false, cancelNotification: true),
        ],
      ),
      iOS: const DarwinNotificationDetails(categoryIdentifier: _iosCaseCategory, sound: 'case_alert.caf', interruptionLevel: InterruptionLevel.timeSensitive, presentSound: true),
    );
    await localNotifications.show(id, title, body, details, payload: payload);
    return;
  }

  final urgent = type == 'unassigned_alert' || type == 'case_assigned' || type == 'case_escalated';
  await localNotifications.show(
    id,
    title,
    body,
    NotificationDetails(
      android: AndroidNotificationDetails(generalChannel.id, generalChannel.name,
          channelDescription: generalChannel.description,
          importance: urgent ? Importance.max : Importance.high,
          priority: urgent ? Priority.max : Priority.high,
          styleInformation: BigTextStyleInformation(body)),
      iOS: const DarwinNotificationDetails(presentSound: true),
    ),
    payload: payload,
  );
}

/// Where a notification should take the user.
String deepLinkFor(Map<String, dynamic> data, AppMode mode) {
  final type = '${data['type'] ?? ''}';
  final caseId = toInt(data['case_id']);
  switch (type) {
    case 'case_new':
      return caseId > 0 ? '/doctor/incoming/$caseId' : '/doctor';
    case 'case_assigned':
    case 'case_escalated':
    case 'unassigned_alert':
      return caseId > 0 ? '/student/case/$caseId' : '/student';
    case 'case_status_update':
    case 'case_cancelled':
      if (caseId == 0) return '/notifications';
      return mode == AppMode.doctor ? '/doctor/case/$caseId' : '/student/case/$caseId';
    case 'doctor_verified':
    case 'doctor_rejected':
    case 'availability_expiry_warning':
      return '/doctor';
    default:
      return '/notifications';
  }
}

/// Foreground push handling, token registration and notification taps.
class PushService {
  PushService(this.ref);
  final Ref ref;
  bool _ready = false;
  bool get firebaseReady => _ready;

  /// The router listens to this and navigates when it changes.
  final ValueNotifier<String?> pendingRoute = ValueNotifier<String?>(null);

  /// Called by the case screens when a push arrives for a case they show.
  final ValueNotifier<int> caseUpdates = ValueNotifier<int>(0);

  Future<void> init() async {
    try {
      await Firebase.initializeApp();
      _ready = true;
    } catch (e) {
      debugPrint('Firebase is not configured (google-services.json missing?): push disabled. $e');
    }
    await initLocalNotifications(onTap: _onLocalTap);

    // App launched by tapping a local notification (full-screen alert, actions).
    final launch = await localNotifications.getNotificationAppLaunchDetails();
    if (launch?.didNotificationLaunchApp == true && launch?.notificationResponse != null) {
      _onLocalTap(launch!.notificationResponse!);
    }
    if (!_ready) return;

    FirebaseMessaging.onBackgroundMessage(firebaseBackgroundHandler);
    FirebaseMessaging.onMessage.listen((m) async {
      caseUpdates.value++;
      await showPushNotification(m.data, fallbackTitle: m.notification?.title, fallbackBody: m.notification?.body);
    });
    FirebaseMessaging.onMessageOpenedApp.listen((m) => _navigate(m.data));
    final initial = await FirebaseMessaging.instance.getInitialMessage();
    if (initial != null) _navigate(initial.data);
    FirebaseMessaging.instance.onTokenRefresh.listen((t) => _sendToken(t));
  }

  /// Ask for notification permission (Android 13+, iOS) and full-screen intents (Android 14+).
  Future<void> requestPermissions({bool clinician = false}) async {
    if (_ready) {
      await FirebaseMessaging.instance.requestPermission(alert: true, badge: true, sound: true, criticalAlert: false);
    }
    if (!kIsWeb && Platform.isAndroid) {
      await Permission.notification.request();
      if (clinician) {
        final androidPlugin = localNotifications.resolvePlatformSpecificImplementation<AndroidFlutterLocalNotificationsPlugin>();
        try {
          await androidPlugin?.requestFullScreenIntentPermission();
        } catch (_) {}
      }
    }
  }

  Future<String?> currentToken() async {
    if (!_ready) return null;
    try {
      return await FirebaseMessaging.instance.getToken();
    } catch (_) {
      return null;
    }
  }

  Future<void> registerToken() async {
    final auth = ref.read(authControllerProvider);
    await requestPermissions(clinician: auth.user?.isDoctor ?? false);
    final token = await currentToken();
    if (token != null) await _sendToken(token);
  }

  Future<void> _sendToken(String token) async {
    if (ref.read(authControllerProvider).status != AuthStatus.signedIn) return;
    try {
      await ref.read(apiProvider).registerDevice(token, !kIsWeb && Platform.isIOS ? 'ios' : 'android');
    } catch (_) {}
  }

  void _navigate(Map<String, dynamic> data) {
    pendingRoute.value = deepLinkFor(data, ref.read(authControllerProvider).mode);
  }

  Future<void> _onLocalTap(NotificationResponse response) async {
    final data = _decode(response.payload);
    final caseId = toInt(data['case_id']);
    if (response.actionId == _actionAccept && caseId > 0) {
      try {
        await ref.read(apiProvider).acceptCase(caseId);
        pendingRoute.value = '/doctor/case/$caseId';
      } catch (_) {
        pendingRoute.value = '/doctor/incoming/$caseId'; // shows "no longer available" if taken
      }
      return;
    }
    if (response.actionId == _actionDecline && caseId > 0) {
      try {
        await ref.read(apiProvider).declineCase(caseId, reason: 'Declined from the notification');
      } catch (_) {}
      return;
    }
    _navigate(data);
  }
}

final pushServiceProvider = Provider<PushService>((ref) => PushService(ref));
