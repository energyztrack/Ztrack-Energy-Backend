<?php

namespace Tests\Feature;

use App\Models\ConsumerDetailDiscrepancy;
use App\Models\EmployeeProfile;
use App\Models\InventoryItem;
use App\Models\InventoryTransaction;
use App\Models\Lead;
use App\Models\Project;
use App\Models\ProjectEquipmentSerial;
use App\Models\ProjectInstallerProof;
use App\Models\ProjectSubsidyAndCollection;
use App\Models\ProjectUpdate;
use App\Models\User;
use App\Services\R2MediaService;
use Database\Seeders\InventorySeeder;
use Database\Seeders\RolePermissionSeeder;
use Database\Seeders\UserSeeder;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Session\TokenMismatchException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Storage;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class EdgeCaseHardeningTest extends TestCase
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

    public function test_all_roles_and_sub_roles_route_accurately_and_me_enforces_active_status(): void
    {
        $matrix = [
            ['superadmin@ztrackenergy.com', 'SuperAdmin@12345', 'super_admin', '/admin/dashboard'],
            ['admin@ztrackenergy.com', 'Admin@12345', 'admin', '/admin/dashboard'],
            ['telesales@ztrackenergy.com', 'Ztrack@123', 'tele_sales', '/telesales/dashboard'],
            ['sales@ztrackenergy.com', 'Ztrack@123', 'sales_executive', '/executive/dashboard'],
            ['installer@ztrackenergy.com', 'Ztrack@123', 'installer', '/installer/dashboard'],
            ['docs@ztrackenergy.com', 'Ztrack@123', 'documentator', '/documentator/dashboard'],
            ['subsidy@ztrackenergy.com', 'Ztrack@123', 'subsidy_team', '/subsidy/dashboard'],
            ['collection@ztrackenergy.com', 'Ztrack@123', 'collection_team', '/collection/dashboard'],
        ];

        foreach ($matrix as [$email, $password, $expectedRole, $expectedRedirect]) {
            // Case-insensitive email check
            $loginRes = $this->postJson('/api/login', [
                'email' => strtoupper($email),
                'password' => $password,
            ])
                ->assertOk()
                ->assertJsonPath('data.user.effective_role', $expectedRole)
                ->assertJsonPath('data.redirect_to', $expectedRedirect);

            $token = $loginRes->json('data.token');
            $this->assertNotEmpty($token);

            $this->withHeader('Authorization', "Bearer {$token}")
                ->getJson('/api/me')
                ->assertOk()
                ->assertJsonPath('data.user.effective_role', $expectedRole);

            $this->withHeader('Authorization', "Bearer {$token}")
                ->postJson('/api/logout')
                ->assertOk();

            // Refresh auth guard between token assertions in the same test method
            $this->app['auth']->forgetGuards();

            $this->withHeader('Authorization', "Bearer {$token}")
                ->getJson('/api/me')
                ->assertStatus(401)
                ->assertJsonPath('message', 'Your session has expired. Please sign in again.');
        }

        // Deactivated user blocked on /api/me even with an existing token
        $installer = User::where('email', 'installer@ztrackenergy.com')->firstOrFail();
        $installerToken = $installer->createToken('test_active_check')->plainTextToken;
        $installer->update(['is_active' => false]);

        $this->app['auth']->forgetGuards();
        $this->withHeader('Authorization', "Bearer {$installerToken}")
            ->getJson('/api/me')
            ->assertStatus(403)
            ->assertJsonPath('message', 'Your account is deactivated. Contact Ztrack Admin.');
    }

    public function test_login_rate_limiting_blocks_bruteforce_without_locking_shared_ip_staff(): void
    {
        $sharedIp = '203.0.113.50';

        // 5 failed attempts for tele_sales from shared office IP -> 401
        for ($i = 0; $i < 5; $i++) {
            $this->withServerVariables(['REMOTE_ADDR' => $sharedIp])
                ->postJson('/api/login', [
                    'email' => 'telesales@ztrackenergy.com',
                    'password' => 'WrongPass!' . $i,
                ])
                ->assertStatus(401);
        }

        // 6th attempt for same account (even mixed case, even correct password) -> 15-minute account lockout
        $this->withServerVariables(['REMOTE_ADDR' => $sharedIp])
            ->postJson('/api/login', [
                'email' => 'TeleSales@ZtrackEnergy.com',
                'password' => 'Ztrack@123',
            ])
            ->assertStatus(429)
            ->assertHeader('Retry-After')
            ->assertJsonPath('message', 'Too many failed login attempts. This account is locked for 15 minutes.');

        // Legitimate sibling employee on the EXACT SAME shared office IP is NEVER locked out
        $this->withServerVariables(['REMOTE_ADDR' => $sharedIp])
            ->postJson('/api/login', [
                'email' => 'sales@ztrackenergy.com',
                'password' => 'Ztrack@123',
            ])
            ->assertOk()
            ->assertJsonPath('data.user.effective_role', 'sales_executive');

        // Same shared-IP isolation for Installer 4-digit PIN login
        $otherInstaller = User::create([
            'name' => 'Second Installer',
            'email' => 'installer2@ztrackenergy.com',
            'phone' => '9999000099',
            'password' => Hash::make('Ztrack@123'),
            'pin_hash' => Hash::make('5678'),
            'role' => 'employee',
            'sub_role' => 'installer',
            'is_active' => true,
        ]);

        for ($i = 0; $i < 5; $i++) {
            $this->withServerVariables(['REMOTE_ADDR' => $sharedIp])
                ->postJson('/api/installer/pin-login', [
                    'phone' => '9999000005',
                    'pin_code' => '0000',
                ])
                ->assertStatus(401);
        }

        $this->withServerVariables(['REMOTE_ADDR' => $sharedIp])
            ->postJson('/api/installer/pin-login', [
                'phone' => '9999000005',
                'pin_code' => '1234',
            ])
            ->assertStatus(429);

        $this->withServerVariables(['REMOTE_ADDR' => $sharedIp])
            ->postJson('/api/installer/pin-login', [
                'phone' => $otherInstaller->phone,
                'pin_code' => '5678',
            ])
            ->assertOk()
            ->assertJsonPath('data.user.id', $otherInstaller->id);
    }

    public function test_api_error_responses_hide_sqlstate_stack_traces_and_raw_codes(): void
    {
        // 401
        $this->getJson('/api/me')
            ->assertStatus(401)
            ->assertJsonPath('message', 'Your session has expired. Please sign in again.');

        // 403 without role leaks
        $installer = User::where('sub_role', 'installer')->firstOrFail();
        Sanctum::actingAs($installer);
        $res403 = $this->getJson('/api/admin/overview')->assertStatus(403);
        $this->assertSame('You do not have permission to perform this action.', $res403->json('message'));

        // 404 without route path leaks
        $res404 = $this->getJson('/api/projects/999999')->assertStatus(404);
        $this->assertSame('The requested record could not be found.', $res404->json('message'));

        $resRoute404 = $this->getJson('/api/this-route-does-not-exist')->assertStatus(404);
        $this->assertSame('The requested record could not be found.', $resRoute404->json('message'));

        // 500 unhandled QueryException even with APP_DEBUG=true must NOT expose SQLSTATE or stack traces
        config(['app.debug' => true]);
        Log::spy();

        Route::middleware('api')->get('/api/__test-sql-crash', function () {
            throw new QueryException(
                'SELECT * FROM missing_table',
                [],
                new \PDOException('SQLSTATE[42S02]: Base table or view not found: 1146 Table missing_table')
            );
        });

        $res500 = $this->getJson('/api/__test-sql-crash')->assertStatus(500);
        $body = $res500->getContent();
        $this->assertSame('Something went wrong on our end. Please try again in a moment.', $res500->json('message'));
        $this->assertStringNotContainsString('SQLSTATE', $body);
        $this->assertStringNotContainsString('QueryException', $body);
        $this->assertStringNotContainsString('missing_table', $body);
        Log::shouldHaveReceived('error')->atLeast()->once();
    }

    public function test_boundary_capacity_rule_enforces_3kw_threshold_and_rejects_zero_or_negative(): void
    {
        // Exact 3.00 kW -> post_connection
        $this->postJson('/api/public/inquiry', [
            'consumer_name' => 'Boundary 3kW',
            'phone' => '9810003000',
            'address' => 'Sector 62, Noida',
            'pincode' => '201301',
            'capacity_kw' => 3.00,
            'connection_type' => 'residential',
        ])
            ->assertCreated()
            ->assertJsonPath('data.lead.payment_mode', 'post_connection');

        // 3.01 kW -> pre_payment
        $this->postJson('/api/public/inquiry', [
            'consumer_name' => 'Boundary 3.01kW',
            'phone' => '9810003001',
            'address' => 'Sector 62, Noida',
            'pincode' => '201301',
            'capacity_kw' => 3.01,
            'connection_type' => 'residential',
        ])
            ->assertCreated()
            ->assertJsonPath('data.lead.payment_mode', 'pre_payment');

        // 0 and negative inputs rejected cleanly (422) on both public inquiry and telesales direct lead
        $teleSales = User::where('sub_role', 'tele_sales')->firstOrFail();

        foreach ([0, -1, -3.5, 0.49] as $invalidCap) {
            $this->postJson('/api/public/inquiry', [
                'consumer_name' => 'Invalid Cap',
                'phone' => '9810003999',
                'address' => 'Sector 62, Noida',
                'pincode' => '201301',
                'capacity_kw' => $invalidCap,
                'connection_type' => 'residential',
            ])
                ->assertStatus(422)
                ->assertJsonValidationErrors('capacity_kw');

            Sanctum::actingAs($teleSales);
            $this->postJson('/api/telesales/leads', [
                'consumer_name' => 'Invalid Tele Cap',
                'phone' => '9810003998',
                'address' => 'Sector 62, Noida',
                'pincode' => '201301',
                'capacity_kw' => $invalidCap,
            ])
                ->assertStatus(422)
                ->assertJsonValidationErrors('capacity_kw');
        }
    }

    public function test_duplicate_serial_last_panel_concurrency_and_double_click_forward_idempotency(): void
    {
        $installerA = User::where('sub_role', 'installer')->firstOrFail();
        $installerB = User::create([
            'name' => 'Concurrent Installer B',
            'email' => 'installer.b@ztrack.test',
            'phone' => '9811223344',
            'password' => Hash::make('Ztrack@123'),
            'pin_hash' => Hash::make('4321'),
            'role' => 'employee',
            'sub_role' => 'installer',
            'is_active' => true,
        ]);
        $installerB->assignRole('installer');
        EmployeeProfile::create([
            'user_id' => $installerB->id,
            'employee_code' => 'INST-CONC-B',
            'assigned_pincodes' => ['201301'],
            'max_daily_visits' => 5,
        ]);

        $documentator = User::where('sub_role', 'documentator')->firstOrFail();
        $subsidyUser = User::where('sub_role', 'subsidy_team')->firstOrFail();

        $projectA = $this->createInstallerProject($installerA->id, $documentator->id, $subsidyUser->id, '9812000001');
        $projectB = $this->createInstallerProject($installerB->id, $documentator->id, $subsidyUser->id, '9812000002');

        $panelItem = InventoryItem::where('category', 'solar_panel')->firstOrFail();
        $panelItem->update(['available_quantity' => 1]);
        $manager = User::where('sub_role', 'manager')->firstOrFail();
        $manager->update(['is_supervisor' => true]);

        // Installer is strictly blocked from logging inventory quantities directly (shifted to Manager)
        Sanctum::actingAs($installerA);
        $this->postJson("/api/installer/projects/{$projectA->id}/inventory-quantities", [
            'items' => [['inventory_item_id' => $panelItem->id, 'quantity_used' => 1]],
        ])->assertStatus(404);

        // 1. Last remaining panel race: Manager claims the last panel for project A -> balance becomes 0
        Sanctum::actingAs($manager);
        $this->postJson("/api/manager/projects/{$projectA->id}/inventory-quantities", [
            'items' => [['inventory_item_id' => $panelItem->id, 'quantity_used' => 1]],
        ])
            ->assertCreated()
            ->assertJsonPath('data.solar_panel_quantity_taken', 1);

        $this->assertSame(0, (int) $panelItem->fresh()->available_quantity);

        // Second allocation attempting 1 from the same depleted SKU -> rejected 422, stock stays 0 (never negative)
        $this->postJson("/api/manager/projects/{$projectB->id}/inventory-quantities", [
            'items' => [['inventory_item_id' => $panelItem->id, 'quantity_used' => 1]],
        ])->assertStatus(422);

        $this->assertSame(0, (int) $panelItem->fresh()->available_quantity);
        $this->assertSame(0, InventoryTransaction::where('project_id', $projectB->id)->count());

        // 2. Two installers scanning the exact same serial number -> second cleanly rejected 422
        Sanctum::actingAs($installerA);
        $this->postJson("/api/installer/projects/{$projectA->id}/serials", [
            'equipment_type' => 'solar_panel',
            'serial_number' => 'RACE-PNL-001',
            'panel_capacity_wp' => 550,
        ])->assertCreated();

        Sanctum::actingAs($installerB);
        $this->postJson("/api/installer/projects/{$projectB->id}/serials", [
            'equipment_type' => 'solar_panel',
            'serial_number' => 'race-pnl-001',
            'panel_capacity_wp' => 550,
        ])
            ->assertStatus(422)
            ->assertJsonValidationErrors('serial_number');

        $this->assertSame(1, ProjectEquipmentSerial::where('serial_number', 'RACE-PNL-001')->count());

        // 3. Double-clicking Forward to Documentation -> blocked without wiring video (422), then uploaded + idempotent
        Sanctum::actingAs($installerA);
        foreach (ProjectInstallerProof::PROOF_CODES as $code) {
            $this->post("/api/installer/projects/{$projectA->id}/proofs/{$code}", [
                'photo' => UploadedFile::fake()->image("{$code}.jpg", 600, 400),
                'latitude' => 28.6100,
                'longitude' => 77.3600,
            ], ['Accept' => 'application/json'])->assertOk();
        }

        $checklistPayload = array_map(
            fn (array $item) => $item + ['checked' => true],
            ProjectInstallerProof::FINAL_CHECKLIST_ITEMS
        );

        // Missing wiring video -> 422
        $this->postJson("/api/installer/projects/{$projectA->id}/forward-to-documentation", [
            'checklist_verified' => true,
            'checklist_items' => $checklistPayload,
        ])->assertStatus(422);

        $mp4Header = "\x00\x00\x00\x18ftypisom\x00\x00\x02\x00isomiso2mp41";
        $this->post("/api/installer/projects/{$projectA->id}/wiring-video", [
            'video' => UploadedFile::fake()->createWithContent('wiring.mp4', $mp4Header . str_repeat("\x00", 512)),
            'latitude' => 28.6100,
            'longitude' => 77.3600,
            'captured_at' => '2026-12-04T10:15:00+05:30',
        ], ['Accept' => 'application/json'])->assertOk();

        $docSupervisor = User::create([
            'name' => 'Edge Doc Supervisor',
            'email' => 'doc.sup.edge@ztrack.test',
            'phone' => '9811990001',
            'password' => Hash::make('Ztrack@123'),
            'role' => 'employee',
            'sub_role' => 'documentator',
            'is_supervisor' => true,
            'is_active' => true,
        ]);
        $docSupervisor->syncRoles(['documentator']);

        $subSupervisor = User::create([
            'name' => 'Edge Sub Supervisor',
            'email' => 'sub.sup.edge@ztrack.test',
            'phone' => '9811990002',
            'password' => Hash::make('Ztrack@123'),
            'role' => 'employee',
            'sub_role' => 'subsidy_team',
            'is_supervisor' => true,
            'is_active' => true,
        ]);
        $subSupervisor->syncRoles(['subsidy_team']);

        $this->postJson("/api/installer/projects/{$projectA->id}/forward-to-documentation", [
            'checklist_verified' => true,
            'checklist_items' => $checklistPayload,
        ])->assertOk()
            ->assertJsonPath('data.current_stage', 'documentation')
            ->assertJsonPath('data.project.documentator_id', null);

        $docNotificationsBefore = $docSupervisor->notifications()->count();
        $this->assertGreaterThan(0, $docNotificationsBefore);
        $this->assertSame(0, $documentator->notifications()->count());
        $handoffUpdatesBefore = ProjectUpdate::where('project_id', $projectA->id)
            ->where('update_type', 'installer_handoff')
            ->count();

        // Second click immediately after -> 422, zero duplicate updates or notifications
        $this->postJson("/api/installer/projects/{$projectA->id}/forward-to-documentation", [
            'checklist_verified' => true,
            'checklist_items' => $checklistPayload,
        ])->assertStatus(422);

        $this->assertSame($docNotificationsBefore, $docSupervisor->notifications()->count());
        $this->assertSame(0, $documentator->notifications()->count());
        $this->assertSame($handoffUpdatesBefore, ProjectUpdate::where('project_id', $projectA->id)
            ->where('update_type', 'installer_handoff')
            ->count());

        // Documentation Supervisor assigns project to regular Documentator before upload/forward
        Sanctum::actingAs($docSupervisor);
        $this->postJson("/api/supervisor/projects/{$projectA->id}/assign-member", [
            'member_id' => $documentator->id,
        ])->assertOk()->assertJsonPath('data.project.documentator_id', $documentator->id);

        // 4. Double-clicking Forward to Subsidy Team & Submit PDF -> zero duplicate notifications or updates
        Sanctum::actingAs($documentator);
        $this->post("/api/documentator/projects/{$projectA->id}/upload-pdf", [
            'documentator_compiled_pdf' => UploadedFile::fake()->create('packet.pdf', 150, 'application/pdf'),
        ], ['Accept' => 'application/json'])->assertOk();

        $this->postJson("/api/documentator/projects/{$projectA->id}/forward-to-subsidy")
            ->assertOk()
            ->assertJsonPath('data.current_stage', 'subsidy_processing')
            ->assertJsonPath('data.project.subsidy_team_id', null);

        $subNotificationsBefore = $subSupervisor->notifications()->count();
        $this->assertGreaterThan(0, $subNotificationsBefore);
        $this->assertSame(0, $subsidyUser->notifications()->count());
        $subUpdatesBefore = ProjectUpdate::where('project_id', $projectA->id)
            ->where('update_type', 'documentation_handoff')
            ->count();

        // Second click on forward-to-subsidy -> 422 cleanly
        $this->postJson("/api/documentator/projects/{$projectA->id}/forward-to-subsidy")
            ->assertStatus(422);

        // Second click on submit-pdf -> stays idempotent without duplicate notifications/updates
        $this->postJson("/api/documentator/projects/{$projectA->id}/submit-pdf", [
            'remarks' => 'Double click guard',
        ])->assertOk();

        $this->assertSame($subNotificationsBefore, $subSupervisor->notifications()->count());
        $this->assertSame(0, $subsidyUser->notifications()->count());
        $this->assertSame($subUpdatesBefore, ProjectUpdate::where('project_id', $projectA->id)
            ->where('update_type', 'documentation_handoff')
            ->count());
        $this->assertSame(1, Project::where('lead_id', $projectA->lead_id)->count());
    }

    public function test_consumer_detail_discrepancy_tolerates_case_whitespace_and_flags_genuine_mismatch(): void
    {
        $salesExec = User::where('email', 'sales@ztrackenergy.com')->firstOrFail();
        $installer = User::where('sub_role', 'installer')->firstOrFail();

        // Case 1: Only case & whitespace variations -> zero discrepancy
        $cleanLeadId = $this->postJson('/api/public/inquiry', [
            'consumer_name' => 'Meera Devi',
            'phone' => '9876500111',
            'address' => 'Plot 14, Sector 62, Noida',
            'pincode' => '201301',
            'capacity_kw' => 3.00,
            'connection_type' => 'residential',
        ])->assertCreated()->json('data.lead.id');

        \App\Models\Lead::findOrFail($cleanLeadId)->update([
            'sales_executive_id' => $salesExec->id,
            'current_stage' => 'visit_assigned',
            'active_team' => 'sales_executive',
        ]);

        Sanctum::actingAs($salesExec);
        $this->post("/api/executive/visits/{$cleanLeadId}/validate-selfie", [
            'selfie' => UploadedFile::fake()->image('selfie1.jpg', 800, 600),
            'latitude' => 28.6200,
            'longitude' => 77.3600,
        ], ['Accept' => 'application/json'])->assertOk();

        $cleanConvert = $this->post("/api/executive/visits/{$cleanLeadId}/submit-assessment", array_merge(
            $this->baseAssessmentFiles(),
            [
                'site_consumer_name' => '  meera   DEVI  ',
                'site_phone' => ' 9876500111 ',
                'site_address' => 'plot 14,   sector 62,  NOIDA',
                'site_connection_type' => 'residential',
                'roof_type' => 'rcc_flat',
                'installer_id' => $installer->id,
            ]
        ), ['Accept' => 'application/json'])->assertCreated();

        $cleanConvert->assertJsonPath('discrepancy_detected', false);
        $this->assertSame(0, ConsumerDetailDiscrepancy::where('lead_id', $cleanLeadId)->count());

        // Case 2: Genuine mismatch across Name, Phone, Address, Connection Type -> Discrepancy PDF without corrupting Lead
        $mismatchLeadId = $this->postJson('/api/public/inquiry', [
            'consumer_name' => 'Anil Kapoor',
            'phone' => '9876500222',
            'address' => 'House 9, Sector 18, Noida',
            'pincode' => '201301',
            'capacity_kw' => 4.00,
            'connection_type' => 'residential',
        ])->assertCreated()->json('data.lead.id');

        \App\Models\Lead::findOrFail($mismatchLeadId)->update([
            'sales_executive_id' => $salesExec->id,
            'current_stage' => 'visit_assigned',
            'active_team' => 'sales_executive',
        ]);

        $this->post("/api/executive/visits/{$mismatchLeadId}/validate-selfie", [
            'selfie' => UploadedFile::fake()->image('selfie2.jpg', 800, 600),
            'latitude' => 28.6200,
            'longitude' => 77.3600,
        ], ['Accept' => 'application/json'])->assertOk();

        $mismatchConvert = $this->post("/api/executive/visits/{$mismatchLeadId}/submit-assessment", array_merge(
            $this->baseAssessmentFiles(),
            [
                'site_consumer_name' => 'Anil Kumar Kapoor',
                'site_phone' => '9876500999',
                'site_address' => 'House 9B, Sector 18, Noida',
                'site_connection_type' => 'commercial',
                'roof_type' => 'rcc_flat',
                'installer_id' => $installer->id,
            ]
        ), ['Accept' => 'application/json'])->assertCreated();

        $mismatchConvert->assertJsonPath('discrepancy_detected', true);

        $disc = ConsumerDetailDiscrepancy::where('lead_id', $mismatchLeadId)->firstOrFail();
        $this->assertEquals(['consumer_name', 'phone', 'address', 'connection_type'], $disc->mismatched_fields);
        Storage::disk('r2')->assertExists(app(R2MediaService::class)->extractPathFromUrl($disc->discrepancy_pdf_r2_url));

        // Original Tele-Sales lead remains untouched
        $this->assertDatabaseHas('leads', [
            'id' => $mismatchLeadId,
            'consumer_name' => 'Anil Kapoor',
            'phone' => '9876500222',
            'address' => 'House 9, Sector 18, Noida',
            'connection_type' => 'residential',
        ]);

        // Case 3: Legacy connection_type values rejected; rwa_society matches & compares cleanly
        foreach (['domestic', 'single_phase', 'three_phase', 'five_phase'] as $legacyOpt) {
            $this->postJson('/api/public/inquiry', [
                'consumer_name' => 'Legacy Reject',
                'phone' => '9876500333',
                'address' => 'Sector 62, Noida',
                'pincode' => '201301',
                'capacity_kw' => 3.00,
                'connection_type' => $legacyOpt,
            ])->assertStatus(422)->assertJsonValidationErrors(['connection_type']);
        }

        $rwaLeadId = $this->postJson('/api/public/inquiry', [
            'consumer_name' => 'Greenwood RWA',
            'phone' => '9876500444',
            'address' => 'Sector 50, Noida',
            'pincode' => '201301',
            'capacity_kw' => 15.00,
            'connection_type' => 'rwa_society',
        ])->assertCreated()->json('data.lead.id');

        \App\Models\Lead::findOrFail($rwaLeadId)->update([
            'sales_executive_id' => $salesExec->id,
            'current_stage' => 'visit_assigned',
            'active_team' => 'sales_executive',
        ]);

        $this->post("/api/executive/visits/{$rwaLeadId}/validate-selfie", [
            'selfie' => UploadedFile::fake()->image('selfie3.jpg', 800, 600),
            'latitude' => 28.6200,
            'longitude' => 77.3600,
        ], ['Accept' => 'application/json'])->assertOk();

        $rwaConvert = $this->post("/api/executive/visits/{$rwaLeadId}/submit-assessment", array_merge(
            $this->baseAssessmentFiles(),
            [
                'site_consumer_name' => 'Greenwood RWA',
                'site_phone' => '9876500444',
                'site_address' => 'Sector 50, Noida',
                'site_connection_type' => 'rwa_society',
                'roof_type' => 'rcc_flat',
                'installer_id' => $installer->id,
            ]
        ), ['Accept' => 'application/json'])->assertCreated();

        $rwaConvert->assertJsonPath('discrepancy_detected', false);
        $this->assertSame(0, ConsumerDetailDiscrepancy::where('lead_id', $rwaLeadId)->count());
    }

    public function test_weak_zero_gps_fallback_and_invalid_mime_or_oversized_files_rejected_cleanly(): void
    {
        $installer = User::where('sub_role', 'installer')->firstOrFail();
        $documentator = User::where('sub_role', 'documentator')->firstOrFail();
        $subsidyUser = User::where('sub_role', 'subsidy_team')->firstOrFail();

        $project = $this->createInstallerProject($installer->id, $documentator->id, $subsidyUser->id, '9813000001');

        Sanctum::actingAs($installer);

        // 1. Zero GPS (0.000000, 0.000000) indoor fallback succeeds cleanly without external geo failures
        $proofCode = ProjectInstallerProof::PROOF_CODES[0];
        $zeroGpsRes = $this->post("/api/installer/projects/{$project->id}/proofs/{$proofCode}", [
            'photo' => UploadedFile::fake()->image('indoor.jpg', 800, 600),
            'latitude' => 0.000000,
            'longitude' => 0.000000,
        ], ['Accept' => 'application/json'])->assertOk();

        $zeroGpsRes->assertJsonPath('data.location_map_url', 'https://maps.google.com/?q=0.000000,0.000000');
        $this->assertDatabaseHas('project_installer_proofs', [
            'project_id' => $project->id,
            'proof_code' => $proofCode,
            'location_map_url' => 'https://maps.google.com/?q=0.000000,0.000000',
        ]);

        // 2. Invalid MIME type (e.g., .txt/.php executable spoofed) rejected cleanly with 422
        $this->post("/api/installer/projects/{$project->id}/proofs/{$proofCode}", [
            'photo' => UploadedFile::fake()->create('malicious.php', 10, 'text/x-php'),
            'latitude' => 28.6100,
            'longitude' => 77.3600,
        ], ['Accept' => 'application/json'])
            ->assertStatus(422)
            ->assertJsonValidationErrors('photo');

        // 3. Oversized proof image (> 25600 KB) rejected cleanly with 422
        $this->post("/api/installer/projects/{$project->id}/proofs/{$proofCode}", [
            'photo' => UploadedFile::fake()->create('huge_roof.jpg', 26000, 'image/jpeg'),
            'latitude' => 28.6100,
            'longitude' => 77.3600,
        ], ['Accept' => 'application/json'])
            ->assertStatus(422)
            ->assertJsonValidationErrors('photo');

        // 4. Documentator invalid MIME and oversized PDF (> 20480 KB) rejected cleanly with 422
        Sanctum::actingAs($documentator);
        $this->post("/api/documentator/projects/{$project->id}/upload-pdf", [
            'documentator_compiled_pdf' => UploadedFile::fake()->create('not_a_pdf.txt', 50, 'text/plain'),
        ], ['Accept' => 'application/json'])
            ->assertStatus(422)
            ->assertJsonValidationErrors('documentator_compiled_pdf');

        $this->post("/api/documentator/projects/{$project->id}/upload-pdf", [
            'documentator_compiled_pdf' => UploadedFile::fake()->create('oversized.pdf', 21000, 'application/pdf'),
        ], ['Accept' => 'application/json'])
            ->assertStatus(422)
            ->assertJsonValidationErrors('documentator_compiled_pdf');
    }

    public function test_web_login_logout_csrf_419_recovery_and_sanctum_cors_headers(): void
    {
        // Sanctum stateful domains cover local & production web portal origins
        $stateful = config('sanctum.stateful');
        $this->assertContains('portal.ztrackenergy.com', $stateful);
        $this->assertContains('localhost:8085', $stateful);
        $this->assertContains('127.0.0.1:8085', $stateful);

        // CORS preflight permits Authorization and X-CSRF-TOKEN headers
        $preflight = $this->call('OPTIONS', '/api/login', [], [], [], [
            'HTTP_ORIGIN' => 'http://localhost:8085',
            'HTTP_ACCESS_CONTROL_REQUEST_METHOD' => 'POST',
            'HTTP_ACCESS_CONTROL_REQUEST_HEADERS' => 'authorization,content-type,x-csrf-token',
        ]);
        $preflight->assertStatus(204);
        $this->assertSame('*', $preflight->headers->get('Access-Control-Allow-Origin'));

        // TokenMismatchException (CSRF 419) recovers gracefully instead of exposing raw 419 page
        Route::middleware('web')->post('/__test-csrf-419', function () {
            throw new TokenMismatchException('CSRF token mismatch.');
        });
        Route::middleware('api')->post('/api/__test-csrf-419', function () {
            throw new TokenMismatchException('CSRF token mismatch.');
        });

        $this->post('/__test-csrf-419')->assertRedirect('/login');
        $this->postJson('/api/__test-csrf-419')
            ->assertStatus(419)
            ->assertJsonPath('message', 'Your session has expired. Please sign in again.');

        // Web portal login creates a valid Sanctum session token and logout revokes it cleanly
        $this->post('/login', [
            'email' => 'admin@ztrackenergy.com',
            'password' => 'Admin@12345',
        ])->assertRedirect('/admin/dashboard');

        $sessionToken = session('ztrack_api_token');
        $this->assertNotEmpty($sessionToken);

        $this->post('/logout')->assertRedirect('/login');
        $this->assertGuest();
    }

    private function createInstallerProject(
        int $installerId,
        int $documentatorId,
        int $subsidyId,
        string $phone
    ): Project {
        $lead = Lead::create([
            'source' => 'website_form',
            'consumer_name' => "Edge Consumer {$phone}",
            'phone' => $phone,
            'address' => 'Sector 62, Noida',
            'pincode' => '201301',
            'capacity_kw' => 4.00,
            'connection_type' => 'residential',
            'current_stage' => 'installers_onsite',
            'active_team' => 'installer',
        ]);

        $project = Project::create([
            'lead_id' => $lead->id,
            'installer_id' => $installerId,
            'documentator_id' => $documentatorId,
            'subsidy_team_id' => $subsidyId,
            'current_stage' => 'installers_onsite',
            'active_team' => 'installer',
            'status' => 'undergoing',
            'total_value' => 220000,
        ]);

        ProjectSubsidyAndCollection::create([
            'project_id' => $project->id,
            'central_subsidy_status' => 'not_processed',
            'state_subsidy_status' => 'not_processed',
        ]);

        return $project;
    }

    private function baseAssessmentFiles(): array
    {
        return [
            'aadhaar_front' => UploadedFile::fake()->image('af.jpg', 800, 600),
            'aadhaar_back' => UploadedFile::fake()->image('ab.jpg', 800, 600),
            'pan_front' => UploadedFile::fake()->image('pf.jpg', 800, 600),
            'cancelled_cheque_image' => UploadedFile::fake()->image('cc.jpg', 800, 600),
            'electricity_bill_pdf' => UploadedFile::fake()->create('bill.pdf', 120, 'application/pdf'),
            'vendor_customer_agreement_pdf' => UploadedFile::fake()->create('agr.pdf', 150, 'application/pdf'),
            'installation_site_image' => UploadedFile::fake()->image('site.jpg', 900, 700),
            'consumer_signature_image' => UploadedFile::fake()->image('sig.png', 300, 120),
        ];
    }
}
