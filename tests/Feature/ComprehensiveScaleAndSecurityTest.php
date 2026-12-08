<?php

namespace Tests\Feature;

use App\Models\InventoryItem;
use App\Models\Lead;
use App\Models\Project;
use App\Models\User;
use Database\Seeders\InventorySeeder;
use Database\Seeders\RolePermissionSeeder;
use Database\Seeders\ScaleBenchmarkSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class ComprehensiveScaleAndSecurityTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('r2');
        $this->seed([
            RolePermissionSeeder::class,
            InventorySeeder::class,
            ScaleBenchmarkSeeder::class,
        ]);
    }

    public function test_scale_dataset_counts_match_200_staff_and_2000_consumers(): void
    {
        $this->assertSame(200, User::where('email', 'like', '%@scale.ztrack.test')->count());
        $this->assertSame(2, User::where('email', 'like', '%@scale.ztrack.test')->where('role', 'super_admin')->count());
        $this->assertSame(5, User::where('email', 'like', '%@scale.ztrack.test')->where('role', 'admin')->count());
        $this->assertSame(8, User::where('email', 'like', '%@scale.ztrack.test')->where('sub_role', 'manager')->count());
        $this->assertSame(35, User::where('email', 'like', '%@scale.ztrack.test')->where('sub_role', 'tele_sales')->count());
        $this->assertSame(5, User::where('email', 'like', '%@scale.ztrack.test')->where('sub_role', 'tele_sales')->where('is_supervisor', true)->count());
        $this->assertSame(40, User::where('email', 'like', '%@scale.ztrack.test')->where('sub_role', 'sales_executive')->count());
        $this->assertSame(5, User::where('email', 'like', '%@scale.ztrack.test')->where('sub_role', 'sales_executive')->where('is_supervisor', true)->count());
        $this->assertSame(60, User::where('email', 'like', '%@scale.ztrack.test')->where('sub_role', 'installer')->count());
        $this->assertSame(20, User::where('email', 'like', '%@scale.ztrack.test')->where('sub_role', 'documentator')->count());
        $this->assertSame(15, User::where('email', 'like', '%@scale.ztrack.test')->where('sub_role', 'subsidy_team')->count());
        $this->assertSame(15, User::where('email', 'like', '%@scale.ztrack.test')->where('sub_role', 'collection_team')->count());

        $this->assertSame(2000, Lead::where('reference_no', 'like', 'ZTL-SCL-%')->count());
        $this->assertSame(1050, Project::where('project_code', 'like', 'ZTR-SCL-%')->count());
    }

    public function test_script_injection_sqli_ssti_traversal_null_bytes_and_homograph_fuzzing(): void
    {
        $teleAgent = User::where('sub_role', 'tele_sales')->where('is_supervisor', false)->firstOrFail();
        $execAgent = User::where('sub_role', 'sales_executive')->where('is_supervisor', false)->firstOrFail();
        $manager = User::where('sub_role', 'manager')->firstOrFail();
        $installer = User::where('sub_role', 'installer')->firstOrFail();

        $visitLead = Lead::where('current_stage', 'visit_assigned')
            ->where('sales_executive_id', $execAgent->id)
            ->firstOrFail();
        $mgrProject = Project::where('current_stage', 'manager_review')->firstOrFail();
        $instProject = Project::where('current_stage', 'installers_onsite')
            ->where('installer_id', $installer->id)
            ->firstOrFail();
        $unavailProject = Project::where('current_stage', 'installers_onsite')
            ->where('installer_id', $installer->id)
            ->where('id', '!=', $instProject->id)
            ->firstOrFail();
        $panelItem = InventoryItem::where('category', 'solar_panel')->firstOrFail();

        $saf = \App\Models\SiteAssessmentForm::where('filled_by_user_id', $execAgent->id)->firstOrFail();

        $payloads = [
            'xss' => '<script>alert(1)</script>',
            'sqli' => "' OR 1=1 --",
            'ssti' => "{{ 7*7 }} @php system('id') @endphp",
            'traversal' => '../../.env',
            'null_byte' => "Consumer\0Payload",
            'homograph_500' => str_repeat('а', 500), // 500-char Cyrillic 'а' homograph
        ];

        $phoneSeq = 9600000001;

        foreach ($payloads as $label => $evil) {
            // 1. Public Inquiry: consumer_name, address, remark
            $pubRes = $this->postJson('/api/public/inquiry', [
                'consumer_name' => $evil,
                'phone' => (string) $phoneSeq++,
                'address' => "Addr {$evil}",
                'pincode' => '201001',
                'capacity_kw' => 3.00,
                'connection_type' => 'residential',
                'remark' => "Remark {$evil}",
            ]);
            $this->assertTrue(in_array($pubRes->status(), [201, 422], true), "Public inquiry {$label} returned {$pubRes->status()}");
            $this->assertStringNotContainsString('SQLSTATE', $pubRes->getContent());
            if ($label === 'homograph_500') {
                $pubRes->assertStatus(422);
            }

            // 2. Tele-Sales direct lead creation
            Sanctum::actingAs($teleAgent);
            $teleRes = $this->postJson('/api/telesales/leads', [
                'consumer_name' => $evil,
                'phone' => (string) $phoneSeq++,
                'address' => "Tele {$evil}",
                'pincode' => '244302',
                'capacity_kw' => 4.00,
                'ca_number' => $evil,
                'remark' => $evil,
            ]);
            $this->assertTrue(in_array($teleRes->status(), [201, 422], true), "Tele lead {$label} returned {$teleRes->status()}");
            $this->assertStringNotContainsString('SQLSTATE', $teleRes->getContent());
            if ($label === 'homograph_500') {
                $teleRes->assertStatus(422);
            }

            // 3. Sales Executive postpone follow-up (`reason` must cleanly 422 on invalid enum, `remarks` safe)
            Sanctum::actingAs($execAgent);
            $execReasonRes = $this->postJson("/api/executive/visits/{$visitLead->id}/follow-up", [
                'reason' => $evil,
                'remarks' => "Exec {$evil}",
                'callback_date' => now()->addDays(2)->toDateString(),
            ]);
            $execReasonRes->assertStatus(422);
            $this->assertStringNotContainsString('SQLSTATE', $execReasonRes->getContent());

            $safCaRes = $this->putJson("/api/site-assessments/{$saf->id}", [
                'ca_number' => $evil,
            ]);
            $this->assertTrue(in_array($safCaRes->status(), [200, 403, 422], true), "SAF ca_number {$label} returned {$safCaRes->status()}");
            $this->assertStringNotContainsString('SQLSTATE', $safCaRes->getContent());
            if ($label === 'homograph_500') {
                $this->assertTrue(in_array($safCaRes->status(), [403, 422], true));
            }

            // 4. Manager assign-installer (`remarks`)
            Sanctum::actingAs($manager);
            $mgrRes = $this->postJson("/api/manager/projects/{$mgrProject->id}/assign-installer", [
                'installer_id' => $installer->id,
                'remarks' => $evil,
            ]);
            $this->assertTrue(in_array($mgrRes->status(), [200, 422], true), "Manager assign {$label} returned {$mgrRes->status()}");
            $this->assertStringNotContainsString('SQLSTATE', $mgrRes->getContent());

            // 5. Installer equipment serial (`serial_number`) and unavailable (`reason`)
            Sanctum::actingAs($installer);
            $serRes = $this->post("/api/installer/projects/{$instProject->id}/equipment-serials", [
                'inventory_item_id' => $panelItem->id,
                'equipment_type' => 'solar_panel',
                'serial_number' => $evil,
                'quantity_used' => 1,
                'equipment_photo' => UploadedFile::fake()->image("eq_{$label}.jpg", 600, 400),
                'latitude' => 28.6692,
                'longitude' => 77.4538,
            ], ['Accept' => 'application/json']);
            $this->assertTrue(in_array($serRes->status(), [201, 422], true), "Installer serial {$label} returned {$serRes->status()}");
            $this->assertStringNotContainsString('SQLSTATE', $serRes->getContent());
            if ($label === 'homograph_500') {
                $serRes->assertStatus(422);
            }

            DB::table('projects')->where('id', $unavailProject->id)->update([
                'installer_id' => $installer->id,
                'current_stage' => 'installers_onsite',
                'active_team' => 'installer',
                'status' => 'undergoing',
            ]);
            $unavailRes = $this->postJson("/api/installer/projects/{$unavailProject->id}/unavailable", [
                'reason' => $evil,
            ]);
            $this->assertTrue(in_array($unavailRes->status(), [200, 422], true), "Installer unavailable {$label} returned {$unavailRes->status()}");
            $this->assertStringNotContainsString('SQLSTATE', $unavailRes->getContent());
        }

        // Verify Blade HTML views escape any stored XSS/SSTI cleanly and never execute {{ 7*7 }} or @php
        $admin = User::where('role', 'admin')->firstOrFail();
        $teleSupervisor = User::factory()->supervisor('tele_sales')->create();
        $this->actingAs($teleAgent);
        $this->get('/telesales/website-data')->assertStatus(403);

        $this->actingAs($teleSupervisor);
        $tsHtml = $this->get('/telesales/website-data')->assertOk()->getContent();
        $this->assertStringNotContainsString('<script>alert(1)</script>', $tsHtml);
        $this->assertStringNotContainsString('uid=', $tsHtml);

        $this->actingAs($admin);
        $admHtml = $this->get('/admin/website-data')->assertOk()->getContent();
        $this->assertStringNotContainsString('<script>alert(1)</script>', $admHtml);
        $this->assertStringNotContainsString('uid=', $admHtml);
    }

    public function test_file_upload_hardening_ssrf_and_unauthenticated_access_blocked(): void
    {
        $installer = User::where('sub_role', 'installer')->firstOrFail();
        $instProject = Project::where('current_stage', 'installers_onsite')
            ->where('installer_id', $installer->id)
            ->firstOrFail();
        $unavailProject = Project::where('current_stage', 'installers_onsite')
            ->where('installer_id', $installer->id)
            ->where('id', '!=', $instProject->id)
            ->firstOrFail();

        // 1. Unauthenticated access blocked across all protected API routes
        $protectedGets = [
            '/api/admin/overview',
            '/api/telesales/website-data',
            '/api/executive/visits',
            '/api/manager/projects',
            '/api/installer/projects',
            '/api/documentator/projects',
            '/api/subsidy/projects',
            '/api/collection/projects',
            '/api/supervisor/members',
        ];
        foreach ($protectedGets as $uri) {
            $this->getJson($uri)->assertStatus(401);
        }

        // 2. SSRF private/loopback/metadata URLs blocked with 422
        foreach (['http://127.0.0.1:8085', 'http://169.254.169.254', 'http://169.254.169.254/latest/meta-data/'] as $idx => $ssrfUrl) {
            $this->postJson('/api/public/inquiry', [
                'consumer_name' => 'SSRF Scale Test',
                'phone' => sprintf('95000000%02d', $idx),
                'address' => 'Sector 10, Ghaziabad',
                'pincode' => '201001',
                'capacity_kw' => 3.00,
                'connection_type' => 'residential',
                'whatsapp_location_link' => $ssrfUrl,
            ])->assertStatus(422)->assertJsonValidationErrors('whatsapp_location_link');
        }

        // 3. Spoofed MIME (.php, .exe, .html disguised as .jpg / .pdf) & oversized uploads
        Sanctum::actingAs($installer);

        $spoofedFiles = [
            UploadedFile::fake()->createWithContent('shell.jpg', "<?php system(\$_GET['cmd']); ?>"),
            UploadedFile::fake()->createWithContent('payload.jpg', "MZ\x90\x00\x03\x00\x00\x00PE\x00\x00"),
            UploadedFile::fake()->createWithContent('xss.pdf', '<html><body><script>alert(1)</script></body></html>'),
            UploadedFile::fake()->createWithContent('double.php.jpg', "\xFF\xD8\xFF\xE0<?php phpinfo(); ?>"),
        ];

        foreach ($spoofedFiles as $badFile) {
            $res = $this->post("/api/installer/projects/{$instProject->id}/proofs/clamp_tightness", [
                'photo' => $badFile,
                'latitude' => 28.6692,
                'longitude' => 77.4538,
            ], ['Accept' => 'application/json']);
            $this->assertTrue(in_array($res->status(), [403, 422], true), "Spoofed file {$badFile->getClientOriginalName()} returned {$res->status()}");
        }

        // Oversized upload (> 25MB photo limit)
        $oversized = UploadedFile::fake()->image('huge.jpg')->size(26000);
        $this->post("/api/installer/projects/{$instProject->id}/proofs/clamp_tightness", [
            'photo' => $oversized,
            'latitude' => 28.6692,
            'longitude' => 77.4538,
        ], ['Accept' => 'application/json'])->assertStatus(422);
    }

    public function test_bruteforce_lockout_idor_supervisor_boundaries_and_location_link_privacy(): void
    {
        // 1. Rapid repeated login attempts (> 10/min) trigger 429 Too Many Requests
        $teleTarget = User::where('sub_role', 'tele_sales')->where('is_supervisor', false)->firstOrFail();
        $statuses = [];
        for ($i = 0; $i < 12; $i++) {
            $res = $this->withServerVariables(['REMOTE_ADDR' => '198.51.100.77'])
                ->postJson('/api/login', [
                    'email' => $teleTarget->email,
                    'password' => 'WrongPass!' . $i,
                ]);
            $statuses[] = $res->status();
        }
        $this->assertContains(429, $statuses);

        // 2. IDOR boundaries: regular non-supervisor blocked (403) while supervisor / manager / admin succeed
        $teleOther = User::where('sub_role', 'tele_sales')->where('is_supervisor', false)->where('id', '!=', $teleTarget->id)->firstOrFail();
        $teleSup = User::where('sub_role', 'tele_sales')->where('is_supervisor', true)->firstOrFail();
        $teleLead = Lead::where('tele_sales_id', $teleTarget->id)->where('current_stage', 'lead')->firstOrFail();

        Sanctum::actingAs($teleOther);
        $this->getJson("/api/telesales/leads/{$teleLead->id}")->assertStatus(403);
        $this->putJson("/api/telesales/leads/{$teleLead->id}", ['consumer_name' => 'IDOR Hijack'])->assertStatus(403);

        Sanctum::actingAs($teleSup);
        $this->getJson("/api/telesales/leads/{$teleLead->id}")->assertOk();

        // Sales Exec IDOR vs Exec Supervisor
        $exec1 = User::where('sub_role', 'sales_executive')->where('is_supervisor', false)->firstOrFail();
        $exec2 = User::where('sub_role', 'sales_executive')->where('is_supervisor', false)->where('id', '!=', $exec1->id)->firstOrFail();
        $execSup = User::where('sub_role', 'sales_executive')->where('is_supervisor', true)->firstOrFail();
        $visit1 = Lead::where('current_stage', 'visit_assigned')->where('sales_executive_id', $exec1->id)->firstOrFail();

        Sanctum::actingAs($exec2);
        $this->getJson("/api/executive/visits/{$visit1->id}")->assertStatus(403);

        Sanctum::actingAs($execSup);
        $this->getJson("/api/executive/visits/{$visit1->id}")->assertOk();

        // Installer IDOR vs Manager / Admin
        $inst1 = User::where('sub_role', 'installer')->firstOrFail();
        $inst2 = User::where('sub_role', 'installer')->where('id', '!=', $inst1->id)->firstOrFail();
        $manager = User::where('sub_role', 'manager')->firstOrFail();
        $admin = User::where('role', 'admin')->firstOrFail();
        $superAdmin = User::where('role', 'super_admin')->firstOrFail();
        $instProj = Project::where('current_stage', 'installers_onsite')->where('installer_id', $inst1->id)->firstOrFail();

        Sanctum::actingAs($inst2);
        $this->getJson("/api/installer/projects/{$instProj->id}")->assertStatus(403);

        Sanctum::actingAs($manager);
        $this->getJson("/api/manager/projects/{$instProj->id}")->assertOk();

        Sanctum::actingAs($admin);
        $this->getJson("/api/admin/projects/{$instProj->id}")->assertOk();

        Sanctum::actingAs($superAdmin);
        $this->getJson("/api/admin/projects/{$instProj->id}")->assertOk();

        // Documentator & Subsidy Team IDOR + NEVER leak whatsapp_location_link
        $doc1 = User::where('sub_role', 'documentator')->where('is_supervisor', false)->firstOrFail();
        $doc2 = User::where('sub_role', 'documentator')->where('is_supervisor', false)->where('id', '!=', $doc1->id)->firstOrFail();
        $docSup = User::where('sub_role', 'documentator')->where('is_supervisor', true)->firstOrFail();
        $docProj = Project::where('current_stage', 'documentation')->where('documentator_id', $doc1->id)->firstOrFail();

        Sanctum::actingAs($doc2);
        $this->getJson("/api/documentator/projects/{$docProj->id}")->assertStatus(403);

        Sanctum::actingAs($doc1);
        $docIndex = $this->getJson('/api/documentator/projects')->assertOk();
        $this->assertStringNotContainsString('whatsapp_location_link', $docIndex->getContent());
        $docShow = $this->getJson("/api/documentator/projects/{$docProj->id}")->assertOk();
        $this->assertStringNotContainsString('whatsapp_location_link', $docShow->getContent());

        Sanctum::actingAs($docSup);
        $docSupShow = $this->getJson("/api/documentator/projects/{$docProj->id}")->assertOk();
        $this->assertStringNotContainsString('whatsapp_location_link', $docSupShow->getContent());

        $sub1 = User::where('sub_role', 'subsidy_team')->where('is_supervisor', false)->firstOrFail();
        $sub2 = User::where('sub_role', 'subsidy_team')->where('is_supervisor', false)->where('id', '!=', $sub1->id)->firstOrFail();
        $subSup = User::where('sub_role', 'subsidy_team')->where('is_supervisor', true)->firstOrFail();
        $subProj = Project::where('current_stage', 'subsidy_processing')->where('subsidy_team_id', $sub1->id)->firstOrFail();

        Sanctum::actingAs($sub2);
        $this->getJson("/api/subsidy/projects/{$subProj->id}")->assertStatus(403);

        Sanctum::actingAs($sub1);
        $subIndex = $this->getJson('/api/subsidy/projects')->assertOk();
        $this->assertStringNotContainsString('whatsapp_location_link', $subIndex->getContent());
        $subShow = $this->getJson("/api/subsidy/projects/{$subProj->id}")->assertOk();
        $this->assertStringNotContainsString('whatsapp_location_link', $subShow->getContent());

        Sanctum::actingAs($subSup);
        $this->getJson("/api/subsidy/projects/{$subProj->id}")->assertOk();
    }

    public function test_concurrency_atomic_claim_inventory_deduction_duplicate_serial_and_3kw_boundary(): void
    {
        // 1. Website lead claiming race: regular tele_sales agent blocked (403); 2 Supervisors claim same lead -> 1 succeeds (200), 1 gets 409
        $unclaimed = Lead::where('source', 'website_form')
            ->whereNull('tele_sales_id')
            ->where('current_stage', 'lead')
            ->firstOrFail();

        $teleAgents = User::where('sub_role', 'tele_sales')->where('is_supervisor', false)->take(1)->get();
        Sanctum::actingAs($teleAgents[0]);
        $this->postJson("/api/telesales/website-data/{$unclaimed->id}/claim")->assertStatus(403);

        $teleSup1 = User::factory()->supervisor('tele_sales')->create();
        $teleSup2 = User::factory()->supervisor('tele_sales')->create();
        Sanctum::actingAs($teleSup1);
        $this->postJson("/api/telesales/website-data/{$unclaimed->id}/claim")->assertOk();

        Sanctum::actingAs($teleSup2);
        $this->postJson("/api/telesales/website-data/{$unclaimed->id}/claim")->assertStatus(409);

        // 2. Inventory deduction: 2 Managers issue the last remaining panels -> zero negative stock
        $panel = InventoryItem::where('category', 'solar_panel')->firstOrFail();
        $panel->update(['available_quantity' => 5]);

        $managers = User::where('sub_role', 'manager')->take(2)->get();
        $mgrProjects = Project::where('current_stage', 'manager_review')->take(2)->get();

        Sanctum::actingAs($managers[0]);
        $this->postJson("/api/manager/projects/{$mgrProjects[0]->id}/inventory-quantities", [
            'items' => [['inventory_item_id' => $panel->id, 'quantity_used' => 4]],
        ])->assertCreated();

        Sanctum::actingAs($managers[1]);
        $this->postJson("/api/manager/projects/{$mgrProjects[1]->id}/inventory-quantities", [
            'items' => [['inventory_item_id' => $panel->id, 'quantity_used' => 4]],
        ])->assertStatus(422);

        $this->assertSame(1, (int) $panel->fresh()->available_quantity);
        $this->assertGreaterThanOrEqual(0, (int) $panel->fresh()->available_quantity);

        // 3. Duplicate serial number scan across projects -> rejected with 422
        $panel->update(['available_quantity' => 100]);
        $existingSerial = DB::table('project_equipment_serials')->value('serial_number');
        $inst = User::where('sub_role', 'installer')->firstOrFail();
        $instProj = Project::where('current_stage', 'installers_onsite')->where('installer_id', $inst->id)->firstOrFail();

        Sanctum::actingAs($inst);
        $this->post("/api/installer/projects/{$instProj->id}/equipment-serials", [
            'inventory_item_id' => $panel->id,
            'equipment_type' => 'solar_panel',
            'serial_number' => strtolower((string) $existingSerial),
            'quantity_used' => 1,
            'equipment_photo' => UploadedFile::fake()->image('dup_serial.jpg', 600, 400),
            'latitude' => 28.6692,
            'longitude' => 77.4538,
        ], ['Accept' => 'application/json'])
            ->assertStatus(422)
            ->assertJsonValidationErrors('serial_number');

        // 4. Exact 3.00 kW vs 3.01 kW payment mode boundary check
        $res300 = $this->postJson('/api/public/inquiry', [
            'consumer_name' => 'Boundary 3.00 kW',
            'phone' => '9511113000',
            'address' => 'Ghaziabad',
            'pincode' => '201001',
            'capacity_kw' => 3.00,
            'connection_type' => 'residential',
        ])->assertCreated();
        $this->assertSame('post_connection', $res300->json('data.lead.payment_mode'));

        $res301 = $this->postJson('/api/public/inquiry', [
            'consumer_name' => 'Boundary 3.01 kW',
            'phone' => '9511113001',
            'address' => 'Ghaziabad',
            'pincode' => '201001',
            'capacity_kw' => 3.01,
            'connection_type' => 'residential',
        ])->assertCreated();
        $this->assertSame('pre_payment', $res301->json('data.lead.payment_mode'));
    }
}
