import 'package:flutter/material.dart';
import '../../features/admin/admin_dashboard_screen.dart';
import '../../features/admin/admin_models.dart';
import '../../features/admin/admin_projects_view.dart';
import '../../features/auth/login_screen.dart';
import '../../features/collection/collection_screen.dart';
import '../../features/documentator/documentator_screen.dart';
import '../../features/installer/installer_screen.dart';
import '../../features/manager/manager_screen.dart';
import '../../features/sales_executive/sales_exec_screen.dart';
import '../../features/subsidy/subsidy_screen.dart';
import '../../features/tele_sales/tele_sales_screen.dart';
import '../../features/tele_sales/website_data_screen.dart';

class AdminSectionArgs {
  final AdminSection section;
  final String? projectStageFilter;
  final bool isSubPage;

  const AdminSectionArgs({
    required this.section,
    this.projectStageFilter,
    this.isSubPage = true,
  });
}

class AdminProjectDetailArgs {
  final int projectId;
  final Future<Map<String, dynamic>> projectFuture;
  final Future<void> Function(Map<String, dynamic> project) onAssignTeam;
  final Future<void> Function(Map<String, dynamic> project) onEditProject;

  const AdminProjectDetailArgs({
    required this.projectId,
    required this.projectFuture,
    required this.onAssignTeam,
    required this.onEditProject,
  });
}

class TeleSalesLeadDetailArgs {
  final Map<String, dynamic> lead;
  final VoidCallback onGenerateQuote;
  final VoidCallback onAssignVisit;
  final Future<Map<String, dynamic>?> Function()? onForwardToSales;
  final VoidCallback onLogFollowUp;
  final ValueChanged<String?> onOpenUrl;
  final bool fetchOnInit;

  const TeleSalesLeadDetailArgs({
    required this.lead,
    required this.onGenerateQuote,
    required this.onAssignVisit,
    this.onForwardToSales,
    required this.onLogFollowUp,
    required this.onOpenUrl,
    this.fetchOnInit = true,
  });
}

class ExecutiveVisitDetailArgs {
  final Map<String, dynamic> lead;
  final Future<Map<String, dynamic>> Function(int leadId, Map<String, dynamic> payload)? quoteSubmitOverride;

  const ExecutiveVisitDetailArgs({
    required this.lead,
    this.quoteSubmitOverride,
  });
}

class InstallerProjectRouteArgs {
  final int projectId;
  final String? projectCode;

  const InstallerProjectRouteArgs({
    required this.projectId,
    this.projectCode,
  });
}

class CollectionDetailArgs {
  final Map<String, dynamic> project;
  final Future<void> Function(int projectId, Map<String, dynamic> payload)? reconcileOverride;

  const CollectionDetailArgs({
    required this.project,
    this.reconcileOverride,
  });
}

class AppRoutes {
  static final GlobalKey<NavigatorState> navigatorKey = GlobalKey<NavigatorState>();

  static const String login = '/login';
  static const String adminHome = '/admin';
  static const String adminSection = '/admin/section';
  static const String adminProjectDetail = '/admin/project-detail';
  static const String teleSalesHome = '/tele-sales';
  static const String teleSalesWebsiteData = '/tele-sales/website-data';
  static const String teleSalesLeadDetail = '/tele-sales/lead-detail';
  static const String salesExecutiveHome = '/sales-executive';
  static const String executiveVisitDetail = '/sales-executive/visit-detail';
  static const String managerQueue = '/manager/queue';
  static const String managerDetail = '/manager/project-detail';
  static const String installerHome = '/installer';
  static const String installerWorkOrder = '/installer/work-order';
  static const String installerSerialScan = '/installer/serial-scan';
  static const String barcodeScanner = '/installer/barcode-scanner';
  static const String documentatorHome = '/documentator';
  static const String documentatorDetail = '/documentator/detail';
  static const String subsidyHome = '/subsidy';
  static const String collectionHome = '/collection';
  static const String collectionDetail = '/collection/detail';

  static String homeForRole(String role) {
    switch (role) {
      case 'super_admin':
      case 'admin':
        return adminHome;
      case 'tele_sales':
        return teleSalesHome;
      case 'sales_executive':
        return salesExecutiveHome;
      case 'manager':
        return managerQueue;
      case 'installer':
        return installerHome;
      case 'documentator':
        return documentatorHome;
      case 'subsidy_team':
        return subsidyHome;
      case 'collection_team':
        return collectionHome;
      default:
        return installerHome;
    }
  }

  static bool _usesAppRoutes(BuildContext context) {
    final app = context.findAncestorWidgetOfExactType<MaterialApp>();
    return app?.onGenerateRoute == onGenerateRoute;
  }

  static Future<T?> pushNamed<T extends Object?>(
    BuildContext context,
    String routeName, {
    Object? arguments,
    required WidgetBuilder fallbackBuilder,
  }) {
    if (_usesAppRoutes(context)) {
      return Navigator.pushNamed<T>(context, routeName, arguments: arguments);
    }
    return Navigator.push<T>(
      context,
      MaterialPageRoute<T>(
        settings: RouteSettings(name: routeName, arguments: arguments),
        builder: fallbackBuilder,
      ),
    );
  }

  static void replaceWithRoleHome(BuildContext context, String role) {
    final targetRoute = homeForRole(role);
    final nav = navigatorKey.currentState;
    if (nav != null) {
      nav.pushReplacementNamed(targetRoute);
      return;
    }
    if (_usesAppRoutes(context)) {
      Navigator.of(context).pushReplacementNamed(targetRoute);
    }
  }

  static void resetToLogin(BuildContext context) {
    final nav = navigatorKey.currentState;
    if (nav != null) {
      nav.popUntil((route) => route.isFirst);
      nav.pushReplacementNamed(login);
      return;
    }
    if (_usesAppRoutes(context)) {
      final localNav = Navigator.of(context);
      localNav.popUntil((route) => route.isFirst);
      localNav.pushReplacementNamed(login);
    }
  }

  static Route<dynamic>? onGenerateRoute(RouteSettings settings) {
    final args = settings.arguments;
    switch (settings.name) {
      case '/':
        return null;
      case login:
        return MaterialPageRoute<void>(
          settings: settings,
          builder: (_) => const LoginScreen(),
        );
      case adminHome:
        return MaterialPageRoute<void>(
          settings: settings,
          builder: (_) => const AdminDashboardScreen(),
        );
      case adminSection:
        final secArgs = args as AdminSectionArgs;
        return MaterialPageRoute<void>(
          settings: settings,
          builder: (_) => AdminDashboardScreen(
            initialSection: secArgs.section,
            initialProjectStageFilter: secArgs.projectStageFilter,
            isSubPage: secArgs.isSubPage,
          ),
        );
      case adminProjectDetail:
        final detailArgs = args as AdminProjectDetailArgs;
        return MaterialPageRoute<void>(
          settings: settings,
          builder: (_) => AdminProjectDetailScreen(
            projectId: detailArgs.projectId,
            projectFuture: detailArgs.projectFuture,
            onAssignTeam: detailArgs.onAssignTeam,
            onEditProject: detailArgs.onEditProject,
          ),
        );
      case teleSalesHome:
        final initialTabIndex = args is int ? args : 0;
        return MaterialPageRoute<void>(
          settings: settings,
          builder: (_) => TeleSalesScreen(initialTabIndex: initialTabIndex),
        );
      case teleSalesWebsiteData:
        return MaterialPageRoute<void>(
          settings: settings,
          builder: (_) => const WebsiteDataScreen(),
        );
      case teleSalesLeadDetail:
        final detailArgs = args as TeleSalesLeadDetailArgs;
        return MaterialPageRoute<void>(
          settings: settings,
          builder: (_) => TeleSalesLeadDetailScreen(
            lead: detailArgs.lead,
            fetchOnInit: detailArgs.fetchOnInit,
            onGenerateQuote: detailArgs.onGenerateQuote,
            onAssignVisit: detailArgs.onAssignVisit,
            onForwardToSales: detailArgs.onForwardToSales,
            onLogFollowUp: detailArgs.onLogFollowUp,
            onOpenUrl: detailArgs.onOpenUrl,
          ),
        );
      case salesExecutiveHome:
        final initialTabIndex = args is int ? args : 0;
        return MaterialPageRoute<void>(
          settings: settings,
          builder: (_) => SalesExecScreen(initialTabIndex: initialTabIndex),
        );
      case executiveVisitDetail:
        final visitArgs = args as ExecutiveVisitDetailArgs;
        return MaterialPageRoute<void>(
          settings: settings,
          builder: (_) => ExecutiveVisitDetailScreen(
            lead: visitArgs.lead,
            quoteSubmitOverride: visitArgs.quoteSubmitOverride,
          ),
        );
      case installerHome:
        return MaterialPageRoute<void>(
          settings: settings,
          builder: (_) => const InstallerScreen(),
        );
      case installerWorkOrder:
        final projectId = args as int;
        return MaterialPageRoute<void>(
          settings: settings,
          builder: (_) => InstallerWorkOrderScreen(projectId: projectId),
        );
      case managerQueue:
        return MaterialPageRoute<void>(
          settings: settings,
          builder: (_) => const ManagerQueueScreen(),
        );
      case managerDetail:
        final projectId = args as int;
        return MaterialPageRoute<bool>(
          settings: settings,
          builder: (_) => ManagerDetailScreen(projectId: projectId),
        );
      case installerSerialScan:
        final scanArgs = args as InstallerProjectRouteArgs;
        return MaterialPageRoute<void>(
          settings: settings,
          builder: (_) => InstallerSerialScanScreen(
            projectId: scanArgs.projectId,
            projectCode: scanArgs.projectCode,
          ),
        );
      case barcodeScanner:
        final title = args is String ? args : 'Barcode';
        return MaterialPageRoute<String>(
          settings: settings,
          builder: (_) => BarcodeScannerView(title: title),
        );
      case documentatorHome:
        return MaterialPageRoute<void>(
          settings: settings,
          builder: (_) => const DocumentatorScreen(),
        );
      case documentatorDetail:
        final projectId = args as int;
        return MaterialPageRoute<bool>(
          settings: settings,
          builder: (_) => DocumentatorDetailScreen(projectId: projectId),
        );
      case subsidyHome:
        return MaterialPageRoute<void>(
          settings: settings,
          builder: (_) => const SubsidyScreen(),
        );
      case collectionHome:
        return MaterialPageRoute<void>(
          settings: settings,
          builder: (_) => const CollectionQueueScreen(),
        );
      case collectionDetail:
        final colArgs = args as CollectionDetailArgs;
        return MaterialPageRoute<bool>(
          settings: settings,
          builder: (_) => CollectionDetailScreen(
            project: colArgs.project,
            reconcileOverride: colArgs.reconcileOverride,
          ),
        );
      default:
        return MaterialPageRoute<void>(
          settings: settings,
          builder: (_) => const LoginScreen(),
        );
    }
  }
}
