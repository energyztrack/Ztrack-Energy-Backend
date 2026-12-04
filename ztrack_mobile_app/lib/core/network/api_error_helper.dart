import 'dart:async';
import 'dart:io';
import 'package:dio/dio.dart';
import 'package:flutter/painting.dart';

class ApiErrorHelper {
  static const String networkErrorEn =
      'Unable to reach server. Please check your internet connection and try again.';
  static const String networkErrorHi =
      'सर्वर से संपर्क नहीं हो पा रहा है। कृपया अपना इंटरनेट कनेक्शन जांचें और फिर से प्रयास करें।';

  static const String unauthorizedEn =
      'Your session has expired. Please sign in again.';
  static const String unauthorizedHi =
      'आपका सत्र समाप्त हो गया है। कृपया फिर से लॉगिन करें।';

  static const String forbiddenEn =
      'You do not have permission to perform this action.';
  static const String forbiddenHi =
      'आपको यह कार्य करने की अनुमति नहीं है।';

  static const String notFoundEn =
      'The requested record could not be found.';
  static const String notFoundHi =
      'अनुरोधित रिकॉर्ड नहीं मिला।';

  static const String validationFallbackEn =
      'Please check the entered details and try again.';
  static const String validationFallbackHi =
      'कृपया दर्ज की गई जानकारी जांचें और फिर से प्रयास करें।';

  static const String rateLimitEn =
      'Too many attempts. Please wait a moment and try again.';
  static const String rateLimitHi =
      'बहुत अधिक प्रयास किए गए हैं। कृपया कुछ समय बाद फिर से प्रयास करें।';

  static const String serverErrorEn =
      'Something went wrong on our end. Please try again in a moment.';
  static const String serverErrorHi =
      'हमारी ओर से कुछ तकनीकी समस्या आई है। कृपया कुछ समय बाद फिर से प्रयास करें।';

  static final RegExp _technicalNoisePattern = RegExp(
    r'(DioException|SocketException|HttpException|HandshakeException|TlsException|'
    r'TimeoutException|ClientException|FormatException|NetworkImageLoadException|'
    r'SQLSTATE|PDOException|QueryException|Stack\s*trace|#0\s+|'
    r'\bHTTP\s*[45]\d{2}\b|\bError\s*[45]\d{2}\b|statusCode|status\s*code|'
    r'Internal Server Error|XMLHttpRequest|Connection refused|Connection reset|'
    r'Failed host lookup|<!doctype|<html|Unexpected status|errno)',
    caseSensitive: false,
  );

  static final RegExp _networkHintPattern = RegExp(
    r'(SocketException|TimeoutException|HandshakeException|Connection refused|'
    r'Connection reset|Connection closed|Failed host lookup|Network is unreachable|'
    r'Software caused connection abort|timed out|XMLHttpRequest|connectionError)',
    caseSensitive: false,
  );

  static String format(Object error, {bool bilingual = false}) {
    if (error is DioException) {
      return _fromDio(error, bilingual: bilingual);
    }

    if (error is SocketException ||
        error is TimeoutException ||
        error is HttpException ||
        error is HandshakeException) {
      return _pick(networkErrorEn, networkErrorHi, bilingual);
    }

    if (error is NetworkImageLoadException) {
      return forStatusCode(error.statusCode, bilingual: bilingual);
    }

    if (error is FormatException) {
      return _pick(serverErrorEn, serverErrorHi, bilingual);
    }

    final raw = error
        .toString()
        .replaceFirst(RegExp(r'^(?:Exception|StateError|Bad state|Error):\s*'), '')
        .trim();

    if (raw.isEmpty) {
      return _pick(serverErrorEn, serverErrorHi, bilingual);
    }

    if (_networkHintPattern.hasMatch(raw)) {
      return _pick(networkErrorEn, networkErrorHi, bilingual);
    }

    if (_technicalNoisePattern.hasMatch(raw)) {
      return _pick(serverErrorEn, serverErrorHi, bilingual);
    }

    return raw;
  }

  static String forStatusCode(
    int? status, {
    String? serverMessage,
    String? requestPath,
    bool bilingual = false,
  }) {
    final cleanServer = _cleanSentence(serverMessage);
    final path = (requestPath ?? '').toLowerCase();
    final isLoginRequest =
        path.endsWith('/login') || path.endsWith('/installer/pin-login');

    if (status == null) {
      return _pick(networkErrorEn, networkErrorHi, bilingual);
    }

    if (status >= 500) {
      return _pick(serverErrorEn, serverErrorHi, bilingual);
    }

    if (status == 401 || status == 419) {
      if (isLoginRequest &&
          cleanServer != null &&
          !cleanServer.toLowerCase().contains('unauthenticated')) {
        if (bilingual && cleanServer.toLowerCase().contains('pin')) {
          return '$cleanServer / गलत मोबाइल नंबर या 4-अंकीय पिन।';
        }
        return cleanServer;
      }
      return _pick(unauthorizedEn, unauthorizedHi, bilingual);
    }

    if (status == 403) {
      if (cleanServer != null &&
          (cleanServer.toLowerCase().contains('deactivated') ||
              cleanServer.toLowerCase().contains('assigned to another'))) {
        return cleanServer;
      }
      return _pick(forbiddenEn, forbiddenHi, bilingual);
    }

    if (status == 404) {
      return _pick(notFoundEn, notFoundHi, bilingual);
    }

    if (status == 422) {
      if (cleanServer != null) {
        return cleanServer;
      }
      return _pick(validationFallbackEn, validationFallbackHi, bilingual);
    }

    if (status == 429) {
      if (cleanServer != null &&
          !cleanServer.toLowerCase().contains('too many attempts.')) {
        return bilingual
            ? '$cleanServer / बहुत अधिक प्रयास। कृपया कुछ समय बाद फिर प्रयास करें।'
            : cleanServer;
      }
      return _pick(rateLimitEn, rateLimitHi, bilingual);
    }

    if (cleanServer != null) {
      return cleanServer;
    }

    return _pick(serverErrorEn, serverErrorHi, bilingual);
  }

  static String _fromDio(DioException error, {required bool bilingual}) {
    final status = error.response?.statusCode;
    final path = error.requestOptions.path;

    if (error.type == DioExceptionType.connectionTimeout ||
        error.type == DioExceptionType.sendTimeout ||
        error.type == DioExceptionType.receiveTimeout ||
        error.type == DioExceptionType.connectionError ||
        error.type == DioExceptionType.badCertificate) {
      return _pick(networkErrorEn, networkErrorHi, bilingual);
    }

    if (error.response == null) {
      final underlying = error.error;
      if (underlying is SocketException ||
          underlying is TimeoutException ||
          underlying is HttpException ||
          underlying is HandshakeException ||
          error.type == DioExceptionType.unknown ||
          _networkHintPattern.hasMatch(error.message ?? '')) {
        return _pick(networkErrorEn, networkErrorHi, bilingual);
      }
      return _pick(networkErrorEn, networkErrorHi, bilingual);
    }

    if (status != null && status >= 500) {
      return _pick(serverErrorEn, serverErrorHi, bilingual);
    }

    String? extracted;
    final body = error.response?.data;
    if (body is Map) {
      String? fieldError;
      final errors = body['errors'];
      if (errors is Map && errors.isNotEmpty) {
        final first = errors.values.first;
        if (first is List && first.isNotEmpty) {
          fieldError = first.first?.toString().trim();
        } else if (first != null) {
          fieldError = first.toString().trim();
        }
      }

      final msg = body['message']?.toString().trim();
      final cleanField = _cleanSentence(fieldError);
      final cleanMsg = _cleanSentence(
        msg == 'The given data was invalid.' ? null : msg,
      );

      if (status == 422) {
        extracted = cleanField ?? cleanMsg;
      } else {
        extracted = cleanField ?? cleanMsg;
      }
    }

    return forStatusCode(
      status,
      serverMessage: extracted,
      requestPath: path,
      bilingual: bilingual,
    );
  }

  static String? _cleanSentence(String? raw) {
    if (raw == null) return null;
    var text = raw
        .replaceAll(RegExp(r'<[^>]*>'), ' ')
        .replaceAll(RegExp(r'\s+'), ' ')
        .replaceFirst(RegExp(r'^(?:Error|HTTP)\s*\d{3}\s*[:\-–]\s*', caseSensitive: false), '')
        .replaceFirst(RegExp(r'\s*\(and \d+ more errors?\)\.?$', caseSensitive: false), '')
        .trim();

    if (text.isEmpty) return null;
    if (_technicalNoisePattern.hasMatch(text)) return null;
    return text;
  }

  static String _pick(String english, String hindi, bool bilingual) {
    return bilingual ? '$english\n$hindi' : english;
  }
}
