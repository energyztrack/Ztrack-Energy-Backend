import 'package:flutter/material.dart';
import 'package:shared_preferences/shared_preferences.dart';
import '../network/api_client.dart';

class AuthProvider extends ChangeNotifier {
  final ApiClient _api = ApiClient.instance;

  Map<String, dynamic>? _user;
  String _language = 'en';
  bool _loading = false;
  String? _error;

  Map<String, dynamic>? get user => _user;
  String get language => _language;
  bool get loading => _loading;
  String? get error => _error;
  bool get isAuthenticated => _user != null;
  String get effectiveRole => (_user?['effective_role'] ?? 'employee').toString();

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
      _user = Map<String, dynamic>.from(res.data['user']);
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
      await _api.saveToken(res.data['token'].toString());
      _user = Map<String, dynamic>.from(res.data['user']);
      _language = (_user?['preferred_language'] ?? _language).toString();
      final prefs = await SharedPreferences.getInstance();
      await prefs.setString('ztrack_lang', _language);
      return true;
    } catch (e) {
      _error = e.toString().replaceFirst('Exception: ', '');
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

    if (_user != null) {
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

  Future<void> logout() async {
    try {
      await _api.post('/logout');
    } catch (_) {}
    await _api.clearToken();
    _user = null;
    notifyListeners();
  }
}
