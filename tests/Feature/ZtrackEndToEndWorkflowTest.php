<?php

namespace Tests\Feature;

use App\Models\ConsumerDetailDiscrepancy;
use App\Models\InventoryItem;
use App\Models\Lead;
use App\Models\Project;
use App\Models\ProjectInstallerProof;
use App\Models\User;
use App\Services\R2MediaService;
use Database\Seeders\InventorySeeder;
use Database\Seeders\RolePermissionSeeder;
use Database\Seeders\UserSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class ZtrackEndToEndWorkflowTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('r2');
        $this->seed([
            RolePermissionSeeder::class,
            UserSeeder::class,
            InventorySeeder::class,
        ]);
    }

    public function test_capacity_payment_gate_enforces_post_connection_and_pre_payment(): void
    {
        $res3kw = $this->postJson('/api/public/inquiry', [
            'consumer_name' => 'Rohan Sharma',
            'phone' => '9811111111',
            'address' => 'Sector 62, Noida',
            'pincode' => '201301',
            'capacity_kw' => 3.00,
        ]);
        $res3kw->assertCreated()
            ->assertJsonPath('lead.payment_mode', 'post_connection');

        $res5kw = $this->postJson('/api/public/inquiry', [
            'consumer_name' => 'Meera Singh',
            'phone' => '9822222222',
            'address' => 'Sector 18, Noida',
            'pincode' => '201301',
            'capacity_kw' => 5.00,
        ]);
        $res5kw->assertCreated()
            ->assertJsonPath('lead.payment_mode', 'pre_payment');
    }

    public function test_super_admin_admin_governance_installer_pin_and_audio_purge(): void
    {
        $superAdmin = User::where('role', 'super_admin')->firstOrFail();
        $admin = User::where('role', 'admin')->firstOrFail();
        $installer = User::where('sub_role', 'installer')->firstOrFail();

        // Installer PIN login on /api/installer/pin-login
        $this->postJson('/api/installer/pin-login', [
            'phone' => '9999000005',
            'pin_code' => '1234',
        ])->assertOk()->assertJsonPath('user.effective_role', 'installer');

        $this->postJson('/api/installer/pin-login', [
            'phone' => '9999000005',
            'pin_code' => '9999',
        ])->assertStatus(401);

        // Audio recording endpoint completely purged
        Sanctum::actingAs($installer);
        $this->postJson('/api/installer/projects/1/voice-note', [])->assertStatus(404);

        // Installer blocked from Admin, Super Admin, Tele-Sales, Collection
        $this->getJson('/api/admin/overview')->assertStatus(403);
        $this->getJson('/api/super-admin/audit-logs')->assertStatus(403);
        $this->getJson('/api/telesales/leads')->assertStatus(403);
        $this->getJson('/api/collection/projects')->assertStatus(403);

        // Admin blocked from Super Admin exclusive routes and cannot delete another admin
        Sanctum::actingAs($admin);
        $this->getJson('/api/super-admin/admins')->assertStatus(403);
        $this->getJson('/api/super-admin/audit-logs')->assertStatus(403);
        $this->deleteJson("/api/admin/employees/{$superAdmin->id}")->assertStatus(403);

        // Super Admin creates & deletes Admin + adds dynamic form field + checks audit logs
        Sanctum::actingAs($superAdmin);
        $newAdminRes = $this->postJson('/api/super-admin/admins', [
            'name' => 'Regional Ops Admin',
            'email' => 'regional.admin@ztrackenergy.com',
            'phone' => '9899007777',
            'password' => 'AdminPass@123',
        ])->assertCreated();

        $newAdminId = $newAdminRes->json('admin.id');
        $this->getJson('/api/super-admin/admins')->assertOk();

        $formRes = $this->postJson('/api/super-admin/form-definitions', [
            'form_name' => 'site_assessment_form',
            'field_key' => 'earthing_soil_type',
            'field_label' => 'Earthing Soil Type',
            'field_type' => 'text',
            'is_required' => false,
        ])->assertCreated();

        $formId = $formRes->json('form_definition.id');
        $this->putJson("/api/super-admin/form-definitions/{$formId}", ['is_required' => true])->assertOk();
        $this->putJson("/api/super-admin/form-definitions/{$formId}", ['is_active' => false])->assertOk();

        $this->deleteJson("/api/super-admin/admins/{$newAdminId}")->assertOk();

        $this->getJson('/api/super-admin/audit-logs')
            ->assertOk()
            ->assertJsonFragment(['action' => 'CREATED_ADMIN'])
            ->assertJsonFragment(['action' => 'DELETED_ADMIN']);
    }

    public function test_pincode_daily_occupancy_routing_and_postpone_follow_up(): void
    {
        $teleSales = User::where('sub_role', 'tele_sales')->firstOrFail();
        $noidaExec = User::where('email', 'sales@ztrackenergy.com')->firstOrFail();
        $lucknowExec = User::where('email', 'sales.lko@ztrackenergy.com')->firstOrFail();

        $leadId = $this->postJson('/api/public/inquiry', [
            'consumer_name' => 'Karan Kapoor',
            'phone' => '9833333333',
            'address' => 'Block C, Noida',
            'pincode' => '201301',
            'capacity_kw' => 4.00,
        ])->assertCreated()->json('lead.id');

        Sanctum::actingAs($teleSales);

        // Direct call lead creation
        $this->postJson('/api/telesales/leads', [
            'consumer_name' => 'Direct Call Lead',
            'phone' => '9833333399',
            'address' => 'Sector 15, Noida',
            'pincode' => '201301',
            'capacity_kw' => 2.50,
        ])->assertCreated()->assertJsonPath('lead.source', 'tele_sales_call');

        // Pincode mismatch rejected
        $this->postJson("/api/telesales/leads/{$leadId}/assign-visit", [
            'sales_executive_id' => $lucknowExec->id,
            'scheduled_visit_date' => now()->toDateString(),
        ])->assertStatus(422);

        // Valid assignment succeeds and notifies exec
        $this->postJson("/api/telesales/leads/{$leadId}/assign-visit", [
            'sales_executive_id' => $noidaExec->id,
            'scheduled_visit_date' => now()->toDateString(),
        ])->assertOk();

        $this->assertDatabaseHas('notifications', ['notifiable_id' => $noidaExec->id]);

        // Daily occupancy limit check
        $noidaExec->employeeProfile->update(['max_daily_visits' => 1]);
        $secondLead = Lead::create([
            'source' => 'website_form',
            'consumer_name' => 'Anita Verma',
            'phone' => '9844444444',
            'address' => 'Sector 50, Noida',
            'pincode' => '201301',
            'capacity_kw' => 3.00,
            'connection_type' => 'domestic',
        ]);

        $this->postJson("/api/telesales/leads/{$secondLead->id}/assign-visit", [
            'sales_executive_id' => $noidaExec->id,
            'scheduled_visit_date' => now()->toDateString(),
        ])->assertStatus(422);

        // Sales Exec postpones visit -> follow_up + tele_sales
        Sanctum::actingAs($noidaExec);
        $this->postJson("/api/executive/visits/{$leadId}/follow-up", [
            'callback_date' => now()->addDays(2)->toDateString(),
            'reason' => 'price_concern',
            'remarks' => 'Customer wants revised quote next week.',
        ])->assertOk();

        $this->assertDatabaseHas('leads', [
            'id' => $leadId,
            'current_stage' => 'follow_up',
            'active_team' => 'tele_sales',
        ]);
        $this->assertDatabaseHas('lead_follow_ups', ['lead_id' => $leadId, 'status' => 'pending']);
    }

    public function test_full_end_to_end_lifecycle_r2_discrepancy_inventory_alerts_and_reconciliation(): void
    {
        $superAdmin = User::where('role', 'super_admin')->firstOrFail();
        $admin = User::where('role', 'admin')->firstOrFail();
        $teleSales = User::where('sub_role', 'tele_sales')->firstOrFail();
        $salesExec = User::where('email', 'sales@ztrackenergy.com')->firstOrFail();
        $installer = User::where('sub_role', 'installer')->firstOrFail();
        $documentator = User::where('sub_role', 'documentator')->firstOrFail();
        $subsidyUser = User::where('sub_role', 'subsidy_team')->firstOrFail();
        $collectionUser = User::where('sub_role', 'collection_team')->firstOrFail();

        // 1. Public inquiry (Tele-Sales baseline)
        $leadId = $this->postJson('/api/public/inquiry', [
            'consumer_name' => 'Suresh Chandra',
            'phone' => '9876543210',
            'address' => 'D-42, Sector 62, Noida',
            'state' => 'UP',
            'pincode' => '201301',
            'capacity_kw' => 3.00,
            'connection_type' => 'domestic',
        ])->assertCreated()->json('lead.id');

        // 2. Tele-Sales quote & visit assignment
        Sanctum::actingAs($teleSales);
        $tsQuoteRes = $this->postJson("/api/telesales/leads/{$leadId}/quotation", ['rate' => 55000])
            ->assertCreated()
            ->assertJsonPath('status', true)
            ->assertJsonStructure([
                'status',
                'message',
                'data' => ['quotation', 'quote_number', 'pdf_r2_url', 'download_url', 'whatsapp_share_url', 'calculations'],
                'pdf_r2_url',
                'download_url',
                'whatsapp_share_url',
                'calculations',
            ]);

        $tsQuoteNo = $tsQuoteRes->json('data.quote_number');
        Storage::disk('r2')->assertExists("quotations/{$tsQuoteNo}.pdf");

        $this->postJson("/api/telesales/leads/{$leadId}/assign-visit", [
            'sales_executive_id' => $salesExec->id,
            'scheduled_visit_date' => now()->toDateString(),
        ])->assertOk()->assertJsonPath('status', true);

        // 3. Sales Executive selfie gate, R2 geotag overlay, on-site quote & discrepancy detection
        Sanctum::actingAs($salesExec);
        $this->getJson('/api/form-definitions?form_name=site_assessment_form')
            ->assertOk()
            ->assertJsonPath('status', true);
        $this->postJson("/api/executive/visits/{$leadId}/submit-assessment", [])->assertStatus(422);

        $selfieRes = $this->post("/api/executive/visits/{$leadId}/validate-selfie", [
            'selfie' => UploadedFile::fake()->image('selfie.jpg', 1800, 1200),
            'latitude' => 28.6279,
            'longitude' => 77.3649,
        ], ['Accept' => 'application/json'])
            ->assertOk()
            ->assertJsonPath('status', true);

        $this->assertLessThanOrEqual(300, $selfieRes->json('size_kb'));
        $this->assertStringContainsString('Lat: 28.627900 | Lng: 77.364900 |', $selfieRes->json('stamp_text'));
        $this->assertStringEndsWith(' IST', $selfieRes->json('stamp_text'));

        $r2 = app(R2MediaService::class);
        $selfiePath = $r2->extractPathFromUrl($selfieRes->json('data.executive_selfie_r2_url'));
        $this->assertSame("visits/{$leadId}/selfie.jpg", $selfiePath);
        Storage::disk('r2')->assertExists($selfiePath);

        $quoteRes = $this->postJson("/api/executive/visits/{$leadId}/quotation", ['rate' => 54000])
            ->assertCreated()
            ->assertJsonPath('status', true);
        $quoteId = $quoteRes->json('data.quotation_id');
        Storage::disk('r2')->assertExists("quotations/{$quoteRes->json('data.quote_number')}.pdf");

        // Signed R2 media download check + CORS-friendly headers
        $dlRes = $this->get($quoteRes->json('download_url'))->assertOk();
        $this->assertStringContainsString('Content-Disposition', (string) $dlRes->headers->get('Access-Control-Expose-Headers'));
        $this->get("/downloads/media/quotation/{$quoteId}")->assertStatus(403);

        // Submit assessment with intentional consumer name & address mismatch vs Tele-Sales baseline
        $convertRes = $this->post("/api/executive/visits/{$leadId}/submit-assessment", [
            'aadhaar_front' => UploadedFile::fake()->image('aadhaar_f.jpg', 800, 600),
            'aadhaar_back' => UploadedFile::fake()->image('aadhaar_b.jpg', 800, 600),
            'pan_front' => UploadedFile::fake()->image('pan.jpg', 800, 600),
            'cancelled_cheque_image' => UploadedFile::fake()->image('cheque.jpg', 800, 600),
            'electricity_bill_pdf' => UploadedFile::fake()->create('bill.pdf', 150, 'application/pdf'),
            'vendor_customer_agreement_pdf' => UploadedFile::fake()->create('agreement.pdf', 180, 'application/pdf'),
            'installation_site_image' => UploadedFile::fake()->image('site.jpg', 1200, 900),
            'consumer_signature_image' => UploadedFile::fake()->image('sig.png', 300, 120),
            'site_consumer_name' => 'Suresh Chandra Verma', // Mismatch!
            'site_phone' => '9876543210',
            'site_address' => 'D-42A, Sector 62, Noida', // Mismatch!
            'site_connection_type' => 'domestic',
            'roof_type' => 'rcc_flat',
            'no_of_floors' => 2,
            'project_capacity' => 3.00,
            'no_of_modules' => 6,
            'module_wp' => 550,
            'inverter_capacity' => '3 kW',
            'inverter_make' => 'Sungrow',
            'module_make' => 'Tata Power Solar',
            'approved_quote_id' => $quoteId,
            'installer_id' => $installer->id,
        ], ['Accept' => 'application/json'])->assertCreated();

        $convertRes->assertJsonPath('discrepancy_detected', true);
        $projectId = $convertRes->json('project.id');

        // Original leads baseline preserved untouched
        $this->assertDatabaseHas('leads', [
            'id' => $leadId,
            'consumer_name' => 'Suresh Chandra',
            'address' => 'D-42, Sector 62, Noida',
            'current_stage' => 'installers_onsite',
            'active_team' => 'installer',
        ]);

        // Discrepancy PDF created on R2
        $discrepancy = ConsumerDetailDiscrepancy::where('lead_id', $leadId)->firstOrFail();
        $this->assertEquals(['consumer_name', 'address'], $discrepancy->mismatched_fields);
        Storage::disk('r2')->assertExists($r2->extractPathFromUrl($discrepancy->discrepancy_pdf_r2_url));

        // 4. Admin Inventory Resupply + Installer Equipment Serial Auto-Deduction + 21 Proofs
        Sanctum::actingAs($admin);
        $panelSku = InventoryItem::where('category', 'solar_panel')->firstOrFail();
        $initialQty = $panelSku->available_quantity;

        $this->postJson("/api/admin/inventory/{$panelSku->id}/resupply", [
            'resupply_quantity' => 25,
            'supplier_invoice_no' => 'INV-2026-991',
            'remarks' => 'New Tata 550W batch',
        ])->assertOk()->assertJsonPath('item.available_quantity', $initialQty + 25);

        $this->assertDatabaseHas('inventory_transactions', [
            'inventory_item_id' => $panelSku->id,
            'transaction_type' => 'resupply_in',
            'quantity_change' => 25,
            'balance_after' => $initialQty + 25,
        ]);

        Sanctum::actingAs($installer);
        $serialRes = $this->post("/api/installer/projects/{$projectId}/equipment-serials", [
            'inventory_item_id' => $panelSku->id,
            'equipment_type' => 'solar_panel',
            'panel_capacity_wp' => 550,
            'make_and_type' => 'Tata Power Solar TP550M',
            'serial_number' => 'ZTPNL-SITE-001',
            'quantity_used' => 6,
            'equipment_photo' => UploadedFile::fake()->image('panel_serial.jpg', 1000, 800),
            'latitude' => 28.6281,
            'longitude' => 77.3651,
        ], ['Accept' => 'application/json'])->assertCreated();

        $serialRes->assertJsonPath('inventory_balance_after', $initialQty + 25 - 6);
        $this->assertDatabaseHas('inventory_transactions', [
            'inventory_item_id' => $panelSku->id,
            'project_id' => $projectId,
            'transaction_type' => 'installer_out',
            'quantity_change' => -6,
            'balance_after' => $initialQty + 25 - 6,
        ]);

        // Duplicate serial rejected
        $this->post("/api/installer/projects/{$projectId}/equipment-serials", [
            'inventory_item_id' => $panelSku->id,
            'equipment_type' => 'solar_panel',
            'serial_number' => 'ZTPNL-SITE-001',
            'quantity_used' => 1,
            'equipment_photo' => UploadedFile::fake()->image('dup.jpg', 800, 600),
            'latitude' => 28.6281,
            'longitude' => 77.3651,
        ], ['Accept' => 'application/json'])->assertStatus(422);

        // Log inverter serial for Documentator resource verification
        $inverterSku = InventoryItem::where('category', 'solar_inverter')->firstOrFail();
        $this->post("/api/installer/projects/{$projectId}/equipment-serials", [
            'inventory_item_id' => $inverterSku->id,
            'equipment_type' => 'solar_inverter',
            'make_and_type' => 'Sungrow SG3.0RS',
            'serial_number' => 'ZTINV-SITE-001',
            'quantity_used' => 1,
            'equipment_photo' => UploadedFile::fake()->image('inv_serial.jpg', 1000, 800),
            'latitude' => 28.6281,
            'longitude' => 77.3651,
        ], ['Accept' => 'application/json'])->assertCreated();

        // Upload all 21 mandatory geotagged proof photos
        $proofCodes = ProjectInstallerProof::PROOF_CODES;
        $lastCode = array_pop($proofCodes);

        foreach ($proofCodes as $code) {
            $res = $this->post("/api/installer/projects/{$projectId}/proofs/{$code}", [
                'photo' => UploadedFile::fake()->image("{$code}.jpg", 900, 700),
                'latitude' => 28.6280,
                'longitude' => 77.3650,
            ], ['Accept' => 'application/json'])->assertOk();
            $this->assertLessThanOrEqual(300, $res->json('size_kb'));
            $this->assertFalse($res->json('auto_advanced_to_documentation'));
        }

        // Attempting to forward before all 21 proofs are submitted MUST fail with 422
        $this->postJson("/api/installer/projects/{$projectId}/forward-to-documentation")
            ->assertStatus(422);

        // 21st proof completes checklist (21/21) and unlocks explicit forward action
        $finalProofRes = $this->post("/api/installer/projects/{$projectId}/proofs/{$lastCode}", [
            'photo' => UploadedFile::fake()->image("{$lastCode}.jpg", 900, 700),
            'latitude' => 28.6280,
            'longitude' => 77.3650,
        ], ['Accept' => 'application/json'])->assertOk();

        $finalProofRes->assertJsonPath('auto_advanced_to_documentation', false)
            ->assertJsonPath('all_proofs_uploaded', true)
            ->assertJsonPath('uploaded_proofs_count', 21)
            ->assertJsonPath('total_required_proofs_count', 21)
            ->assertJsonPath('project.current_stage', 'installers_onsite');

        // Attempting to forward without 13-point checklist verification at 21/21 MUST fail with 422
        $this->postJson("/api/installer/projects/{$projectId}/forward-to-documentation")
            ->assertStatus(422);

        // Explicit Submit & Forward to Documentation Team with 13-point verification transitions stage & removes from Installer queue
        $checklistItems = array_map(
            fn (array $item) => $item + ['checked' => true],
            ProjectInstallerProof::FINAL_CHECKLIST_ITEMS
        );
        $this->postJson("/api/installer/projects/{$projectId}/forward-to-documentation", [
            'checklist_verified' => true,
            'checklist_items' => $checklistItems,
        ])
            ->assertOk()
            ->assertJsonPath('current_stage', 'documentation')
            ->assertJsonPath('active_team', 'documentator')
            ->assertJsonPath('installer_checklist.verified', true);

        $this->getJson('/api/installer/projects')
            ->assertOk()
            ->assertJsonCount(0, 'data.projects.data');

        // 5. Documentator inspects DocumentatorProjectResource & submits compiled PDF
        Sanctum::actingAs($documentator);
        $docView = $this->getJson("/api/documentator/projects/{$projectId}")->assertOk();
        $docView->assertJsonPath('project.discrepancy.has_mismatch', true)
            ->assertJsonCount(1, 'project.panel_serials')
            ->assertJsonCount(1, 'project.inverter_serials')
            ->assertJsonStructure([
                'project' => [
                    'panel_serials',
                    'inverter_serials',
                    'earthing_pit_connection_photos',
                    'security_cheques' => [
                        'state_subsidy_security_cheque',
                        'central_subsidy_security_cheque',
                    ],
                    'discrepancy' => ['discrepancy_pdf_r2_url', 'download_url'],
                    'sales_executive_files',
                ],
            ]);

        $this->post("/api/documentator/projects/{$projectId}/submit-pdf", [
            'documentator_compiled_pdf' => UploadedFile::fake()->create('compiled_compliance.pdf', 300, 'application/pdf'),
            'notary_document_pdf' => UploadedFile::fake()->create('notary.pdf', 150, 'application/pdf'),
        ], ['Accept' => 'application/json'])
            ->assertOk()
            ->assertJsonPath('status', true)
            ->assertJsonPath('data.project.current_stage', 'subsidy_processing')
            ->assertJsonPath('project.current_stage', 'subsidy_processing')
            ->assertJsonPath('project.active_team', 'subsidy_team');

        // 6. Subsidy Team updates status: pending/in_progress stays in subsidy_processing WITHOUT alerting Collection Team;
        //    ONLY marking 'disbursed' moves to subsidy_collection & notifies Collection Team + Admins.
        Sanctum::actingAs($subsidyUser);
        $this->patchJson("/api/subsidy/projects/{$projectId}/update-status", [
            'central_app_no' => 'PMSG-2026-001',
            'central_subsidy_status' => 'pending',
            'central_portal_stage' => 'inspection_approved',
            'central_expected_amount' => 78000,
            'state_app_no' => 'UPNEDA-2026-001',
            'state_subsidy_status' => 'in_progress',
            'state_expected_amount' => 30000,
        ])->assertOk()
            ->assertJsonPath('collection_alert_triggered', false)
            ->assertJsonPath('project.current_stage', 'subsidy_processing')
            ->assertJsonPath('project.active_team', 'subsidy_team');

        $this->assertDatabaseMissing('notifications', ['notifiable_id' => $collectionUser->id]);

        // Now mark Subsidy Disbursed -> triggers stage transition + Collection Team alert with consumer & disbursed details
        $this->patchJson("/api/subsidy/projects/{$projectId}/update-status", [
            'central_subsidy_status' => 'disbursed',
            'central_disbursed_amount' => 78000,
            'state_subsidy_status' => 'disbursed',
            'state_disbursed_amount' => 30000,
        ])->assertOk()
            ->assertJsonPath('collection_alert_triggered', true)
            ->assertJsonPath('project.current_stage', 'subsidy_collection')
            ->assertJsonPath('project.active_team', 'collection_team');

        // Collection Team, Admin & Super Admin all received in-app alert notifications
        $this->assertDatabaseHas('notifications', ['notifiable_id' => $collectionUser->id]);
        $this->assertDatabaseHas('notifications', ['notifiable_id' => $admin->id]);
        $this->assertDatabaseHas('notifications', ['notifiable_id' => $superAdmin->id]);

        // 7. Collection Team reconciles & closes project
        Sanctum::actingAs($collectionUser);
        $this->patchJson("/api/collection/projects/{$projectId}/reconcile", [
            'central_received_amount' => 78000,
            'state_received_amount' => 30000,
            'central_subsidy_status' => 'received',
            'state_subsidy_status' => 'received',
            'collection_remarks' => 'Both subsidies credited and verified.',
        ])->assertOk()
            ->assertJsonPath('project.current_stage', 'closed')
            ->assertJsonPath('project.active_team', 'none')
            ->assertJsonPath('project.status', 'completed');

        // 8. Admin project reassignment/unassignment + overview KPIs + employee workload
        Sanctum::actingAs($admin);
        $this->patchJson("/api/admin/projects/{$projectId}/assignments", [
            'installer_id' => null, // Unassign cleanly
            'collection_team_id' => $collectionUser->id,
        ])->assertOk()->assertJsonPath('project.installer_id', null);

        $this->getJson('/api/admin/overview?refresh=1')
            ->assertOk()
            ->assertJsonPath('overview.projects.completed', 1)
            ->assertJsonPath('overview.subsidies.received', 2)
            ->assertJsonPath('overview.subsidies.total_received_amount', 108000);

        $this->getJson('/api/admin/employees')
            ->assertOk()
            ->assertJsonFragment(['name' => $salesExec->name, 'total_visits_assigned' => 1]);
    }

    public function test_insufficient_inventory_rollback_dynamic_form_validation_and_admin_edits(): void
    {
        $superAdmin = User::where('role', 'super_admin')->firstOrFail();
        $admin = User::where('role', 'admin')->firstOrFail();
        $salesExec = User::where('email', 'sales@ztrackenergy.com')->firstOrFail();
        $installer = User::where('sub_role', 'installer')->firstOrFail();

        // Super Admin adds a required dynamic field on site_assessment_form
        Sanctum::actingAs($superAdmin);
        $this->postJson('/api/super-admin/form-definitions', [
            'form_name' => 'site_assessment_form',
            'field_key' => 'shadow_free_area_verified',
            'field_label' => 'Shadow Free Area Verified',
            'field_type' => 'text',
            'is_required' => true,
            'is_active' => true,
        ])->assertCreated();

        $leadId = $this->postJson('/api/public/inquiry', [
            'consumer_name' => 'Kavita Joshi',
            'phone' => '9855555555',
            'address' => 'Sector 44, Noida',
            'pincode' => '201301',
            'capacity_kw' => 5.00,
        ])->assertCreated()->json('lead.id');

        Sanctum::actingAs($salesExec);
        $this->post("/api/executive/visits/{$leadId}/validate-selfie", [
            'selfie' => UploadedFile::fake()->image('selfie2.jpg', 900, 700),
            'latitude' => 28.5800,
            'longitude' => 77.3300,
        ], ['Accept' => 'application/json'])->assertOk();

        // Missing required dynamic custom field must fail with 422
        $basePayload = [
            'aadhaar_front' => UploadedFile::fake()->image('af.jpg', 600, 400),
            'aadhaar_back' => UploadedFile::fake()->image('ab.jpg', 600, 400),
            'pan_front' => UploadedFile::fake()->image('pf.jpg', 600, 400),
            'cancelled_cheque_image' => UploadedFile::fake()->image('cc.jpg', 600, 400),
            'electricity_bill_pdf' => UploadedFile::fake()->create('bill.pdf', 100, 'application/pdf'),
            'vendor_customer_agreement_pdf' => UploadedFile::fake()->create('agr.pdf', 100, 'application/pdf'),
            'installation_site_image' => UploadedFile::fake()->image('site.jpg', 800, 600),
            'consumer_signature_image' => UploadedFile::fake()->image('sig.png', 300, 120),
            'roof_type' => 'rcc_flat',
            'installer_id' => $installer->id,
        ];
        $this->post("/api/executive/visits/{$leadId}/submit-assessment", $basePayload, ['Accept' => 'application/json'])
            ->assertStatus(422);

        // With required dynamic field -> succeeds
        $convertRes = $this->post("/api/executive/visits/{$leadId}/submit-assessment", array_merge($basePayload, [
            'custom_fields_json' => ['shadow_free_area_verified' => 'Yes, 650 sqft clear'],
        ]), ['Accept' => 'application/json'])->assertCreated();

        $projectId = $convertRes->json('project.id');

        // Insufficient warehouse stock triggers rollback
        Sanctum::actingAs($admin);
        $sku = InventoryItem::where('category', 'data_logger')->firstOrFail();
        $this->putJson("/api/admin/inventory/{$sku->id}", ['available_quantity' => 2])->assertOk();

        Sanctum::actingAs($installer);
        $this->post("/api/installer/projects/{$projectId}/equipment-serials", [
            'inventory_item_id' => $sku->id,
            'equipment_type' => 'data_logger',
            'serial_number' => 'ZTDLG-ROLLBACK-01',
            'quantity_used' => 5,
            'equipment_photo' => UploadedFile::fake()->image('dlg.jpg', 800, 600),
            'latitude' => 28.5800,
            'longitude' => 77.3300,
        ], ['Accept' => 'application/json'])->assertStatus(422);

        // Verify rollback: stock stays 2 and serial was NOT saved
        $this->assertDatabaseHas('inventory_items', ['id' => $sku->id, 'available_quantity' => 2]);
        $this->assertDatabaseMissing('project_equipment_serials', ['serial_number' => 'ZTDLG-ROLLBACK-01']);

        // Admin project edit & Documentator auto-compiled PDF
        Sanctum::actingAs($admin);
        $this->putJson("/api/admin/projects/{$projectId}", [
            'total_value' => 295000,
            'central_expected_amount' => 78000,
        ])->assertOk()->assertJsonPath('project.total_value', '295000.00');

        $this->postJson("/api/documentator/projects/{$projectId}/submit-pdf", [
            'remarks' => 'Auto-compiled compliance test.',
        ])->assertOk()
            ->assertJsonPath('status', true)
            ->assertJsonPath('project.current_stage', 'subsidy_processing');
    }

    public function test_r2_local_fallback_logs_warning_and_never_uses_public_disk_when_keys_empty(): void
    {
        // Clear any faked r2 disk on FilesystemManager so R2MediaService evaluates real config
        app('filesystem')->forgetDisk('r2');
        config([
            'filesystems.disks.r2.key' => '',
            'filesystems.disks.r2.secret' => '',
            'filesystems.disks.r2.endpoint' => '',
        ]);

        \Illuminate\Support\Facades\Log::spy();

        $r2 = app(R2MediaService::class);
        $resolvedDisk = $r2->disk();

        $this->assertSame('r2_local_fallback', $resolvedDisk);
        \Illuminate\Support\Facades\Log::shouldHaveReceived('warning')->once();
    }
}
