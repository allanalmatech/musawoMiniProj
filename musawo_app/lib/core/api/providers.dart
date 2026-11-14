import 'package:flutter_riverpod/flutter_riverpod.dart';

import '../storage/secure_storage.dart';
import 'dio_client.dart';

final tokenStorageProvider = Provider<TokenStorage>((ref) => TokenStorage());

/// The shared API client. The auth controller sets [ApiClient.onSessionExpired].
final apiClientProvider = Provider<ApiClient>((ref) => ApiClient(storage: ref.watch(tokenStorageProvider)));
