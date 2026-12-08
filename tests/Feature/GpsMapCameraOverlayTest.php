<?php

namespace Tests\Feature;

use App\Models\InventoryItem;
use App\Models\Lead;
use App\Models\Project;
use App\Models\ProjectEquipmentSerial;
use App\Models\ProjectInstallerProof;
use App\Models\ProjectKycDocument;
use App\Models\SiteVisit;
use App\Models\User;
use App\Services\R2MediaService;
use Database\Seeders\InventorySeeder;
use Database\Seeders\RolePermissionSeeder;
use Database\Seeders\UserSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class GpsMapCameraOverlayTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Cache::flush();
        Storage::fake('r2');
        $this->seed([
            RolePermissionSeeder::class,
            UserSeeder::class,
            InventorySeeder::class,
        ]);
    }

    public function test_stamp_and_upload_caches_nominatim_and_osm_tile_by_4_decimal_coords_and_falls_back_cleanly(): void
    {
        $im = imagecreatetruecolor(256, 256);
        imagefill($im, 0, 0, imagecolorallocate($im, 235, 240, 245));
        ob_start();
        imagepng($im);
        $tilePng = (string) ob_get_clean();

        Http::fake([
            'nominatim.openstreetmap.org/*' => fn () => Http::response([
                'display_name' => 'Sector 62, Noida, Gautam Buddha Nagar, Uttar Pradesh, 201309, India',
                'address' => [
                    'road' => 'Block B Road',
                    'suburb' => 'Sector 62',
                    'city' => 'Noida',
                    'state' => 'Uttar Pradesh',
                    'postcode' => '201309',
                    'country' => 'India',
                ],
            ], 200),
            'tile.openstreetmap.org/*' => fn () => Http::response($tilePng, 200, ['Content-Type' => 'image/png']),
        ]);

        $r2 = app(R2MediaService::class);

        $first = $r2->stampAndUpload(
            UploadedFile::fake()->image('roof1.jpg', 1280, 960),
            'test/roof',
            28.62501,
            77.36501,
            '2026-12-02T14:45:00+05:30'
        );

        $this->assertLessThanOrEqual(300, $first['size_kb']);
        $this->assertSame('Noida, Uttar Pradesh, India', $first['address_summary']);
        $this->assertStringContainsString('Sector 62', $first['full_address']);
        $this->assertStringContainsString('201309', $first['full_address']);
        $this->assertSame('https://maps.google.com/?q=28.625010,77.365010', $first['location_map_url']);
        $this->assertTrue(Cache::has('ztrack:geo:rev:28.6250:77.3650'));
        Storage::disk('r2')->assertExists($first['path']);

        // Second rooftop capture rounding to same 4-decimal coords (28.6250, 77.3650) uses cache (0 extra HTTP calls)
        $second = $r2->stampAndUpload(
            UploadedFile::fake()->image('roof2.jpg', 1280, 960),
            'test/roof',
            28.62504,
            77.36504,
            '2026-12-02T14:46:00+05:30'
        );

        $this->assertSame('Noida, Uttar Pradesh, India', $second['address_summary']);
        Http::assertSentCount(2);

        // Rate-limited / offline fallback still stamps clean vector card under 300 KB
        Http::fake(['*' => Http::response('', 429)]);
        $offline = $r2->stampAndUpload(
            UploadedFile::fake()->image('offline.jpg', 1000, 750),
            'test/offline',
            19.0760,
            72.8777,
            '2026-12-02T15:00:00+05:30'
        );

        $this->assertLessThanOrEqual(300, $offline['size_kb']);
        $this->assertSame('https://maps.google.com/?q=19.076000,72.877700', $offline['location_map_url']);
        Storage::disk('r2')->assertExists($offline['path']);
    }

    public function test_all_upload_endpoints_persist_location_map_url_and_instant_kyc_artifacts_reuse_cleanly(): void
    {
        $teleSales = User::where('sub_role', 'tele_sales')->firstOrFail();
        $salesExec = User::where('email', 'sales@ztrackenergy.com')->firstOrFail();
        $installer = User::where('sub_role', 'installer')->firstOrFail();
        $documentator = User::where('sub_role', 'documentator')->firstOrFail();
        $subsidyUser = User::where('sub_role', 'subsidy_team')->firstOrFail();
        $admin = User::where('role', 'admin')->firstOrFail();

        $teleSupervisor = User::create([
            'name' => 'GPS Tele Supervisor',
            'email' => 'tele.sup.gps@ztrack.test',
            'phone' => '9876500911',
            'password' => bcrypt('Ztrack@123'),
            'role' => 'employee',
            'sub_role' => 'tele_sales',
            'is_supervisor' => true,
            'is_active' => true,
        ]);
        $teleSupervisor->syncRoles(['tele_sales']);

        $execSupervisor = User::create([
            'name' => 'GPS Exec Supervisor',
            'email' => 'exec.sup.gps@ztrack.test',
            'phone' => '9876500912',
            'password' => bcrypt('Ztrack@123'),
            'role' => 'employee',
            'sub_role' => 'sales_executive',
            'is_supervisor' => true,
            'is_active' => true,
        ]);
        $execSupervisor->syncRoles(['sales_executive']);

        $leadId = $this->postJson('/api/public/inquiry', [
            'consumer_name' => 'GPS Card Consumer',
            'phone' => '9876509988',
            'address' => 'Plot 18, Sector 62, Noida',
            'pincode' => '201301',
            'capacity_kw' => 3.00,
            'connection_type' => 'residential',
        ])->assertCreated()->json('lead.id');

        Sanctum::actingAs($teleSupervisor);
        $this->postJson("/api/supervisor/leads/{$leadId}/assign-member", [
            'member_id' => $teleSales->id,
        ])->assertOk();

        Sanctum::actingAs($teleSales);
        $this->postJson("/api/telesales/leads/{$leadId}/forward-to-sales")
            ->assertOk()
            ->assertJsonPath('data.lead.sales_executive_id', null);

        Sanctum::actingAs($execSupervisor);
        $this->postJson("/api/supervisor/leads/{$leadId}/assign-member", [
            'member_id' => $salesExec->id,
            'scheduled_visit_date' => now()->toDateString(),
        ])->assertOk();

        // 1. Sales Executive Selfie stores location_map_url + stamped_at
        Sanctum::actingAs($salesExec);
        $selfieRes = $this->post("/api/executive/visits/{$leadId}/validate-selfie", [
            'selfie' => UploadedFile::fake()->image('selfie.jpg', 1200, 900),
            'latitude' => 28.6279,
            'longitude' => 77.3649,
            'captured_at' => '2026-12-02T14:45:00+05:30',
        ], ['Accept' => 'application/json'])->assertOk();

        $selfieRes->assertJsonPath('data.location_map_url', 'https://maps.google.com/?q=28.627900,77.364900');
        $this->assertDatabaseHas('site_visits', [
            'lead_id' => $leadId,
            'location_map_url' => 'https://maps.google.com/?q=28.627900,77.364900',
        ]);

        // 2. Step 1 Site Assessment
        $this->post("/api/executive/visits/{$leadId}/submit-assessment", [
            'roof_type' => 'rcc_flat',
            'latitude' => 28.6279,
            'longitude' => 77.3649,
            'captured_at' => '2026-12-02T14:46:00+05:30',
        ], ['Accept' => 'application/json'])->assertCreated();

        // 3. Instant Direct KYC artifact uploads:
        //    - Clean PII/Cheque docs (aadhaar_front/back, pan_front, cancelled_cheque_image) => NO GPS overlay / location_map_url
        //    - installation_site_image => GPS Map Camera overlay + location_map_url active
        foreach (['aadhaar_front', 'aadhaar_back', 'pan_front', 'cancelled_cheque_image'] as $cleanField) {
            $cleanRes = $this->post("/api/executive/visits/{$leadId}/upload-artifact", [
                'field' => $cleanField,
                'file' => UploadedFile::fake()->image("{$cleanField}.jpg", 900, 700),
            ], ['Accept' => 'application/json'])->assertOk();

            $cleanRes->assertJsonPath('data.geotagged', false);
            $cleanRes->assertJsonPath('data.location_map_url', null);
        }

        $siteRes = $this->post("/api/executive/visits/{$leadId}/upload-artifact", [
            'field' => 'installation_site_image',
            'file' => UploadedFile::fake()->image('installation_site_image.jpg', 900, 700),
            'latitude' => 28.6281,
            'longitude' => 77.3651,
            'captured_at' => '2026-12-02T14:47:00+05:30',
        ], ['Accept' => 'application/json'])->assertOk();

        $siteRes->assertJsonPath('data.geotagged', true);
        $siteRes->assertJsonPath('data.location_map_url', 'https://maps.google.com/?q=28.628100,77.365100');

        // Retake Aadhaar Front overwrites cleanly without prematurely completing Step 2 and stays non-geotagged
        $retakeRes = $this->post("/api/executive/visits/{$leadId}/upload-artifact", [
            'field' => 'aadhaar_front',
            'file' => UploadedFile::fake()->image('aadhaar_front_retake.jpg', 900, 700),
            'latitude' => 28.6282,
            'longitude' => 77.3652,
        ], ['Accept' => 'application/json'])->assertOk();
        $retakeRes->assertJsonPath('data.geotagged', false);
        $retakeRes->assertJsonPath('data.location_map_url', null);

        $this->getJson("/api/executive/visits/{$leadId}")
            ->assertOk()
            ->assertJsonPath('data.has_vendor_agreement', false)
            ->assertJsonPath('data.visit.location_map_url', 'https://maps.google.com/?q=28.627900,77.364900');

        // 4. Finalize Step 2 reusing pre-uploaded image slots + PDFs + signature
        $agreeRes = $this->post("/api/executive/visits/{$leadId}/submit-agreement", [
            'electricity_bill_pdf' => UploadedFile::fake()->create('bill.pdf', 120, 'application/pdf'),
            'vendor_customer_agreement_pdf' => UploadedFile::fake()->create('agreement.pdf', 150, 'application/pdf'),
            'consumer_signature_image' => UploadedFile::fake()->image('sig.png', 320, 140),
            'latitude' => 28.6281,
            'longitude' => 77.3651,
            'installer_id' => $installer->id,
        ], ['Accept' => 'application/json'])->assertCreated();

        $projectId = (int) $agreeRes->json('data.project.id');
        $this->assertDatabaseHas('project_kyc_documents', [
            'project_id' => $projectId,
            'location_map_url' => 'https://maps.google.com/?q=28.628100,77.365100',
        ]);

        // Manager assigns Installer before Installer uploads serial & proof photos
        $manager = User::where('sub_role', 'manager')->firstOrFail();
        $manager->update(['is_supervisor' => true]);
        Sanctum::actingAs($manager);
        $this->postJson("/api/manager/projects/{$projectId}/assign-installer", [
            'installer_id' => $installer->id,
        ])->assertOk();

        // 5. Installer Equipment Serial + Proof upload store location_map_url
        Sanctum::actingAs($installer);
        $panelSku = InventoryItem::where('category', 'solar_panel')->firstOrFail();

        $eqRes = $this->post("/api/installer/projects/{$projectId}/equipment-serials", [
            'inventory_item_id' => $panelSku->id,
            'equipment_type' => 'solar_panel',
            'serial_number' => 'GPS-PNL-0001',
            'quantity_used' => 1,
            'equipment_photo' => UploadedFile::fake()->image('eq.jpg', 1000, 800),
            'latitude' => 28.6285,
            'longitude' => 77.3655,
            'captured_at' => '2026-12-02T14:50:00+05:30',
        ], ['Accept' => 'application/json'])->assertCreated();

        $eqRes->assertJsonPath('data.location_map_url', 'https://maps.google.com/?q=28.628500,77.365500');
        $this->assertDatabaseHas('project_equipment_serials', [
            'project_id' => $projectId,
            'location_map_url' => 'https://maps.google.com/?q=28.628500,77.365500',
        ]);

        // Sales Executive uploads State & Central Subsidy Security Cheques cleanly (NO GPS overlay / NO lat-lng required)
        Sanctum::actingAs($salesExec);
        $chequeRes = $this->post("/api/executive/visits/{$leadId}/upload-artifact", [
            'field' => 'state_subsidy_security_cheque',
            'file' => UploadedFile::fake()->image('state_cheque.jpg', 1000, 800),
        ], ['Accept' => 'application/json'])->assertOk();
        $chequeRes->assertJsonPath('data.geotagged', false);
        $chequeRes->assertJsonPath('data.location_map_url', null);

        Sanctum::actingAs($installer);
        $proofRes = $this->post("/api/installer/projects/{$projectId}/proofs/clamp_tightness", [
            'photo' => UploadedFile::fake()->image('clamp.jpg', 1000, 800),
            'latitude' => 28.6286,
            'longitude' => 77.3656,
            'captured_at' => '2026-12-02T14:51:00+05:30',
        ], ['Accept' => 'application/json'])->assertOk();

        $proofRes->assertJsonPath('data.location_map_url', 'https://maps.google.com/?q=28.628600,77.365600');
        $this->assertDatabaseHas('project_installer_proofs', [
            'project_id' => $projectId,
            'proof_code' => 'clamp_tightness',
            'location_map_url' => 'https://maps.google.com/?q=28.628600,77.365600',
        ]);

        // 6. Documentator, Admin & Subsidy endpoints preserve clean cheques (null location_map_url) and geotagged site/installer photos
        Project::findOrFail($projectId)->update(['documentator_id' => $documentator->id]);
        Sanctum::actingAs($documentator);
        $this->getJson("/api/documentator/projects/{$projectId}")
            ->assertOk()
            ->assertJsonPath('data.project.security_cheques.state_subsidy_security_cheque.location_map_url', null)
            ->assertJsonPath('data.project.panel_serials.0.location_map_url', 'https://maps.google.com/?q=28.628500,77.365500')
            ->assertJsonPath('data.project.sales_executive_files.executive_selfie_map_url', 'https://maps.google.com/?q=28.627900,77.364900');

        Sanctum::actingAs($admin);
        $this->getJson("/api/admin/projects/{$projectId}")
            ->assertOk()
            ->assertJsonPath('data.media_summary.executive_selfie_map_url', 'https://maps.google.com/?q=28.627900,77.364900')
            ->assertJsonPath('data.media_summary.installer_proofs.0.location_map_url', 'https://maps.google.com/?q=28.628600,77.365600');

        $this->getJson('/api/admin/kyc-vault')
            ->assertOk()
            ->assertJsonPath('data.kyc_documents.data.0.location_map_url', 'https://maps.google.com/?q=28.628100,77.365100');

        // 7. Web Portal partials contain Open Location Link buttons
        $this->assertStringContainsString('Open Location Link', view('portal.partials.admin')->render());
        $this->assertStringContainsString('Open Location Link', view('portal.partials.operations')->render());
        $this->assertStringContainsString('Open Location Link', view('portal.partials.sales_executive')->render());
    }

    public function test_installer_upload_allows_missing_gps_and_resolves_loopback_fallback_urls(): void
    {
        $installer = User::where('sub_role', 'installer')->firstOrFail();
        $lead = Lead::create([
            'consumer_name' => 'Indoor GPS Lead',
            'phone' => '9876540011',
            'address' => 'Plot 12, Sector 63, Noida',
            'city' => 'Noida',
            'state' => 'Uttar Pradesh',
            'pincode' => '201301',
            'capacity_kw' => 3.0,
        ]);
        $project = Project::create([
            'lead_id' => $lead->id,
            'installer_id' => $installer->id,
            'current_stage' => 'installers_onsite',
            'active_team' => 'installer',
            'status' => 'upcoming',
        ]);

        Sanctum::actingAs($installer);

        // Missing latitude/longitude (e.g. indoor GPS warm-up) should default cleanly to 0.0
        $proofRes = $this->post("/api/installer/projects/{$project->id}/proofs/clamp_tightness", [
            'photo' => UploadedFile::fake()->image('indoor_clamp.jpg', 1000, 800),
        ], ['Accept' => 'application/json'])->assertOk();

        $proofRes->assertJsonPath('data.location_map_url', 'https://maps.google.com/?q=0.000000,0.000000');

        $panelSku = InventoryItem::where('category', 'solar_panel')->firstOrFail();
        $eqRes = $this->post("/api/installer/projects/{$project->id}/equipment-serials", [
            'inventory_item_id' => $panelSku->id,
            'equipment_type' => 'solar_panel',
            'serial_number' => 'INDOOR-GPS-001',
            'quantity_used' => 1,
            'equipment_photo' => UploadedFile::fake()->image('indoor_panel.jpg', 900, 700),
        ], ['Accept' => 'application/json'])->assertCreated();

        $eqRes->assertJsonPath('data.location_map_url', 'https://maps.google.com/?q=0.000000,0.000000');

        // Verify loopback local fallback rewriting preserves R2 HTTPS and rewrites 127.0.0.1 to APP_URL
        config(['app.url' => 'http://192.168.1.38:8085']);
        $r2 = app(R2MediaService::class);
        $this->assertSame(
            'https://media.ztrackenergy.com/projects/1/proofs/test.jpg',
            $r2->resolveReachableUrl('https://media.ztrackenergy.com/projects/1/proofs/test.jpg')
        );
        $this->assertSame(
            'http://192.168.1.38:8085/media-fallback/projects/1/proofs/test.jpg',
            $r2->resolveReachableUrl('http://127.0.0.1:8085/media-fallback/projects/1/proofs/test.jpg')
        );
    }

    public function test_device_capture_timestamp_and_formatted_string_are_preserved_across_uploads(): void
    {
        $salesExec = User::where('email', 'sales@ztrackenergy.com')->firstOrFail();
        $installer = User::where('sub_role', 'installer')->firstOrFail();
        $teleSales = User::where('sub_role', 'tele_sales')->firstOrFail();

        $teleSupervisor = User::create([
            'name' => 'TS Sup Timestamp',
            'email' => 'tele.sup.ts@ztrack.test',
            'phone' => '9876500921',
            'password' => bcrypt('Ztrack@123'),
            'role' => 'employee',
            'sub_role' => 'tele_sales',
            'is_supervisor' => true,
            'is_active' => true,
        ]);
        $teleSupervisor->syncRoles(['tele_sales']);

        $execSupervisor = User::create([
            'name' => 'Exec Sup Timestamp',
            'email' => 'exec.sup.ts@ztrack.test',
            'phone' => '9876500922',
            'password' => bcrypt('Ztrack@123'),
            'role' => 'employee',
            'sub_role' => 'sales_executive',
            'is_supervisor' => true,
            'is_active' => true,
        ]);
        $execSupervisor->syncRoles(['sales_executive']);

        $leadId = $this->postJson('/api/public/inquiry', [
            'consumer_name' => 'Time Stamp Consumer',
            'phone' => '9876501122',
            'address' => 'Wrong Saved Address, Old City',
            'pincode' => '110001',
            'capacity_kw' => 3.00,
            'connection_type' => 'residential',
        ])->assertCreated()->json('lead.id');

        Sanctum::actingAs($teleSupervisor);
        $this->postJson("/api/supervisor/leads/{$leadId}/assign-member", [
            'member_id' => $teleSales->id,
        ])->assertOk();

        Sanctum::actingAs($teleSales);
        $this->postJson("/api/telesales/leads/{$leadId}/forward-to-sales")
            ->assertOk();

        Sanctum::actingAs($execSupervisor);
        $this->postJson("/api/supervisor/leads/{$leadId}/assign-member", [
            'member_id' => $salesExec->id,
            'scheduled_visit_date' => now()->toDateString(),
        ])->assertOk();

        // Naive local timestamp without offset should be treated as device IST (not shifted +05:30 from UTC)
        $r2 = app(R2MediaService::class);
        $naiveResult = $r2->stampAndUpload(
            UploadedFile::fake()->image('naive.jpg', 800, 600),
            'test/time',
            28.6279,
            77.3649,
            '2026-12-03T13:35:00'
        );
        $this->assertSame('2026-12-03T13:35:00+05:30', $naiveResult['stamped_at']);

        // Offset-aware ISO + captured_at_formatted accepted cleanly by controller endpoints
        Sanctum::actingAs($salesExec);
        $selfieRes = $this->post("/api/executive/visits/{$leadId}/validate-selfie", [
            'selfie' => UploadedFile::fake()->image('selfie.jpg', 900, 700),
            'latitude' => 28.6279,
            'longitude' => 77.3649,
            'captured_at' => '2026-12-03T13:35:00.123456+05:30',
            'captured_at_formatted' => 'Thursday, 03/12/2026 01:35 PM GMT +05:30',
        ], ['Accept' => 'application/json'])->assertOk();
        $this->assertSame('2026-12-03T13:35:00+05:30', $selfieRes->json('data.stamped_at'));

        $project = Project::create([
            'lead_id' => $leadId,
            'installer_id' => $installer->id,
            'current_stage' => 'installers_onsite',
            'active_team' => 'installer',
            'status' => 'upcoming',
        ]);

        Sanctum::actingAs($installer);
        $proofRes = $this->post("/api/installer/projects/{$project->id}/proofs/clamp_tightness", [
            'photo' => UploadedFile::fake()->image('proof.jpg', 900, 700),
            'latitude' => 28.6279,
            'longitude' => 77.3649,
            'captured_at' => '2026-12-03T13:36:00.500+05:30',
            'captured_at_formatted' => 'Thursday, 03/12/2026 01:36 PM GMT +05:30',
        ], ['Accept' => 'application/json'])->assertOk();
        $this->assertSame('2026-12-03T13:36:00+05:30', $proofRes->json('data.stamped_at'));
    }

    public function test_clean_document_upload_strips_overlay_and_preserves_document_pixels(): void
    {
        // Create a solid bright-white document image (simulating MICR/PAN text near bottom edge)
        $tmpPath = tempnam(sys_get_temp_dir(), 'ztrack_clean_doc_') . '.jpg';
        $im = imagecreatetruecolor(1000, 600);
        $white = imagecolorallocate($im, 255, 255, 255);
        imagefill($im, 0, 0, $white);
        imagejpeg($im, $tmpPath, 95);

        $file = new UploadedFile($tmpPath, 'cheque.jpg', 'image/jpeg', null, true);
        $r2 = app(R2MediaService::class);

        $clean = $r2->uploadCleanDocument($file, 'test/clean_docs', null, 'Ztrack_Cancelled_Cheque_TEST.jpg');
        $this->assertFalse($clean['geotagged']);
        $this->assertNull($clean['location_map_url']);
        $this->assertNull($clean['stamp_text']);
        $this->assertNull($clean['latitude']);
        $this->assertNull($clean['longitude']);
        Storage::disk('r2')->assertExists($clean['path']);

        // Bottom region must remain bright white (no dark GPS card drawn over MICR/IFSC line)
        $storedBytes = Storage::disk('r2')->get($clean['path']);
        $decoded = imagecreatefromstring($storedBytes);
        $this->assertNotFalse($decoded);
        $rgb = imagecolorat($decoded, 500, imagesy($decoded) - 30);
        $r = ($rgb >> 16) & 0xFF;
        $g = ($rgb >> 8) & 0xFF;
        $b = $rgb & 0xFF;
        $this->assertGreaterThan(240, $r);
        $this->assertGreaterThan(240, $g);
        $this->assertGreaterThan(240, $b);

        // Contrast: geotagged photo on same white canvas MUST draw the dark GPS card at bottom
        $stamped = $r2->stampAndUpload(
            new UploadedFile($tmpPath, 'site.jpg', 'image/jpeg', null, true),
            'test/stamped_docs',
            28.6281,
            77.3651,
            '2026-12-03T13:36:00+05:30',
            null,
            null,
            null,
            'Ztrack_Site_Photo_TEST.jpg',
            true
        );
        $this->assertTrue($stamped['geotagged']);
        $this->assertSame('https://maps.google.com/?q=28.628100,77.365100', $stamped['location_map_url']);
        $stampedDecoded = imagecreatefromstring(Storage::disk('r2')->get($stamped['path']));
        $this->assertNotFalse($stampedDecoded);
        $sRgb = imagecolorat($stampedDecoded, 500, imagesy($stampedDecoded) - 40);
        $sr = ($sRgb >> 16) & 0xFF;
        $sg = ($sRgb >> 8) & 0xFF;
        $sb = $sRgb & 0xFF;
        $this->assertLessThan(80, $sr);
        $this->assertLessThan(80, $sg);
        $this->assertLessThan(100, $sb);

        @unlink($tmpPath);
    }
}
