<?php

namespace Tests\Feature;

use App\Models\InventoryItem;
use App\Models\Lead;
use App\Models\Project;
use App\Models\ProjectStage;
use App\Models\User;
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
        Storage::fake('public');
        $this->seed([
            RolePermissionSeeder::class,
            UserSeeder::class,
            InventorySeeder::class,
        ]);
    }

    public function test_capacity_payment_gate_enforces_post_connection_and_pre_payment(): void
    {
        $res3kw = $this->postJson('/api/leads', [
            'consumer_name' => 'Rohan Sharma',
            'consumer_phone' => '9811111111',
            'consumer_address' => 'Sector 62, Noida',
            'pincode' => '201301',
            'capacity_kw' => 3.00,
        ]);
        $res3kw->assertCreated()
            ->assertJsonPath('lead.payment_mode', 'post_connection');

        $res5kw = $this->postJson('/api/leads', [
            'consumer_name' => 'Meera Singh',
            'consumer_phone' => '9822222222',
            'consumer_address' => 'Sector 18, Noida',
            'pincode' => '201301',
            'capacity_kw' => 5.00,
        ]);
        $res5kw->assertCreated()
            ->assertJsonPath('lead.payment_mode', 'pre_payment');
    }

    public function test_installer_can_login_with_four_digit_pin_and_rbac_blocks_cross_role_access(): void
    {
        $pinRes = $this->postJson('/api/login/pin', [
            'phone' => '9999000005',
            'pin_code' => '1234',
        ]);
        $pinRes->assertOk()
            ->assertJsonPath('user.effective_role', 'installer');

        $this->postJson('/api/login/pin', [
            'phone' => '9999000005',
            'pin_code' => '9999',
        ])->assertStatus(401);

        $installer = User::where('sub_role', 'installer')->first();
        Sanctum::actingAs($installer);

        // Installer must be blocked from Admin & Tele-Sales routes
        $this->getJson('/api/admin/kpis')->assertStatus(403);
        $this->getJson('/api/tele-sales/leads')->assertStatus(403);
    }

    public function test_pincode_and_daily_occupancy_routing_and_revert_flow(): void
    {
        $teleSales = User::where('sub_role', 'tele_sales')->first();
        $noidaExec = User::where('email', 'sales@ztrackenergy.com')->first();
        $lucknowExec = User::where('email', 'sales.lko@ztrackenergy.com')->first();

        $leadRes = $this->postJson('/api/leads', [
            'consumer_name' => 'Karan Kapoor',
            'consumer_phone' => '9833333333',
            'consumer_address' => 'Block C, Noida',
            'pincode' => '201301',
            'capacity_kw' => 4.00,
        ])->assertCreated();

        $leadId = $leadRes->json('lead.id');
        Sanctum::actingAs($teleSales);

        // Cannot assign Lucknow exec to Noida pincode 201301
        $this->postJson("/api/tele-sales/leads/{$leadId}/assign-visit", [
            'sales_executive_id' => $lucknowExec->id,
            'visit_scheduled_date' => now()->toDateString(),
        ])->assertStatus(422);

        // Valid pincode assignment succeeds and notifies exec
        $this->postJson("/api/tele-sales/leads/{$leadId}/assign-visit", [
            'sales_executive_id' => $noidaExec->id,
            'visit_scheduled_date' => now()->toDateString(),
        ])->assertOk();

        $this->assertDatabaseHas('notifications', ['notifiable_id' => $noidaExec->id]);

        // Enforce daily occupancy limit
        $noidaExec->update(['max_daily_visits' => 1]);
        $secondLead = Lead::create([
            'consumer_name' => 'Anita Verma',
            'consumer_phone' => '9844444444',
            'consumer_address' => 'Sector 50, Noida',
            'pincode' => '201301',
            'capacity_kw' => 3.00,
            'payment_mode' => 'post_connection',
        ]);

        $this->postJson("/api/tele-sales/leads/{$secondLead->id}/assign-visit", [
            'sales_executive_id' => $noidaExec->id,
            'visit_scheduled_date' => now()->toDateString(),
        ])->assertStatus(422);

        // Sales Exec reverts first lead back to Tele-Sales
        Sanctum::actingAs($noidaExec);
        $this->postJson("/api/sales-executive/leads/{$leadId}/revert", [
            'callback_date' => now()->addDays(2)->toDateString(),
            'reason' => 'price_concern',
            'remarks' => 'Customer wants revised quote next week.',
        ])->assertOk();

        $this->assertDatabaseHas('leads', ['id' => $leadId, 'status' => 'reverted']);
        $this->assertDatabaseHas('lead_follow_ups', ['lead_id' => $leadId, 'status' => 'pending']);
    }

    public function test_full_end_to_end_solar_lifecycle_from_inquiry_to_dual_subsidy_close(): void
    {
        $teleSales = User::where('sub_role', 'tele_sales')->first();
        $salesExec = User::where('email', 'sales@ztrackenergy.com')->first();
        $installer = User::where('sub_role', 'installer')->first();
        $documentator = User::where('sub_role', 'documentator')->first();
        $subsidyUser = User::where('sub_role', 'subsidy_team')->first();
        $admin = User::where('role', 'admin')->first();

        // 1. Consumer submits inquiry
        $leadId = $this->postJson('/api/leads', [
            'consumer_name' => 'Suresh Chandra',
            'consumer_phone' => '9876543210',
            'consumer_address' => 'D-42, Sector 62, Noida',
            'state' => 'UP',
            'pincode' => '201301',
            'capacity_kw' => 3.00,
        ])->assertCreated()->json('lead.id');

        // 2. Tele-Sales generates initial quote & assigns visit
        Sanctum::actingAs($teleSales);
        $this->postJson("/api/tele-sales/leads/{$leadId}/quotation", ['rate' => 55000])
            ->assertCreated()
            ->assertJsonStructure(['pdf_url', 'whatsapp_share_url', 'calculations']);

        $this->postJson("/api/tele-sales/leads/{$leadId}/assign-visit", [
            'sales_executive_id' => $salesExec->id,
            'visit_scheduled_date' => now()->toDateString(),
        ])->assertOk();

        // 3. Sales Executive gate checks
        Sanctum::actingAs($salesExec);
        // Gate blocks proceed-to-installation before GPS selfie
        $this->postJson("/api/sales-executive/leads/{$leadId}/proceed-to-installation", [])
            ->assertStatus(422);

        // Upload mandatory GPS selfie
        $selfieRes = $this->post("/api/sales-executive/leads/{$leadId}/site-selfie", [
            'selfie' => UploadedFile::fake()->image('selfie.jpg', 1800, 1200),
            'latitude' => 28.6279,
            'longitude' => 77.3649,
        ], ['Accept' => 'application/json']);
        $selfieRes->assertOk();
        $this->assertLessThanOrEqual(300, $selfieRes->json('size_kb'));

        // On-site quotation + WhatsApp share
        $quoteId = $this->postJson("/api/sales-executive/leads/{$leadId}/quotation", ['rate' => 54000])
            ->assertCreated()
            ->json('quotation_id');
        $this->postJson("/api/quotations/{$quoteId}/share-whatsapp")
            ->assertOk()
            ->assertJsonPath('quotation.shared_via_whatsapp', true);

        // Proceed to Installation with full KYC, building/roof photos, signature & Ztrack Site Assessment
        $convertRes = $this->post("/api/sales-executive/leads/{$leadId}/proceed-to-installation", [
            'electricity_bill' => UploadedFile::fake()->image('bill.jpg', 800, 600),
            'cancelled_cheque_1' => UploadedFile::fake()->image('chq1.jpg', 800, 600),
            'cancelled_cheque_2' => UploadedFile::fake()->image('chq2.jpg', 800, 600),
            'aadhaar_card' => UploadedFile::fake()->image('aadhaar.jpg', 800, 600),
            'pan_card' => UploadedFile::fake()->image('pan.jpg', 800, 600),
            'consumer_signature' => UploadedFile::fake()->image('sig.png', 300, 120),
            'building_photo' => UploadedFile::fake()->image('building.jpg', 1200, 900),
            'roof_photo' => UploadedFile::fake()->image('roof.jpg', 1200, 900),
            'roof_type' => 'rcc_flat',
            'roof_area_sqft' => 450,
            'discom_name' => 'PVVNL',
            'sanctioned_load_kw' => 3.0,
            'meter_phase' => 'single_phase',
        ], ['Accept' => 'application/json']);

        $convertRes->assertCreated();
        $projectId = $convertRes->json('project.id');

        $project = Project::findOrFail($projectId);
        $this->assertEquals(6, $project->stages()->count());
        $this->assertEquals(20, $project->workOrderChecklists()->count());
        $this->assertEquals(2, $project->subsidyTrackings()->count());

        // 4. Installer workflow
        Sanctum::actingAs($installer);

        // Cannot upload structure photo before scanning all 4 barcodes
        $this->post("/api/installer/projects/{$projectId}/stages/structure/photo", [
            'photo' => UploadedFile::fake()->image('structure.jpg', 1000, 800),
            'latitude' => 28.6279,
            'longitude' => 77.3649,
        ], ['Accept' => 'application/json'])->assertStatus(422);

        // Scan 4 mandatory barcodes (panel, inverter, acdb, dcdb)
        $barcodes = [
            1 => 'ZTPNL-550W-0001',
            2 => 'ZTINV-3KW-0001',
            3 => 'ZTACDB-1PH-0001',
            4 => 'ZTDCDB-1IN1OUT-0001',
        ];
        foreach ($barcodes as $itemNo => $serial) {
            $this->postJson("/api/installer/projects/{$projectId}/scan-barcode", [
                'item_number' => $itemNo,
                'barcode_serial' => $serial,
            ])->assertOk();
        }

        // Duplicate barcode on another project must be rejected
        $otherProject = Project::factory()->create(['assigned_installer_id' => $installer->id]);
        $this->postJson("/api/installer/projects/{$otherProject->id}/scan-barcode", [
            'item_number' => 1,
            'barcode_serial' => 'ZTPNL-550W-0001',
        ])->assertStatus(422);

        // Verify 16 supply items
        $supplyItems = collect(range(5, 20))->map(fn ($n) => ['item_number' => $n, 'is_verified' => true])->all();
        $this->postJson("/api/installer/projects/{$projectId}/supply-checklist", ['items' => $supplyItems])
            ->assertOk();

        // Security cheque locked until all 6 stage photos are complete
        $this->post("/api/installer/projects/{$projectId}/security-cheque", [
            'cheque_number' => 'CHQ998877',
            'photo' => UploadedFile::fake()->image('cheque.jpg', 900, 600),
        ], ['Accept' => 'application/json'])->assertStatus(422);

        // Upload all 6 geo-tagged stage photos
        foreach (ProjectStage::SOLAR_STAGES as $stage) {
            $res = $this->post("/api/installer/projects/{$projectId}/stages/{$stage['stage_key']}/photo", [
                'photo' => UploadedFile::fake()->image($stage['stage_key'] . '.jpg', 1200, 900),
                'latitude' => 28.6280,
                'longitude' => 77.3650,
            ], ['Accept' => 'application/json']);
            $res->assertOk();
            $this->assertLessThanOrEqual(300, $res->json('size_kb'));
        }

        // Voice note validation (>10s rejected, <=10s accepted)
        $this->post("/api/installer/projects/{$projectId}/voice-note", [
            'voice_note' => UploadedFile::fake()->create('long.mp3', 200, 'audio/mpeg'),
            'duration_seconds' => 15,
        ], ['Accept' => 'application/json'])->assertStatus(422);

        $this->post("/api/installer/projects/{$projectId}/voice-note", [
            'voice_note' => UploadedFile::fake()->create('ok.mp3', 120, 'audio/mpeg'),
            'duration_seconds' => 8,
            'stage_key' => 'completed_site',
        ], ['Accept' => 'application/json'])->assertOk();

        // Capture Security Cheque -> auto-transfers to Documentators
        $this->post("/api/installer/projects/{$projectId}/security-cheque", [
            'cheque_number' => 'CHQ998877',
            'bank_name' => 'HDFC Bank',
            'photo' => UploadedFile::fake()->image('cheque.jpg', 900, 600),
            'latitude' => 28.6280,
            'longitude' => 77.3650,
        ], ['Accept' => 'application/json'])
            ->assertOk()
            ->assertJsonPath('project.status', 'documentation_pending');

        // 5. Documentator workflow
        Sanctum::actingAs($documentator);
        // Gate blocks forwarding before Agreement & Notary PDFs uploaded
        $this->postJson("/api/documentator/projects/{$projectId}/forward-subsidy")
            ->assertStatus(422);

        $this->post("/api/documentator/projects/{$projectId}/documents", [
            'doc_type' => 'agreement',
            'file' => UploadedFile::fake()->create('agreement.pdf', 200, 'application/pdf'),
        ], ['Accept' => 'application/json'])->assertCreated();

        $this->post("/api/documentator/projects/{$projectId}/documents", [
            'doc_type' => 'notary',
            'file' => UploadedFile::fake()->create('notary.pdf', 150, 'application/pdf'),
        ], ['Accept' => 'application/json'])->assertCreated();

        $this->postJson("/api/documentator/projects/{$projectId}/forward-subsidy")
            ->assertOk()
            ->assertJsonPath('project.status', 'subsidy_in_progress');

        // 6. Subsidy Team dual portal tracking & close gate
        Sanctum::actingAs($subsidyUser);
        $this->putJson("/api/subsidy/projects/{$projectId}/central", [
            'current_status' => 'disbursed',
            'portal_reference_id' => 'PMSG-2026-001',
            'subsidy_amount' => 78000,
        ])->assertOk();

        // Cannot close project until State subsidy is also disbursed
        $this->postJson("/api/subsidy/projects/{$projectId}/close")->assertStatus(422);

        $this->putJson("/api/subsidy/projects/{$projectId}/state", [
            'current_status' => 'disbursed',
            'portal_reference_id' => 'UPNEDA-2026-001',
            'subsidy_amount' => 30000,
        ])->assertOk();

        $this->postJson("/api/subsidy/projects/{$projectId}/close")
            ->assertOk()
            ->assertJsonPath('project.status', 'completed');

        // 7. Admin KPIs, Vault & Reports verification
        Sanctum::actingAs($admin);
        $this->getJson('/api/admin/kpis?refresh=1')
            ->assertOk()
            ->assertJsonPath('kpis.projects.completed', 1)
            ->assertJsonPath('kpis.subsidies.central_disbursed', 1)
            ->assertJsonPath('kpis.subsidies.state_disbursed', 1);

        $this->getJson('/api/admin/kyc-vault')->assertOk();
        $this->getJson('/api/admin/security-cheques')->assertOk();
        $this->getJson('/api/admin/daily-occupancy')->assertOk();
        $this->getJson('/api/admin/reports')->assertOk();
    }

    public function test_admin_crud_inventory_protection_fcm_language_and_kpis_cache(): void
    {
        $admin = User::where('role', 'admin')->firstOrFail();
        Sanctum::actingAs($admin);

        // Create Employee with 4-digit PIN
        $empRes = $this->postJson('/api/admin/employees', [
            'name' => 'Test Field Installer',
            'email' => 'field.inst@ztrackenergy.com',
            'phone' => '9899001122',
            'password' => 'Pass@1234',
            'role' => 'employee',
            'sub_role' => 'installer',
            'assigned_pincodes' => ['201301'],
            'max_daily_visits' => 4,
            'pin_code' => '4321',
            'preferred_language' => 'hi',
        ])->assertCreated();

        $empId = $empRes->json('employee.id');

        // Login with newly created PIN & toggle language + register FCM token
        $this->postJson('/api/login/pin', [
            'phone' => '9899001122',
            'pin_code' => '4321',
            'fcm_token' => 'fake-fcm-device-token-123',
        ])->assertOk()->assertJsonPath('user.preferred_language', 'hi');

        $newEmp = User::findOrFail($empId);
        Sanctum::actingAs($newEmp);
        $this->postJson('/api/fcm-token', ['fcm_token' => 'updated-fcm-token-456'])->assertOk();
        $this->putJson('/api/profile/language', ['preferred_language' => 'en'])
            ->assertOk()
            ->assertJsonPath('preferred_language', 'en');

        // Admin Inventory CRUD
        Sanctum::actingAs($admin);
        $invRes = $this->postJson('/api/admin/inventory', [
            'barcode_serial' => 'ZTPNL-TEST-9999',
            'equipment_type' => 'solar_panel',
            'brand' => 'Waaree',
            'capacity_spec' => '545Wp',
        ])->assertCreated();

        $invId = $invRes->json('item.id');
        $this->putJson("/api/admin/inventory/{$invId}", ['status' => 'reserved'])->assertOk();
        $this->deleteJson("/api/admin/inventory/{$invId}")->assertOk();

        // Admin KPIs 60s cache + employee deactivation (403) + soft delete (401)
        $this->getJson('/api/admin/kpis')->assertOk()->assertJsonPath('kpis.cache_ttl_seconds', 60);

        $this->putJson("/api/admin/employees/{$empId}", ['is_active' => false])->assertOk();
        $this->postJson('/api/login/pin', [
            'phone' => '9899001122',
            'pin_code' => '4321',
        ])->assertStatus(403);

        $this->deleteJson("/api/admin/employees/{$empId}")->assertOk();
        $this->postJson('/api/login/pin', [
            'phone' => '9899001122',
            'pin_code' => '4321',
        ])->assertStatus(401);
    }
}
