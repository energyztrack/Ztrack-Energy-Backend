import 'package:flutter/material.dart';
import 'package:flutter/services.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:provider/provider.dart';
import 'package:shared_preferences/shared_preferences.dart';
import 'package:ztrack_solar_ops/core/l10n/app_strings.dart';
import 'package:ztrack_solar_ops/core/routing/app_routes.dart';
import 'package:ztrack_solar_ops/core/state/auth_provider.dart';
import 'package:ztrack_solar_ops/features/admin/admin_dashboard_screen.dart';
import 'package:ztrack_solar_ops/features/admin/admin_models.dart';
import 'package:ztrack_solar_ops/features/admin/admin_projects_view.dart';
import 'package:ztrack_solar_ops/features/auth/login_screen.dart';
import 'package:ztrack_solar_ops/features/collection/collection_screen.dart';
import 'package:ztrack_solar_ops/features/manager/manager_screen.dart';
import 'package:ztrack_solar_ops/features/tele_sales/tele_sales_screen.dart';
import 'package:ztrack_solar_ops/main.dart';

AuthProvider _buildAuth(String effectiveRole) {
  final role = (effectiveRole == 'super_admin' || effectiveRole == 'admin')
      ? effectiveRole
      : 'employee';
  final subRole = role == 'employee' ? effectiveRole : null;
  final auth = AuthProvider();
  auth.setAuthenticatedUserForTest({
    'id': 1,
    'name': 'Test $effectiveRole',
    'role': role,
    'sub_role': subRole,
    'effective_role': effectiveRole,
  });
  return auth;
}

Future<void> _pumpTransition(WidgetTester tester) async {
  await tester.pump();
  await tester.pump(const Duration(milliseconds: 500));
  await tester.pump();
}

void main() {
  testWidgets('ZtrackEnergyApp starts at LoginScreen when unauthenticated and replaces stack on login/logout', (tester) async {
    SharedPreferences.setMockInitialValues({});
    final auth = AuthProvider();

    await tester.pumpWidget(
      ChangeNotifierProvider<AuthProvider>.value(
        value: auth,
        child: const ZtrackEnergyApp(),
      ),
    );
    await tester.pumpAndSettle();

    expect(find.byType(LoginScreen), findsOneWidget);

    auth.setAuthenticatedUserForTest({
      'id': 7,
      'name': 'Priya TeleSales',
      'role': 'employee',
      'sub_role': 'tele_sales',
      'effective_role': 'tele_sales',
    });
    final loginContext = tester.element(find.byType(LoginScreen));
    AppRoutes.replaceWithRoleHome(loginContext, auth.effectiveRole);
    await _pumpTransition(tester);

    expect(find.byType(TeleSalesScreen), findsOneWidget);
    expect(find.byType(LoginScreen), findsNothing);
    expect(AppRoutes.navigatorKey.currentState?.canPop(), isFalse);

    // Push a sub-screen, then logout -> must clear stack and land cleanly on LoginScreen.
    AppRoutes.pushNamed<void>(
      tester.element(find.byType(TeleSalesScreen)),
      AppRoutes.teleSalesLeadDetail,
      arguments: TeleSalesLeadDetailArgs(
        lead: const {
          'id': 10,
          'reference_no': 'ZTL0010',
          'consumer_name': 'Asha',
          'current_stage': 'lead',
        },
        fetchOnInit: false,
        onGenerateQuote: () {},
        onAssignVisit: () {},
        onLogFollowUp: () {},
        onOpenUrl: (_) {},
      ),
      fallbackBuilder: (_) => const SizedBox.shrink(),
    );
    await _pumpTransition(tester);
    expect(find.byType(TeleSalesLeadDetailScreen), findsOneWidget);

    auth.setAuthenticatedUserForTest(null);
    AppRoutes.resetToLogin(tester.element(find.byType(TeleSalesLeadDetailScreen)));
    await _pumpTransition(tester);

    expect(find.byType(LoginScreen), findsOneWidget);
    expect(find.byType(TeleSalesScreen), findsNothing);
    expect(AppRoutes.navigatorKey.currentState?.canPop(), isFalse);
  });

  testWidgets('Admin multi-step navigation pops 1 screen at a time and root requires double back to exit', (tester) async {
    SharedPreferences.setMockInitialValues({});
    final auth = _buildAuth('admin');

    int systemPopCount = 0;
    TestDefaultBinaryMessengerBinding.instance.defaultBinaryMessenger.setMockMethodCallHandler(
      SystemChannels.platform,
      (call) async {
        if (call.method == 'SystemNavigator.pop') {
          systemPopCount += 1;
        }
        return null;
      },
    );
    addTearDown(() {
      TestDefaultBinaryMessengerBinding.instance.defaultBinaryMessenger.setMockMethodCallHandler(
        SystemChannels.platform,
        null,
      );
    });

    await tester.pumpWidget(
      ChangeNotifierProvider<AuthProvider>.value(
        value: auth,
        child: MaterialApp(
          theme: AppTheme.light,
          navigatorKey: AppRoutes.navigatorKey,
          initialRoute: AppRoutes.adminHome,
          onGenerateRoute: AppRoutes.onGenerateRoute,
        ),
      ),
    );
    await _pumpTransition(tester);

    expect(find.text('Overview & Occupancy'), findsOneWidget);

    // Push Admin sub-page (Projects) and then Project Detail.
    final rootCtx = tester.element(find.byType(AdminDashboardScreen));
    AppRoutes.pushNamed<void>(
      rootCtx,
      AppRoutes.adminSection,
      arguments: const AdminSectionArgs(section: AdminSection.projects),
      fallbackBuilder: (_) => const SizedBox.shrink(),
    );
    await _pumpTransition(tester);
    expect(find.text('Projects & Assignments'), findsOneWidget);

    final projectsCtx = tester.element(find.byType(AdminProjectsView));
    AppRoutes.pushNamed<void>(
      projectsCtx,
      AppRoutes.adminProjectDetail,
      arguments: AdminProjectDetailArgs(
        projectId: 99,
        projectFuture: Future.value({
          'project': {
            'id': 99,
            'project_code': 'SRP0099',
            'total_value': 150000,
            'lead': const {
              'consumer_name': 'Nav Test',
              'phone': '9999999999',
              'address': 'Noida',
              'pincode': '201301',
              'capacity_kw': 3,
            },
          },
          'stage_badge': const {'current_stage': 'documentation', 'proof_progress_percent': 100},
          'media_summary': const {'installer_proofs': [], 'proof_checklist': [], 'equipment_serials': []},
          'edit_permissions': const {},
        }),
        onAssignTeam: (_) async {},
        onEditProject: (_) async {},
      ),
      fallbackBuilder: (_) => const SizedBox.shrink(),
    );
    await _pumpTransition(tester);
    expect(find.byType(AdminProjectDetailScreen), findsOneWidget);

    // 1st system back -> pops Project Detail to Projects & Assignments.
    await tester.binding.handlePopRoute();
    await _pumpTransition(tester);
    expect(find.byType(AdminProjectDetailScreen), findsNothing);
    expect(find.text('Projects & Assignments'), findsOneWidget);
    expect(systemPopCount, 0);

    // 2nd system back -> pops Projects & Assignments to Overview & Occupancy.
    await tester.binding.handlePopRoute();
    await _pumpTransition(tester);
    expect(find.text('Projects & Assignments'), findsNothing);
    expect(find.text('Overview & Occupancy'), findsOneWidget);
    expect(systemPopCount, 0);

    // 3rd system back (at root) -> shows SnackBar, does NOT exit yet.
    await tester.binding.handlePopRoute();
    await tester.pump();
    expect(find.text('Press back again to exit / बाहर निकलने के लिए फिर से बैक दबाएं'), findsOneWidget);
    expect(find.text('Overview & Occupancy'), findsOneWidget);
    expect(systemPopCount, 0);

    // 4th system back within 2s -> calls SystemNavigator.pop().
    await tester.binding.handlePopRoute();
    await tester.pump();
    expect(systemPopCount, 1);
  });

  testWidgets('Root CollectionQueueScreen guards exit and pushed TeleSalesScreen pops 1 step on back', (tester) async {
    SharedPreferences.setMockInitialValues({});
    final auth = _buildAuth('admin');

    int systemPopCount = 0;
    TestDefaultBinaryMessengerBinding.instance.defaultBinaryMessenger.setMockMethodCallHandler(
      SystemChannels.platform,
      (call) async {
        if (call.method == 'SystemNavigator.pop') {
          systemPopCount += 1;
        }
        return null;
      },
    );
    addTearDown(() {
      TestDefaultBinaryMessengerBinding.instance.defaultBinaryMessenger.setMockMethodCallHandler(
        SystemChannels.platform,
        null,
      );
    });

    await tester.pumpWidget(
      ChangeNotifierProvider<AuthProvider>.value(
        value: auth,
        child: MaterialApp(
          theme: AppTheme.light,
          home: CollectionQueueScreen(fetchOverride: () async => const []),
        ),
      ),
    );
    await tester.pumpAndSettle();

    // First back at root CollectionQueueScreen shows SnackBar and keeps screen open.
    await tester.binding.handlePopRoute();
    await tester.pump();
    expect(find.text('Press back again to exit / बाहर निकलने के लिए फिर से बैक दबाएं'), findsOneWidget);
    expect(systemPopCount, 0);

    // Wait > 2s -> next back press shows SnackBar again instead of exiting.
    await tester.pump(const Duration(seconds: 3));
    await tester.binding.handlePopRoute();
    await tester.pump();
    expect(systemPopCount, 0);

    // Now test pushed role screen (canPop == true) pops back cleanly without showing exit SnackBar.
    await tester.pumpWidget(
      ChangeNotifierProvider<AuthProvider>.value(
        value: auth,
        child: MaterialApp(
          theme: AppTheme.light,
          home: Builder(
            builder: (ctx) => Scaffold(
              body: ElevatedButton(
                onPressed: () {
                  Navigator.push(
                    ctx,
                    MaterialPageRoute(
                      builder: (_) => TeleSalesScreen(
                        fetchOverride: () async => {
                          'current': <dynamic>[],
                          'follow_up': <dynamic>[],
                          'visit_assigned': <dynamic>[],
                        },
                      ),
                    ),
                  );
                },
                child: const Text('Open TeleSales'),
              ),
            ),
          ),
        ),
      ),
    );
    await tester.pumpAndSettle();

    await tester.tap(find.text('Open TeleSales'));
    await tester.pumpAndSettle();
    expect(find.byType(TeleSalesScreen), findsOneWidget);

    await tester.binding.handlePopRoute();
    await tester.pumpAndSettle();

    expect(find.byType(TeleSalesScreen), findsNothing);
    expect(find.text('Open TeleSales'), findsOneWidget);
    expect(systemPopCount, 0);
  });

  testWidgets('Manager role routes to /manager/queue and ManagerQueueScreen uses root ZtrackScaffold back guard', (tester) async {
    SharedPreferences.setMockInitialValues({});
    expect(AppRoutes.homeForRole('manager'), AppRoutes.managerQueue);
    final auth = _buildAuth('manager');

    await tester.pumpWidget(
      ChangeNotifierProvider<AuthProvider>.value(
        value: auth,
        child: MaterialApp(
          theme: AppTheme.light,
          home: ManagerQueueScreen(
            fetchOverride: (tab, page) async => {
              'counts': {'pending': 1, 'dispatched': 0, 'all': 1},
              'projects': {
                'current_page': 1,
                'last_page': 1,
                'data': [
                  {
                    'id': 55,
                    'project_code': 'SRP0055',
                    'ca_number': 'CA-5501',
                    'current_stage': 'manager_review',
                    'materials_count': 0,
                    'solar_panel_quantity_taken': 0,
                    'has_discrepancy': false,
                    'lead': {
                      'consumer_name': 'Deepak Manager Test',
                      'phone': '9811223344',
                      'pincode': '201301',
                      'capacity_kw': 5,
                    },
                  },
                ],
              },
            },
          ),
        ),
      ),
    );
    await tester.pumpAndSettle();

    expect(find.text('Operations Manager Queue'), findsOneWidget);
    expect(find.textContaining('SRP0055'), findsOneWidget);

    await tester.binding.handlePopRoute();
    await tester.pump();
    expect(find.text('Press back again to exit / बाहर निकलने के लिए फिर से बैक दबाएं'), findsOneWidget);
  });
}
