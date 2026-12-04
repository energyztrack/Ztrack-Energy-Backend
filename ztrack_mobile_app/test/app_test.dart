import 'dart:io';
import 'package:dio/dio.dart';
import 'package:flutter/material.dart';
import 'package:flutter_test/flutter_test.dart';
import 'package:provider/provider.dart';
import 'package:shared_preferences/shared_preferences.dart';
import 'package:ztrack_solar_ops/core/config/app_config.dart';
import 'package:ztrack_solar_ops/core/l10n/app_strings.dart';
import 'package:ztrack_solar_ops/core/network/api_client.dart';
import 'package:ztrack_solar_ops/core/state/auth_provider.dart';
import 'package:ztrack_solar_ops/core/utils/gps_prefetcher.dart';
import 'package:ztrack_solar_ops/core/widgets/form_edit_dialogs.dart';
import 'package:ztrack_solar_ops/core/widgets/supervisor_assign_control.dart';
import 'package:ztrack_solar_ops/core/widgets/wiring_video_card.dart';
import 'package:ztrack_solar_ops/features/admin/admin_projects_view.dart';
import 'package:ztrack_solar_ops/features/admin/admin_website_data_view.dart';
import 'package:ztrack_solar_ops/features/auth/login_screen.dart';
import 'package:ztrack_solar_ops/features/documentator/documentator_screen.dart';
import 'package:ztrack_solar_ops/features/installer/installer_screen.dart';
import 'package:ztrack_solar_ops/features/installer/qa_sample_catalog.dart';
import 'package:ztrack_solar_ops/features/manager/manager_screen.dart';
import 'package:ztrack_solar_ops/features/sales_executive/sales_exec_screen.dart';
import 'package:ztrack_solar_ops/features/tele_sales/tele_sales_screen.dart';
import 'package:ztrack_solar_ops/features/tele_sales/website_data_screen.dart';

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

  test('GpsPrefetcher formats device shutter ISO offset and display timestamp cleanly', () {
    final sample = DateTime(2026, 12, 3, 13, 35, 12);
    final iso = GpsPrefetcher.formatIsoWithOffset(sample);
    final display = GpsPrefetcher.formatDeviceTimestamp(sample);

    expect(iso, matches(RegExp(r'^2026-12-03T13:35:12(?:\.\d+)?[+-]\d{2}:\d{2}$')));
    expect(display, startsWith('Thursday, 03/12/2026 01:35 PM GMT '));
    expect(display, matches(RegExp(r'GMT [+-]\d{2}:\d{2}$')));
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
      ApiClient.resolveMediaUrl('http://192.168.1.38:8085/media-fallback/quotations/ZTQ-2026-0001.pdf', baseUrl: 'http://192.168.1.38:8085/api'),
      'http://192.168.1.38:8085/media-fallback/quotations/ZTQ-2026-0001.pdf',
    );
    expect(
      ApiClient.resolveMediaUrl('http://127.0.0.1:8085/media-fallback/proofs/p1.jpg', baseUrl: 'http://192.168.1.38:8085/api'),
      'http://192.168.1.38:8085/media-fallback/proofs/p1.jpg',
    );
    expect(
      ApiClient.resolveMediaUrl('http://localhost:8000/storage/proofs/p2.jpg', baseUrl: 'http://192.168.1.38:8085/api'),
      'http://192.168.1.38:8085/storage/proofs/p2.jpg',
    );
    expect(
      ApiClient.resolveMediaUrl('http://192.168.1.99:8085/media-fallback/proofs/p3.jpg', baseUrl: 'http://192.168.1.38:8085/api'),
      'http://192.168.1.38:8085/media-fallback/proofs/p3.jpg',
    );
    expect(
      ApiClient.resolveMediaUrl('/downloads/media/quotation/1', baseUrl: 'https://api.ztrackenergy.com/api'),
      'https://api.ztrackenergy.com/downloads/media/quotation/1',
    );

    final dioErr = DioException(
      requestOptions: RequestOptions(path: '/installer/projects/1/proofs/clamp_tightness'),
      response: Response(
        requestOptions: RequestOptions(path: '/installer/projects/1/proofs/clamp_tightness'),
        statusCode: 422,
        data: {
          'message': 'The photo failed to upload.',
          'errors': {
            'photo': ['The photo failed to upload.'],
          },
        },
      ),
    );
    expect(ApiClient.extractErrorMessage(dioErr), 'The photo failed to upload.');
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

  testWidgets('Instant Direct Upload: InstallerWorkProofScreen & InstallerSecurityChequeScreen upload directly on Capture and switch button to Retake', (tester) async {
    SharedPreferences.setMockInitialValues({});
    final auth = AuthProvider();
    int uploadCalls = 0;
    DateTime? sentCapturedAt;

    final fakeTempFile = File('${Directory.systemTemp.path}${Platform.pathSeparator}ztrack_test_capture.jpg');
    fakeTempFile.writeAsBytesSync(const <int>[0xFF, 0xD8, 0xFF, 0xD9]);
    addTearDown(() {
      if (fakeTempFile.existsSync()) {
        fakeTempFile.deleteSync();
      }
    });

    await tester.pumpWidget(
      ChangeNotifierProvider<AuthProvider>.value(
        value: auth,
        child: MaterialApp(
          theme: AppTheme.light,
          home: Scaffold(
            body: InstallerWorkProofScreen(
              projectId: 1,
              proofChecklist: [
                {
                  'proof_code': 'clamp_tightness',
                  'label_en': 'Clamp Tightness',
                  'label_hi': 'क्लैंप टाइटनेस',
                  'uploaded': false,
                },
              ],
              pickFileOverride: (_) async => fakeTempFile,
              gpsOverride: () async => (latitude: 28.6279, longitude: 77.3649),
              uploadOverride: (projectId, proofCode, file, lat, lng, capturedAt) async {
                uploadCalls += 1;
                sentCapturedAt = capturedAt;
                return {
                  'photo_r2_url': 'https://example.com/p.jpg',
                  'location_map_url': 'https://maps.google.com/?q=28.627900,77.364900',
                  'auto_advanced_to_documentation': false,
                };
              },
            ),
          ),
        ),
      ),
    );

    expect(find.byKey(const Key('post_capture_review_card')), findsNothing);
    expect(find.text('Capture'), findsOneWidget);
    expect(find.text('Retake'), findsNothing);
    expect(uploadCalls, 0);

    await tester.tap(find.text('Capture'));
    await tester.pumpAndSettle();

    expect(uploadCalls, 1);
    expect(sentCapturedAt, isNotNull);
    expect(find.text('Uploaded'), findsOneWidget);
    expect(find.text('Retake'), findsOneWidget);
    expect(find.text('Open Location Link'), findsNothing);
    expect(find.text('Open Site Location'), findsNothing);
    expect(find.text('View on Map'), findsNothing);

    // Tapping Retake overwrites the slot directly
    await tester.tap(find.text('Retake'));
    await tester.pumpAndSettle();
    expect(uploadCalls, 2);

    int chequeUploadCalls = 0;
    await tester.pumpWidget(
      ChangeNotifierProvider<AuthProvider>.value(
        value: auth,
        child: MaterialApp(
          theme: AppTheme.light,
          home: Scaffold(
            body: InstallerSecurityChequeScreen(
              projectId: 1,
              chequeChecklist: [
                {
                  'proof_code': 'state_subsidy_security_cheque',
                  'label_en': 'State Subsidy Security Cheque',
                  'label_hi': 'राज्य सब्सिडी सिक्योरिटी चेक',
                  'uploaded': false,
                },
              ],
              pickFileOverride: (_) async => fakeTempFile,
              gpsOverride: () async => (latitude: 28.6280, longitude: 77.3650),
              uploadOverride: (projectId, proofCode, file, lat, lng, capturedAt) async {
                chequeUploadCalls += 1;
                return {
                  'photo_r2_url': 'https://example.com/cheque.jpg',
                  'location_map_url': 'https://maps.google.com/?q=28.628000,77.365000',
                  'auto_advanced_to_documentation': false,
                };
              },
            ),
          ),
        ),
      ),
    );

    expect(find.byKey(const Key('post_capture_review_card')), findsNothing);
    expect(find.text('Capture'), findsOneWidget);

    await tester.tap(find.text('Capture'));
    await tester.pumpAndSettle();

    expect(chequeUploadCalls, 1);
    expect(find.text('Uploaded'), findsOneWidget);
    expect(find.text('Retake'), findsOneWidget);
    expect(find.text('Open Location Link'), findsNothing);
    expect(find.text('Open Site Location'), findsNothing);
    expect(find.text('View on Map'), findsNothing);
  });

  testWidgets('Bug 3: Tele-Sales Assign Visit visibility state machine hides on active visits and reappears on follow-up', (tester) async {
    expect(canTeleSalesAssignVisit({'current_stage': 'lead'}), isTrue);
    expect(canTeleSalesAssignVisit({'current_stage': 'follow_up'}), isTrue);
    expect(canTeleSalesAssignVisit({'current_stage': 'tele_follow_up'}), isTrue);
    expect(canTeleSalesAssignVisit({'current_stage': 'reverted_follow_up'}), isTrue);
    expect(canTeleSalesAssignVisit({'current_stage': 'visit_assigned'}), isFalse);
    expect(canTeleSalesAssignVisit({'current_stage': 'installers_onsite'}), isFalse);
    expect(canTeleSalesAssignVisit({'current_stage': 'closed'}), isFalse);

    await tester.pumpWidget(
      MaterialApp(
        theme: AppTheme.light,
        home: TeleSalesLeadDetailScreen(
          lead: const {
            'id': 1,
            'reference_no': 'ZTL0001',
            'consumer_name': 'Suresh',
            'phone': '9876543210',
            'address': 'Noida',
            'pincode': '201301',
            'capacity_kw': 3.0,
            'payment_mode': 'post_connection',
            'current_stage': 'visit_assigned',
            'scheduled_visit_date': '2026-12-02T00:00:00.000000Z',
            'sales_executive': {'name': 'Rahul Verma'},
          },
          onGenerateQuote: () {},
          onAssignVisit: () {},
          onLogFollowUp: () {},
          onOpenUrl: (_) {},
        ),
      ),
    );

    expect(find.text('Assign Visit'), findsNothing);
    expect(find.text('Forward to Sales Executive Team'), findsNothing);
    expect(find.text('Visit Assigned: Rahul Verma • 2026-12-02'), findsOneWidget);
  });

  testWidgets('Bug 4 & Rule 3: DocumentatorDetailScreen hides Forward until PDF is uploaded then reveals it', (tester) async {
    SharedPreferences.setMockInitialValues({});
    final auth = AuthProvider();
    bool uploaded = false;
    bool forwarded = false;

    await tester.pumpWidget(
      ChangeNotifierProvider<AuthProvider>.value(
        value: auth,
        child: MaterialApp(
          theme: AppTheme.light,
          home: DocumentatorDetailScreen(
            projectId: 10,
            initialSelectedPdf: File('compiled_compliance.pdf'),
            uploadPdfOverride: (projectId, pdfFile, notaryFile, remarks) async {
              uploaded = true;
              return {
                'documentator_compiled_pdf_r2_url': 'https://media.ztrackenergy.com/projects/10/compiled_compliance.pdf',
                'documentator_compiled_pdf_filename': 'SRP0010_compiled_compliance.pdf',
              };
            },
            forwardOverride: (projectId) async {
              forwarded = true;
            },
            initialProject: const {
              'id': 10,
              'project_code': 'SRP0010',
              'current_stage': 'documentation',
              'consumer_details': {
                'consumer_name': 'Aarti Kulkarni',
                'phone': '9876501234',
                'address': 'Sector 62, Noida',
                'pincode': '201301',
                'capacity_kw': 3,
              },
              'panel_serials': [
                {'serial_number': 'PNL-001', 'quantity_used': 6, 'panel_capacity_wp': 550}
              ],
              'inverter_serials': [
                {'serial_number': 'INV-001', 'make_and_type': 'Sungrow'}
              ],
              'earthing_pit_connection_photos': [],
              'security_cheques': <String, dynamic>{},
              'sales_executive_files': <String, dynamic>{},
              'documentator_files': <String, dynamic>{},
              'discrepancy': {'has_mismatch': false},
            },
          ),
        ),
      ),
    );

    expect(find.text('SRP0010 • Aarti Kulkarni'), findsOneWidget);
    expect(find.text('PNL-001 (Qty 6)'), findsOneWidget);
    expect(find.text('Submit & Forward to Subsidy Team'), findsNothing);

    await tester.scrollUntilVisible(
      find.text('Upload & Save Compliance PDF'),
      200,
      scrollable: find.byType(Scrollable).first,
    );
    await tester.pumpAndSettle();

    expect(find.text('Submit & Forward to Subsidy Team'), findsNothing);

    await tester.tap(find.text('Upload & Save Compliance PDF'));
    await tester.pumpAndSettle();

    expect(uploaded, isTrue);
    expect(find.text('SRP0010_compiled_compliance.pdf'), findsOneWidget);
    expect(find.text('Submit & Forward to Subsidy Team'), findsOneWidget);

    await tester.pump(const Duration(seconds: 5));
    await tester.pumpAndSettle();
    await tester.scrollUntilVisible(
      find.text('Submit & Forward to Subsidy Team'),
      200,
      scrollable: find.byType(Scrollable).first,
    );
    await tester.pumpAndSettle();
    await tester.tap(find.text('Submit & Forward to Subsidy Team'));
    await tester.pumpAndSettle();

    expect(forwarded, isTrue);
  });

  testWidgets('Rule 2: InstallerScreen & InstallerWorkProofScreen enforce 21/21 photos and 13-point checklist gate', (tester) async {
    SharedPreferences.setMockInitialValues({});
    final auth = AuthProvider();
    bool forwarded = false;
    List<Map<String, dynamic>>? forwardedChecklist;

    await tester.pumpWidget(
      ChangeNotifierProvider<AuthProvider>.value(
        value: auth,
        child: MaterialApp(
          theme: AppTheme.light,
          home: Scaffold(
            body: InstallerWorkProofScreen(
              projectId: 7,
              totalUploadedCount: 18,
              totalRequiredCount: 21,
              onForwardToDocumentation: () => forwarded = true,
              proofChecklist: const [
                {
                  'proof_code': 'clamp_tightness',
                  'label_en': 'Clamp Tightness',
                  'label_hi': 'क्लैंप टाइटनेस',
                  'uploaded': true,
                },
              ],
            ),
          ),
        ),
      ),
    );

    expect(find.text('18 / 21 Photos Submitted'), findsOneWidget);
    expect(find.text('Submit & Forward to Documentation Team'), findsNothing);
    expect(find.textContaining('FINAL PHOTO VERIFICATION BEFORE SUBMIT'), findsNothing);

    // At 21/21 photos WITHOUT wiring video, 13-point checklist renders but Submit & Forward stays disabled
    // until BOTH 13 checkboxes AND Wiring Connection Video are complete.
    bool videoUploaded = false;
    await tester.pumpWidget(
      ChangeNotifierProvider<AuthProvider>.value(
        value: auth,
        child: MaterialApp(
          theme: AppTheme.light,
          home: Scaffold(
            body: InstallerWorkProofScreen(
              projectId: 7,
              totalUploadedCount: 21,
              totalRequiredCount: 21,
              onForwardToDocumentation: () => forwarded = true,
              pickVideoOverride: () async => File('fake_wiring_video.mp4'),
              gpsOverride: () async => (latitude: 28.6139, longitude: 77.2090),
              uploadWiringVideoOverride: (projectId, file, lat, lng, capturedAt) async {
                videoUploaded = true;
                return {
                  'wiring_video_r2_url': 'https://r2.example.com/projects/$projectId/videos/wiring.mp4',
                  'wiring_video_download_url': 'https://r2.example.com/downloads/wiring/$projectId',
                  'wiring_video_lat': lat,
                  'wiring_video_lng': lng,
                  'wiring_video_captured_at': capturedAt.toIso8601String(),
                };
              },
              proofChecklist: const [
                {
                  'proof_code': 'clamp_tightness',
                  'label_en': 'Clamp Tightness',
                  'label_hi': 'क्लैंप टाइटनेस',
                  'uploaded': true,
                },
              ],
            ),
          ),
        ),
      ),
    );

    expect(find.text('Wiring Connection Video (Max 60s) / वायरिंग कनेक्शन वीडियो'), findsOneWidget);
    expect(find.text('Record Video (Max 60s)'), findsOneWidget);

    await tester.scrollUntilVisible(
      find.textContaining('FINAL PHOTO VERIFICATION BEFORE SUBMIT'),
      200,
      scrollable: find.byType(Scrollable).first,
    );
    await tester.pumpAndSettle();

    expect(find.textContaining('FINAL PHOTO VERIFICATION BEFORE SUBMIT'), findsOneWidget);
    expect(find.text('0 / 13'), findsOneWidget);

    await tester.scrollUntilVisible(
      find.text('Submit & Forward to Documentation Team'),
      200,
      scrollable: find.byType(Scrollable).first,
    );
    await tester.pumpAndSettle();

    ElevatedButton submitBtn = tester.widget<ElevatedButton>(
      find.widgetWithText(ElevatedButton, 'Submit & Forward to Documentation Team'),
    );
    expect(submitBtn.onPressed, isNull);

    // Tick first 12 checkboxes -> button MUST remain disabled
    for (int i = 0; i < 12; i++) {
      final cbFinder = find.byType(Checkbox).at(i);
      await tester.ensureVisible(cbFinder);
      await tester.pump();
      await tester.tap(cbFinder);
      await tester.pump();
    }
    expect(find.text('12 / 13'), findsOneWidget);
    await tester.ensureVisible(find.text('Submit & Forward to Documentation Team'));
    await tester.pump();
    submitBtn = tester.widget<ElevatedButton>(
      find.widgetWithText(ElevatedButton, 'Submit & Forward to Documentation Team'),
    );
    expect(submitBtn.onPressed, isNull);

    // Tick 13th checkbox while wiring video is STILL missing -> button MUST remain disabled!
    final cb13 = find.byType(Checkbox).at(12);
    await tester.ensureVisible(cb13);
    await tester.pump();
    await tester.tap(cb13);
    await tester.pumpAndSettle();

    expect(find.text('13 / 13'), findsOneWidget);
    await tester.ensureVisible(find.text('Submit & Forward to Documentation Team'));
    await tester.pump();
    submitBtn = tester.widget<ElevatedButton>(
      find.widgetWithText(ElevatedButton, 'Submit & Forward to Documentation Team'),
    );
    expect(submitBtn.onPressed, isNull);
    expect(forwarded, isFalse);

    // Now record & upload Wiring Connection Video -> Retake Video appears & Submit button unlocks!
    await tester.scrollUntilVisible(
      find.text('Record Video (Max 60s)'),
      -200,
      scrollable: find.byType(Scrollable).first,
    );
    await tester.pump();
    await tester.tap(find.text('Record Video (Max 60s)'));
    await tester.pumpAndSettle();

    expect(videoUploaded, isTrue);
    expect(find.text('Retake Video'), findsOneWidget);

    await tester.scrollUntilVisible(
      find.text('Submit & Forward to Documentation Team'),
      200,
      scrollable: find.byType(Scrollable).first,
    );
    await tester.pump();
    await tester.tap(find.text('Submit & Forward to Documentation Team'));
    await tester.pumpAndSettle();
    expect(forwarded, isTrue);

    forwarded = false;
    await tester.pumpWidget(
      ChangeNotifierProvider<AuthProvider>.value(
        value: auth,
        child: MaterialApp(
          theme: AppTheme.light,
          home: InstallerScreen(
            fetchOverride: () async => [
              {
                'id': 7,
                'project_code': 'SRP0007',
                'current_stage': 'installers_onsite',
                'uploaded_proofs_count': 21,
                'total_required_proofs_count': 21,
                'proof_progress_percent': 100,
                'all_proofs_uploaded': true,
                'has_wiring_video': true,
                'wiring_video_r2_url': 'https://r2.example.com/projects/7/videos/wiring.mp4',
                'lead': {
                  'consumer_name': 'Suresh Chandra',
                  'capacity_kw': 3.0,
                  'pincode': '201301',
                },
              },
            ],
            forwardWithChecklistOverride: (projectId, checklistItems) async {
              forwarded = projectId == 7;
              forwardedChecklist = checklistItems;
            },
          ),
        ),
      ),
    );
    await tester.pumpAndSettle();

    expect(find.text('21 / 21 Photos Submitted'), findsOneWidget);
    expect(find.text('Complete 13-Point Checklist & Submit'), findsOneWidget);

    await tester.tap(find.text('Complete 13-Point Checklist & Submit'));
    await tester.pumpAndSettle();

    expect(find.textContaining('FINAL PHOTO VERIFICATION BEFORE SUBMIT'), findsOneWidget);
    for (int i = 0; i < 13; i++) {
      final cb = find.byType(Checkbox).at(i);
      await tester.ensureVisible(cb);
      await tester.pump();
      await tester.tap(cb);
      await tester.pump();
    }
    await tester.ensureVisible(find.text('Submit & Forward to Documentation Team'));
    await tester.pump();
    await tester.tap(find.text('Submit & Forward to Documentation Team'));
    await tester.pumpAndSettle();

    expect(forwarded, isTrue);
    expect(forwardedChecklist?.length, 13);
    expect(find.text('SRP0007 • Suresh Chandra'), findsNothing);
  });

  testWidgets('QA Sample viewer opens zoomable instruction dialog and Admin/Documentator show 13-point sign-off badge', (tester) async {
    SharedPreferences.setMockInitialValues({});
    final auth = AuthProvider();
    expect(kQaSampleCatalog.length, 21);

    await tester.pumpWidget(
      ChangeNotifierProvider<AuthProvider>.value(
        value: auth,
        child: MaterialApp(
          theme: AppTheme.light,
          home: const Scaffold(
            body: InstallerWorkProofScreen(
              projectId: 1,
              proofChecklist: [
                {
                  'proof_code': 'clamp_tightness',
                  'label_en': 'Clamp Tightness',
                  'label_hi': 'क्लैंप टाइटनेस',
                  'uploaded': false,
                },
              ],
            ),
          ),
        ),
      ),
    );

    expect(find.text('View Sample / उदाहरण देखें'), findsOneWidget);
    await tester.tap(find.text('View Sample / उदाहरण देखें'));
    await tester.pumpAndSettle();

    expect(find.text('1-A. MODULE TIGHTNESS - CLAMP TYPE'), findsOneWidget);
    expect(find.text('QA PHOTO REQUIREMENT'), findsOneWidget);
    expect(find.text('PHOTO REQUIRED'), findsOneWidget);
    expect(find.textContaining('Upload a LIVE photo of the actual site'), findsOneWidget);

    await tester.tap(find.byTooltip('Close'));
    await tester.pumpAndSettle();

    final verifiedChecklist = {
      'verified': true,
      'verified_at': '2026-12-03T12:30:00Z',
      'verified_by_name': 'Vikram Installer',
      'checked_count': 13,
      'total_count': 13,
      'items': kInstallerFinalChecklist
          .map((e) => {'index': e.index, 'en': e.en, 'hi': e.hi, 'checked': true})
          .toList(),
    };

    await tester.pumpWidget(
      ChangeNotifierProvider<AuthProvider>.value(
        value: auth,
        child: MaterialApp(
          theme: AppTheme.light,
          home: DocumentatorDetailScreen(
            projectId: 99,
            initialProject: {
              'id': 99,
              'project_code': 'SRP0099',
              'current_stage': 'documentation',
              'installer_checklist': verifiedChecklist,
              'consumer_details': const {'consumer_name': 'Badge Test', 'phone': '9999999999', 'capacity_kw': 3},
              'panel_serials': const [],
              'inverter_serials': const [],
              'earthing_pit_connection_photos': const [],
              'security_cheques': const <String, dynamic>{},
              'sales_executive_files': const <String, dynamic>{},
              'documentator_files': const <String, dynamic>{},
              'discrepancy': const {'has_mismatch': false},
            },
          ),
        ),
      ),
    );
    await tester.pumpAndSettle();
    expect(find.text('13/13 Final QA Checklist Verified'), findsOneWidget);

    await tester.pumpWidget(
      ChangeNotifierProvider<AuthProvider>.value(
        value: auth,
        child: MaterialApp(
          theme: AppTheme.light,
          home: AdminProjectDetailScreen(
            projectId: 99,
            projectFuture: Future.value({
              'project': {
                'id': 99,
                'project_code': 'SRP0099',
                'total_value': 150000,
                'installer_checklist': verifiedChecklist,
                'lead': const {'consumer_name': 'Badge Test', 'phone': '9999999999', 'address': 'Noida', 'pincode': '201301', 'capacity_kw': 3},
              },
              'stage_badge': const {'current_stage': 'documentation', 'proof_progress_percent': 100},
              'media_summary': const {'installer_proofs': [], 'proof_checklist': [], 'equipment_serials': []},
              'edit_permissions': const {},
            }),
            onAssignTeam: (_) async {},
            onEditProject: (_) async {},
          ),
        ),
      ),
    );
    await tester.pumpAndSettle();
    await tester.scrollUntilVisible(
      find.text('13/13 Final QA Checklist Verified'),
      200,
      scrollable: find.byType(Scrollable).first,
    );
    expect(find.text('13/13 Final QA Checklist Verified'), findsOneWidget);
  });

  testWidgets('Rule 1: TeleSalesScreen & SalesExecScreen immediately isolate follow-ups and update tab counts', (tester) async {
    SharedPreferences.setMockInitialValues({});
    final auth = AuthProvider();

    await tester.pumpWidget(
      ChangeNotifierProvider<AuthProvider>.value(
        value: auth,
        child: MaterialApp(
          theme: AppTheme.light,
          home: TeleSalesScreen(
            fetchOverride: () async => {
              'current': [
                {
                  'id': 11,
                  'reference_no': 'ZTL0011',
                  'source': 'website_form',
                  'consumer_name': 'Ravi Kumar',
                  'phone': '9811112222',
                  'pincode': '201301',
                  'capacity_kw': 3.0,
                  'payment_mode': 'post_connection',
                  'current_stage': 'lead',
                },
              ],
              'follow_up': <dynamic>[],
              'visit_assigned': <dynamic>[],
            },
            logFollowUpOverride: (leadId, callbackDate, reason, remarks) async => {
              'lead': {
                'id': leadId,
                'reference_no': 'ZTL0011',
                'consumer_name': 'Ravi Kumar',
                'phone': '9811112222',
                'pincode': '201301',
                'capacity_kw': 3.0,
                'payment_mode': 'post_connection',
                'current_stage': 'tele_follow_up',
                'next_follow_up_at': '$callbackDate 10:00:00',
                'follow_up_remarks': remarks,
              },
            },
          ),
        ),
      ),
    );
    await tester.pumpAndSettle();

    expect(find.text('Current (1)'), findsOneWidget);
    expect(find.text('Follow-Ups (0)'), findsOneWidget);
    expect(find.text('ZTL0011 • Ravi Kumar'), findsOneWidget);
    expect(find.text('Website Inquiry'), findsOneWidget);

    await tester.tap(find.text('Follow-Up'));
    await tester.pumpAndSettle();
    await tester.tap(find.text('Save Follow-Up'));
    await tester.pumpAndSettle();

    expect(find.text('Current (0)'), findsOneWidget);
    expect(find.text('Follow-Ups (1)'), findsOneWidget);

    await tester.pumpWidget(
      ChangeNotifierProvider<AuthProvider>.value(
        value: auth,
        child: MaterialApp(
          theme: AppTheme.light,
          home: SalesExecScreen(
            fetchOverride: () async => {
              'grouped_by_pincode': [
                {
                  'pincode': '201301',
                  'count': 1,
                  'visits': [
                    {
                      'id': 12,
                      'reference_no': 'ZTL0012',
                      'consumer_name': 'Mohan Das',
                      'phone': '9822223333',
                      'address': 'Noida',
                      'pincode': '201301',
                      'capacity_kw': 4.0,
                      'payment_mode': 'pre_payment',
                      'current_stage': 'visit_assigned',
                      'has_valid_site_selfie': false,
                      'has_site_assessment': false,
                      'has_vendor_agreement': false,
                    },
                  ],
                },
              ],
              'follow_up': <dynamic>[],
            },
            postponeOverride: (leadId, callbackDate, reason, remarks) async => {
              'lead': {
                'id': leadId,
                'reference_no': 'ZTL0012',
                'consumer_name': 'Mohan Das',
                'phone': '9822223333',
                'pincode': '201301',
                'capacity_kw': 4.0,
                'current_stage': 'follow_up',
                'next_follow_up_at': '$callbackDate 10:00:00',
                'follow_up_remarks': remarks,
              },
            },
          ),
        ),
      ),
    );
    await tester.pumpAndSettle();

    expect(find.text('Assigned (1)'), findsOneWidget);
    expect(find.text('Follow-Ups (0)'), findsOneWidget);
    expect(find.text('ZTL0012 • Mohan Das'), findsOneWidget);

    await tester.tap(find.text('Follow-Up'));
    await tester.pumpAndSettle();
    await tester.tap(find.text('Confirm Follow-Up'));
    await tester.pumpAndSettle();

    expect(find.text('Assigned (0)'), findsOneWidget);
    expect(find.text('Follow-Ups (1)'), findsOneWidget);
  });

  testWidgets('ExecutiveVisitDetailScreen Generate Quote dialog submits and immediately displays Download PDF & Share on WhatsApp', (tester) async {
    SharedPreferences.setMockInitialValues({});
    final auth = AuthProvider();
    auth.setAuthenticatedUserForTest({
      'id': 5,
      'name': 'Rahul Exec',
      'role': 'employee',
      'sub_role': 'sales_executive',
      'effective_role': 'sales_executive',
    });

    Map<String, dynamic>? capturedPayload;
    await tester.pumpWidget(
      ChangeNotifierProvider<AuthProvider>.value(
        value: auth,
        child: MaterialApp(
          theme: AppTheme.light,
          home: ExecutiveVisitDetailScreen(
            skipInitialFetch: true,
            lead: const {
              'id': 42,
              'reference_no': 'ZTL0042',
              'consumer_name': 'Priya Solar',
              'phone': '9876543210',
              'address': 'Sector 50, Noida',
              'capacity_kw': '3.00',
              'panel_capacity_wp': 550,
            },
            quoteSubmitOverride: (leadId, payload) async {
              capturedPayload = payload;
              return {
                'quotation_id': 91,
                'quote_number': 'ZTQ-2026-0091',
                'pdf_r2_url': 'https://media.ztrackenergy.com/quotations/ZTQ-2026-0091.pdf',
                'download_url': 'https://api.ztrackenergy.com/downloads/media/quotation/91',
                'whatsapp_share_url': 'https://wa.me/919876543210?text=Quotation',
                'calculations': {
                  'net_payable': 54000,
                  'no_of_modules': 6,
                  'inverter_capacity': '3 kW',
                },
                'quotation': {
                  'id': 91,
                  'quote_number': 'ZTQ-2026-0091',
                  'net_payable': 54000,
                  'pdf_r2_url': 'https://media.ztrackenergy.com/quotations/ZTQ-2026-0091.pdf',
                },
              };
            },
          ),
        ),
      ),
    );
    await tester.pumpAndSettle();

    expect(find.text('Generate Quote (Ztrack PDF)'), findsOneWidget);
    await tester.tap(find.text('Generate Quote (Ztrack PDF)'));
    await tester.pumpAndSettle();

    expect(find.text('Generate Quote — Priya Solar'), findsOneWidget);
    await tester.tap(find.widgetWithText(ElevatedButton, 'Generate Quote'));
    await tester.pumpAndSettle();

    expect(capturedPayload?['no_of_modules'], 6);
    expect(capturedPayload?['panel_capacity_wp'], 550);
    expect(capturedPayload?['inverter_capacity'], '3 kW');
    expect(find.text('Quote ZTQ-2026-0091 Ready'), findsOneWidget);
    expect(find.text('Download PDF'), findsOneWidget);
    expect(find.text('Share on WhatsApp'), findsOneWidget);
  });

  testWidgets('Tapping uploaded proof thumbnail opens in-app Photo Preview lightbox dialog', (tester) async {
    SharedPreferences.setMockInitialValues({});
    final auth = AuthProvider();

    await tester.pumpWidget(
      ChangeNotifierProvider<AuthProvider>.value(
        value: auth,
        child: MaterialApp(
          theme: AppTheme.light,
          home: const Scaffold(
            body: InstallerWorkProofScreen(
              projectId: 1,
              proofChecklist: [
                {
                  'proof_code': 'clamp_tightness',
                  'label_en': 'Clamp Tightness',
                  'label_hi': 'क्लैंप टाइटनेस',
                  'uploaded': true,
                  'proof': {
                    'photo_r2_url': 'http://127.0.0.1:8085/media-fallback/projects/1/proofs/clamp.jpg',
                  },
                },
              ],
            ),
          ),
        ),
      ),
    );

    await tester.tap(find.byIcon(Icons.photo_outlined));
    await tester.pump();
    await tester.pump(const Duration(milliseconds: 200));

    expect(find.text('Clamp Tightness'), findsNWidgets(2));
    expect(find.byTooltip('Close'), findsOneWidget);
    await tester.tap(find.byTooltip('Close'));
    await tester.pumpAndSettle();
  });

  testWidgets('InstallerHomeScreen omits Inventory Quantities, shows Scan Serial No. & Unavailable, and ManagerDetailScreen issues materials & assigns installer', (tester) async {
    SharedPreferences.setMockInitialValues({});
    final auth = AuthProvider();

    await tester.pumpWidget(
      ChangeNotifierProvider<AuthProvider>.value(
        value: auth,
        child: MaterialApp(
          theme: AppTheme.light,
          home: InstallerHomeScreen(
            fetchOverride: () async => [
              {
                'id': 21,
                'project_code': 'SRP0021',
                'current_stage': 'installers_onsite',
                'uploaded_proofs_count': 4,
                'total_required_proofs_count': 21,
                'proof_progress_percent': 19,
                'all_proofs_uploaded': false,
                'lead': {
                  'consumer_name': 'Kiran Solar',
                  'capacity_kw': 3.0,
                  'pincode': '201301',
                },
              },
            ],
          ),
        ),
      ),
    );
    await tester.pumpAndSettle();

    expect(find.text('सामान की मात्रा / Inventory Quantities'), findsNothing);
    expect(find.text('सीरियल नंबर स्कैन / Scan Serial No.'), findsOneWidget);
    expect(find.text('Unavailable / असमर्थ'), findsOneWidget);

    List<Map<String, dynamic>>? submittedItems;
    int? assignedInstallerId;
    await tester.pumpWidget(
      ChangeNotifierProvider<AuthProvider>.value(
        value: auth,
        child: MaterialApp(
          theme: AppTheme.light,
          home: ManagerDetailScreen(
            projectId: 21,
            skipInitialFetch: true,
            initialData: const {
              'project': {'id': 21, 'project_code': 'SRP0021', 'current_stage': 'manager_review'},
              'consumer_details': {
                'consumer_name': 'Kiran Solar',
                'phone': '9876543210',
                'ca_number': 'CA-90021',
                'address': 'Noida Sec 62',
                'pincode': '201301',
                'capacity_kw': 3.0,
              },
              'discrepancy': {'has_mismatch': false},
              'solar_panel_quantity_taken': 0,
              'inventory_issue_entries': [],
              'available_inventory_skus': [
                {'id': 1, 'sku': 'PNL-550', 'item_name': 'Solar Panel 550Wp', 'category': 'solar_panel', 'unit': 'nos', 'available_quantity': 120},
                {'id': 2, 'sku': 'WIR-DC', 'item_name': 'DC Wire', 'category': 'dc_wire', 'unit': 'meters', 'available_quantity': 500},
              ],
            },
            initialInstallers: const [
              {
                'id': 9,
                'name': 'Ramesh Yadav (Installer)',
                'employee_code': 'ZEMP-0004',
                'active_projects_count': 0,
                'upcoming_count': 0,
                'undergoing_count': 0,
                'active_projects': [],
              },
              {
                'id': 10,
                'name': 'Suresh Installer',
                'employee_code': 'ZEMP-0010',
                'active_projects_count': 2,
                'upcoming_count': 1,
                'undergoing_count': 1,
                'active_projects': [
                  {'id': 5, 'project_code': 'SRP0005', 'consumer_name': 'Asha', 'status': 'undergoing'},
                ],
              },
            ],
            submitInventoryOverride: (items) async {
              submittedItems = items;
              return {
                'solar_panel_quantity_taken': 6,
                'inventory_issue_entries': [
                  {'transaction_id': 77, 'inventory_item_id': 1, 'sku': 'PNL-550', 'item_name': 'Solar Panel 550Wp', 'unit': 'nos', 'quantity_used': 6},
                ],
              };
            },
            assignInstallerOverride: (instId, _) async {
              assignedInstallerId = instId;
            },
          ),
        ),
      ),
    );
    await tester.pumpAndSettle();

    // Select item 1 and enter qty 6
    await tester.scrollUntilVisible(
      find.byKey(const ValueKey('manager_inventory_dropdown_0')),
      200,
      scrollable: find.byType(Scrollable).first,
    );
    await tester.tap(find.byKey(const ValueKey('manager_inventory_dropdown_0')));
    await tester.pumpAndSettle();
    await tester.tap(find.text('Solar Panel 550Wp (Avail: 120)').last);
    await tester.pumpAndSettle();
    await tester.enterText(find.byKey(const ValueKey('manager_inventory_qty_0')), '6');
    await tester.pump();

    // Add second row via + Add Item and select DC Wire qty 50
    await tester.scrollUntilVisible(
      find.text('+ Add Item'),
      200,
      scrollable: find.byType(Scrollable).first,
    );
    await tester.tap(find.text('+ Add Item'));
    await tester.pumpAndSettle();
    expect(find.byKey(const ValueKey('manager_remove_inventory_row_1')), findsOneWidget);

    await tester.scrollUntilVisible(
      find.byKey(const ValueKey('manager_inventory_dropdown_1')),
      200,
      scrollable: find.byType(Scrollable).first,
    );
    await tester.tap(find.byKey(const ValueKey('manager_inventory_dropdown_1')));
    await tester.pumpAndSettle();
    await tester.tap(find.text('DC Wire (Avail: 500m)').last);
    await tester.pumpAndSettle();
    await tester.scrollUntilVisible(
      find.byKey(const ValueKey('manager_inventory_qty_1')),
      200,
      scrollable: find.byType(Scrollable).first,
    );
    await tester.enterText(find.byKey(const ValueKey('manager_inventory_qty_1')), '50');
    await tester.pump();

    await tester.scrollUntilVisible(
      find.text('Issue & Deduct Materials'),
      200,
      scrollable: find.byType(Scrollable).first,
    );
    await tester.ensureVisible(find.text('Issue & Deduct Materials'));
    await tester.pumpAndSettle();
    await tester.tap(find.text('Issue & Deduct Materials'));
    await tester.pumpAndSettle();

    expect(submittedItems, isNotNull);
    expect(submittedItems!.length, 2);
    expect(submittedItems![0], {'inventory_item_id': 1, 'quantity_used': 6});
    expect(submittedItems![1], {'inventory_item_id': 2, 'quantity_used': 50});

    // Tap lowest-workload installer and inspect workload info tooltip box
    await tester.scrollUntilVisible(
      find.text('Ramesh Yadav (Installer)'),
      200,
      scrollable: find.byType(Scrollable).first,
    );
    await tester.tap(find.byIcon(Icons.info_outline).first);
    await tester.pumpAndSettle();
    expect(find.text('Ramesh Yadav (Installer) — Live Workload'), findsOneWidget);

    await tester.tap(find.text('Ramesh Yadav (Installer)'));
    await tester.pumpAndSettle();

    await tester.scrollUntilVisible(
      find.text('Assign Installer & Dispatch'),
      200,
      scrollable: find.byType(Scrollable).first,
    );
    await tester.ensureVisible(find.text('Assign Installer & Dispatch'));
    await tester.pumpAndSettle();
    await tester.tap(find.text('Assign Installer & Dispatch'));
    await tester.pumpAndSettle();
    expect(assignedInstallerId, 9);

    // Clear queued SnackBars from ManagerDetailScreen before testing InstallerBarcodeScreen
    await tester.pump(const Duration(seconds: 10));
    await tester.pumpAndSettle();

    // Verify 3-item InstallerBarcodeScreen reads 6 solar panels dynamically and renders only the 3 types
    List<Map<String, dynamic>>? submittedSerials;
    await tester.pumpWidget(
      ChangeNotifierProvider<AuthProvider>.value(
        value: auth,
        child: MaterialApp(
          theme: AppTheme.light,
          home: InstallerBarcodeScreen(
            projectId: 21,
            projectCode: 'SRP0021',
            skipInitialFetch: true,
            initialSolarPanelQtyTaken: 6,
            initialTakenItems: const [
              {'inventory_item_id': 1, 'item_name': 'Solar Panel 550Wp', 'category': 'solar_panel', 'quantity_used': 6},
              {'inventory_item_id': 3, 'item_name': 'Inverter 5kW', 'category': 'solar_inverter', 'quantity_used': 1},
              {'inventory_item_id': 4, 'item_name': 'WiFi Data Logger', 'category': 'data_logger', 'quantity_used': 1},
            ],
            initialInventorySkus: const [
              {'id': 1, 'item_name': 'Solar Panel 550Wp', 'category': 'solar_panel'},
              {'id': 3, 'item_name': 'Inverter 5kW', 'category': 'solar_inverter'},
              {'id': 4, 'item_name': 'WiFi Data Logger', 'category': 'data_logger'},
              {'id': 5, 'item_name': 'ACDB Box', 'category': 'acdb_box'},
            ],
            submitOverride: (serials) async {
              submittedSerials = serials;
              return {'count': serials.length};
            },
          ),
        ),
      ),
    );
    await tester.pumpAndSettle();

    expect(find.text('1. Solar Panels'), findsOneWidget);
    expect(find.text('0 / 6 Panels Scanned'), findsOneWidget);
    expect(find.textContaining('ACDB'), findsNothing);

    for (int i = 0; i < 6; i++) {
      final key = ValueKey('panel_serial_input_$i');
      await tester.scrollUntilVisible(find.byKey(key), 150, scrollable: find.byType(Scrollable).first);
      await tester.enterText(find.byKey(key), 'PNL-${i + 1}');
    }
    await tester.pump();

    await tester.scrollUntilVisible(find.text('2. Solar Inverter'), 150, scrollable: find.byType(Scrollable).first);
    expect(find.text('2. Solar Inverter'), findsOneWidget);
    await tester.scrollUntilVisible(
      find.byKey(const ValueKey('inverter_serial_input_0')),
      150,
      scrollable: find.byType(Scrollable).first,
    );
    await tester.enterText(find.byKey(const ValueKey('inverter_serial_input_0')), 'INV-100');

    await tester.scrollUntilVisible(find.text('3. Data Logger'), 150, scrollable: find.byType(Scrollable).first);
    expect(find.text('3. Data Logger'), findsOneWidget);
    await tester.scrollUntilVisible(
      find.byKey(const ValueKey('data_logger_serial_input_0')),
      150,
      scrollable: find.byType(Scrollable).first,
    );
    await tester.enterText(find.byKey(const ValueKey('data_logger_serial_input_0')), 'DLG-100');
    await tester.pump();

    await tester.pump(const Duration(seconds: 5));
    await tester.scrollUntilVisible(
      find.widgetWithText(ElevatedButton, 'Submit Serials'),
      150,
      scrollable: find.byType(Scrollable).first,
    );
    await tester.ensureVisible(find.widgetWithText(ElevatedButton, 'Submit Serials'));
    await tester.pumpAndSettle();
    await tester.tap(find.widgetWithText(ElevatedButton, 'Submit Serials'));
    await tester.pumpAndSettle();

    await tester.scrollUntilVisible(find.text('6 / 6 Panels Scanned'), -150, scrollable: find.byType(Scrollable).first);
    expect(find.text('6 / 6 Panels Scanned'), findsOneWidget);

    expect(submittedSerials, isNotNull);
    expect(submittedSerials!.length, 8);
    expect(submittedSerials!.where((s) => s['equipment_type'] == 'solar_panel').length, 6);
    expect(submittedSerials!.where((s) => s['equipment_type'] == 'solar_inverter').length, 1);
    expect(submittedSerials!.where((s) => s['equipment_type'] == 'data_logger').length, 1);
  });

  testWidgets('InstallerSerialScanScreen 3-option flow saves Panel, Inverter, and Data Logger serials and Documentator/Admin display all 3 groups', (tester) async {
    SharedPreferences.setMockInitialValues({});
    final auth = AuthProvider();
    final List<Map<String, dynamic>> posted = [];

    await tester.pumpWidget(
      ChangeNotifierProvider<AuthProvider>.value(
        value: auth,
        child: MaterialApp(
          theme: AppTheme.light,
          home: InstallerSerialScanScreen(
            projectId: 31,
            projectCode: 'SRP0031',
            skipInitialFetch: true,
            initialSolarPanelQtyTaken: 2,
            initialPanelCapacityWp: 550,
            scanBarcodeOverride: (title) async => title == 'Solar Panel' ? 'PNL-CAM-01' : null,
            submitSerialOverride: (payload) async {
              posted.add(payload);
              return {'equipment_serial': payload};
            },
          ),
        ),
      ),
    );
    await tester.pumpAndSettle();

    expect(find.byKey(const ValueKey('serial_option_solar_panel')), findsOneWidget);
    expect(find.byKey(const ValueKey('serial_option_solar_inverter')), findsOneWidget);
    expect(find.byKey(const ValueKey('serial_option_data_logger')), findsOneWidget);

    // Scan Panel #1 via Scan Barcode button -> save
    await tester.tap(find.byKey(const ValueKey('serial_scan_barcode_btn')));
    await tester.pumpAndSettle();
    await tester.tap(find.byKey(const ValueKey('serial_save_btn')));
    await tester.pumpAndSettle();
    expect(find.text('PNL-CAM-01'), findsOneWidget);
    expect(find.text('1 / 2'), findsOneWidget);

    // Enter Panel #2 manually -> save
    await tester.enterText(find.byKey(const ValueKey('serial_number_input')), 'PNL-MAN-02');
    await tester.tap(find.byKey(const ValueKey('serial_save_btn')));
    await tester.pumpAndSettle();
    expect(find.text('PNL-MAN-02'), findsOneWidget);
    expect(find.text('2 / 2'), findsOneWidget);

    // Switch to Solar Inverter -> save
    await tester.tap(find.byKey(const ValueKey('serial_option_solar_inverter')));
    await tester.pumpAndSettle();
    await tester.enterText(find.byKey(const ValueKey('serial_number_input')), 'INV-3OPT-99');
    await tester.tap(find.byKey(const ValueKey('serial_save_btn')));
    await tester.pumpAndSettle();
    expect(find.text('INV-3OPT-99'), findsOneWidget);

    // Switch to Data Logger -> save
    await tester.tap(find.byKey(const ValueKey('serial_option_data_logger')));
    await tester.pumpAndSettle();
    await tester.enterText(find.byKey(const ValueKey('serial_number_input')), 'DLG-3OPT-99');
    await tester.tap(find.byKey(const ValueKey('serial_save_btn')));
    await tester.pumpAndSettle();
    expect(find.text('DLG-3OPT-99'), findsOneWidget);

    expect(posted.length, 4);
    expect(posted[0], {'equipment_type': 'solar_panel', 'serial_number': 'PNL-CAM-01', 'panel_capacity_wp': 550});
    expect(posted[1], {'equipment_type': 'solar_panel', 'serial_number': 'PNL-MAN-02', 'panel_capacity_wp': 550});
    expect(posted[2], {'equipment_type': 'solar_inverter', 'serial_number': 'INV-3OPT-99'});
    expect(posted[3], {'equipment_type': 'data_logger', 'serial_number': 'DLG-3OPT-99'});

    // Verify DocumentatorDetailScreen shows Scanned Equipment Serials (Panels, Inverter, Data Logger)
    await tester.pumpWidget(
      ChangeNotifierProvider<AuthProvider>.value(
        value: auth,
        child: MaterialApp(
          theme: AppTheme.light,
          home: const DocumentatorDetailScreen(
            projectId: 31,
            initialProject: {
              'id': 31,
              'project_code': 'SRP0031',
              'current_stage': 'documentation',
              'consumer_details': {'consumer_name': 'Serial View', 'phone': '9999999999', 'capacity_kw': 3},
              'panel_serials': [
                {'id': 1, 'equipment_type': 'solar_panel', 'serial_number': 'PNL-CAM-01', 'quantity_used': 1, 'panel_capacity_wp': 550}
              ],
              'inverter_serials': [
                {'id': 2, 'equipment_type': 'solar_inverter', 'serial_number': 'INV-3OPT-99', 'quantity_used': 1}
              ],
              'data_logger_serials': [
                {'id': 3, 'equipment_type': 'data_logger', 'serial_number': 'DLG-3OPT-99', 'quantity_used': 1}
              ],
              'earthing_pit_connection_photos': [],
              'security_cheques': <String, dynamic>{},
              'sales_executive_files': <String, dynamic>{},
              'documentator_files': <String, dynamic>{},
              'discrepancy': {'has_mismatch': false},
            },
          ),
        ),
      ),
    );
    await tester.pumpAndSettle();
    await tester.scrollUntilVisible(
      find.text('Scanned Equipment Serials'),
      150,
      scrollable: find.byType(Scrollable).first,
    );
    expect(find.text('Scanned Equipment Serials'), findsOneWidget);
    expect(find.text('Solar Panel Serials (1)'), findsOneWidget);
    expect(find.text('Inverter Serial No. (1)'), findsOneWidget);
    await tester.scrollUntilVisible(
      find.text('Data Logger Serial No. (1)'),
      150,
      scrollable: find.byType(Scrollable).first,
    );
    expect(find.text('Data Logger Serial No. (1)'), findsOneWidget);
    expect(find.text('DLG-3OPT-99'), findsOneWidget);

    // Verify AdminProjectDetailScreen shows Equipment Serials & Installation with all 3 groups
    await tester.pumpWidget(
      ChangeNotifierProvider<AuthProvider>.value(
        value: auth,
        child: MaterialApp(
          theme: AppTheme.light,
          home: AdminProjectDetailScreen(
            projectId: 31,
            projectFuture: Future.value({
              'project': const {
                'id': 31,
                'project_code': 'SRP0031',
                'total_value': 150000,
                'lead': {'consumer_name': 'Serial View', 'phone': '9999999999', 'address': 'Noida', 'pincode': '201301', 'capacity_kw': 3},
              },
              'stage_badge': const {'current_stage': 'documentation', 'proof_progress_percent': 100},
              'media_summary': const {
                'installer_proofs': [],
                'proof_checklist': [],
                'equipment_serials': [
                  {'id': 1, 'equipment_type': 'solar_panel', 'serial_number': 'PNL-CAM-01', 'panel_capacity_wp': 550, 'quantity_used': 1},
                  {'id': 2, 'equipment_type': 'solar_inverter', 'serial_number': 'INV-3OPT-99', 'quantity_used': 1},
                  {'id': 3, 'equipment_type': 'data_logger', 'serial_number': 'DLG-3OPT-99', 'quantity_used': 1},
                ],
              },
              'edit_permissions': const {},
            }),
            onAssignTeam: (_) async {},
            onEditProject: (_) async {},
          ),
        ),
      ),
    );
    await tester.pumpAndSettle();
    await tester.scrollUntilVisible(
      find.text('Equipment Serials & Installation (3)'),
      200,
      scrollable: find.byType(Scrollable).first,
    );
    expect(find.text('Equipment Serials & Installation (3)'), findsOneWidget);
    expect(find.text('Solar Panels (1)'), findsOneWidget);
    expect(find.text('Solar Inverter (1)'), findsOneWidget);
    await tester.scrollUntilVisible(
      find.text('Data Logger (1)'),
      150,
      scrollable: find.byType(Scrollable).first,
    );
    expect(find.text('Data Logger (1)'), findsOneWidget);
  });

  testWidgets('Installer Mark Unavailable dialog closes cleanly on Cancel & Submit while TextField is focused, and Manager views show Returned by Installer reason', (tester) async {
    SharedPreferences.setMockInitialValues({});
    final auth = AuthProvider();

    await tester.pumpWidget(
      ChangeNotifierProvider<AuthProvider>.value(
        value: auth,
        child: MaterialApp(
          theme: AppTheme.light,
          home: InstallerHomeScreen(
            fetchOverride: () async => [
              {
                'id': 21,
                'project_code': 'SRP0021',
                'current_stage': 'installers_onsite',
                'uploaded_proofs_count': 4,
                'total_required_proofs_count': 21,
                'proof_progress_percent': 19,
                'all_proofs_uploaded': false,
                'lead': {
                  'consumer_name': 'Kiran Solar',
                  'capacity_kw': 3.0,
                  'pincode': '201301',
                },
              },
            ],
          ),
        ),
      ),
    );
    await tester.pumpAndSettle();

    // Open Mark Unavailable dialog, focus TextField, type reason, tap Cancel
    await tester.tap(find.text('Unavailable / असमर्थ'));
    await tester.pumpAndSettle();
    expect(find.text('Mark Unavailable — SRP0021'), findsOneWidget);

    await tester.tap(find.byType(TextField));
    await tester.enterText(find.byType(TextField), 'Team occupied on another site');
    await tester.pump();
    await tester.tap(find.text('Cancel'));
    await tester.pumpAndSettle();
    expect(tester.takeException(), isNull);
    expect(find.text('Mark Unavailable — SRP0021'), findsNothing);

    // Re-open Mark Unavailable dialog, focus TextField, type reason, tap Confirm Unavailable
    await tester.tap(find.text('Unavailable / असमर्थ'));
    await tester.pumpAndSettle();
    await tester.tap(find.byType(TextField));
    await tester.enterText(find.byType(TextField), 'Team busy on breakdown call');
    await tester.pump();
    await tester.tap(find.text('Confirm Unavailable'));
    await tester.pumpAndSettle();
    expect(tester.takeException(), isNull);
    expect(find.text('Mark Unavailable — SRP0021'), findsNothing);

    // Verify ManagerQueueScreen displays Returned by Installer — Reason on the project card
    await tester.pumpWidget(
      ChangeNotifierProvider<AuthProvider>.value(
        value: auth,
        child: MaterialApp(
          theme: AppTheme.light,
          home: ManagerQueueScreen(
            fetchOverride: (_, __) async => {
              'counts': {'pending': 1, 'dispatched': 0, 'all': 1},
              'projects': {
                'current_page': 1,
                'last_page': 1,
                'data': [
                  {
                    'id': 21,
                    'project_code': 'SRP0021',
                    'current_stage': 'manager_review',
                    'materials_count': 0,
                    'solar_panel_quantity_taken': 0,
                    'has_discrepancy': false,
                    'returned_by_installer': true,
                    'installer_unavailable_reason': 'Team busy on breakdown call',
                    'lead': {
                      'consumer_name': 'Kiran Solar',
                      'phone': '9876543210',
                      'ca_number': 'CA-90021',
                      'pincode': '201301',
                      'capacity_kw': 3.0,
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
    expect(find.text('Returned by Installer — Reason: Team busy on breakdown call'), findsOneWidget);

    // Verify ManagerDetailScreen displays Returned by Installer — Reason banner
    await tester.pumpWidget(
      ChangeNotifierProvider<AuthProvider>.value(
        value: auth,
        child: MaterialApp(
          theme: AppTheme.light,
          home: const ManagerDetailScreen(
            projectId: 21,
            skipInitialFetch: true,
            initialData: const {
              'project': {'id': 21, 'project_code': 'SRP0021', 'current_stage': 'manager_review'},
              'returned_by_installer': true,
              'installer_unavailable_reason': 'Team busy on breakdown call',
              'returned_by_installer_name': 'Ramesh Yadav',
              'consumer_details': {
                'consumer_name': 'Kiran Solar',
                'phone': '9876543210',
                'ca_number': 'CA-90021',
                'address': 'Noida Sec 62',
                'pincode': '201301',
                'capacity_kw': 3.0,
              },
              'discrepancy': {'has_mismatch': false},
              'solar_panel_quantity_taken': 0,
              'inventory_issue_entries': [],
              'available_inventory_skus': [],
            },
            initialInstallers: const [],
          ),
        ),
      ),
    );
    await tester.pumpAndSettle();
    expect(find.text('Returned by Installer — Reason: Team busy on breakdown call'), findsOneWidget);
  });

  testWidgets('WiringVideoProofCard exposes video controls and SupervisorAssignMemberSheet shows active counts', (tester) async {
    int? assignedMemberId;

    await tester.pumpWidget(
      MaterialApp(
        theme: AppTheme.light,
        home: Scaffold(
          body: Builder(
            builder: (ctx) => ListView(
              padding: const EdgeInsets.all(12),
              children: [
                const WiringVideoProofCard(
                  videoUrl: 'https://r2.example.com/projects/5/videos/wiring.mp4',
                  downloadUrl: 'https://r2.example.com/downloads/media/wiring_video/5',
                  latitude: 28.57123,
                  longitude: 77.32123,
                  locationMapUrl: 'https://maps.google.com/?q=28.57123,77.32123',
                  capturedAt: '2026-12-04T10:30:00Z',
                ),
                ElevatedButton(
                  onPressed: () => showSupervisorAssignMemberSheet(
                    ctx,
                    recordId: 5,
                    recordLabel: 'ZTP0005',
                    fetchMembersOverride: () async => [
                      {'id': 11, 'custom_id': 'ZEMP-11', 'name': 'Ravi Kumar', 'active_projects_count': 3, 'is_supervisor': false},
                      {'id': 12, 'custom_id': 'ZEMP-12', 'name': 'Mohan Lead', 'active_projects_count': 1, 'is_supervisor': true},
                    ],
                    assignOverride: (memberId, remarks) async {
                      assignedMemberId = memberId;
                    },
                  ),
                  child: const Text('Open Supervisor Assign'),
                ),
              ],
            ),
          ),
        ),
      ),
    );
    await tester.pumpAndSettle();

    expect(find.text('Play / Download Video'), findsOneWidget);
    expect(find.text('GPS Location'), findsOneWidget);

    await tester.tap(find.text('Open Supervisor Assign'));
    await tester.pumpAndSettle();

    expect(find.textContaining('Assign / Reassign Member'), findsOneWidget);
    expect(find.text('3 active'), findsOneWidget);
    expect(find.text('1 active'), findsOneWidget);

    await tester.tap(find.text('Mohan Lead (Supervisor)'));
    await tester.pump();
    await tester.tap(find.text('Confirm Assignment'));
    await tester.pumpAndSettle();

    expect(assignedMemberId, 12);
  });

  testWidgets('AppConfig normalizes server URLs and LoginScreen hides quick-login & server UI', (tester) async {
    expect(AppConfig.normalizeBaseUrl('192.168.1.34'), 'http://192.168.1.34:8085/api');
    expect(AppConfig.normalizeBaseUrl('127.0.0.1:8085/api/'), 'http://127.0.0.1:8085/api');
    expect(AppConfig.normalizeBaseUrl('https://api.ztrackenergy.com'), 'https://api.ztrackenergy.com/api');

    addTearDown(() => ApiClient.instance.setBaseUrl(AppConfig.apiBaseUrl));
    ApiClient.instance.setBaseUrl('http://127.0.0.1:8085/api');
    expect(ApiClient.instance.displayAuthority, '127.0.0.1:8085');
    expect(
      ApiClient.resolveMediaUrl('http://192.168.1.99:8085/storage/proofs/p.jpg'),
      'http://127.0.0.1:8085/storage/proofs/p.jpg',
    );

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

    expect(find.text('Work Email'), findsOneWidget);
    expect(find.text('Password'), findsOneWidget);
    expect(find.text('SEEDED TEAM ACCOUNTS (QUICK FILL)'), findsNothing);
    expect(find.text('Admin'), findsNothing);
    expect(find.text('Installer'), findsNothing);
    expect(find.byKey(const Key('server_settings_trigger')), findsNothing);
    expect(find.textContaining('Server:'), findsNothing);
    expect(find.text('Change'), findsNothing);
    expect(find.text('Server Settings'), findsNothing);
    expect(find.text('Auto-Detect Server'), findsNothing);
  });

  testWidgets('Supervisor-First Queue Routing: Tele-Sales forwards without executive dropdown and Supervisor assigns with visit date', (tester) async {
    SharedPreferences.setMockInitialValues({});
    final auth = AuthProvider();
    int? forwardedLeadId;
    int? assignedExecId;
    String? assignedVisitDate;

    await tester.pumpWidget(
      ChangeNotifierProvider<AuthProvider>.value(
        value: auth,
        child: MaterialApp(
          theme: AppTheme.light,
          home: TeleSalesScreen(
            fetchOverride: () async => {
              'current': [
                {
                  'id': 21,
                  'reference_no': 'ZTL0021',
                  'consumer_name': 'Kiran Rao',
                  'phone': '9811110021',
                  'pincode': '201301',
                  'capacity_kw': 5.0,
                  'payment_mode': 'post_connection',
                  'current_stage': 'lead',
                },
              ],
              'follow_up': <dynamic>[],
              'visit_assigned': <dynamic>[],
            },
            forwardToSalesOverride: (leadId) async {
              forwardedLeadId = leadId;
              return {
                'lead': {
                  'id': leadId,
                  'reference_no': 'ZTL0021',
                  'consumer_name': 'Kiran Rao',
                  'phone': '9811110021',
                  'pincode': '201301',
                  'capacity_kw': 5.0,
                  'payment_mode': 'post_connection',
                  'current_stage': 'visit_assigned',
                  'sales_executive_id': null,
                  'sales_executive': null,
                },
              };
            },
          ),
        ),
      ),
    );
    await tester.pumpAndSettle();

    expect(find.text('Forward to Sales Executive Team'), findsOneWidget);
    expect(find.text('Assign Visit'), findsNothing);
    await tester.tap(find.text('Forward to Sales Executive Team'));
    await tester.pumpAndSettle();

    expect(forwardedLeadId, 21);
    expect(find.text('Assigned (1)'), findsOneWidget);
    expect(find.text('Confirm Visit Assignment'), findsNothing);

    await tester.pumpWidget(
      MaterialApp(
        theme: AppTheme.light,
        home: Scaffold(
          body: Builder(
            builder: (ctx) => ElevatedButton(
              onPressed: () => showSupervisorAssignMemberSheet(
                ctx,
                recordId: 21,
                recordLabel: 'ZTL0021',
                isLead: true,
                showVisitDate: true,
                initialVisitDate: '2026-12-10',
                fetchMembersOverride: () async => [
                  {'id': 31, 'custom_id': 'ZEMP-31', 'name': 'Vikram Exec', 'active_projects_count': 2, 'is_supervisor': false},
                ],
                assignWithDateOverride: (memberId, remarks, visitDate) async {
                  assignedExecId = memberId;
                  assignedVisitDate = visitDate;
                },
              ),
              child: const Text('Assign Exec Sheet'),
            ),
          ),
        ),
      ),
    );
    await tester.pumpAndSettle();

    await tester.tap(find.text('Assign Exec Sheet'));
    await tester.pumpAndSettle();

    expect(find.text('Scheduled Visit Date'), findsOneWidget);
    expect(find.text('2026-12-10'), findsOneWidget);
    expect(find.text('2 active'), findsOneWidget);

    await tester.tap(find.text('Vikram Exec'));
    await tester.pump();
    await tester.tap(find.text('Confirm Assignment'));
    await tester.pumpAndSettle();

    expect(assignedExecId, 31);
    expect(assignedVisitDate, '2026-12-10');
  });

  testWidgets('WebsiteDataScreen atomic claim lock & AdminWebsiteDataView 1-to-10 range and Excel export', (tester) async {
    SharedPreferences.setMockInitialValues({});
    final auth = AuthProvider();

    bool claimed = false;
    await tester.pumpWidget(
      ChangeNotifierProvider<AuthProvider>.value(
        value: auth,
        child: MaterialApp(
          theme: AppTheme.light,
          home: WebsiteDataScreen(
            fetchOverride: (_) async => {
              'counts': {'total': 2, 'unclaimed': 1, 'occupied': 1, 'my_claimed': 0},
              'leads': {
                'current_page': 1,
                'last_page': 1,
                'data': [
                  {
                    'id': 501,
                    'serial_no': 1,
                    'reference_no': 'ZTL0501',
                    'consumer_name': 'Neha Website Lead',
                    'phone': '9812300501',
                    'address': 'Moradabad Road',
                    'pincode': '244001',
                    'capacity_kw': 3.0,
                    'payment_mode': 'post_connection',
                    'remark': 'Call after 5 PM',
                    'submitted_at': '2026-12-04T10:30:00Z',
                    'is_occupied': false,
                    'tele_sales_id': null,
                  },
                  {
                    'id': 502,
                    'serial_no': 2,
                    'reference_no': 'ZTL0502',
                    'consumer_name': 'Occupied Lead',
                    'phone': '9812300502',
                    'address': 'Sambhal',
                    'pincode': '244302',
                    'capacity_kw': 5.0,
                    'payment_mode': 'pre_payment',
                    'is_occupied': true,
                    'occupied_by_name': 'Ritu Agent',
                    'tele_sales_id': 9,
                  },
                ],
              },
            },
            claimOverride: (leadId) async {
              claimed = leadId == 501;
              return {
                'lead': {
                  'id': 501,
                  'serial_no': 1,
                  'reference_no': 'ZTL0501',
                  'consumer_name': 'Neha Website Lead',
                  'phone': '9812300501',
                  'address': 'Moradabad Road',
                  'pincode': '244001',
                  'capacity_kw': 3.0,
                  'payment_mode': 'post_connection',
                  'remark': 'Call after 5 PM',
                  'is_occupied': true,
                  'is_claimed_by_me': true,
                  'occupied_by_name': 'Anjali Tele-Sales',
                  'tele_sales_id': 5,
                },
              };
            },
          ),
        ),
      ),
    );
    await tester.pumpAndSettle();

    expect(find.text('Data from Website'), findsOneWidget);
    expect(find.text('#1'), findsOneWidget);
    expect(find.text('Remark: Call after 5 PM'), findsOneWidget);
    expect(find.text('Occupied by: Ritu Agent'), findsOneWidget);
    expect(find.text('Select / Claim Lead'), findsOneWidget);

    await tester.tap(find.text('Select / Claim Lead'));
    await tester.pumpAndSettle();

    expect(claimed, isTrue);
    expect(find.text('Occupied by: Anjali Tele-Sales'), findsOneWidget);
    expect(find.text('Claimed by You'), findsOneWidget);

    Map<String, dynamic>? exportedQuery;
    String? exportedFormat;
    Map<String, dynamic>? lastAdminFetchQuery;

    await tester.pumpWidget(
      ChangeNotifierProvider<AuthProvider>.value(
        value: auth,
        child: MaterialApp(
          theme: AppTheme.light,
          home: Scaffold(
            body: AdminWebsiteDataView(
              fetchOverride: (query) async {
                lastAdminFetchQuery = query;
                return {
                  'counts': {'total': 12, 'unclaimed': 8, 'occupied': 4, 'showing_total': 10},
                  'tele_sales_agents': [
                    {'id': 5, 'custom_id': 'ZEMP-05', 'name': 'Anjali Tele-Sales'},
                  ],
                  'website_leads': {
                    'current_page': 1,
                    'last_page': 1,
                    'total': 10,
                    'data': [
                      {
                        'id': 501,
                        'serial_no': 1,
                        'reference_no': 'ZTL0501',
                        'consumer_name': 'Neha Website Lead',
                        'phone': '9812300501',
                        'address': 'Moradabad Road',
                        'pincode': '244001',
                        'capacity_kw': 3.0,
                        'payment_mode': 'post_connection',
                        'current_stage': 'lead',
                        'remark': 'Call after 5 PM',
                        'occupied_by_name': 'Anjali Tele-Sales',
                        'tele_sales_id': 5,
                      },
                    ],
                  },
                };
              },
              exportOverride: (query, format) async {
                exportedQuery = query;
                exportedFormat = format;
              },
            ),
          ),
        ),
      ),
    );
    await tester.pumpAndSettle();

    expect(find.text('Download Excel (.xlsx)'), findsOneWidget);
    expect(find.text('Occupied / Called By: Anjali Tele-Sales'), findsOneWidget);

    await tester.tap(find.text('Filters & Serial Range (1 to 10)'));
    await tester.pumpAndSettle();
    await tester.tap(find.text('1–10'));
    await tester.pumpAndSettle();

    expect(lastAdminFetchQuery?['from'], '1');
    expect(lastAdminFetchQuery?['to'], '10');

    await tester.tap(find.text('Download Excel (.xlsx)'));
    await tester.pumpAndSettle();

    expect(exportedFormat, 'xlsx');
    expect(exportedQuery?['from'], '1');
    expect(exportedQuery?['to'], '10');
  });

  testWidgets('Standardized connection_type options expose only Residential, Commercial, and RWA/Society', (tester) async {
    final leadConnField = leadEditFields({'connection_type': 'rwa_society'})
        .firstWhere((f) => f.key == 'connection_type');
    expect(
      leadConnField.options.map((o) => '${o.value}:${o.label}').toList(),
      const ['residential:Residential', 'commercial:Commercial', 'rwa_society:RWA/Society'],
    );

    final saConnField = siteAssessmentEditFields({}, lead: {'connection_type': 'commercial'})
        .firstWhere((f) => f.key == 'site_connection_type');
    expect(
      saConnField.options.map((o) => '${o.value}:${o.label}').toList(),
      const ['residential:Residential', 'commercial:Commercial', 'rwa_society:RWA/Society'],
    );

    SharedPreferences.setMockInitialValues({});
    final auth = AuthProvider();
    await tester.pumpWidget(
      ChangeNotifierProvider<AuthProvider>.value(
        value: auth,
        child: MaterialApp(
          theme: AppTheme.light,
          home: ExecutiveVisitDetailScreen(
            skipInitialFetch: true,
            lead: {
              'id': 9001,
              'reference_no': 'ZTL9001',
              'consumer_name': 'RWA Test Society',
              'phone': '9876543210',
              'address': 'Sector 50, Noida',
              'state': 'UP',
              'capacity_kw': 10.0,
              'panel_capacity_wp': 550,
              'connection_type': 'domestic', // legacy value gracefully falls back
              'has_site_assessment': false,
              'has_vendor_agreement': false,
            },
          ),
        ),
      ),
    );
    await tester.pumpAndSettle();

    final connDropdown = find.byWidgetPredicate(
      (w) => w is DropdownButtonFormField<String> && w.decoration.labelText == 'On-Site Connection Type',
    );
    await tester.scrollUntilVisible(connDropdown, 200, scrollable: find.byType(Scrollable).first);
    await tester.tap(connDropdown);
    await tester.pumpAndSettle();

    expect(find.text('Residential'), findsWidgets);
    expect(find.text('Commercial'), findsWidgets);
    expect(find.text('RWA/Society'), findsWidgets);
    expect(find.text('Domestic'), findsNothing);
    expect(find.text('Single Phase'), findsNothing);
    expect(find.text('Three Phase'), findsNothing);
  });
}
