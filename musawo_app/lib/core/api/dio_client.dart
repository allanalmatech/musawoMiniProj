import 'dart:async';

import 'package:dio/dio.dart';

import '../config/env.dart';
import '../storage/secure_storage.dart';
import 'api_exception.dart';

/// HTTP client for the Musawo API.
///
/// * adds "Authorization: Bearer <access token>" to every request
/// * on a 401 for an expired / invalid access token, refreshes the token pair
///   once (rotating refresh token), then repeats the original request
/// * parallel requests that hit a 401 share one refresh
/// * when the refresh fails the tokens are cleared and [onSessionExpired] runs
/// * unwraps the { success, data, error } envelope: [get]/[post]/... return `data`
class ApiClient {
  ApiClient({required this.storage, String? baseUrl, Dio? dio, Dio? refreshDio, this.onSessionExpired})
      : dio = dio ?? Dio(),
        _refreshDio = refreshDio ?? Dio() {
    final options = BaseOptions(
      baseUrl: baseUrl ?? Env.apiBaseUrl,
      connectTimeout: const Duration(seconds: 15),
      receiveTimeout: const Duration(seconds: 20),
      sendTimeout: const Duration(seconds: 30),
      headers: {'Accept': 'application/json'},
      contentType: Headers.jsonContentType,
    );
    this.dio.options = options;
    _refreshDio.options = options.copyWith();
    this.dio.interceptors.add(InterceptorsWrapper(onRequest: _onRequest, onError: _onError));
  }

  final Dio dio;
  final Dio _refreshDio;
  final TokenStorage storage;
  void Function()? onSessionExpired;
  Completer<bool>? _refreshing;

  static const _noAuthPaths = ['/auth/login', '/auth/refresh', '/auth/register/student', '/auth/register/doctor', '/auth/forgot-password', '/auth/reset-password'];

  Future<void> _onRequest(RequestOptions options, RequestInterceptorHandler handler) async {
    if (!_noAuthPaths.contains(options.path)) {
      final token = await storage.accessToken;
      if (token != null && token.isNotEmpty) {
        options.headers['Authorization'] = 'Bearer $token';
      }
    }
    handler.next(options);
  }

  Future<void> _onError(DioException err, ErrorInterceptorHandler handler) async {
    final response = err.response;
    final options = err.requestOptions;
    final code = response?.data is Map && response!.data['error'] is Map ? '${response.data['error']['code']}' : '';
    final refreshable = response?.statusCode == 401 &&
        !_noAuthPaths.contains(options.path) &&
        options.extra['retried'] != true &&
        (code == 'token_expired' || code == 'token_invalid' || code == 'unauthenticated');
    if (!refreshable) {
      handler.next(err);
      return;
    }
    final refreshed = await refreshTokens();
    if (!refreshed) {
      handler.next(err);
      return;
    }
    try {
      final token = await storage.accessToken;
      options.headers['Authorization'] = 'Bearer $token';
      options.extra['retried'] = true;
      final retry = await dio.fetch<dynamic>(options);
      handler.resolve(retry);
    } on DioException catch (e) {
      handler.next(e);
    }
  }

  /// Exchange the refresh token for a new pair. Returns false (and ends the session) on failure.
  Future<bool> refreshTokens() async {
    if (_refreshing != null) {
      return _refreshing!.future;
    }
    final completer = Completer<bool>();
    _refreshing = completer;
    try {
      final refresh = await storage.refreshToken;
      if (refresh == null || refresh.isEmpty) {
        throw StateError('no refresh token');
      }
      final res = await _refreshDio.post<dynamic>('/auth/refresh', data: {'refresh_token': refresh});
      final tokens = (res.data as Map)['data']['tokens'] as Map;
      await storage.saveTokens('${tokens['access_token']}', '${tokens['refresh_token']}');
      completer.complete(true);
    } catch (_) {
      await storage.clear();
      completer.complete(false);
      onSessionExpired?.call();
    } finally {
      _refreshing = null;
    }
    return completer.future;
  }

  dynamic _unwrap(Response<dynamic> res) {
    final body = res.data;
    if (body is Map && body.containsKey('success')) {
      if (body['success'] == true) {
        return body['data'];
      }
      final err = body['error'] is Map ? body['error'] as Map : const {};
      throw ApiException(code: '${err['code'] ?? 'error'}', message: '${err['message'] ?? 'Error'}', statusCode: res.statusCode);
    }
    return body;
  }

  Future<dynamic> _send(Future<Response<dynamic>> Function() call) async {
    try {
      return _unwrap(await call());
    } on DioException catch (e) {
      throw ApiException.fromDio(e);
    }
  }

  Future<dynamic> get(String path, {Map<String, dynamic>? query}) => _send(() => dio.get<dynamic>(path, queryParameters: query));
  Future<dynamic> post(String path, [Object? body]) => _send(() => dio.post<dynamic>(path, data: body ?? const <String, dynamic>{}));
  Future<dynamic> put(String path, [Object? body]) => _send(() => dio.put<dynamic>(path, data: body ?? const <String, dynamic>{}));
  Future<dynamic> delete(String path) => _send(() => dio.delete<dynamic>(path));
}
