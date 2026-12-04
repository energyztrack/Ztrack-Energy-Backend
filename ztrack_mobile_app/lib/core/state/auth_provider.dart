import 'package:dio/dio.dart';
import 'package:flutter/material.dart';
import 'package:shared_preferences/shared_preferences.dart';
import '../network/api_client.dart';
import '../network/api_error_helper.dart';
import '../routing/app_routes.dart';

class AuthProvider extends ChangeNotifier {
  AuthProvider() {
    _api.onUnauthorized = _handleUnauthorizedSession;
  }

  final ApiClient _api = ApiClient.instance;

  Map<String, dynamic>? _user;
  String _language = 'en';
  bool _loading = false;
  String? _error;
  Future<void>? _logoutFuture;
  bool _handlingUnauthorized = false;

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
  String get subRole => (_user?['sub_role'] ?? '').toString();
  bool get isSupervisor => _user?['is_supervisor'] == true;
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
    } on DioException catch (e) {
      if (e.response?.statusCode == 401 || e.response?.statusCode == 403) {
        await _api.clearToken();
      }
      _user = null;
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
    return _performLogin(
      '/installer/pin-login',
      {'phone': phone.trim(), 'pin_code': pinCode.trim()},
      bilingualErrors: true,
    );
  }

  Future<bool> _performLogin(
    String endpoint,
    Map<String, dynamic> payload, {
    bool bilingualErrors = false,
  }) async {
    _loading = true;
    _error = null;
    notifyListeners();

    try {
      final res = await _api.post(endpoint, data: payload);
      final data = _api.unwrapData(res);
      final token = data['token']?.toString();
      if (token == null || token.isEmpty) {
        throw Exception('Unable to complete sign-in. Please try again.');
      }
      if (data['user'] is! Map) {
        throw Exception('Unable to load your profile. Please try again.');
      }
      await _api.saveToken(token);
      _user = Map<String, dynamic>.from(data['user'] as Map);
      _language = (_user?['preferred_language'] ?? _language).toString();
      final prefs = await SharedPreferences.getInstance();
      await prefs.setString('ztrack_lang', _language);
      return true;
    } catch (e) {
      debugPrint('[Auth] $endpoint failed: $e');
      _error = ApiErrorHelper.format(
        e,
        bilingual: bilingualErrors || _language == 'hi',
      );
      return false;
    } finally {
      _loading = false;
      notifyListeners();
    }
  }

  void _handleUnauthorizedSession() {
    if (_handlingUnauthorized || _logoutFuture != null || _user == null) {
      return;
    }
    _handlingUnauthorized = true;
    final wasInstaller = effectiveRole == 'installer';
    _user = null;
    _error = (wasInstaller || _language == 'hi')
        ? '${ApiErrorHelper.unauthorizedEn}\n${ApiErrorHelper.unauthorizedHi}'
        : ApiErrorHelper.unauthorizedEn;
    notifyListeners();

    final nav = AppRoutes.navigatorKey.currentState;
    if (nav != null) {
      nav.pushNamedAndRemoveUntil(AppRoutes.login, (_) => false);
    }
    _handlingUnauthorized = false;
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
