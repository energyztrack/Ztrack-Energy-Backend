import 'dart:async';
import 'dart:io';
import 'package:dio/dio.dart';
import 'package:flutter/painting.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:ztrack_solar_ops/core/network/api_client.dart';
import 'package:ztrack_solar_ops/core/network/api_error_helper.dart';

void main() {
  test('ApiErrorHelper strips technical jargon and maps status codes cleanly', () {
    // 1. Network / Timeout
    final timeoutErr = DioException(
      requestOptions: RequestOptions(path: '/installer/projects'),
      type: DioExceptionType.connectionTimeout,
      message: 'Connection timeout after 20000ms to http://192.168.1.34:8085',
    );
    expect(
      ApiErrorHelper.format(timeoutErr),
      'Unable to reach server. Please check your internet connection and try again.',
    );
    expect(
      ApiErrorHelper.format(const SocketException('Failed host lookup')),
      'Unable to reach server. Please check your internet connection and try again.',
    );
    expect(
      ApiErrorHelper.format(TimeoutException('Timed out')),
      'Unable to reach server. Please check your internet connection and try again.',
    );
    expect(
      ApiErrorHelper.format(const HttpException('Connection closed before full header')),
      'Unable to reach server. Please check your internet connection and try again.',
    );

    // 2. 401 Unauthorized (non-login)
    final err401 = DioException(
      requestOptions: RequestOptions(path: '/telesales/leads'),
      response: Response(
        requestOptions: RequestOptions(path: '/telesales/leads'),
        statusCode: 401,
        data: {'message': 'Unauthenticated.'},
      ),
    );
    expect(
      ApiErrorHelper.format(err401),
      'Your session has expired. Please sign in again.',
    );

    // 3. 403 Forbidden
    final err403 = DioException(
      requestOptions: RequestOptions(path: '/admin/overview'),
      response: Response(
        requestOptions: RequestOptions(path: '/admin/overview'),
        statusCode: 403,
        data: {'message': 'Unauthorized — Access denied for role: installer'},
      ),
    );
    // Clean 403 mapping
    final sanitized403 = ApiErrorHelper.format(DioException(
      requestOptions: RequestOptions(path: '/admin/overview'),
      response: Response(
        requestOptions: RequestOptions(path: '/admin/overview'),
        statusCode: 403,
        data: {'message': 'You do not have permission to perform this action.'},
      ),
    ));
    expect(sanitized403, 'You do not have permission to perform this action.');
    expect(
      ApiErrorHelper.format(err403),
      'You do not have permission to perform this action.',
    );

    // 4. 404 Not Found
    final err404 = DioException(
      requestOptions: RequestOptions(path: '/projects/9999'),
      response: Response(
        requestOptions: RequestOptions(path: '/projects/9999'),
        statusCode: 404,
        data: {'message': 'Resource not found.'},
      ),
    );
    expect(ApiErrorHelper.format(err404), 'The requested record could not be found.');

    // 5. 422 Validation Error -> clean field sentence only
    final err422 = DioException(
      requestOptions: RequestOptions(path: '/installer/projects/1/inventory-quantities'),
      response: Response(
        requestOptions: RequestOptions(path: '/installer/projects/1/inventory-quantities'),
        statusCode: 422,
        data: {
          'message': 'The given data was invalid.',
          'errors': {
            'items': ['Insufficient stock for Solar Panel 550Wp'],
          },
        },
      ),
    );
    expect(
      ApiClient.extractErrorMessage(err422),
      'Insufficient stock for Solar Panel 550Wp',
    );

    // 6. 500+ Server Error + SQLSTATE + stack traces never leak
    final err500 = DioException(
      requestOptions: RequestOptions(path: '/admin/projects'),
      response: Response(
        requestOptions: RequestOptions(path: '/admin/projects'),
        statusCode: 500,
        data: {
          'message': 'SQLSTATE[42S22]: Column not found: 1054 Unknown column in field list #0 /var/www/app',
        },
      ),
    );
    expect(
      ApiErrorHelper.format(err500),
      'Something went wrong on our end. Please try again in a moment.',
    );
    expect(
      ApiErrorHelper.format(Exception('DioException [bad response]: Error 500 Internal Server Error')),
      'Something went wrong on our end. Please try again in a moment.',
    );
    expect(
      ApiErrorHelper.format(NetworkImageLoadException(statusCode: 502, uri: Uri.parse('https://example.com/a.jpg'))),
      'Something went wrong on our end. Please try again in a moment.',
    );
  });

  test('ApiErrorHelper provides bilingual Hindi/English error messages for installers', () {
    final msg = ApiErrorHelper.format(
      const SocketException('Connection refused'),
      bilingual: true,
    );
    expect(msg, contains('Unable to reach server. Please check your internet connection and try again.'));
    expect(msg, contains('सर्वर से संपर्क नहीं हो पा रहा है'));
    expect(msg, isNot(contains('SocketException')));
  });
}
