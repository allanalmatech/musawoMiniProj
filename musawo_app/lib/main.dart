import 'package:flutter/material.dart';
import 'package:flutter/services.dart';
import 'package:flutter_riverpod/flutter_riverpod.dart';

import 'app.dart';
import 'services/push_service.dart';

Future<void> main() async {
  WidgetsFlutterBinding.ensureInitialized();
  await SystemChrome.setPreferredOrientations([DeviceOrientation.portraitUp, DeviceOrientation.portraitDown]);
  final container = ProviderContainer();
  // Firebase, notification channels and launch-from-notification handling.
  await container.read(pushServiceProvider).init();
  runApp(UncontrolledProviderScope(container: container, child: const MusawoApp()));
}
