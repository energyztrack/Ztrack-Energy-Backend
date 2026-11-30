import 'package:flutter/material.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:provider/provider.dart';
import 'package:shared_preferences/shared_preferences.dart';
import 'package:ztrack_solar_ops/core/l10n/app_strings.dart';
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
