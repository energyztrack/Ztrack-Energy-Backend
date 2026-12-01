import 'package:flutter/material.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:provider/provider.dart';
import 'package:shared_preferences/shared_preferences.dart';
import 'package:ztrack_solar_ops/core/l10n/app_strings.dart';
import 'package:ztrack_solar_ops/core/network/api_client.dart';
import 'package:ztrack_solar_ops/core/state/auth_provider.dart';
import 'package:ztrack_solar_ops/features/auth/login_screen.dart';

void main() {
  test('AppStrings provides both English and Hindi labels', () {
    const en = AppStrings('en');
    const hi = AppStrings('hi');

    expect(en.isHindi, isFalse);
    expect(hi.isHindi, isTrue);
    expect(en.signIn, 'Sign In');
    expect(hi.signIn, 'लॉगिन करें');
    expect(hi.mandatoryBarcodes, contains('बारकोड'));
  });

  test('ApiClient unwraps standardized data envelope and preserves absolute R2 HTTPS URLs', () {
    final payload = ApiClient.unwrapPayload({
      'status': true,
      'message': 'OK',
      'data': {
        'pdf_r2_url': 'https://media.ztrackenergy.com/quotations/ZTQ-2026-0001.pdf',
      },
    });
    expect(payload['pdf_r2_url'], 'https://media.ztrackenergy.com/quotations/ZTQ-2026-0001.pdf');

    expect(
      ApiClient.resolveMediaUrl('https://media.ztrackenergy.com/quotations/ZTQ-2026-0001.pdf'),
      'https://media.ztrackenergy.com/quotations/ZTQ-2026-0001.pdf',
    );
    expect(
      ApiClient.resolveMediaUrl('/downloads/media/quotation/1', baseUrl: 'https://api.ztrackenergy.com/api'),
      'https://api.ztrackenergy.com/downloads/media/quotation/1',
    );
  });

  testWidgets('LoginScreen renders dual Email and 4-digit PIN tabs and toggles language', (tester) async {
    SharedPreferences.setMockInitialValues({});
    final auth = AuthProvider();

    await tester.pumpWidget(
      ChangeNotifierProvider<AuthProvider>.value(
        value: auth,
        child: MaterialApp(
          theme: AppTheme.light,
          home: const LoginScreen(),
        ),
      ),
    );

    expect(find.text('Email & Password'), findsOneWidget);
    expect(find.text('4-Digit PIN (Installer)'), findsOneWidget);

    await tester.tap(find.text('हिंदी'));
    await tester.pumpAndSettle();

    expect(find.text('लॉगिन करें'), findsOneWidget);
  });
}
