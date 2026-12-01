import 'dart:io';
import 'package:dio/dio.dart';
import 'package:flutter_secure_storage/flutter_secure_storage.dart';
import '../config/app_config.dart';

class ApiClient {
  ApiClient._internal() {
    _dio = Dio(BaseOptions(
      baseUrl: AppConfig.apiBaseUrl,
      connectTimeout: const Duration(seconds: 20),
      receiveTimeout: const Duration(seconds: 30),
      headers: {'Accept': 'application/json'},
    ));

    _dio.interceptors.add(InterceptorsWrapper(
      onRequest: (options, handler) async {
        final token = await _storage.read(key: _tokenKey);
        if (token != null && token.isNotEmpty) {
          options.headers['Authorization'] = 'Bearer $token';
        }
        handler.next(options);
      },
    ));
  }

  static final ApiClient instance = ApiClient._internal();
  static const _tokenKey = 'ztrack_sanctum_token';
  final FlutterSecureStorage _storage = const FlutterSecureStorage();
  late final Dio _dio;

  Future<void> saveToken(String token) => _storage.write(key: _tokenKey, value: token);
  Future<String?> getToken() => _storage.read(key: _tokenKey);
  Future<void> clearToken() => _storage.delete(key: _tokenKey);

  /// Extract payload from standardized `{ status, message, data }` API envelope.
  static Map<String, dynamic> unwrapPayload(dynamic raw) {
    if (raw is Map) {
      final map = Map<String, dynamic>.from(raw);
      final nested = map['data'];
      if (nested is Map) {
        return Map<String, dynamic>.from(nested);
      }
      return map;
    }
    return <String, dynamic>{};
  }

  Map<String, dynamic> unwrapData(Response<dynamic> response) =>
      unwrapPayload(response.data);

  /// Return absolute R2 HTTPS URLs verbatim without prepending local API host.
  static String? resolveMediaUrl(String? urlOrPath, {String? baseUrl}) {
    if (urlOrPath == null) return null;
    final trimmed = urlOrPath.trim();
    if (trimmed.isEmpty) return null;
    if (trimmed.startsWith('https://') || trimmed.startsWith('http://')) {
      return trimmed;
    }
    final root = (baseUrl ?? AppConfig.apiBaseUrl).replaceFirst(RegExp(r'/api/?$'), '');
    final cleanPath = trimmed.startsWith('/') ? trimmed : '/$trimmed';
    return '$root$cleanPath';
  }

  static String extractErrorMessage(Object error) {
    if (error is DioException) {
      final body = error.response?.data;
      if (body is Map) {
        final errors = body['errors'];
        if (errors is Map && errors.isNotEmpty) {
          final first = errors.values.first;
          if (first is List && first.isNotEmpty) {
            return first.first.toString();
          }
          return first.toString();
        }
        if (body['message'] != null && body['message'].toString().isNotEmpty) {
          return body['message'].toString();
        }
      }
      return error.message ?? 'Network request failed';
    }
    return error.toString().replaceFirst('Exception: ', '');
  }

  Future<Response<dynamic>> get(String path, {Map<String, dynamic>? query}) =>
      _dio.get(path, queryParameters: query);

  Future<Response<dynamic>> post(String path, {dynamic data}) =>
      _dio.post(path, data: data);

  Future<Response<dynamic>> put(String path, {dynamic data}) =>
      _dio.put(path, data: data);

  Future<Response<dynamic>> patch(String path, {dynamic data}) =>
      _dio.patch(path, data: data);

  Future<Response<dynamic>> postMultipart(
    String path, {
    required Map<String, dynamic> fields,
    required Map<String, File> files,
  }) async {
    final map = <String, dynamic>{...fields};
    for (final entry in files.entries) {
      final pathSegments = entry.value.uri.pathSegments;
      final fileName = pathSegments.isNotEmpty ? pathSegments.last : entry.key;
      map[entry.key] = await MultipartFile.fromFile(
        entry.value.path,
        filename: fileName,
      );
    }
    return _dio.post(
      path,
      data: FormData.fromMap(map),
      options: Options(contentType: 'multipart/form-data'),
    );
  }
}
