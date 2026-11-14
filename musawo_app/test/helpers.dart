import 'dart:convert';
import 'dart:typed_data';

import 'package:dio/dio.dart';
import 'package:musawo/core/storage/secure_storage.dart';

/// In-memory token storage (no platform channels in tests).
class FakeTokenStorage extends TokenStorage {
  FakeTokenStorage({String? access, String? refresh}) {
    _values['a'] = access;
    _values['r'] = refresh;
  }
  final Map<String, String?> _values = {};

  @override
  Future<String?> get accessToken async => _values['a'];
  @override
  Future<String?> get refreshToken async => _values['r'];
  @override
  Future<void> saveTokens(String access, String refresh) async {
    _values['a'] = access;
    _values['r'] = refresh;
  }

  @override
  Future<void> clear() async {
    _values['a'] = null;
    _values['r'] = null;
  }

  @override
  Future<String?> get activeRole async => _values['role'];
  @override
  Future<void> saveActiveRole(String role) async => _values['role'] = role;
}

typedef Handler = (int, Map<String, dynamic>) Function(RequestOptions options);

/// Dio adapter that answers requests from a function instead of the network.
class FakeAdapter implements HttpClientAdapter {
  FakeAdapter(this.handler);
  final Handler handler;
  final List<RequestOptions> requests = [];

  @override
  Future<ResponseBody> fetch(RequestOptions options, Stream<Uint8List>? requestStream, Future<void>? cancelFuture) async {
    requests.add(options);
    final (status, body) = handler(options);
    return ResponseBody.fromString(jsonEncode(body), status, headers: {
      Headers.contentTypeHeader: [Headers.jsonContentType],
    });
  }

  @override
  void close({bool force = false}) {}
}

Map<String, dynamic> ok(dynamic data) => {'success': true, 'data': data, 'error': null};
Map<String, dynamic> err(String code, String message, [Map<String, String>? fields]) =>
    {'success': false, 'data': null, 'error': {'code': code, 'message': message, if (fields != null) 'fields': fields}};
