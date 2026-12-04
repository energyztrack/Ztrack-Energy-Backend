import 'dart:async';
import 'dart:io';
import 'package:dio/dio.dart';
import 'package:flutter/widgets.dart';
import 'package:flutter_secure_storage/flutter_secure_storage.dart';
import '../config/app_config.dart';
import 'api_error_helper.dart';

class ApiClient {
  ApiClient._internal() {
    _dio = Dio(BaseOptions(
      baseUrl: AppConfig.apiBaseUrl,
      connectTimeout: const Duration(seconds: 6),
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
      onError: (error, handler) async {
        if (error.response?.statusCode == 401) {
          final path = error.requestOptions.path.toLowerCase();
          final isAuthRoute = path.endsWith('/login') ||
              path.endsWith('/installer/pin-login') ||
              path.endsWith('/logout');
          if (!isAuthRoute) {
            await clearToken();
            onUnauthorized?.call();
          }
          handler.next(error);
          return;
        }

        if (!_isWidgetTest &&
            !AppConfig.isExplicitRemoteBuild &&
            isConnectionFailure(error) &&
            error.requestOptions.extra['_retriedDiscovery'] != true &&
            error.requestOptions.data is! FormData) {
          final recovered = await rediscoverServer();
          if (recovered) {
            final retryOptions = error.requestOptions.copyWith(
              baseUrl: _dio.options.baseUrl,
              extra: <String, dynamic>{
                ...error.requestOptions.extra,
                '_retriedDiscovery': true,
              },
            );
            try {
              final response = await _dio.fetch<dynamic>(retryOptions);
              handler.resolve(response);
              return;
            } on DioException catch (retryError) {
              handler.next(retryError);
              return;
            }
          }
        }

        handler.next(error);
      },
    ));
  }

  static final ApiClient instance = ApiClient._internal();
  static const _tokenKey = 'ztrack_sanctum_token';
  static const _serverUrlKey = 'ztrack_api_base_url';
  final FlutterSecureStorage _storage = const FlutterSecureStorage();
  late final Dio _dio;
  final ValueNotifier<String> baseUrlNotifier = ValueNotifier<String>(AppConfig.apiBaseUrl);
  Future<bool>? _discoveryInFlight;
  VoidCallback? onUnauthorized;

  String get baseUrl => _dio.options.baseUrl;

  String get displayAuthority {
    final uri = Uri.tryParse(baseUrl);
    if (uri == null || uri.host.isEmpty) return baseUrl;
    return uri.hasPort ? '${uri.host}:${uri.port}' : uri.host;
  }

  static bool get _isWidgetTest {
    try {
      return WidgetsBinding.instance.runtimeType.toString().contains('TestWidgetsFlutterBinding');
    } catch (_) {
      return false;
    }
  }

  static bool isConnectionFailure(DioException error) {
    if (error.response != null) return false;
    switch (error.type) {
      case DioExceptionType.connectionTimeout:
      case DioExceptionType.connectionError:
        return true;
      case DioExceptionType.unknown:
        return error.error is SocketException || error.error is HandshakeException;
      default:
        return false;
    }
  }

  void setBaseUrl(String rawUrl) {
    final normalized = AppConfig.normalizeBaseUrl(rawUrl);
    if (normalized == null) return;
    _dio.options.baseUrl = normalized;
    if (baseUrlNotifier.value != normalized) {
      baseUrlNotifier.value = normalized;
    }
  }

  Future<String?> _safeReadStorage(String key) async {
    try {
      return await _storage.read(key: key);
    } catch (_) {
      return null;
    }
  }

  Future<void> _safeWriteStorage(String key, String value) async {
    try {
      await _storage.write(key: key, value: value);
    } catch (_) {}
  }

  Future<void> _safeDeleteStorage(String key) async {
    try {
      await _storage.delete(key: key);
    } catch (_) {}
  }

  /// Restore persisted server URL and confirm/failover active backend at app launch.
  Future<void> initialize() async {
    if (_isWidgetTest) return;

    final saved = await _safeReadStorage(_serverUrlKey);
    if (saved != null) {
      setBaseUrl(saved);
    }

    if (AppConfig.isExplicitRemoteBuild) return;

    // Fast parallel probe of persisted URL + USB adb reverse (127.0.0.1) + default LAN IP.
    final foundFast = await rediscoverServer(forceSubnetScan: false);
    if (!foundFast) {
      // Fall back cleanly to LAN subnet sweep if router reassigned the PC's DHCP IP.
      await rediscoverServer(forceSubnetScan: true);
    }
  }

  Future<bool> probeHealth(
    String normalizedBaseUrl, {
    Duration timeout = const Duration(milliseconds: 900),
  }) async {
    final probeDio = Dio(BaseOptions(
      baseUrl: normalizedBaseUrl,
      connectTimeout: timeout,
      receiveTimeout: timeout,
      headers: const {'Accept': 'application/json'},
    ));
    try {
      final res = await probeDio.get('/health');
      final data = unwrapPayload(res.data);
      return res.statusCode == 200 && data['service'] == 'ztrack-solar-api';
    } catch (_) {
      return false;
    } finally {
      probeDio.close(force: true);
    }
  }

  /// Discover a reachable Ztrack backend (persisted/USB adb reverse/LAN DHCP sweep).
  Future<bool> rediscoverServer({bool forceSubnetScan = true}) {
    final active = _discoveryInFlight;
    if (active != null) return active;

    final future = _runDiscovery(forceSubnetScan: forceSubnetScan)
        .whenComplete(() => _discoveryInFlight = null);
    _discoveryInFlight = future;
    return future;
  }

  Future<bool> _runDiscovery({required bool forceSubnetScan}) async {
    if (_isWidgetTest) return false;

    final saved = await _safeReadStorage(_serverUrlKey);
    final candidates = <String>[];
    final seen = <String>{};

    void addCandidate(String? raw) {
      if (raw == null) return;
      final norm = AppConfig.normalizeBaseUrl(raw);
      if (norm != null && seen.add(norm)) {
        candidates.add(norm);
      }
    }

    addCandidate(baseUrl);
    addCandidate(saved);
    for (final c in AppConfig.fastDiscoveryCandidates) {
      addCandidate(c);
    }

    if (candidates.isNotEmpty) {
      final primary = candidates.first;
      if (await probeHealth(primary, timeout: const Duration(milliseconds: 500))) {
        setBaseUrl(primary);
        await _safeWriteStorage(_serverUrlKey, primary);
        debugPrint('[ApiClient] Connected via primary endpoint: $primary');
        return true;
      }

      final fallbacks = candidates.skip(1).toList();
      if (fallbacks.isNotEmpty) {
        final results = await Future.wait(
          fallbacks.map((url) => probeHealth(url, timeout: const Duration(milliseconds: 800))),
        );
        for (var i = 0; i < fallbacks.length; i++) {
          if (results[i]) {
            final winner = fallbacks[i];
            setBaseUrl(winner);
            await _safeWriteStorage(_serverUrlKey, winner);
            debugPrint('[ApiClient] Failed over to reachable endpoint: $winner');
            return true;
          }
        }
      }
    }

    if (!forceSubnetScan || AppConfig.isExplicitRemoteBuild) {
      return false;
    }

    final discovered = await _scanLocalSubnetsForServer(alreadyTried: seen);
    if (discovered != null) {
      setBaseUrl(discovered);
      await _safeWriteStorage(_serverUrlKey, discovered);
      debugPrint('[ApiClient] Discovered LAN backend: $discovered');
      return true;
    }

    return false;
  }

  Future<String?> _scanLocalSubnetsForServer({required Set<String> alreadyTried}) async {
    try {
      final interfaces = await NetworkInterface.list(
        includeLoopback: false,
        type: InternetAddressType.IPv4,
      );

      final orderedInterfaces = List<NetworkInterface>.from(interfaces)
        ..sort((a, b) {
          int score(String name) {
            final lower = name.toLowerCase();
            if (lower.startsWith('wlan') || lower.contains('wi-fi') || lower.contains('wifi')) {
              return 0;
            }
            if (lower.startsWith('eth') || lower.startsWith('en')) return 1;
            return 2;
          }

          return score(a.name).compareTo(score(b.name));
        });

      final scannedPrefixes = <String>{};
      for (final iface in orderedInterfaces) {
        final ifName = iface.name.toLowerCase();
        if (ifName.startsWith('rmnet') ||
            ifName.startsWith('ccmni') ||
            ifName.startsWith('tun') ||
            ifName.startsWith('ppp') ||
            ifName.startsWith('dummy')) {
          continue;
        }
        for (final addr in iface.addresses) {
          if (!_isPrivateIpv4(addr.address)) continue;
          final octets = addr.address.split('.');
          final prefix = '${octets[0]}.${octets[1]}.${octets[2]}';
          if (!scannedPrefixes.add(prefix)) continue;
          if (scannedPrefixes.length > 2) return null;

          final targets = <String>[];
          for (var last = 1; last <= 254; last++) {
            final ip = '$prefix.$last';
            if (ip == addr.address) continue;
            final candidateUrl = 'http://$ip:${AppConfig.defaultDevPort}/api';
            if (!alreadyTried.contains(candidateUrl)) {
              targets.add(ip);
            }
          }

          for (var offset = 0; offset < targets.length; offset += 64) {
            final chunk = targets.sublist(
              offset,
              (offset + 64) > targets.length ? targets.length : offset + 64,
            );
            final openIps = await Future.wait(
              chunk.map((ip) async {
                Socket? sock;
                try {
                  sock = await Socket.connect(
                    ip,
                    AppConfig.defaultDevPort,
                    timeout: const Duration(milliseconds: 280),
                  );
                  return ip;
                } catch (_) {
                  return null;
                } finally {
                  try {
                    sock?.destroy();
                  } catch (_) {}
                }
              }),
            );

            for (final openIp in openIps.whereType<String>()) {
              final url = 'http://$openIp:${AppConfig.defaultDevPort}/api';
              if (await probeHealth(url, timeout: const Duration(milliseconds: 900))) {
                return url;
              }
            }
          }
        }
      }
    } catch (_) {}
    return null;
  }

  Future<({bool ok, String? normalizedUrl, String? error})> testAndSaveBaseUrl(
    String rawInput,
  ) async {
    final normalized = AppConfig.normalizeBaseUrl(rawInput);
    if (normalized == null) {
      return (
        ok: false,
        normalizedUrl: null,
        error: 'Enter a valid IP or URL (e.g. 192.168.1.34:8085 or 127.0.0.1:8085).',
      );
    }

    final reachable = await probeHealth(normalized, timeout: const Duration(seconds: 3));
    if (!reachable) {
      return (
        ok: false,
        normalizedUrl: normalized,
        error: 'Unable to reach Ztrack API health check at $normalized.',
      );
    }

    setBaseUrl(normalized);
    await _safeWriteStorage(_serverUrlKey, normalized);
    return (ok: true, normalizedUrl: normalized, error: null);
  }

  Future<void> resetBaseUrlToDefault() async {
    await _safeDeleteStorage(_serverUrlKey);
    setBaseUrl(AppConfig.apiBaseUrl);
  }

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
    final root = (baseUrl ?? instance.baseUrl).replaceFirst(RegExp(r'/api/?$'), '');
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
    final rootUri = Uri.tryParse(baseUrl.replaceFirst(RegExp(r'/api/?$'), ''));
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

  static String extractErrorMessage(Object error, {bool bilingual = false}) {
    return ApiErrorHelper.format(error, bilingual: bilingual);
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
    Duration? sendTimeout,
    Duration? receiveTimeout,
  }) async {
    Future<FormData> buildFormData() async {
      final map = <String, dynamic>{...fields};
      for (final entry in files.entries) {
        final pathSegments = entry.value.uri.pathSegments;
        final fileName = pathSegments.isNotEmpty ? pathSegments.last : entry.key;
        map[entry.key] = await MultipartFile.fromFile(
          entry.value.path,
          filename: fileName,
        );
      }
      return FormData.fromMap(map);
    }

    final reqOptions = Options(
      contentType: 'multipart/form-data',
      sendTimeout: sendTimeout ?? const Duration(seconds: 120),
      receiveTimeout: receiveTimeout ?? const Duration(seconds: 120),
    );

    try {
      return await _dio.post(
        path,
        data: await buildFormData(),
        options: reqOptions,
      );
    } on DioException catch (e) {
      if (!_isWidgetTest &&
          !AppConfig.isExplicitRemoteBuild &&
          isConnectionFailure(e) &&
          await rediscoverServer()) {
        return await _dio.post(
          path,
          data: await buildFormData(),
          options: reqOptions,
        );
      }
      rethrow;
    }
  }
}
