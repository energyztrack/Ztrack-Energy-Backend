<?php

namespace Tests\Feature;

use App\Jobs\SendFcmPushJob;
use App\Models\AuditLog;
use App\Models\Lead;
use App\Models\User;
use Database\Seeders\RolePermissionSeeder;
use Database\Seeders\UserSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class WebsiteDataWorkspaceTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed([RolePermissionSeeder::class, UserSeeder::class]);
    }

    public function test_landing_page_saves_remark_as_unclaimed_website_lead_and_renders_remark_textarea(): void
    {
        $pageHtml = $this->get('/')->assertOk()->getContent();
        $this->assertStringContainsString('name="remark"', $pageHtml);
        $this->assertStringContainsString('Remark / Additional Notes', $pageHtml);

        $res = $this->postJson('/api/public/inquiry', [
            'consumer_name' => 'Aarav Sharma',
            'phone' => '9812340011',
            'address' => 'Civil Lines, Sambhal',
            'pincode' => '244302',
            'whatsapp_location_link' => 'https://maps.google.com/?q=28.58,78.57',
            'capacity_kw' => 3,
            'panel_capacity_wp' => 550,
            'connection_type' => 'residential',
            'remark' => 'Monthly bill Rs. 4500, RCC flat roof, call after 4 PM',
        ]);

        $res->assertCreated()
            ->assertJsonPath('status', true)
            ->assertJsonPath('data.lead.source', 'website_form')
            ->assertJsonPath('data.lead.current_stage', 'lead')
            ->assertJsonPath('data.lead.active_team', 'tele_sales')
            ->assertJsonPath('data.lead.tele_sales_id', null)
            ->assertJsonPath('data.lead.remark', 'Monthly bill Rs. 4500, RCC flat roof, call after 4 PM');

        $this->assertDatabaseHas('leads', [
            'id' => $res->json('data.lead.id'),
            'source' => 'website_form',
            'current_stage' => 'lead',
            'active_team' => 'tele_sales',
            'tele_sales_id' => null,
            'claimed_at' => null,
            'remark' => 'Monthly bill Rs. 4500, RCC flat roof, call after 4 PM',
        ]);
    }

    public function test_telesales_website_data_atomic_claim_lock_prevents_double_claiming_and_moves_lead_to_current_queue(): void
    {
        $agent1 = User::where('email', 'telesales@ztrackenergy.com')->firstOrFail();
        $agent2 = User::factory()->employee('tele_sales')->create([
            'name' => 'Priya Tele-Sales',
            'email' => 'priya.ts@ztrackenergy.com',
        ]);
        $supervisor = User::factory()->supervisor('tele_sales')->create([
            'name' => 'Tele Supervisor',
            'email' => 'ts.sup@ztrackenergy.com',
        ]);

        $websiteLead = Lead::create([
            'source' => 'website_form',
            'consumer_name' => 'Rohan Website Prospect',
            'phone' => '9876500099',
            'address' => 'Sector 62, Noida',
            'pincode' => '201301',
            'capacity_kw' => 3.0,
            'connection_type' => 'residential',
            'payment_mode' => 'post_connection',
            'current_stage' => 'lead',
            'active_team' => 'tele_sales',
            'tele_sales_id' => null,
            'remark' => 'Needs 3 kW with subsidy',
        ]);

        $directLead = Lead::create([
            'source' => 'tele_sales_call',
            'consumer_name' => 'Direct Call Only',
            'phone' => '9876500088',
            'address' => 'Noida',
            'pincode' => '201301',
            'capacity_kw' => 5.0,
            'connection_type' => 'rwa_society',
            'payment_mode' => 'pre_payment',
            'current_stage' => 'lead',
            'active_team' => 'tele_sales',
            'tele_sales_id' => $agent1->id,
        ]);

        // Non-supervisor Tele-Sales agents receive 403 Forbidden on Data from Website (strict supervisor-only rule)
        Sanctum::actingAs($agent1);
        $this->getJson('/api/telesales/website-data')->assertStatus(403);
        $this->postJson("/api/telesales/website-data/{$websiteLead->id}/claim")->assertStatus(403);

        // Agent 1's Current queue is strictly scoped to their assigned leads only (unassigned website lead excluded)
        $agent1OnlyQueue = $this->getJson('/api/telesales/leads?tab=current')->assertOk();
        $agent1OnlyIds = collect($agent1OnlyQueue->json('data.leads.data'))->pluck('id')->all();
        $this->assertContains($directLead->id, $agent1OnlyIds);
        $this->assertNotContains($websiteLead->id, $agent1OnlyIds);

        // Tele-Sales Supervisor sees website_form leads in Data from Website (not direct call leads)
        $supervisor2 = User::factory()->supervisor('tele_sales')->create([
            'name' => 'Rohan TS Supervisor 2',
            'email' => 'rohan.ts.sup2@ztrackenergy.com',
        ]);
        Sanctum::actingAs($supervisor);
        $poolRes = $this->getJson('/api/telesales/website-data')->assertOk();
        $poolIds = collect($poolRes->json('data.leads.data'))->pluck('id')->all();
        $this->assertContains($websiteLead->id, $poolIds);
        $this->assertNotContains($directLead->id, $poolIds);
        $this->assertSame('Needs 3 kW with subsidy', $poolRes->json('data.leads.data.0.remark'));
        $this->assertFalse((bool) $poolRes->json('data.leads.data.0.is_occupied'));

        // Supervisor 1 claims the lead atomically
        $claimRes = $this->postJson("/api/telesales/website-data/{$websiteLead->id}/claim")->assertOk();
        $claimRes->assertJsonPath('status', true)
            ->assertJsonPath('data.lead.tele_sales_id', $supervisor->id)
            ->assertJsonPath('data.lead.occupied_by_name', $supervisor->name)
            ->assertJsonPath('data.lead.is_occupied', true);

        $websiteLead->refresh();
        $this->assertSame($supervisor->id, (int) $websiteLead->tele_sales_id);
        $this->assertNotNull($websiteLead->claimed_at);

        // Second Supervisor tries to claim the exact same lead -> blocked with 409 Conflict
        Sanctum::actingAs($supervisor2);
        $conflictRes = $this->postJson("/api/telesales/website-data/{$websiteLead->id}/claim");
        $conflictRes->assertStatus(409)
            ->assertJsonPath('status', false)
            ->assertJsonPath('message', "Already occupied by {$supervisor->name}");

        // Supervisor assigns the website lead to Agent 1 via supervisor assignment endpoint
        Sanctum::actingAs($supervisor);
        $this->postJson("/api/supervisor/leads/{$websiteLead->id}/assign-member", [
            'member_id' => $agent1->id,
        ])->assertOk();

        Sanctum::actingAs($agent1);
        $myQueue = $this->getJson('/api/telesales/leads?tab=current')->assertOk();
        $this->assertContains($websiteLead->id, collect($myQueue->json('data.leads.data'))->pluck('id')->all());

        // Agent 2's Current queue must NOT contain Agent 1's assigned lead
        Sanctum::actingAs($agent2);
        $agent2Queue = $this->getJson('/api/telesales/leads?tab=current')->assertOk();
        $this->assertNotContains($websiteLead->id, collect($agent2Queue->json('data.leads.data'))->pluck('id')->all());

        // Supervisor still sees occupied status on Data from Website
        Sanctum::actingAs($supervisor);
        $supPool = $this->getJson('/api/telesales/website-data')->assertOk();
        $this->assertSame($agent1->name, $supPool->json('data.leads.data.0.occupied_by_name'));
        $this->assertTrue((bool) $supPool->json('data.leads.data.0.is_occupied'));
    }

    public function test_admin_website_data_filters_serial_range_slicing_and_xlsx_csv_export(): void
    {
        $admin = User::where('email', 'admin@ztrackenergy.com')->firstOrFail();
        $teleAgent = User::where('email', 'telesales@ztrackenergy.com')->firstOrFail();
        $salesExec = User::where('email', 'sales@ztrackenergy.com')->firstOrFail();

        // Non-admin / non-telesales role blocked
        Sanctum::actingAs($salesExec);
        $this->getJson('/api/telesales/website-data')->assertStatus(403);
        $this->getJson('/api/admin/website-data')->assertStatus(403);
        $this->getJson('/api/admin/website-data/export')->assertStatus(403);

        // Seed 12 website_form leads with deterministic timestamps
        for ($i = 1; $i <= 12; $i++) {
            $isOccupied = $i <= 4;
            $lead = Lead::create([
                'source' => 'website_form',
                'consumer_name' => sprintf('Web Consumer %02d', $i),
                'phone' => sprintf('98000000%02d', $i),
                'address' => "Address Line {$i}, Moradabad",
                'pincode' => $i <= 6 ? '244001' : '244302',
                'capacity_kw' => $i % 2 === 0 ? 5.0 : 3.0,
                'connection_type' => 'residential',
                'payment_mode' => $i % 2 === 0 ? 'pre_payment' : 'post_connection',
                'current_stage' => 'lead',
                'active_team' => 'tele_sales',
                'tele_sales_id' => $isOccupied ? $teleAgent->id : null,
                'claimed_at' => $isOccupied ? now() : null,
                'remark' => "Remark note #{$i}",
            ]);
            Lead::where('id', $lead->id)->update([
                'created_at' => now()->subMinutes(20 - $i),
                'updated_at' => now()->subMinutes(20 - $i),
            ]);
        }

        Sanctum::actingAs($admin);

        // Slice rows 1 to 10 (newest first -> Web Consumer 12 down to Web Consumer 03)
        $sliceRes = $this->getJson('/api/admin/website-data?from=1&to=10')->assertOk();
        $sliceData = $sliceRes->json('data.website_leads.data');
        $this->assertCount(10, $sliceData);
        $this->assertSame(1, $sliceData[0]['serial_no']);
        $this->assertSame('Web Consumer 12', $sliceData[0]['consumer_name']);
        $this->assertSame(10, $sliceData[9]['serial_no']);
        $this->assertSame('Web Consumer 03', $sliceData[9]['consumer_name']);
        $this->assertSame(12, $sliceRes->json('data.counts.total'));
        $this->assertSame(8, $sliceRes->json('data.counts.unclaimed'));
        $this->assertSame(4, $sliceRes->json('data.counts.occupied'));

        // Filter by occupied + tele_sales_id
        $occRes = $this->getJson("/api/admin/website-data?occupancy=occupied&tele_sales_id={$teleAgent->id}")->assertOk();
        $occData = $occRes->json('data.website_leads.data');
        $this->assertCount(4, $occData);
        $this->assertSame($teleAgent->name, $occData[0]['occupied_by_name']);

        // Invalid range (from > to) returns 422
        $this->getJson('/api/admin/website-data?from=10&to=2')->assertStatus(422);

        // Export Excel (.xlsx) for rows 1 to 10 -> verify valid ZIP/OOXML structure & exact rows
        $xlsxRes = $this->get('/api/admin/website-data/export?from=1&to=10');
        $xlsxRes->assertOk();
        $this->assertStringContainsString(
            'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
            (string) $xlsxRes->headers->get('Content-Type')
        );
        $binary = $xlsxRes->getContent();
        $this->assertSame("PK\x03\x04", substr($binary, 0, 4), 'Exported .xlsx must be a valid ZIP archive');

        $sheetXml = $this->extractZipEntry($binary, 'xl/worksheets/sheet1.xml');
        $this->assertNotNull($sheetXml);
        $this->assertStringContainsString('Serial No.', $sheetXml);
        $this->assertStringContainsString('Occupied By (Tele-Sales Name)', $sheetXml);
        $this->assertStringContainsString('Web Consumer 12', $sheetXml);
        $this->assertStringContainsString('Web Consumer 03', $sheetXml);
        $this->assertStringNotContainsString('Web Consumer 02', $sheetXml);
        $this->assertStringNotContainsString('Web Consumer 01', $sheetXml);

        // Export CSV with occupancy=occupied filter
        $csvRes = $this->get("/api/admin/website-data/export?format=csv&occupancy=occupied&tele_sales_id={$teleAgent->id}");
        $csvRes->assertOk();
        $csvContent = $csvRes->getContent();
        $this->assertStringContainsString('"Serial No.","Consumer Name",Phone,Address,Pincode', $csvContent);
        $this->assertStringContainsString('Web Consumer 04', $csvContent);
        $this->assertStringContainsString($teleAgent->name, $csvContent);
        $this->assertStringNotContainsString('Web Consumer 12', $csvContent);

        // Signed export URL works & rejects tampering
        $signedUrlRes = $this->getJson('/api/admin/website-data/export-url?from=1&to=5&format=csv')->assertOk();
        $signedPath = (string) $signedUrlRes->json('data.export_url');
        $this->assertStringStartsWith('/downloads/website-data-export', $signedPath);
        $this->get($signedPath)->assertOk();
        $this->get($signedPath . '&tampered=1')->assertStatus(403);
    }

    public function test_web_portal_website_data_routes_render_and_enforce_roles(): void
    {
        $admin = User::where('email', 'admin@ztrackenergy.com')->firstOrFail();
        $teleSales = User::where('email', 'telesales@ztrackenergy.com')->firstOrFail();
        $salesExec = User::where('email', 'sales@ztrackenergy.com')->firstOrFail();

        $teleSupervisor = User::factory()->supervisor('tele_sales')->create([
            'name' => 'Web Supervisor',
            'email' => 'web.ts.supervisor@ztrackenergy.com',
        ]);

        // Regular Tele-Sales agent blocked from Data from Website web route
        $this->actingAs($teleSales);
        $this->get('/telesales/website-data')->assertStatus(403);
        $this->get('/admin/website-data')->assertStatus(403);

        // Tele-Sales Supervisor allowed on Data from Website web route
        $this->actingAs($teleSupervisor);
        $this->get('/telesales/website-data')
            ->assertOk()
            ->assertSee('Data from Website')
            ->assertSee('Select / Claim Lead')
            ->assertSee('Select All Visible')
            ->assertSee('bulkAssignTsWebsiteLeads');
        $this->get('/admin/website-data')->assertStatus(403);

        $this->actingAs($admin);
        $this->get('/admin/website-data')
            ->assertOk()
            ->assertSee('Website Form Data')
            ->assertSee('Download Excel (.xlsx)');

        $this->actingAs($salesExec);
        $this->get('/telesales/website-data')->assertStatus(403);
        $this->get('/admin/website-data')->assertStatus(403);
    }

    public function test_telesales_supervisor_bulk_assign_is_atomic_logs_audit_and_sends_consolidated_notification(): void
    {
        Queue::fake([SendFcmPushJob::class]);

        $admin = User::where('email', 'admin@ztrackenergy.com')->firstOrFail();
        $superAdmin = User::where('role', 'super_admin')->firstOrFail();
        $agent = User::where('email', 'telesales@ztrackenergy.com')->firstOrFail();
        $agent->update(['fcm_token' => 'test-fcm-token-ts-agent']);

        $inactiveAgent = User::factory()->employee('tele_sales')->create([
            'is_active' => false,
        ]);
        $salesExec = User::where('email', 'sales@ztrackenergy.com')->firstOrFail();
        $seSupervisor = User::factory()->supervisor('sales_executive')->create();
        $teleSupervisor = User::factory()->supervisor('tele_sales')->create([
            'name' => 'Bulk TS Supervisor',
            'email' => 'bulk.ts.sup@ztrackenergy.com',
        ]);

        $lead1 = Lead::create([
            'source' => 'website_form',
            'consumer_name' => 'Bulk Lead One',
            'phone' => '9811001101',
            'address' => 'Sector 18, Noida',
            'pincode' => '201301',
            'capacity_kw' => 3.0,
            'connection_type' => 'residential',
            'current_stage' => 'lead',
            'active_team' => 'tele_sales',
            'tele_sales_id' => null,
        ]);
        $lead2 = Lead::create([
            'source' => 'website_form',
            'consumer_name' => 'Bulk Lead Two',
            'phone' => '9811001102',
            'address' => 'Sector 62, Noida',
            'pincode' => '201301',
            'capacity_kw' => 5.0,
            'connection_type' => 'commercial',
            'current_stage' => 'lead',
            'active_team' => 'tele_sales',
            'tele_sales_id' => null,
        ]);
        $lead3 = Lead::create([
            'source' => 'website_form',
            'consumer_name' => 'Bulk Lead Three',
            'phone' => '9811001103',
            'address' => 'Indirapuram',
            'pincode' => '201014',
            'capacity_kw' => 4.0,
            'connection_type' => 'residential',
            'current_stage' => 'lead',
            'active_team' => 'tele_sales',
            'tele_sales_id' => null,
        ]);

        // Regular Tele-Sales agent and other department supervisor are forbidden
        Sanctum::actingAs($agent);
        $this->postJson('/api/telesales/supervisor/bulk-assign', [
            'lead_ids' => [$lead1->id],
            'tele_sales_id' => $agent->id,
        ])->assertStatus(403);

        Sanctum::actingAs($seSupervisor);
        $this->postJson('/api/telesales/supervisor/bulk-assign', [
            'lead_ids' => [$lead1->id],
            'tele_sales_id' => $agent->id,
        ])->assertStatus(403);

        // Validation guards
        Sanctum::actingAs($teleSupervisor);
        $this->postJson('/api/telesales/supervisor/bulk-assign', [
            'lead_ids' => [],
            'tele_sales_id' => $agent->id,
        ])->assertStatus(422);

        $this->postJson('/api/telesales/supervisor/bulk-assign', [
            'lead_ids' => [$lead1->id],
            'tele_sales_id' => $inactiveAgent->id,
        ])->assertStatus(422);

        $this->postJson('/api/telesales/supervisor/bulk-assign', [
            'lead_ids' => [$lead1->id],
            'tele_sales_id' => $salesExec->id,
        ])->assertStatus(422);

        // Tele-Sales Supervisor bulk assigns 2 leads atomically
        $res = $this->postJson('/api/telesales/supervisor/bulk-assign', [
            'lead_ids' => [$lead1->id, $lead2->id],
            'tele_sales_id' => $agent->id,
        ])->assertOk()
            ->assertJsonPath('status', true)
            ->assertJsonPath('data.updated_count', 2)
            ->assertJsonPath('data.tele_sales_id', $agent->id)
            ->assertJsonPath('data.assigned_member.name', $agent->name);

        $this->assertEqualsCanonicalizing([$lead1->id, $lead2->id], $res->json('data.lead_ids'));

        foreach ([$lead1, $lead2] as $lead) {
            $lead->refresh();
            $this->assertSame($agent->id, (int) $lead->tele_sales_id);
            $this->assertNotNull($lead->claimed_at);
            $this->assertSame('lead', $lead->current_stage);
            $this->assertSame('tele_sales', $lead->active_team);
        }

        // Single consolidated in-app DB notification + single FCM job
        $notifications = $agent->notifications()->get();
        $this->assertCount(1, $notifications);
        $this->assertSame(
            '2 new website leads have been assigned to you by your Supervisor',
            $notifications->first()->data['body'] ?? null
        );
        Queue::assertPushed(SendFcmPushJob::class, 1);

        // Audit log recorded
        $audit = AuditLog::where('action', 'SUPERVISOR_BULK_ASSIGNED_WEBSITE_LEADS')->latest('id')->first();
        $this->assertNotNull($audit);
        $this->assertSame($teleSupervisor->id, (int) $audit->user_id);
        $this->assertSame(2, (int) ($audit->changes_json['updated_count'] ?? 0));

        // Admin and Super Admin are also authorized
        Sanctum::actingAs($admin);
        $this->postJson('/api/telesales/supervisor/bulk-assign', [
            'lead_ids' => [$lead3->id],
            'tele_sales_id' => $agent->id,
        ])->assertOk()->assertJsonPath('data.updated_count', 1);

        Sanctum::actingAs($superAdmin);
        $this->postJson('/api/telesales/supervisor/bulk-assign', [
            'lead_ids' => [$lead3->id],
            'tele_sales_id' => $agent->id,
        ])->assertOk()->assertJsonPath('data.updated_count', 1);
    }

    private function extractZipEntry(string $zipBinary, string $targetName): ?string
    {
        if (class_exists(\ZipArchive::class)) {
            $tmp = tempnam(sys_get_temp_dir(), 'ztrack_test_xlsx_');
            file_put_contents($tmp, $zipBinary);
            $zip = new \ZipArchive();
            $content = null;
            if ($zip->open($tmp) === true) {
                $content = $zip->getFromName($targetName) ?: null;
                $zip->close();
            }
            @unlink($tmp);

            return $content;
        }

        // Pure-PHP local-header scanner fallback when ext-zip is absent on CLI
        $offset = 0;
        $len = strlen($zipBinary);
        while ($offset + 30 <= $len) {
            if (substr($zipBinary, $offset, 4) !== "PK\x03\x04") {
                break;
            }
            $header = unpack('Vsig/vver/vflag/vmethod/vmtime/vmdate/Vcrc/Vcomp/Vunc/vnameLen/vextraLen', substr($zipBinary, $offset, 30));
            $name = substr($zipBinary, $offset + 30, $header['nameLen']);
            $dataStart = $offset + 30 + $header['nameLen'] + $header['extraLen'];
            $payload = substr($zipBinary, $dataStart, $header['comp']);
            if ($name === $targetName) {
                if ($header['method'] === 8 && function_exists('gzinflate')) {
                    return gzinflate($payload) ?: null;
                }

                return $payload;
            }
            $offset = $dataStart + $header['comp'];
        }

        return null;
    }
}
