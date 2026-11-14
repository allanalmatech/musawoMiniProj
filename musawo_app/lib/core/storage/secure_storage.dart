import 'package:flutter_secure_storage/flutter_secure_storage.dart';

/// Tokens are kept only in the platform keystore (Android Keystore / iOS Keychain).
class TokenStorage {
  TokenStorage([FlutterSecureStorage? storage])
      : _storage = storage ??
            const FlutterSecureStorage(
              aOptions: AndroidOptions(encryptedSharedPreferences: true),
              iOptions: IOSOptions(accessibility: KeychainAccessibility.first_unlock),
            );

  final FlutterSecureStorage _storage;

  static const _access = 'musawo_access_token';
  static const _refresh = 'musawo_refresh_token';
  static const _role = 'musawo_active_role';

  Future<String?> get accessToken => _storage.read(key: _access);
  Future<String?> get refreshToken => _storage.read(key: _refresh);

  Future<void> saveTokens(String access, String refresh) async {
    await _storage.write(key: _access, value: access);
    await _storage.write(key: _refresh, value: refresh);
  }

  Future<void> clear() async {
    await _storage.delete(key: _access);
    await _storage.delete(key: _refresh);
  }

  Future<String?> get activeRole => _storage.read(key: _role);
  Future<void> saveActiveRole(String role) => _storage.write(key: _role, value: role);
}
