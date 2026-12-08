<?php

namespace Tests\Feature;

use App\Models\Lead;
use App\Models\Project;
use App\Models\ProjectSubsidyAndCollection;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class WorkflowEnhancementV4Test extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed();
    }

    public function test_search_and_filter_params_work_across_all_five_field_and_ops_teams(): void
    {
        $admin = User::where('role', 'admin')->firstOrFail();

        // Create two distinct leads/projects across pincodes & statuses for exact search + filter verification
        $leadA = Lead::create([
            'reference_no' => 'LD-SRCH-201301',
            'source' => 'tele_sales_call',
            'consumer_name' => 'Rajesh SearchAlpha',
            'phone' => '9911223344',
            'address' => 'Sector 62 Noida',
            'city' => 'Noida',
            'state' => 'UP',
            'pincode' => '201301',
            'capacity_kw' => 4.0,
            'connection_type' => 'residential',
            'payment_mode' => 'post_connection',
            'current_stage' => 'visit_assigned',
            'active_team' => 'sales_executive',
            'scheduled_visit_date' => '2026-12-10',
            'scheduled_visit_time' => '11:30 AM',
        ]);

        $leadB = Lead::create([
            'reference_no' => 'LD-SRCH-110001',
            'source' => 'tele_sales_call',
            'consumer_name' => 'Sunita OtherBeta',
            'phone' => '9988776655',
            'address' => 'Connaught Place',
            'city' => 'New Delhi',
            'state' => 'Delhi',
            'pincode' => '110001',
            'capacity_kw' => 3.0,
            'connection_type' => 'residential',
            'payment_mode' => 'post_connection',
            'current_stage' => 'visit_assigned',
            'active_team' => 'sales_executive',
            'scheduled_visit_date' => '2026-12-20',
            'scheduled_visit_time' => '03:00 PM',
        ]);

        $makeLeadForPin = fn (string $ref, string $phone) => Lead::create([
            'reference_no' => $ref,
            'source' => 'tele_sales_call',
            'consumer_name' => 'Rajesh SearchAlpha',
            'phone' => $phone,
            'address' => 'Sector 62 Noida',
            'city' => 'Noida',
            'state' => 'UP',
            'pincode' => '201301',
            'capacity_kw' => 4.0,
            'connection_type' => 'residential',
            'payment_mode' => 'post_connection',
            'current_stage' => 'manager_review',
            'active_team' => 'manager',
        ]);

        $projInstA = Project::create([
            'lead_id' => $makeLeadForPin('LD-INST-1', '9911223345')->id,
            'project_code' => 'ZTR-SEARCH-001',
            'current_stage' => 'installers_onsite',
            'status' => 'undergoing',
            'active_team' => 'installer',
        ]);

        $projDocA = Project::create([
            'lead_id' => $makeLeadForPin('LD-DOC-1', '9911223346')->id,
            'project_code' => 'ZTR-DOC-901',
            'current_stage' => 'documentation',
            'status' => 'undergoing',
            'active_team' => 'documentator',
        ]);

        $projSubA = Project::create([
            'lead_id' => $makeLeadForPin('LD-SUB-1', '9911223347')->id,
            'project_code' => 'ZTR-SUB-701',
            'current_stage' => 'subsidy_processing',
            'status' => 'undergoing',
            'active_team' => 'subsidy_team',
        ]);
        ProjectSubsidyAndCollection::create([
            'project_id' => $projSubA->id,
            'central_subsidy_status' => 'in_progress',
            'state_subsidy_status' => 'pending',
            'subsidy_status' => 'in_progress',
        ]);

        $projColA = Project::create([
            'lead_id' => $makeLeadForPin('LD-COL-1', '9911223348')->id,
            'project_code' => 'ZTR-COL-501',
            'current_stage' => 'subsidy_collection',
            'status' => 'undergoing',
            'active_team' => 'collection_team',
        ]);
        ProjectSubsidyAndCollection::create([
            'project_id' => $projColA->id,
            'central_subsidy_status' => 'disbursed',
            'state_subsidy_status' => 'disbursed',
            'subsidy_status' => 'disbursed',
            'collection_status' => 'pending',
        ]);

        Sanctum::actingAs($admin);

        // 1. Sales Executive: search + pincode + date range + scheduled_visit_time in payload
        $seRes = $this->getJson('/api/executive/visits?tab=assigned&search=SearchAlpha&pincode=201301&date_from=2026-12-09&date_to=2026-12-12')
            ->assertOk();
        $seVisits = collect($seRes->json('data.grouped_by_pincode'))->flatMap(fn ($g) => $g['visits'] ?? []);
        $this->assertTrue($seVisits->contains('id', $leadA->id));
        $this->assertFalse($seVisits->contains('id', $leadB->id));
        $this->assertSame('11:30 AM', $seVisits->firstWhere('id', $leadA->id)['scheduled_visit_time']);

        // 2. Installer: search + status filter
        $instRes = $this->getJson('/api/installer/projects?search=ZTR-SEARCH-001&pincode=201301&status=installers_onsite')
            ->assertOk();
        $instIds = collect($instRes->json('data.projects.data'))->pluck('id')->all();
        $this->assertContains($projInstA->id, $instIds);

        // 3. Documentator: search + status filter
        $docRes = $this->getJson('/api/documentator/projects?search=ZTR-DOC-901&status=documentation')
            ->assertOk();
        $docIds = collect($docRes->json('data.projects.data'))->pluck('id')->all();
        $this->assertContains($projDocA->id, $docIds);

        // 4. Subsidy: search + central_status & state_status filters
        $subRes = $this->getJson('/api/subsidy/projects?search=ZTR-SUB-701&central_status=in_progress&state_status=pending')
            ->assertOk();
        $subIds = collect($subRes->json('data.projects.data'))->pluck('id')->all();
        $this->assertContains($projSubA->id, $subIds);

        $subMismatch = $this->getJson('/api/subsidy/projects?search=ZTR-SUB-701&central_status=disbursed')
            ->assertOk();
        $this->assertNotContains($projSubA->id, collect($subMismatch->json('data.projects.data'))->pluck('id')->all());

        // 5. Collection: search + pincode + date range filter
        $colRes = $this->getJson('/api/collection/projects?search=ZTR-COL-501&pincode=201301&date_from=2026-12-01&date_to=2026-12-30')
            ->assertOk();
        $colIds = collect($colRes->json('data.projects.data'))->pluck('id')->all();
        $this->assertContains($projColA->id, $colIds);
    }

    public function test_scheduled_visit_time_saved_across_telesales_and_supervisor_assignment(): void
    {
        $teleAgent = User::where('email', 'telesales@ztrackenergy.com')->firstOrFail();
        $seSupervisor = User::factory()->supervisor('sales_executive')->create();
        $seMember = User::where('email', 'sales@ztrackenergy.com')->firstOrFail();

        $lead = Lead::create([
            'reference_no' => 'LD-TIME-1001',
            'source' => 'tele_sales_call',
            'consumer_name' => 'Amit Time Test',
            'phone' => '9811009988',
            'address' => 'Indirapuram',
            'pincode' => '201014',
            'capacity_kw' => 3.0,
            'connection_type' => 'residential',
            'payment_mode' => 'post_connection',
            'current_stage' => 'lead',
            'active_team' => 'tele_sales',
            'tele_sales_id' => $teleAgent->id,
        ]);

        Sanctum::actingAs($teleAgent);
        $this->postJson("/api/telesales/leads/{$lead->id}/follow-up", [
            'callback_date' => '2026-12-15',
            'scheduled_visit_time' => '10:45 AM',
            'reason' => 'need_time',
            'remarks' => 'Call in morning',
        ])->assertOk()->assertJsonPath('data.lead.scheduled_visit_time', '10:45 AM');

        $this->postJson("/api/telesales/leads/{$lead->id}/forward-to-sales", [
            'scheduled_visit_date' => '2026-12-16',
            'scheduled_visit_time' => '02:30 PM',
        ])->assertOk()
            ->assertJsonPath('data.lead.scheduled_visit_time', '02:30 PM');

        Sanctum::actingAs($seSupervisor);
        $this->postJson("/api/supervisor/leads/{$lead->id}/assign-member", [
            'member_id' => $seMember->id,
            'scheduled_visit_date' => '2026-12-17',
            'scheduled_visit_time' => '04:15 PM',
        ])->assertOk();

        $lead->refresh();
        $this->assertSame($seMember->id, (int) $lead->sales_executive_id);
        $this->assertSame('2026-12-17', $lead->scheduled_visit_date->format('Y-m-d'));
        $this->assertSame('04:15 PM', $lead->scheduled_visit_time);
    }

    public function test_installer_wiring_video_persists_gps_location_and_timestamp_watermark_metadata(): void
    {
        Storage::fake('r2');
        Http::fake([
            'nominatim.openstreetmap.org/*' => Http::response([
                'address' => [
                    'city' => 'Noida',
                    'state' => 'Uttar Pradesh',
                    'postcode' => '201301',
                ],
            ], 200),
        ]);

        $installer = User::where('sub_role', 'installer')->firstOrFail();
        $lead = Lead::create([
            'reference_no' => 'LD-WM-001',
            'source' => 'tele_sales_call',
            'consumer_name' => 'Watermark Test Consumer',
            'phone' => '9811223344',
            'address' => 'Sector 62 Noida',
            'pincode' => '201301',
            'capacity_kw' => 3.0,
            'connection_type' => 'residential',
            'payment_mode' => 'post_connection',
            'current_stage' => 'installers_onsite',
            'active_team' => 'installer',
        ]);
        $project = Project::create([
            'lead_id' => $lead->id,
            'installer_id' => $installer->id,
            'project_code' => 'ZTR-WM-001',
            'current_stage' => 'installers_onsite',
            'status' => 'undergoing',
            'active_team' => 'installer',
        ]);

        Sanctum::actingAs($installer);
        $res = $this->post("/api/installer/projects/{$project->id}/wiring-video", [
            'video' => UploadedFile::fake()->create('wiring_60s.mp4', 512, 'video/mp4'),
            'latitude' => 28.6289,
            'longitude' => 77.3649,
            'captured_at' => '2026-12-08T14:22:05+05:30',
            'captured_at_formatted' => '08 Dec 2026, 02:22 PM',
        ], ['Accept' => 'application/json'])->assertOk();

        $watermark = (string) $res->json('data.wiring_video_watermark_text');
        $this->assertStringContainsString('Noida', $watermark);
        $this->assertStringContainsString('201301', $watermark);
        $this->assertStringContainsString('Lat 28.6289', $watermark);
        $this->assertStringContainsString('08 Dec 2026, 02:22 PM', $watermark);
        $this->assertStringContainsString('Captured by Ztrack GPS Camera', $watermark);

        $this->assertDatabaseHas('projects', [
            'id' => $project->id,
            'wiring_video_watermark_text' => $watermark,
        ]);

        $showRes = $this->getJson("/api/installer/projects/{$project->id}")->assertOk();
        $this->assertSame($watermark, $showRes->json('data.wiring_video_watermark_text'));
    }

    public function test_non_supervisor_telesales_strictly_blocked_from_website_data_and_unassigned_leads(): void
    {
        $regularAgent = User::factory()->create([
            'role' => 'employee',
            'sub_role' => 'tele_sales',
            'is_supervisor' => false,
            'is_active' => true,
        ]);

        $unassignedWebsiteLead = Lead::create([
            'reference_no' => 'LD-WEB-STRICT-1',
            'source' => 'website_form',
            'consumer_name' => 'Secret Website Consumer',
            'phone' => '9812345678',
            'address' => 'Gurugram',
            'pincode' => '122001',
            'capacity_kw' => 5.0,
            'connection_type' => 'residential',
            'payment_mode' => 'post_connection',
            'current_stage' => 'lead',
            'active_team' => 'tele_sales',
            'tele_sales_id' => null,
        ]);

        Sanctum::actingAs($regularAgent);
        $this->getJson('/api/telesales/website-data')->assertStatus(403);
        $this->postJson("/api/telesales/website-data/{$unassignedWebsiteLead->id}/claim")->assertStatus(403);

        $leadsRes = $this->getJson('/api/telesales/leads?tab=current')->assertOk();
        $this->assertSame(0, (int) $leadsRes->json('data.counts.website_unclaimed'));
        $this->assertNotContains($unassignedWebsiteLead->id, collect($leadsRes->json('data.leads.data'))->pluck('id')->all());

        $this->actingAs($regularAgent);
        $this->get('/telesales/website-data')->assertStatus(403);
        $portalHtml = $this->get('/portal')->assertOk()->getContent();
        $this->assertStringNotContainsString("switchTab('telesales_website_data')", $portalHtml);
    }
}
