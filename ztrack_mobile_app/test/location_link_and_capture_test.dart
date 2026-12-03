import 'package:flutter/material.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:provider/provider.dart';
import 'package:shared_preferences/shared_preferences.dart';
import 'package:ztrack_solar_ops/core/network/api_client.dart';
import 'package:ztrack_solar_ops/core/state/auth_provider.dart';
import 'package:ztrack_solar_ops/features/collection/collection_screen.dart';
import 'package:ztrack_solar_ops/features/documentator/documentator_screen.dart';
import 'package:ztrack_solar_ops/features/installer/installer_screen.dart';
import 'package:ztrack_solar_ops/features/subsidy/subsidy_screen.dart';

AuthProvider _authForRole(String effectiveRole) {
  final role = (effectiveRole == 'super_admin' || effectiveRole == 'admin')
      ? effectiveRole
      : 'employee';
  final subRole = (role == 'employee') ? effectiveRole : null;
  final auth = AuthProvider();
  auth.setAuthenticatedUserForTest({
    'id': 99,
    'name': 'Test $effectiveRole',
    'role': role,
    'sub_role': subRole,
    'effective_role': effectiveRole,
  });
  return auth;
}

void main() {
  test('AuthProvider enforces exact 5-role consumer location link visibility', () {
    SharedPreferences.setMockInitialValues({});
    for (final allowed in [
      'super_admin',
      'admin',
      'sales_executive',
      'installer',
      'collection_team',
    ]) {
      expect(_authForRole(allowed).canViewConsumerLocationLink, isTrue, reason: '$allowed should be allowed');
    }

    for (final blocked in [
      'documentator',
      'subsidy_team',
      'tele_sales',
      'employee',
    ]) {
      expect(_authForRole(blocked).canViewConsumerLocationLink, isFalse, reason: '$blocked should be blocked');
    }
  });

  test('ApiClient.resolveExternalUrl normalizes scheme-less map URLs safely', () {
    expect(ApiClient.resolveExternalUrl(null), isNull);
    expect(ApiClient.resolveExternalUrl('   '), isNull);
    expect(
      ApiClient.resolveExternalUrl('maps.google.com/?q=28.5355,77.3910'),
      'https://maps.google.com/?q=28.5355,77.3910',
    );
    expect(
      ApiClient.resolveExternalUrl('https://maps.app.goo.gl/abc123'),
      'https://maps.app.goo.gl/abc123',
    );
  });

  testWidgets('DocumentatorDetailScreen renders zero Open Location Link buttons even with map URLs present', (tester) async {
    SharedPreferences.setMockInitialValues({});
    final auth = _authForRole('documentator');

    await tester.pumpWidget(
      ChangeNotifierProvider<AuthProvider>.value(
        value: auth,
        child: MaterialApp(
          home: DocumentatorDetailScreen(
            projectId: 51,
            initialProject: {
              'id': 51,
              'project_code': 'SRP0051',
              'consumer_details': {
                'consumer_name': 'Suresh Documentator Test',
                'phone': '9810000011',
                'address': 'Sector 62, Noida',
                'capacity_kw': 5,
                'whatsapp_location_link': 'https://maps.google.com/?q=28.62,77.36',
              },
              'security_cheques': {
                'state_subsidy_security_cheque': {
                  'photo_r2_url': 'https://cdn.example.com/state.jpg',
                  'location_map_url': 'https://maps.google.com/?q=28.62,77.36',
                },
                'central_subsidy_security_cheque': {
                  'photo_r2_url': 'https://cdn.example.com/central.jpg',
                  'location_map_url': 'https://maps.google.com/?q=28.62,77.36',
                },
              },
              'panel_serials': [
                {
                  'serial_number': 'PNL-5100',
                  'quantity_used': 6,
                  'panel_capacity_wp': 550,
                  'make_and_type': 'Mono PERC',
                  'equipment_photo_r2_url': 'https://cdn.example.com/panel.jpg',
                  'location_map_url': 'https://maps.google.com/?q=28.62,77.36',
                },
              ],
              'inverter_serials': [
                {
                  'serial_number': 'INV-5100',
                  'make_and_type': 'Sungrow',
                  'equipment_photo_r2_url': 'https://cdn.example.com/inv.jpg',
                  'location_map_url': 'https://maps.google.com/?q=28.62,77.36',
                },
              ],
              'earthing_photos': [
                {
                  'proof_code': 'earthing_pit_1',
                  'photo_r2_url': 'https://cdn.example.com/earth.jpg',
                  'location_map_url': 'https://maps.google.com/?q=28.62,77.36',
                },
              ],
              'sales_executive_files': {
                'executive_selfie_r2_url': 'https://cdn.example.com/selfie.jpg',
                'location_map_url': 'https://maps.google.com/?q=28.62,77.36',
              },
              'documentator_files': const {},
            },
          ),
        ),
      ),
    );
    await tester.pumpAndSettle();

    expect(find.text('Open Location Link'), findsNothing);
    expect(find.textContaining('Open Location'), findsNothing);
    expect(find.text('PNL-5100 (Qty 6)'), findsOneWidget);
  });

  testWidgets('SubsidyScreen renders zero Open Location Link chips even when proof location_map_url exists', (tester) async {
    SharedPreferences.setMockInitialValues({});
    final auth = _authForRole('subsidy_team');

    await tester.pumpWidget(
      ChangeNotifierProvider<AuthProvider>.value(
        value: auth,
        child: MaterialApp(
          home: SubsidyScreen(
            fetchOverride: () async => [
              {
                'id': 61,
                'project_code': 'SRP0061',
                'current_stage': 'subsidy_processing',
                'lead': {
                  'consumer_name': 'Ravi Subsidy Test',
                  'phone': '9810000022',
                  'address': 'Noida',
                  'capacity_kw': 3,
                  'whatsapp_location_link': 'https://maps.google.com/?q=28.62,77.36',
                },
                'subsidy_and_collection': const {
                  'central_subsidy_status': 'pending',
                  'state_subsidy_status': 'pending',
                },
                'installer_proofs': const [
                  {
                    'proof_code': 'panel_front',
                    'photo_r2_url': 'https://cdn.example.com/pf.jpg',
                    'location_map_url': 'https://maps.google.com/?q=28.62,77.36',
                  },
                ],
              },
            ],
          ),
        ),
      ),
    );
    await tester.pumpAndSettle();

    expect(find.text('SRP0061 • Ravi Subsidy Test'), findsOneWidget);
    expect(find.text('panel_front'), findsOneWidget);
    expect(find.text('Open Location Link'), findsNothing);
    expect(find.textContaining('Open Location'), findsNothing);
  });

  testWidgets('CollectionQueueScreen & CollectionDetailScreen display Open Site Location, call, CA number, and reconcile action', (tester) async {
    SharedPreferences.setMockInitialValues({});
    final auth = _authForRole('collection_team');
    int reconciledCount = 0;

    await tester.pumpWidget(
      ChangeNotifierProvider<AuthProvider>.value(
        value: auth,
        child: MaterialApp(
          home: CollectionQueueScreen(
            fetchOverride: () async => [
              {
                'id': 71,
                'project_code': 'SRP0071',
                'ca_number': 'CA-COL-71',
                'current_stage': 'subsidy_collection',
                'whatsapp_location_link': 'maps.google.com/?q=28.5700,77.3200',
                'lead': {
                  'consumer_name': 'Mohan Collection Test',
                  'phone': '9810000033',
                  'address': 'Sector 18, Noida',
                  'pincode': '201301',
                  'ca_number': 'CA-COL-71',
                  'whatsapp_location_link': 'maps.google.com/?q=28.5700,77.3200',
                },
                'collection_alert_summary': {
                  'consumer_name': 'Mohan Collection Test',
                  'phone': '9810000033',
                  'address': 'Sector 18, Noida, PIN 201301',
                  'pincode': '201301',
                  'ca_number': 'CA-COL-71',
                  'whatsapp_location_link': 'maps.google.com/?q=28.5700,77.3200',
                  'total_disbursed_amount': 78000,
                  'central_disbursed_amount': 78000,
                  'state_disbursed_amount': 0,
                  'total_reimbursed_amount': 78000,
                  'central_reimbursed_amount': 78000,
                  'state_reimbursed_amount': 0,
                },
                'subsidy_and_collection': const {
                  'central_pending_amount': 78000,
                  'state_pending_amount': 0,
                },
              },
            ],
            reconcileOverride: (projectId, payload) async {
              reconciledCount += 1;
            },
          ),
        ),
      ),
    );
    await tester.pumpAndSettle();

    expect(find.text('Open Site Location'), findsOneWidget);
    expect(find.textContaining('CA-COL-71'), findsOneWidget);
    expect(find.text('Mark Collection Completed & Close Project'), findsOneWidget);

    await tester.tap(find.text('Details'));
    await tester.pumpAndSettle();

    expect(find.text('SRP0071 — Collection Detail'), findsOneWidget);
    expect(find.text('Open Site Location'), findsOneWidget);
    expect(find.text('Mark Collection Completed & Close Project'), findsOneWidget);

    await tester.tap(find.text('Mark Collection Completed & Close Project'));
    await tester.pumpAndSettle();
    await tester.tap(find.text('Confirm & Close Project'));
    await tester.pumpAndSettle();

    expect(reconciledCount, 1);
  });

  testWidgets('InstallerHomeScreen displays Open Site Location on Project Card and upload screens render zero location links', (tester) async {
    SharedPreferences.setMockInitialValues({});
    final installerAuth = _authForRole('installer');

    await tester.pumpWidget(
      ChangeNotifierProvider<AuthProvider>.value(
        value: installerAuth,
        child: MaterialApp(
          home: InstallerHomeScreen(
            fetchOverride: () async => [
              {
                'id': 81,
                'project_code': 'SRP0081',
                'current_stage': 'installers_onsite',
                'uploaded_proofs_count': 2,
                'total_required_proofs_count': 21,
                'lead': {
                  'consumer_name': 'Ramesh Site',
                  'capacity_kw': 5.0,
                  'pincode': '201301',
                  'whatsapp_location_link': 'https://maps.google.com/?q=28.62,77.36',
                },
              },
            ],
          ),
        ),
      ),
    );
    await tester.pumpAndSettle();

    expect(find.text('Open Site Location'), findsOneWidget);

    final docAuth = _authForRole('documentator');
    await tester.pumpWidget(
      ChangeNotifierProvider<AuthProvider>.value(
        value: docAuth,
        child: MaterialApp(
          home: InstallerHomeScreen(
            fetchOverride: () async => [
              {
                'id': 81,
                'project_code': 'SRP0081',
                'current_stage': 'installers_onsite',
                'uploaded_proofs_count': 2,
                'total_required_proofs_count': 21,
                'lead': {
                  'consumer_name': 'Ramesh Site',
                  'capacity_kw': 5.0,
                  'pincode': '201301',
                  'whatsapp_location_link': 'https://maps.google.com/?q=28.62,77.36',
                },
              },
            ],
          ),
        ),
      ),
    );
    await tester.pumpAndSettle();

    expect(find.text('Open Site Location'), findsNothing);

    // Upload checklist slots (21 proofs + equipment serial slots + security cheques) must render zero location links
    await tester.pumpWidget(
      ChangeNotifierProvider<AuthProvider>.value(
        value: installerAuth,
        child: MaterialApp(
          home: Scaffold(
            body: InstallerWorkProofScreen(
              projectId: 81,
              whatsappLocationLink: 'https://maps.google.com/?q=28.62,77.36',
              onScanEquipment: () {},
              serials: const [
                {
                  'equipment_type': 'solar_panel',
                  'serial_number': 'SN-12345',
                  'location_map_url': 'https://maps.google.com/?q=28.62,77.36',
                },
              ],
              proofChecklist: const [
                {
                  'proof_code': 'clamp_tightness',
                  'label_en': 'Clamp Tightness',
                  'label_hi': 'क्लैंप टाइटनेस',
                  'uploaded': true,
                  'proof': {
                    'location_map_url': 'https://maps.google.com/?q=28.62,77.36',
                  },
                },
              ],
            ),
          ),
        ),
      ),
    );

    expect(find.text('Open Site Location'), findsNothing);
    expect(find.text('Open Location Link'), findsNothing);
    expect(find.textContaining('Open Location'), findsNothing);
    expect(find.textContaining('View on Map'), findsNothing);

    await tester.pumpWidget(
      ChangeNotifierProvider<AuthProvider>.value(
        value: installerAuth,
        child: const MaterialApp(
          home: Scaffold(
            body: InstallerSecurityChequeScreen(
              projectId: 81,
              chequeChecklist: [
                {
                  'proof_code': 'state_subsidy_security_cheque',
                  'label_en': 'State Subsidy Security Cheque',
                  'label_hi': 'राज्य सब्सिडी सिक्योरिटी चेक',
                  'uploaded': true,
                  'proof': {
                    'location_map_url': 'https://maps.google.com/?q=28.62,77.36',
                  },
                },
              ],
            ),
          ),
        ),
      ),
    );

    expect(find.text('Open Site Location'), findsNothing);
    expect(find.text('Open Location Link'), findsNothing);
    expect(find.textContaining('Open Location'), findsNothing);
    expect(find.textContaining('View on Map'), findsNothing);
  });
}
