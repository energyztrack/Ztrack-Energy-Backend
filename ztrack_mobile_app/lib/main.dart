import 'package:flutter/material.dart';
import 'package:provider/provider.dart';
import 'core/l10n/app_strings.dart';
import 'core/network/api_client.dart';
import 'core/routing/app_routes.dart';
import 'core/state/auth_provider.dart';

void main() async {
  WidgetsFlutterBinding.ensureInitialized();
  await ApiClient.instance.initialize();
  final auth = AuthProvider();
  await auth.bootstrap();

  runApp(
    ChangeNotifierProvider<AuthProvider>.value(
      value: auth,
      child: const ZtrackEnergyApp(),
    ),
  );
}

class ZtrackEnergyApp extends StatelessWidget {
  const ZtrackEnergyApp({super.key});

  @override
  Widget build(BuildContext context) {
    final auth = context.read<AuthProvider>();

    return MaterialApp(
      title: 'Ztrack Energy Solar Ops',
      debugShowCheckedModeBanner: false,
      theme: AppTheme.light,
      navigatorKey: AppRoutes.navigatorKey,
      initialRoute: auth.isAuthenticated
          ? AppRoutes.homeForRole(auth.effectiveRole)
          : AppRoutes.login,
      onGenerateRoute: AppRoutes.onGenerateRoute,
    );
  }
}
