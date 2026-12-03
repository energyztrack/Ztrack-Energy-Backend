<?php

namespace Tests\Feature;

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

        $leadCurrentId = $this->postJson('/api/public/inquiry', [
            'consumer_name' => 'Current Prospect A',
            'phone' => '9810000001',
            'address' => 'Sector 10, Noida',
            'pincode' => '201301',
            'capacity_kw' => 3.00,
        ])->assertCreated()->json('lead.id');

        $leadTeleFollowId = $this->postJson('/api/public/inquiry', [
            'consumer_name' => 'Tele FollowUp B',
            'phone' => '9810000002',
            'address' => 'Sector 20, Noida',
            'pincode' => '201301',
            'capacity_kw' => 3.50,
        ])->assertCreated()->json('lead.id');

        $leadExecFollowId = $this->postJson('/api/public/inquiry', [
            'consumer_name' => 'Exec FollowUp C',
            'phone' => '9810000003',
            'address' => 'Sector 30, Noida',
            'pincode' => '201301',
            'capacity_kw' => 4.00,
        ])->assertCreated()->json('lead.id');

        $leadExecActiveId = $this->postJson('/api/public/inquiry', [
            'consumer_name' => 'Exec Active D',
            'phone' => '9810000004',
            'address' => 'Sector 40, Noida',
            'pincode' => '201301',
            'capacity_kw' => 5.00,
        ])->assertCreated()->json('lead.id');

        Sanctum::actingAs($teleSales);

        // Assign C and D to Sales Executive
        $this->postJson("/api/telesales/leads/{$leadExecFollowId}/assign-visit", [
            'sales_executive_id' => $noidaExec->id,
            'scheduled_visit_date' => now()->toDateString(),
        ])->assertOk();
        $this->postJson("/api/telesales/leads/{$leadExecActiveId}/assign-visit", [
            'sales_executive_id' => $noidaExec->id,
            'scheduled_visit_date' => now()->toDateString(),
        ])->assertOk();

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

        // Tele-Sales re-assigns Lead C -> vanishes from Tele-Sales follow_up and returns to Sales Exec active list
        $this->postJson("/api/telesales/leads/{$leadExecFollowId}/assign-visit", [
            'sales_executive_id' => $noidaExec->id,
            'scheduled_visit_date' => now()->toDateString(),
        ])->assertOk();

        $tsFollowAfterReassign = $this->getJson('/api/telesales/leads?tab=follow_up')->assertOk();
        $this->assertSame([$leadTeleFollowId], collect($tsFollowAfterReassign->json('data.leads.data'))->pluck('id')->all());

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
            'connection_type' => 'domestic',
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

        // 21/21 uploaded, but missing 13-point final checklist verification MUST return 422
        $this->postJson("/api/installer/projects/{$project->id}/forward-to-documentation")
            ->assertStatus(422);

        $this->postJson("/api/installer/projects/{$project->id}/forward-to-documentation", [
            'checklist_items' => array_fill(0, 12, ['checked' => true]),
        ])->assertStatus(422);

        $this->assertDatabaseHas('projects', [
            'id' => $project->id,
            'current_stage' => 'installers_onsite',
            'active_team' => 'installer',
        ]);

        // Explicit forward WITH 13-point checklist succeeds, persists sign-off, vanishes from Installer queue, appears in Documentator queue
        $checklistPayload = array_map(
            fn (array $item) => $item + ['checked' => true],
            ProjectInstallerProof::FINAL_CHECKLIST_ITEMS
        );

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

        // Documentator forwards to Subsidy Team -> vanishes from Documentator active queue & enters Subsidy queue with tagged PDF
        $this->postJson("/api/documentator/projects/{$project->id}/forward-to-subsidy")
            ->assertOk()
            ->assertJsonPath('data.current_stage', 'subsidy_processing')
            ->assertJsonPath('data.active_team', 'subsidy_team');

        $this->getJson('/api/documentator/projects')
            ->assertOk()
            ->assertJsonCount(0, 'data.projects.data');

        Sanctum::actingAs($subsidyUser);
        $this->getJson('/api/subsidy/projects')
            ->assertOk()
            ->assertJsonPath(
                'data.projects.data.0.tagged_compliance_pdf.label',
                "[{$project->project_code}] Gate Verification Consumer — Compliance Document.pdf"
            );
    }
}
