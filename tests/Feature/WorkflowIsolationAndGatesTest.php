<?php

namespace Tests\Feature;

use App\Jobs\SendFcmPushJob;
use App\Models\Lead;
use App\Models\Project;
use App\Models\ProjectInstallerProof;
use App\Models\ProjectSubsidyAndCollection;
use App\Models\User;
use Database\Seeders\InventorySeeder;
use Database\Seeders\RolePermissionSeeder;
use Database\Seeders\UserSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class WorkflowIsolationAndGatesTest extends TestCase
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

    public function test_rule1_telesales_and_sales_executive_followup_list_isolation_and_sorting(): void
    {
        $teleSales = User::where('sub_role', 'tele_sales')->firstOrFail();
        $noidaExec = User::where('email', 'sales@ztrackenergy.com')->firstOrFail();
        $lucknowExec = User::where('email', 'sales.lko@ztrackenergy.com')->firstOrFail();

        $teleSupervisor = User::create([
            'name' => 'Rule1 Tele Supervisor',
            'email' => 'tele.sup.r1@ztrack.test',
            'phone' => '9810009901',
            'password' => bcrypt('Ztrack@123'),
            'role' => 'employee',
            'sub_role' => 'tele_sales',
            'is_supervisor' => true,
            'is_active' => true,
        ]);
        $teleSupervisor->syncRoles(['tele_sales']);

        $execSupervisor = User::create([
            'name' => 'Rule1 Exec Supervisor',
            'email' => 'exec.sup.r1@ztrack.test',
            'phone' => '9810009902',
            'password' => bcrypt('Ztrack@123'),
            'role' => 'employee',
            'sub_role' => 'sales_executive',
            'is_supervisor' => true,
            'is_active' => true,
        ]);
        $execSupervisor->syncRoles(['sales_executive']);

        $leadCurrentId = $this->postJson('/api/public/inquiry', [
            'consumer_name' => 'Current Prospect A',
            'phone' => '9810000001',
            'address' => 'Sector 10, Noida',
            'pincode' => '201301',
            'capacity_kw' => 3.00,
            'connection_type' => 'residential',
        ])->assertCreated()->json('lead.id');

        $leadTeleFollowId = $this->postJson('/api/public/inquiry', [
            'consumer_name' => 'Tele FollowUp B',
            'phone' => '9810000002',
            'address' => 'Sector 20, Noida',
            'pincode' => '201301',
            'capacity_kw' => 3.50,
            'connection_type' => 'residential',
        ])->assertCreated()->json('lead.id');

        $leadExecFollowId = $this->postJson('/api/public/inquiry', [
            'consumer_name' => 'Exec FollowUp C',
            'phone' => '9810000003',
            'address' => 'Sector 30, Noida',
            'pincode' => '201301',
            'capacity_kw' => 4.00,
            'connection_type' => 'residential',
        ])->assertCreated()->json('lead.id');

        $leadExecActiveId = $this->postJson('/api/public/inquiry', [
            'consumer_name' => 'Exec Active D',
            'phone' => '9810000004',
            'address' => 'Sector 40, Noida',
            'pincode' => '201301',
            'capacity_kw' => 5.00,
            'connection_type' => 'residential',
        ])->assertCreated()->json('lead.id');

        // Unassigned public leads are hidden from regular Tele-Sales until Tele-Sales Supervisor assigns them
        Sanctum::actingAs($teleSales);
        $this->getJson('/api/telesales/leads')->assertOk()->assertJsonCount(0, 'data.leads.data');

        Sanctum::actingAs($teleSupervisor);
        foreach ([$leadCurrentId, $leadTeleFollowId, $leadExecFollowId, $leadExecActiveId] as $lid) {
            $this->postJson("/api/supervisor/leads/{$lid}/assign-member", [
                'member_id' => $teleSales->id,
            ])->assertOk();
        }

        Sanctum::actingAs($teleSales);

        // Forward C and D to Sales Executive Supervisor (sales_executive_id = null), then Supervisor assigns Exec
        $this->postJson("/api/telesales/leads/{$leadExecFollowId}/forward-to-sales")
            ->assertOk()
            ->assertJsonPath('data.lead.sales_executive_id', null);
        $this->postJson("/api/telesales/leads/{$leadExecActiveId}/forward-to-sales")
            ->assertOk()
            ->assertJsonPath('data.lead.sales_executive_id', null);

        // Regular Sales Exec cannot see unassigned forwarded leads yet
        Sanctum::actingAs($noidaExec);
        $this->getJson('/api/executive/visits')->assertOk()->assertJsonCount(0, 'data.visits');

        Sanctum::actingAs($execSupervisor);
        foreach ([$leadExecFollowId, $leadExecActiveId] as $lid) {
            $this->postJson("/api/supervisor/leads/{$lid}/assign-member", [
                'member_id' => $noidaExec->id,
                'scheduled_visit_date' => now()->toDateString(),
            ])->assertOk();
        }

        Sanctum::actingAs($teleSales);

        // Tele-Sales marks B as follow-up (callback in +5 days) -> vanishes from Current list immediately
        $laterDate = now()->addDays(5)->toDateString();
        $this->postJson("/api/telesales/leads/{$leadTeleFollowId}/follow-up", [
            'callback_date' => $laterDate,
            'reason' => 'need_time',
            'remarks' => 'Call back after 5 days',
        ])->assertOk();

        // Tele-Sales Current/New list MUST ONLY contain Lead A
        foreach (['/api/telesales/leads', '/api/telesales/leads?tab=current', '/api/telesales/leads?tab=new'] as $url) {
            $res = $this->getJson($url)->assertOk();
            $ids = collect($res->json('data.leads.data'))->pluck('id')->all();
            $this->assertSame([$leadCurrentId], $ids, "Expected strict isolation on {$url}");
        }

        // Sales Exec uploads selfie on C (visit_outcome = pending), verifies both C & D are in active list, then marks C as follow-up (+2 days)
        Sanctum::actingAs($noidaExec);
        $this->post("/api/executive/visits/{$leadExecFollowId}/validate-selfie", [
            'selfie' => UploadedFile::fake()->image('selfie.jpg', 800, 600),
            'latitude' => 28.5800,
            'longitude' => 77.3300,
        ], ['Accept' => 'application/json'])->assertOk();

        $beforePostpone = $this->getJson('/api/executive/visits?tab=assigned')->assertOk();
        $beforeIds = collect($beforePostpone->json('data.visits'))->pluck('id')->sort()->values()->all();
        $this->assertEquals([$leadExecFollowId, $leadExecActiveId], $beforeIds);

        $soonerDate = now()->addDays(2)->toDateString();
        $this->postJson("/api/executive/visits/{$leadExecFollowId}/follow-up", [
            'callback_date' => $soonerDate,
            'reason' => 'price_concern',
            'remarks' => 'Postponed by exec for 2 days',
        ])->assertOk();

        // Lead C MUST immediately vanish from Sales Executive active list
        $afterPostpone = $this->getJson('/api/executive/visits')->assertOk();
        $afterIds = collect($afterPostpone->json('data.visits'))->pluck('id')->all();
        $this->assertSame([$leadExecActiveId], $afterIds);
        $this->assertDatabaseHas('leads', [
            'id' => $leadExecFollowId,
            'current_stage' => 'follow_up',
            'active_team' => 'tele_sales',
        ]);
        $this->assertDatabaseHas('site_visits', [
            'lead_id' => $leadExecFollowId,
            'visit_outcome' => 'postponed_follow_up',
        ]);

        // Sales Executive Follow-Ups History tab shows Lead C ONLY to the assigned executive
        $execHistory = $this->getJson('/api/executive/visits?tab=follow_up')->assertOk();
        $this->assertSame([$leadExecFollowId], collect($execHistory->json('data.visits'))->pluck('id')->all());

        Sanctum::actingAs($lucknowExec);
        $otherExecHistory = $this->getJson('/api/executive/visits?tab=follow_up')->assertOk();
        $this->assertSame([], collect($otherExecHistory->json('data.visits'))->pluck('id')->all());

        // Tele-Sales Follow-Up list shows C BEFORE B (next_follow_up_at ASC) and both have can_assign_visit = true
        Sanctum::actingAs($teleSales);
        $tsFollowUps = $this->getJson('/api/telesales/leads?tab=follow_up')->assertOk();
        $followUpRows = collect($tsFollowUps->json('data.leads.data'));
        $this->assertSame([$leadExecFollowId, $leadTeleFollowId], $followUpRows->pluck('id')->all());
        $this->assertTrue($followUpRows[0]['can_assign_visit']);
        $this->assertTrue($followUpRows[1]['can_assign_visit']);

        // Current list still strictly excludes both B and C
        $tsCurrent = $this->getJson('/api/telesales/leads?tab=current')->assertOk();
        $this->assertSame([$leadCurrentId], collect($tsCurrent->json('data.leads.data'))->pluck('id')->all());

        // Tele-Sales forwards Lead C back to Sales Exec Team -> vanishes from Tele-Sales follow_up; Supervisor assigns Exec
        $this->postJson("/api/telesales/leads/{$leadExecFollowId}/forward-to-sales")
            ->assertOk();

        $tsFollowAfterReassign = $this->getJson('/api/telesales/leads?tab=follow_up')->assertOk();
        $this->assertSame([$leadTeleFollowId], collect($tsFollowAfterReassign->json('data.leads.data'))->pluck('id')->all());

        Sanctum::actingAs($execSupervisor);
        $this->postJson("/api/supervisor/leads/{$leadExecFollowId}/assign-member", [
            'member_id' => $noidaExec->id,
            'scheduled_visit_date' => now()->toDateString(),
        ])->assertOk();

        Sanctum::actingAs($noidaExec);
        $execActiveAfterReassign = $this->getJson('/api/executive/visits?tab=assigned')->assertOk();
        $this->assertEqualsCanonicalizing(
            [$leadExecFollowId, $leadExecActiveId],
            collect($execActiveAfterReassign->json('data.visits'))->pluck('id')->all()
        );
    }

    public function test_rule2_and_rule3_installer_and_documentator_strict_forward_gates(): void
    {
        $installer = User::where('sub_role', 'installer')->firstOrFail();
        $documentator = User::where('sub_role', 'documentator')->firstOrFail();
        $subsidyUser = User::where('sub_role', 'subsidy_team')->firstOrFail();

        $lead = Lead::create([
            'source' => 'website_form',
            'consumer_name' => 'Gate Verification Consumer',
            'phone' => '9876512345',
            'address' => 'Plot 12, Sector 50, Noida',
            'state' => 'UP',
            'pincode' => '201301',
            'capacity_kw' => 4.00,
            'connection_type' => 'residential',
            'current_stage' => 'installers_onsite',
            'active_team' => 'installer',
        ]);

        $project = Project::create([
            'lead_id' => $lead->id,
            'installer_id' => $installer->id,
            'documentator_id' => $documentator->id,
            'subsidy_team_id' => $subsidyUser->id,
            'current_stage' => 'installers_onsite',
            'active_team' => 'installer',
            'status' => 'undergoing',
        ]);

        ProjectSubsidyAndCollection::create([
            'project_id' => $project->id,
            'central_subsidy_status' => 'not_processed',
            'state_subsidy_status' => 'not_processed',
        ]);

        Sanctum::actingAs($installer);

        // Upload 20 of 21 proofs
        $codes = ProjectInstallerProof::PROOF_CODES;
        $lastCode = array_pop($codes);
        foreach ($codes as $code) {
            $this->post("/api/installer/projects/{$project->id}/proofs/{$code}", [
                'photo' => UploadedFile::fake()->image("{$code}.jpg", 600, 400),
                'latitude' => 28.6100,
                'longitude' => 77.3600,
            ], ['Accept' => 'application/json'])->assertOk();
        }

        // Installer progress is 20/21 and forward-to-documentation MUST return 422
        $this->getJson("/api/installer/projects/{$project->id}")
            ->assertOk()
            ->assertJsonPath('data.uploaded_proofs_count', 20)
            ->assertJsonPath('data.total_required_proofs_count', 21)
            ->assertJsonPath('data.all_proofs_uploaded', false);

        $this->postJson("/api/installer/projects/{$project->id}/forward-to-documentation")
            ->assertStatus(422)
            ->assertJsonPath('uploaded_proofs_count', 20);

        $this->assertDatabaseHas('projects', [
            'id' => $project->id,
            'current_stage' => 'installers_onsite',
            'active_team' => 'installer',
        ]);

        // Upload 21st proof -> stays installers_onsite with 21/21 complete
        $this->post("/api/installer/projects/{$project->id}/proofs/{$lastCode}", [
            'photo' => UploadedFile::fake()->image("{$lastCode}.jpg", 600, 400),
            'latitude' => 28.6100,
            'longitude' => 77.3600,
        ], ['Accept' => 'application/json'])
            ->assertOk()
            ->assertJsonPath('data.uploaded_proofs_count', 21)
            ->assertJsonPath('data.total_required_proofs_count', 21)
            ->assertJsonPath('data.all_proofs_uploaded', true)
            ->assertJsonPath('data.auto_advanced_to_documentation', false);

        // 21/21 uploaded, but missing Wiring Connection Video OR 13-point final checklist MUST return 422
        $this->postJson("/api/installer/projects/{$project->id}/forward-to-documentation")
            ->assertStatus(422);

        $checklistPayload = array_map(
            fn (array $item) => $item + ['checked' => true],
            ProjectInstallerProof::FINAL_CHECKLIST_ITEMS
        );

        // 21/21 + 13/13 checklist WITHOUT wiring video -> STILL blocked 422
        $this->postJson("/api/installer/projects/{$project->id}/forward-to-documentation", [
            'checklist_verified' => true,
            'checklist_items' => $checklistPayload,
        ])->assertStatus(422)
            ->assertJsonPath('missing_wiring_video', true);

        // Upload 60s Wiring Connection Video (.mp4) to R2
        $mp4Header = "\x00\x00\x00\x18ftypisom\x00\x00\x02\x00isomiso2mp41";
        $this->post("/api/installer/projects/{$project->id}/wiring-video", [
            'video' => UploadedFile::fake()->createWithContent('wiring.mp4', $mp4Header . str_repeat("\x00", 512)),
            'latitude' => 28.6100,
            'longitude' => 77.3600,
            'captured_at' => '2026-12-04T11:00:00+05:30',
        ], ['Accept' => 'application/json'])->assertOk()
            ->assertJsonPath('data.has_wiring_video', true);

        // With 21/21 + wiring video, incomplete 12/13 checklist still fails 422
        $this->postJson("/api/installer/projects/{$project->id}/forward-to-documentation", [
            'checklist_items' => array_fill(0, 12, ['checked' => true]),
        ])->assertStatus(422);

        $this->assertDatabaseHas('projects', [
            'id' => $project->id,
            'current_stage' => 'installers_onsite',
            'active_team' => 'installer',
        ]);

        // Explicit forward WITH 21/21 + Wiring Video + 13-point checklist succeeds!
        $this->postJson("/api/installer/projects/{$project->id}/forward-to-documentation", [
            'checklist_verified' => true,
            'checklist_items' => $checklistPayload,
        ])
            ->assertOk()
            ->assertJsonPath('data.current_stage', 'documentation')
            ->assertJsonPath('data.active_team', 'documentator')
            ->assertJsonPath('data.installer_checklist.verified', true)
            ->assertJsonPath('data.installer_checklist.checked_count', 13);

        $this->assertNotNull($project->fresh()->installer_checklist_verified_at);

        $this->getJson('/api/installer/projects')
            ->assertOk()
            ->assertJsonCount(0, 'data.projects.data');

        // Unassigned documentation project is invisible to regular Documentator until Doc Supervisor assigns it
        $docSupervisor = User::create([
            'name' => 'Gate Doc Supervisor',
            'email' => 'doc.sup.gate@ztrack.test',
            'phone' => '9810009911',
            'password' => bcrypt('Ztrack@123'),
            'role' => 'employee',
            'sub_role' => 'documentator',
            'is_supervisor' => true,
            'is_active' => true,
        ]);
        $docSupervisor->syncRoles(['documentator']);

        $subSupervisor = User::create([
            'name' => 'Gate Sub Supervisor',
            'email' => 'sub.sup.gate@ztrack.test',
            'phone' => '9810009912',
            'password' => bcrypt('Ztrack@123'),
            'role' => 'employee',
            'sub_role' => 'subsidy_team',
            'is_supervisor' => true,
            'is_active' => true,
        ]);
        $subSupervisor->syncRoles(['subsidy_team']);

        Sanctum::actingAs($documentator);
        $this->getJson('/api/documentator/projects')->assertOk()->assertJsonCount(0, 'data.projects.data');
        $this->getJson("/api/documentator/projects/{$project->id}")->assertStatus(403);

        Sanctum::actingAs($docSupervisor);
        $this->postJson("/api/supervisor/projects/{$project->id}/assign-member", [
            'member_id' => $documentator->id,
        ])->assertOk();

        // Documentator sees project + verified 13-point sign-off, CANNOT forward before uploading PDF (422)
        Sanctum::actingAs($documentator);
        $this->getJson('/api/documentator/projects')
            ->assertOk()
            ->assertJsonPath('data.projects.data.0.id', $project->id)
            ->assertJsonPath('data.projects.data.0.installer_checklist.verified', true)
            ->assertJsonPath('data.projects.data.0.installer_checklist.checked_count', 13);

        $this->getJson("/api/documentator/projects/{$project->id}")
            ->assertOk()
            ->assertJsonPath('data.project.installer_checklist.verified', true)
            ->assertJsonPath('data.project.installer_checklist.checked_count', 13);

        $admin = User::where('role', 'super_admin')->firstOrFail();
        Sanctum::actingAs($admin);
        $this->getJson("/api/admin/projects/{$project->id}")
            ->assertOk()
            ->assertJsonPath('data.project.installer_checklist.verified', true)
            ->assertJsonPath('data.project.installer_checklist.checked_count', 13);

        Sanctum::actingAs($documentator);

        $this->postJson("/api/documentator/projects/{$project->id}/forward-to-subsidy")
            ->assertStatus(422);

        $this->assertDatabaseHas('projects', [
            'id' => $project->id,
            'current_stage' => 'documentation',
        ]);

        // Documentator uploads PDF via /upload-pdf -> stays in documentation with URL & filename
        $uploadRes = $this->post("/api/documentator/projects/{$project->id}/upload-pdf", [
            'documentator_compiled_pdf' => UploadedFile::fake()->create('gate_compliance_packet.pdf', 250, 'application/pdf'),
        ], ['Accept' => 'application/json'])
            ->assertOk();

        $this->assertNotEmpty($uploadRes->json('data.documentator_compiled_pdf_r2_url'));
        $this->assertDatabaseHas('projects', [
            'id' => $project->id,
            'current_stage' => 'documentation',
        ]);

        // Documentator forwards to Subsidy Team -> vanishes from Documentator active queue & lands on Subsidy Supervisor (subsidy_team_id = null)
        $this->postJson("/api/documentator/projects/{$project->id}/forward-to-subsidy")
            ->assertOk()
            ->assertJsonPath('data.current_stage', 'subsidy_processing')
            ->assertJsonPath('data.active_team', 'subsidy_team')
            ->assertJsonPath('data.project.subsidy_team_id', null);

        $this->getJson('/api/documentator/projects')
            ->assertOk()
            ->assertJsonCount(0, 'data.projects.data');

        Sanctum::actingAs($subsidyUser);
        $this->getJson('/api/subsidy/projects')->assertOk()->assertJsonCount(0, 'data.projects.data');

        Sanctum::actingAs($subSupervisor);
        $this->postJson("/api/supervisor/projects/{$project->id}/assign-member", [
            'member_id' => $subsidyUser->id,
        ])->assertOk();

        Sanctum::actingAs($subsidyUser);
        $this->getJson('/api/subsidy/projects')
            ->assertOk()
            ->assertJsonPath(
                'data.projects.data.0.tagged_compliance_pdf.label',
                "[{$project->project_code}] Gate Verification Consumer — Compliance Document.pdf"
            );
    }

    public function test_public_form_api_and_web_submit_route_directly_to_telesales_queue_with_supervisor_alerts(): void
    {
        Queue::fake();

        $teleAgent = User::where('sub_role', 'tele_sales')->firstOrFail();
        $teleSupervisor = User::factory()->supervisor('tele_sales')->create([
            'name' => 'Public Lead Tele Sup',
            'email' => 'tele.sup.pub@ztrack.test',
            'fcm_token' => 'fake-tele-sup-fcm-token-12345',
        ]);

        // 1. Public API submit (<= 3.00 kW => post_connection)
        $apiRes = $this->postJson('/api/public/inquiry', [
            'consumer_name' => 'Website API Consumer',
            'phone' => '9876501111',
            'address' => 'Plot 14, Sector 62, Noida',
            'pincode' => '201301',
            'whatsapp_location_link' => 'https://maps.google.com/?q=28.6279,77.3649',
            'capacity_kw' => 3.00,
            'panel_capacity_wp' => 550,
            'connection_type' => 'residential',
        ])->assertCreated()
            ->assertJsonPath('data.lead.source', 'website_form')
            ->assertJsonPath('data.lead.current_stage', 'lead')
            ->assertJsonPath('data.lead.active_team', 'tele_sales')
            ->assertJsonPath('data.lead.tele_sales_id', null)
            ->assertJsonPath('data.lead.payment_mode', 'post_connection');

        $apiLeadId = (int) $apiRes->json('data.lead.id');

        $this->assertDatabaseHas('leads', [
            'id' => $apiLeadId,
            'source' => 'website_form',
            'current_stage' => 'lead',
            'active_team' => 'tele_sales',
            'tele_sales_id' => null,
            'payment_mode' => 'post_connection',
            'panel_capacity_wp' => 550,
            'connection_type' => 'residential',
        ]);

        // 2. Web Form POST (/inquiry, > 3.00 kW => pre_payment)
        $webRes = $this->post('/inquiry', [
            'consumer_name' => 'Website Form Consumer',
            'phone' => '9876502222',
            'address' => 'C-19, Indirapuram, Ghaziabad',
            'pincode' => '201014',
            'whatsapp_location_link' => 'https://maps.google.com/?q=28.6415,77.3714',
            'capacity_kw' => 5.00,
            'panel_capacity_wp' => 580,
            'connection_type' => 'rwa_society',
        ]);
        $webRes->assertRedirect(route('public.inquiry'));
        $webRes->assertSessionHas('submitted_lead.source', 'website_form');
        $webRes->assertSessionHas('submitted_lead.payment_mode', 'pre_payment');

        $webLead = Lead::where('phone', '9876502222')->firstOrFail();
        $this->assertSame('website_form', $webLead->source);
        $this->assertSame('lead', $webLead->current_stage);
        $this->assertSame('tele_sales', $webLead->active_team);
        $this->assertNull($webLead->tele_sales_id);
        $this->assertSame('pre_payment', $webLead->payment_mode);

        // In-app + FCM push notification fired to Tele-Sales Supervisor
        $this->assertDatabaseHas('notifications', [
            'notifiable_id' => $teleSupervisor->id,
        ]);
        Queue::assertPushed(SendFcmPushJob::class, function (SendFcmPushJob $job) use ($teleSupervisor) {
            return $job->userId === $teleSupervisor->id;
        });

        // 3. Direct call lead created by Tele-Sales agent sits right next to website leads in Tele-Sales queue
        Sanctum::actingAs($teleAgent);
        $directLeadId = (int) $this->postJson('/api/telesales/leads', [
            'consumer_name' => 'Direct Call Consumer',
            'phone' => '9876503333',
            'address' => 'Sector 18, Noida',
            'pincode' => '201301',
            'capacity_kw' => 2.50,
            'connection_type' => 'residential',
        ])->assertCreated()->json('data.lead.id');

        // Tele-Sales Supervisor sees BOTH website_form leads AND direct_call lead in Current / New Leads
        Sanctum::actingAs($teleSupervisor);
        $supQueue = $this->getJson('/api/telesales/leads?tab=current')->assertOk();
        $supIds = collect($supQueue->json('data.leads.data'))->pluck('id')->all();
        $this->assertContains($apiLeadId, $supIds);
        $this->assertContains($webLead->id, $supIds);
        $this->assertContains($directLeadId, $supIds);

        // Supervisor assigns website lead to Tele-Sales agent -> agent sees both Website Inquiry and Direct Call together
        $this->postJson("/api/supervisor/leads/{$apiLeadId}/assign-member", [
            'member_id' => $teleAgent->id,
        ])->assertOk();

        Sanctum::actingAs($teleAgent);
        $agentQueue = $this->getJson('/api/telesales/leads?tab=current')->assertOk();
        $agentRows = collect($agentQueue->json('data.leads.data'))->keyBy('id');
        $this->assertTrue($agentRows->has($apiLeadId));
        $this->assertTrue($agentRows->has($directLeadId));
        $this->assertSame('website_form', $agentRows[$apiLeadId]['source']);
        $this->assertSame('tele_sales_call', $agentRows[$directLeadId]['source']);
    }
}
