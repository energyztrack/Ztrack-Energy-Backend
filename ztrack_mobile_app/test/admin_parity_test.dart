import 'package:flutter/material.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:provider/provider.dart';
import 'package:shared_preferences/shared_preferences.dart';
import 'package:ztrack_solar_ops/core/l10n/app_strings.dart';
import 'package:ztrack_solar_ops/core/state/auth_provider.dart';
import 'package:ztrack_solar_ops/features/admin/admin_dashboard_screen.dart';
import 'package:ztrack_solar_ops/features/admin/admin_models.dart';

Map<String, dynamic> _fakeOverviewPayload() => {
      'overview': {
        'leads': {
          'total': 12,
          'today_inquiries': 3,
          'post_connection_count': 8,
          'pre_payment_count': 4,
        },
        'projects': {
          'total': 7,
          'upcoming': 2,
          'undergoing': 4,
          'completed': 1,
          'total_capacity_kw': 28.5,
          'by_stage': {
            'lead': 2,
            'follow_up': 1,
            'visit_assigned': 1,
            'installers_onsite': 2,
            'documentation': 1,
            'subsidy_processing': 1,
            'subsidy_collection': 1,
            'closed': 1,
          },
        },
        'inventory': {
          'total_skus': 21,
          'total_units_available': 450,
          'low_stock_count': 2,
        },
        'employees': {
          'total_active': 9,
          'total_visits_assigned': 14,
        },
        'subsidies': {
          'received': 2,
          'pending': 3,
        },
        'quotations_total': 10,
      },
      'occupancy': {
        'date': '2026-12-02',
        'sales_executives': [
          {
            'employee_id': 3,
            'custom_id': 'SRE003',
            'name': 'Rahul Verma',
            'assigned_pincodes': ['201301'],
            'booked_visits': 2,
            'total_visits_assigned': 9,
            'max_daily_visits': 5,
            'remaining_slots': 3,
            'total_capacity_kw': 6.0,
            'visits': [],
          },
        ],
        'installers': [],
      },
      'reports': {
        'lead_conversion_rate_percent': 58.3,
      },
    };

void main() {
  testWidgets('Admin user sees full Oversight & Departmental Drawer without Super Admin Governance items', (tester) async {
    SharedPreferences.setMockInitialValues({});
    final auth = AuthProvider()
      ..setAuthenticatedUserForTest({
        'id': 2,
        'name': 'Ops Admin',
        'email': 'admin@ztrackenergy.com',
        'custom_id': 'SRA001',
        'role': 'admin',
        'effective_role': 'admin',
      });

    await tester.pumpWidget(
      ChangeNotifierProvider<AuthProvider>.value(
        value: auth,
        child: MaterialApp(
          theme: AppTheme.light,
          home: AdminDashboardScreen(overviewFetchOverride: () async => _fakeOverviewPayload()),
        ),
      ),
    );
    await tester.pumpAndSettle();

    // Overview KPIs and stage breakdown render on dashboard
    expect(find.text('Overview & Occupancy'), findsOneWidget);
    expect(find.text('12'), findsOneWidget);
    expect(find.text('28.5 kW'), findsOneWidget);

    await tester.scrollUntilVisible(
      find.text('Rahul Verma (SRE003)'),
      200,
      scrollable: find.byType(Scrollable).first,
    );
    await tester.pumpAndSettle();
    expect(find.text('Rahul Verma (SRE003)'), findsOneWidget);

    // Open left collapsible Drawer
    final scaffoldState = tester.firstState<ScaffoldState>(find.byType(Scaffold));
    scaffoldState.openDrawer();
    await tester.pumpAndSettle();

    final drawer = find.byType(Drawer);
    final drawerScroll = find.descendant(of: drawer, matching: find.byType(Scrollable));
    Finder inDrawer(String text) => find.descendant(of: drawer, matching: find.text(text));

    // Section 1 — Admin Oversight (all 8 modules)
    expect(inDrawer('ADMIN OVERSIGHT'), findsOneWidget);
    for (final label in const [
      'Overview & Occupancy',
      'Employees & PINs',
      'Warehouse & Resupply',
      'All Leads',
      'Website Form Data',
      'Projects & Assignments',
      'Quotations Browser',
      'KYC Document Vault',
      'Subsidy Overview',
    ]) {
      await tester.scrollUntilVisible(inDrawer(label), 150, scrollable: drawerScroll);
      await tester.pumpAndSettle();
      expect(inDrawer(label), findsOneWidget);
    }

    // Regular Admin does NOT see Super Admin Governance
    expect(inDrawer('SUPER ADMIN GOVERNANCE'), findsNothing);
    expect(inDrawer('System Audit Logs'), findsNothing);

    // Section 2 — Departmental Workspaces (scroll drawer to inspect)
    for (final label in const [
      'Data from Website',
      'Lead Queue & Visits',
      'Follow-Ups Queue',
      'Assigned Site Visits',
      'Follow-Ups History',
      'Operations Manager Queue',
      'Installer App (21 Proofs)',
      'Documentator Desk',
      'Dual Subsidy Tracker',
      'Subsidy Reconciliation',
    ]) {
      await tester.scrollUntilVisible(inDrawer(label), 150, scrollable: drawerScroll);
      await tester.pumpAndSettle();
      expect(inDrawer(label), findsOneWidget);
    }
  });

  testWidgets('Super Admin user sees Super Admin Governance items in Drawer and Quick Grid', (tester) async {
    SharedPreferences.setMockInitialValues({});
    final auth = AuthProvider()
      ..setAuthenticatedUserForTest({
        'id': 1,
        'name': 'Master Super Admin',
        'email': 'superadmin@ztrackenergy.com',
        'custom_id': 'SRS001',
        'role': 'super_admin',
        'effective_role': 'super_admin',
      });

    await tester.pumpWidget(
      ChangeNotifierProvider<AuthProvider>.value(
        value: auth,
        child: MaterialApp(
          theme: AppTheme.light,
          home: AdminDashboardScreen(overviewFetchOverride: () async => _fakeOverviewPayload()),
        ),
      ),
    );
    await tester.pumpAndSettle();

    final scaffoldState = tester.firstState<ScaffoldState>(find.byType(Scaffold));
    scaffoldState.openDrawer();
    await tester.pumpAndSettle();

    expect(find.text('SUPER ADMIN GOVERNANCE'), findsOneWidget);
    expect(find.text('System Audit Logs'), findsWidgets);
    expect(find.text('Dynamic Form Fields'), findsWidgets);
    expect(find.text('Admin Accounts'), findsWidgets);
  });

  test('AdminSection metadata covers all 9 Admin Oversight and 3 Super Admin sections', () {
    expect(AdminSection.values.length, 12);
    expect(AdminSection.overview.title, 'Overview & Occupancy');
    expect(AdminSection.employees.title, 'Employees & PINs');
    expect(AdminSection.inventory.title, 'Warehouse & Resupply');
    expect(AdminSection.leads.title, 'All Leads');
    expect(AdminSection.websiteData.title, 'Website Form Data');
    expect(AdminSection.projects.title, 'Projects & Assignments');
    expect(AdminSection.quotations.title, 'Quotations Browser');
    expect(AdminSection.kycVault.title, 'KYC Document Vault');
    expect(AdminSection.subsidies.title, 'Subsidy Overview');
    expect(kProjectStageOptions.length, 9);
    expect(kSubRoleOptions.any((r) => r['key'] == 'manager'), isTrue);
    expect(kInstallerProofLabels.length, 21);
  });
}
