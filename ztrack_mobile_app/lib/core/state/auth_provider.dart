import 'package:dio/dio.dart';
import 'package:flutter/material.dart';
import 'package:shared_preferences/shared_preferences.dart';
import '../config/app_config.dart';
import '../network/api_client.dart';

class AuthProvider extends ChangeNotifier {
  final ApiClient _api = ApiClient.instance;

  Map<String, dynamic>? _user;
  String _language = 'en';
  bool _loading = false;
  String? _error;
  Future<void>? _logoutFuture;

  Map<String, dynamic>? get user => _user;
  bool get loggingOut => _logoutFuture != null;
  String get language => _language;
  bool get loading => _loading;
  String? get error => _error;
  static const Set<String> allowedLocationLinkRoles = {
    'super_admin',
    'admin',
    'sales_executive',
    'installer',
    'collection_team',
  };

  bool get isAuthenticated => _user != null;
  String get effectiveRole => (_user?['effective_role'] ?? 'employee').toString();
  bool get canViewConsumerLocationLink {
    if (_user == null) {
      return true;
    }
    return allowedLocationLinkRoles.contains(effectiveRole);
  }

  Future<void> bootstrap() async {
    final prefs = await SharedPreferences.getInstance();
    _language = prefs.getString('ztrack_lang') ?? 'en';

    final token = await _api.getToken();
    if (token == null || token.isEmpty) {
      notifyListeners();
      return;
    }

    try {
      final res = await _api.get('/me');
      final data = _api.unwrapData(res);
      _user = Map<String, dynamic>.from(data['user']);
      _language = (_user?['preferred_language'] ?? _language).toString();
    } catch (_) {
      await _api.clearToken();
      _user = null;
    }
    notifyListeners();
  }

  Future<bool> loginWithEmail(String email, String password) async {
    return _performLogin('/login', {'email': email.trim(), 'password': password});
  }

  Future<bool> loginWithPin(String phone, String pinCode) async {
    return _performLogin('/installer/pin-login', {'phone': phone.trim(), 'pin_code': pinCode.trim()});
  }

  Future<bool> _performLogin(String endpoint, Map<String, dynamic> payload) async {
    _loading = true;
    _error = null;
    notifyListeners();

    try {
      final res = await _api.post(endpoint, data: payload);
      final data = _api.unwrapData(res);
      final token = data['token']?.toString();
      if (token == null || token.isEmpty) {
        throw Exception('Login response missing token (HTTP ${res.statusCode})');
      }
      if (data['user'] is! Map) {
        throw Exception('Login response missing user (HTTP ${res.statusCode})');
      }
      await _api.saveToken(token);
      _user = Map<String, dynamic>.from(data['user'] as Map);
      _language = (_user?['preferred_language'] ?? _language).toString();
      final prefs = await SharedPreferences.getInstance();
      await prefs.setString('ztrack_lang', _language);
      return true;
    } catch (e) {
      if (e is DioException) {
        if (e.response != null) {
          _error = 'HTTP ${e.response!.statusCode}: ${ApiClient.extractErrorMessage(e)}';
        } else {
          _error = 'Cannot reach server at ${AppConfig.apiBaseUrl} (${e.type.name}): ${e.message ?? ''}';
        }
      } else {
        _error = ApiClient.extractErrorMessage(e);
      }
      debugPrint('[Auth] $endpoint failed: $_error');
      return false;
    } finally {
      _loading = false;
      notifyListeners();
    }
  }

  Future<void> toggleLanguage() async {
    final next = _language == 'en' ? 'hi' : 'en';
    _language = next;
    notifyListeners();

    final prefs = await SharedPreferences.getInstance();
    await prefs.setString('ztrack_lang', next);

    // Skip server sync while logging out: the bearer token is being revoked and
    // the call would only bounce with 401 Unauthenticated.
    if (_user != null && !loggingOut) {
      try {
        await _api.put('/profile/language', data: {'preferred_language': next});
      } catch (_) {}
    }
  }

  Future<void> registerFcmToken(String fcmToken) async {
    if (_user == null) return;
    try {
      await _api.post('/fcm-token', data: {'fcm_token': fcmToken});
    } catch (_) {}
  }

  @visibleForTesting
  void setAuthenticatedUserForTest(Map<String, dynamic>? user) {
    _user = user == null ? null : Map<String, dynamic>.from(user);
    notifyListeners();
  }

  /// Re-entrancy safe: concurrent/repeated taps share the in-flight logout
  /// instead of firing extra `POST /logout` calls with an already-revoked token.
  Future<void> logout() {
    final inFlight = _logoutFuture;
    if (inFlight != null) return inFlight;
    final future = _performLogout();
    _logoutFuture = future;
    notifyListeners(); // exposes loggingOut == true so buttons can disable
    return future;
  }

  Future<void> _performLogout() async {
    try {
      final token = await _api.getToken();
      if (token != null && token.isNotEmpty) {
        try {
          await _api.post('/logout');
        } catch (_) {}
      }
    } finally {
      await _api.clearToken();
      _user = null;
      _logoutFuture = null;
      notifyListeners();
    }
  }
}
