import 'package:dio/dio.dart';

import '../l10n/strings.dart';

/// Error returned by the Musawo API envelope: { success: false, error: { code, message, fields } }.
class ApiException implements Exception {
  ApiException({required this.code, required this.message, this.statusCode, this.fields = const {}});

  final String code;
  final String message;
  final int? statusCode;
  final Map<String, String> fields;

  /// No connection, DNS failure or timeout: the offline SMS fallback applies.
  bool get isNetwork => code == 'network_error' || code == 'timeout';
  bool get isUnauthorized => statusCode == 401;

  factory ApiException.fromDio(DioException e) {
    if (e.error is ApiException) {
      return e.error as ApiException;
    }
    switch (e.type) {
      case DioExceptionType.connectionTimeout:
      case DioExceptionType.sendTimeout:
      case DioExceptionType.receiveTimeout:
        return ApiException(code: 'timeout', message: S.noInternet);
      case DioExceptionType.connectionError:
        return ApiException(code: 'network_error', message: S.noInternet);
      default:
        break;
    }
    final data = e.response?.data;
    if (data is Map && data['error'] is Map) {
      final err = data['error'] as Map;
      final fields = <String, String>{};
      if (err['fields'] is Map) {
        (err['fields'] as Map).forEach((k, v) => fields['$k'] = '$v');
      }
      return ApiException(
        code: '${err['code'] ?? 'error'}',
        message: '${err['message'] ?? S.somethingWrong}',
        statusCode: e.response?.statusCode,
        fields: fields,
      );
    }
    if (e.response == null && e.type == DioExceptionType.unknown) {
      return ApiException(code: 'network_error', message: S.noInternet);
    }
    return ApiException(code: 'http_${e.response?.statusCode ?? 0}', message: S.somethingWrong, statusCode: e.response?.statusCode);
  }

  @override
  String toString() => message;
}
