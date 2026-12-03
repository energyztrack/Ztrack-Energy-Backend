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

  /// Preserve R2 HTTPS & LAN HTTP URLs, rewrite local loopback fallback URLs to active API origin,
  /// and resolve relative media paths against the configured backend root.
  static String? resolveMediaUrl(String? urlOrPath, {String? baseUrl}) {
    if (urlOrPath == null) return null;
    final trimmed = urlOrPath.trim();
    if (trimmed.isEmpty) return null;
    final root = (baseUrl ?? AppConfig.apiBaseUrl).replaceFirst(RegExp(r'/api/?$'), '');
    if (trimmed.startsWith('https://')) {
      return trimmed;
    }
    if (trimmed.startsWith('http://')) {
      final uri = Uri.tryParse(trimmed);
      final rootUri = Uri.tryParse(root);
      if (uri != null && rootUri != null && _shouldRewriteToActiveOrigin(uri, rootUri)) {
        return uri
            .replace(
              scheme: rootUri.scheme,
              host: rootUri.host,
              port: rootUri.hasPort ? rootUri.port : null,
            )
            .toString();
      }
      return trimmed;
    }
    final cleanPath = trimmed.startsWith('/') ? trimmed : '/$trimmed';
    return '$root$cleanPath';
  }

  static bool _shouldRewriteToActiveOrigin(Uri uri, Uri rootUri) {
    final host = uri.host.toLowerCase();
    if (host == '127.0.0.1' ||
        host == 'localhost' ||
        host == '10.0.2.2' ||
        host == '0.0.0.0' ||
        host == '::1') {
      return true;
    }

    final isLocalMediaRoute =
        uri.path.startsWith('/media-fallback/') || uri.path.startsWith('/storage/');
    if (!isLocalMediaRoute) {
      return false;
    }

    final sameEndpoint =
        host == rootUri.host.toLowerCase() &&
        (uri.hasPort ? uri.port : null) == (rootUri.hasPort ? rootUri.port : null);
    if (sameEndpoint) {
      return false;
    }

    return _isPrivateIpv4(host);
  }

  static bool _isPrivateIpv4(String host) {
    final parts = host.split('.');
    if (parts.length != 4) return false;
    final a = int.tryParse(parts[0]);
    final b = int.tryParse(parts[1]);
    if (a == null || b == null) return false;
    return a == 10 || (a == 192 && b == 168) || (a == 172 && b >= 16 && b <= 31);
  }

  /// Attach Bearer token only for protected same-origin API / signed download endpoints.
  Future<Map<String, String>?> authHeadersForUrl(String resolvedUrl) async {
    final uri = Uri.tryParse(resolvedUrl);
    final rootUri = Uri.tryParse(AppConfig.apiBaseUrl.replaceFirst(RegExp(r'/api/?$'), ''));
    if (uri == null || rootUri == null) return null;
    if (uri.host.toLowerCase() != rootUri.host.toLowerCase()) return null;
    final needsAuth = uri.path.startsWith('/api/') || uri.path.startsWith('/downloads/');
    if (!needsAuth) return null;
    final token = await getToken();
    if (token == null || token.isEmpty) return null;
    return {'Authorization': 'Bearer $token'};
  }

  /// Normalize external location URLs (preserving https:// or prepending https:// to scheme-less links).
  static String? resolveExternalUrl(String? rawUrl) {
    if (rawUrl == null) return null;
    final trimmed = rawUrl.trim();
    if (trimmed.isEmpty) return null;
    if (trimmed.startsWith('http://') || trimmed.startsWith('https://')) {
      return trimmed;
    }
    return 'https://$trimmed';
  }

  static String extractErrorMessage(Object error) {
    if (error is DioException) {
      final status = error.response?.statusCode;
      final body = error.response?.data;
      if (body is Map) {
        String? fieldError;
        final errors = body['errors'];
        if (errors is Map && errors.isNotEmpty) {
          final first = errors.values.first;
          if (first is List && first.isNotEmpty) {
            fieldError = first.first.toString().trim();
          } else if (first != null) {
            fieldError = first.toString().trim();
          }
        }
        final msg = body['message']?.toString().trim();
        if (fieldError != null && fieldError.isNotEmpty) {
          if (msg != null &&
              msg.isNotEmpty &&
              msg != 'The given data was invalid.' &&
              !msg.startsWith(fieldError)) {
            return '$msg ($fieldError)';
          }
          return fieldError;
        }
        if (msg != null && msg.isNotEmpty) {
          return msg;
        }
      } else if (body is String && body.trim().isNotEmpty) {
        final plain = body.replaceAll(RegExp(r'<[^>]*>'), ' ').replaceAll(RegExp(r'\s+'), ' ').trim();
        if (plain.isNotEmpty) {
          final snippet = plain.length > 180 ? '${plain.substring(0, 180)}...' : plain;
          return status != null ? 'Server error ($status): $snippet' : snippet;
        }
      }

      if (error.type == DioExceptionType.connectionTimeout ||
          error.type == DioExceptionType.sendTimeout ||
          error.type == DioExceptionType.receiveTimeout) {
        return 'Request timed out while connecting to ${AppConfig.apiBaseUrl}.';
      }
      if (error.type == DioExceptionType.connectionError) {
        return 'Cannot reach server at ${AppConfig.apiBaseUrl}. Check Wi-Fi and server status.';
      }
      if (status != null) {
        return 'Server returned HTTP $status${error.message != null ? ': ${error.message}' : ''}';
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

  Future<Response<dynamic>> delete(String path, {dynamic data}) =>
      _dio.delete(path, data: data);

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
