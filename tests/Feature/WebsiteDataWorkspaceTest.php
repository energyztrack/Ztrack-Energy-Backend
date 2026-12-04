<?php

namespace Tests\Feature;

use App\Models\Lead;
use App\Models\User;
use Database\Seeders\RolePermissionSeeder;
use Database\Seeders\UserSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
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

        // Both agents see website_form leads in Data from Website (not direct call leads)
        Sanctum::actingAs($agent1);
        $poolRes = $this->getJson('/api/telesales/website-data')->assertOk();
        $poolIds = collect($poolRes->json('data.leads.data'))->pluck('id')->all();
        $this->assertContains($websiteLead->id, $poolIds);
        $this->assertNotContains($directLead->id, $poolIds);
        $this->assertSame('Needs 3 kW with subsidy', $poolRes->json('data.leads.data.0.remark'));
        $this->assertFalse((bool) $poolRes->json('data.leads.data.0.is_occupied'));

        // Agent 1 claims the lead atomically
        $claimRes = $this->postJson("/api/telesales/website-data/{$websiteLead->id}/claim")->assertOk();
        $claimRes->assertJsonPath('status', true)
            ->assertJsonPath('data.lead.tele_sales_id', $agent1->id)
            ->assertJsonPath('data.lead.occupied_by_name', $agent1->name)
            ->assertJsonPath('data.lead.is_occupied', true);

        $websiteLead->refresh();
        $this->assertSame($agent1->id, (int) $websiteLead->tele_sales_id);
        $this->assertNotNull($websiteLead->claimed_at);

        // Claimed lead is now immediately in Agent 1's Current / My Leads workspace (even with active supervisor!)
        $myQueue = $this->getJson('/api/telesales/leads?tab=current')->assertOk();
        $myIds = collect($myQueue->json('data.leads.data'))->pluck('id')->all();
        $this->assertContains($websiteLead->id, $myIds);

        // Agent 2 tries to claim the exact same lead -> blocked with 409 Conflict
        Sanctum::actingAs($agent2);
        $conflictRes = $this->postJson("/api/telesales/website-data/{$websiteLead->id}/claim");
        $conflictRes->assertStatus(409)
            ->assertJsonPath('status', false)
            ->assertJsonPath('message', "Already occupied by {$agent1->name}");

        // Agent 2's Current queue must NOT contain Agent 1's claimed lead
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

        $this->actingAs($teleSales);
        $this->get('/telesales/website-data')
            ->assertOk()
            ->assertSee('Data from Website')
            ->assertSee('Select / Claim Lead');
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
