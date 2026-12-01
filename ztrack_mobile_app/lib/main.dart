import 'package:flutter/material.dart';
import 'package:provider/provider.dart';
import 'core/l10n/app_strings.dart';
import 'core/state/auth_provider.dart';
import 'features/admin/admin_dashboard_screen.dart';
import 'features/auth/login_screen.dart';
import 'features/collection/collection_screen.dart';
import 'features/documentator/documentator_screen.dart';
import 'features/installer/installer_screen.dart';
import 'features/sales_executive/sales_exec_screen.dart';
import 'features/subsidy/subsidy_screen.dart';
import 'features/tele_sales/tele_sales_screen.dart';

void main() async {
  WidgetsFlutterBinding.ensureInitialized();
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
    final auth = context.watch<AuthProvider>();

    return MaterialApp(
      title: 'Ztrack Energy Solar Ops',
      debugShowCheckedModeBanner: false,
      theme: AppTheme.light,
      home: auth.isAuthenticated ? _resolveRoleScreen(auth.effectiveRole) : const LoginScreen(),
    );
  }

  Widget _resolveRoleScreen(String role) {
    switch (role) {
      case 'super_admin':
      case 'admin':
        return const AdminDashboardScreen();
      case 'tele_sales':
        return const TeleSalesScreen();
      case 'sales_executive':
        return const SalesExecScreen();
      case 'installer':
        return const InstallerScreen();
      case 'documentator':
        return const DocumentatorScreen();
      case 'subsidy_team':
        return const SubsidyScreen();
      case 'collection_team':
        return const CollectionScreen();
      default:
        return const InstallerScreen();
    }
  }
}
