<?php

namespace Tests\Feature;

use App\Models\Lead;
use App\Models\Project;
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

class WorkflowBugsFixTest extends TestCase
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

    public function test_bug2_sequential_sales_executive_form_gating_assessment_before_agreement(): void
    {
        $teleSales = User::where('sub_role', 'tele_sales')->firstOrFail();
        $salesExec = User::where('email', 'sales@ztrackenergy.com')->firstOrFail();
        $installer = User::where('sub_role', 'installer')->where('is_active', true)->firstOrFail();

        $leadId = $this->postJson('/api/public/inquiry', [
            'consumer_name' => 'Gated Flow Consumer',
            'phone' => '9871112233',
            'address' => 'Sector 75, Noida',
            'pincode' => '201301',
            'capacity_kw' => 3.00,
        ])->assertCreated()->json('lead.id');

        Sanctum::actingAs($teleSales);
        $this->postJson("/api/telesales/leads/{$leadId}/assign-visit", [
            'sales_executive_id' => $salesExec->id,
            'scheduled_visit_date' => now()->toDateString(),
        ])->assertOk();

        Sanctum::actingAs($salesExec);

        // Validate selfie first
        $this->post("/api/executive/visits/{$leadId}/validate-selfie", [
            'selfie' => UploadedFile::fake()->image('selfie.jpg', 900, 700),
            'latitude' => 28.5800,
            'longitude' => 77.3300,
        ], ['Accept' => 'application/json'])->assertOk();

        // Attempt Step 2 (Agreement) BEFORE Step 1 (Site Assessment) -> MUST be blocked with 422
        $agreementPayload = [
            'aadhaar_front' => UploadedFile::fake()->image('af.jpg', 600, 400),
            'aadhaar_back' => UploadedFile::fake()->image('ab.jpg', 600, 400),
            'pan_front' => UploadedFile::fake()->image('pf.jpg', 600, 400),
            'cancelled_cheque_image' => UploadedFile::fake()->image('cc.jpg', 600, 400),
            'electricity_bill_pdf' => UploadedFile::fake()->create('bill.pdf', 100, 'application/pdf'),
            'vendor_customer_agreement_pdf' => UploadedFile::fake()->create('agr.pdf', 100, 'application/pdf'),
            'installation_site_image' => UploadedFile::fake()->image('site.jpg', 800, 600),
            'consumer_signature_image' => UploadedFile::fake()->image('sig.png', 300, 120),
            'installer_id' => $installer->id,
        ];

        $this->post("/api/executive/visits/{$leadId}/submit-agreement", $agreementPayload, ['Accept' => 'application/json'])
            ->assertStatus(422);

        // Initial visit state before Step 1
        $this->getJson("/api/executive/visits/{$leadId}")
            ->assertOk()
            ->assertJsonPath('data.has_site_assessment', false)
            ->assertJsonPath('data.has_vendor_agreement', false);

        // Step 1: Submit Site Assessment ONLY
        $this->post("/api/executive/visits/{$leadId}/submit-assessment", [
            'roof_type' => 'rcc_flat',
            'no_of_floors' => 2,
            'project_capacity' => 3.00,
            'no_of_modules' => 6,
            'module_wp' => 550,
            'site_consumer_name' => 'Gated Flow Consumer',
            'site_phone' => '9871112233',
            'site_address' => 'Sector 75, Noida',
            'site_connection_type' => 'domestic',
        ], ['Accept' => 'application/json'])
            ->assertCreated()
            ->assertJsonPath('data.site_assessment_submitted', true)
            ->assertJsonPath('data.has_site_assessment', true)
            ->assertJsonPath('data.has_vendor_agreement', false);

        // Reload check: backend state shows Step 1 completed, Step 2 unlocked & pending
        $this->getJson("/api/executive/visits/{$leadId}")
            ->assertOk()
            ->assertJsonPath('data.has_site_assessment', true)
            ->assertJsonPath('data.has_vendor_agreement', false);

        $this->assertDatabaseMissing('projects', ['lead_id' => $leadId]);

        // Step 2: Now submit Vendor-Customer Agreement & KYC -> succeeds and creates project
        $this->post("/api/executive/visits/{$leadId}/submit-agreement", $agreementPayload, ['Accept' => 'application/json'])
            ->assertCreated()
            ->assertJsonPath('data.has_site_assessment', true)
            ->assertJsonPath('data.has_vendor_agreement', true)
            ->assertJsonPath('data.project.current_stage', 'installers_onsite');

        $this->assertDatabaseHas('projects', ['lead_id' => $leadId, 'current_stage' => 'installers_onsite']);
    }

    public function test_bug3_telesales_assign_visit_state_machine_and_followup_reversion(): void
    {
        $teleSales = User::where('sub_role', 'tele_sales')->firstOrFail();
        $salesExec = User::where('email', 'sales@ztrackenergy.com')->firstOrFail();
        $installer = User::where('sub_role', 'installer')->where('is_active', true)->firstOrFail();

        $leadId = $this->postJson('/api/public/inquiry', [
            'consumer_name' => 'State Machine Lead',
            'phone' => '9872223344',
            'address' => 'Sector 18, Noida',
            'pincode' => '201301',
            'capacity_kw' => 4.00,
        ])->assertCreated()->json('lead.id');

        Sanctum::actingAs($teleSales);

        // 1. New lead -> can_assign_visit is true
        $this->getJson("/api/telesales/leads/{$leadId}")
            ->assertOk()
            ->assertJsonPath('data.lead.can_assign_visit', true);

        // 2. Assign visit -> stage becomes visit_assigned, can_assign_visit becomes false
        $this->postJson("/api/telesales/leads/{$leadId}/assign-visit", [
            'sales_executive_id' => $salesExec->id,
            'scheduled_visit_date' => now()->toDateString(),
        ])->assertOk()->assertJsonPath('data.lead.can_assign_visit', false);

        // Duplicate assign-visit while active MUST be rejected with 422
        $this->postJson("/api/telesales/leads/{$leadId}/assign-visit", [
            'sales_executive_id' => $salesExec->id,
            'scheduled_visit_date' => now()->toDateString(),
        ])->assertStatus(422);

        // 3. Sales Executive postpones visit -> follow_up -> can_assign_visit becomes true again
        Sanctum::actingAs($salesExec);
        $this->postJson("/api/executive/visits/{$leadId}/follow-up", [
            'callback_date' => now()->addDay()->toDateString(),
            'reason' => 'need_time',
            'remarks' => 'Reschedule next week',
        ])->assertOk();

        Sanctum::actingAs($teleSales);
        $this->getJson("/api/telesales/leads/{$leadId}")
            ->assertOk()
            ->assertJsonPath('data.lead.current_stage', 'follow_up')
            ->assertJsonPath('data.lead.can_assign_visit', true);

        // 4. Re-assign visit -> can_assign_visit becomes false again
        $this->postJson("/api/telesales/leads/{$leadId}/assign-visit", [
            'sales_executive_id' => $salesExec->id,
            'scheduled_visit_date' => now()->toDateString(),
        ])->assertOk()->assertJsonPath('data.lead.can_assign_visit', false);

        // 5. Tele-Sales logs a follow-up directly -> tele_follow_up -> can_assign_visit becomes true again
        $this->postJson("/api/telesales/leads/{$leadId}/follow-up", [
            'callback_date' => now()->addDays(2)->toDateString(),
            'reason' => 'price_concern',
            'remarks' => 'Customer asked for revised quote',
        ])->assertOk()
            ->assertJsonPath('data.lead.current_stage', 'tele_follow_up')
            ->assertJsonPath('data.lead.can_assign_visit', true);
    }

    public function test_bug4_and_bug5_documentator_detail_and_subsidy_disbursed_collection_alert(): void
    {
        $docUser = User::where('sub_role', 'documentator')->firstOrFail();
        $subsidyUser = User::where('sub_role', 'subsidy_team')->firstOrFail();
        $collectionUser = User::where('sub_role', 'collection_team')->firstOrFail();
        $salesExec = User::where('email', 'sales@ztrackenergy.com')->firstOrFail();

        $lead = Lead::create([
            'source' => 'website_form',
            'consumer_name' => 'Aarti Kulkarni',
            'phone' => '9876501234',
            'address' => 'Plot 45, Sector 62, Noida',
            'city' => 'Noida',
            'state' => 'UP',
            'pincode' => '201301',
            'capacity_kw' => 3.00,
            'connection_type' => 'domestic',
            'current_stage' => 'documentation',
            'active_team' => 'documentator',
            'sales_executive_id' => $salesExec->id,
        ]);

        $project = Project::create([
            'lead_id' => $lead->id,
            'sales_executive_id' => $salesExec->id,
            'documentator_id' => $docUser->id,
            'subsidy_team_id' => $subsidyUser->id,
            'collection_team_id' => $collectionUser->id,
            'current_stage' => 'documentation',
            'active_team' => 'documentator',
            'status' => 'undergoing',
        ]);

        ProjectSubsidyAndCollection::create([
            'project_id' => $project->id,
            'central_subsidy_status' => 'not_processed',
            'state_subsidy_status' => 'not_processed',
            'central_expected_amount' => 78000,
            'state_expected_amount' => 30000,
        ]);

        // Bug 4: Documentator opens detail & uploads compiled PDF for that specific project
        Sanctum::actingAs($docUser);
        $this->getJson("/api/documentator/projects/{$project->id}")
            ->assertOk()
            ->assertJsonPath('data.project.id', $project->id)
            ->assertJsonPath('data.project.consumer_details.consumer_name', 'Aarti Kulkarni');

        $this->post("/api/documentator/projects/{$project->id}/submit-pdf", [
            'documentator_compiled_pdf' => UploadedFile::fake()->create('aarti_compiled.pdf', 200, 'application/pdf'),
        ], ['Accept' => 'application/json'])
            ->assertOk()
            ->assertJsonPath('data.project.current_stage', 'subsidy_processing');

        // Bug 5: Subsidy Team sees tagged PDF label
        Sanctum::actingAs($subsidyUser);
        $this->getJson('/api/subsidy/projects')
            ->assertOk()
            ->assertJsonPath('data.projects.data.0.tagged_compliance_pdf.label', "[{$project->project_code}] Aarti Kulkarni — Compliance Document.pdf");

        // Marking 'not_processed' or 'pending' or 'in_progress' MUST NOT trigger Collection Team alert
        $this->patchJson("/api/subsidy/projects/{$project->id}/update-status", [
            'central_subsidy_status' => 'pending',
            'state_subsidy_status' => 'in_progress',
        ])->assertOk()
            ->assertJsonPath('data.collection_alert_triggered', false)
            ->assertJsonPath('data.project.current_stage', 'subsidy_processing');

        $this->assertDatabaseMissing('notifications', ['notifiable_id' => $collectionUser->id]);

        // Marking 'disbursed' MUST transition to subsidy_collection & alert Collection Team with full consumer + disbursed details
        $this->patchJson("/api/subsidy/projects/{$project->id}/update-status", [
            'central_subsidy_status' => 'disbursed',
            'central_disbursed_amount' => 78000,
        ])->assertOk()
            ->assertJsonPath('data.collection_alert_triggered', true)
            ->assertJsonPath('data.project.current_stage', 'subsidy_collection')
            ->assertJsonPath('data.project.active_team', 'collection_team');

        $notif = $collectionUser->notifications()->latest()->first();
        $this->assertNotNull($notif);
        $this->assertSame('Aarti Kulkarni', $notif->data['data']['consumer_name']);
        $this->assertSame('9876501234', $notif->data['data']['consumer_phone']);
        $this->assertStringContainsString('Plot 45, Sector 62, Noida', $notif->data['data']['consumer_address']);
        $this->assertSame($project->project_code, $notif->data['data']['project_code']);
        $this->assertEquals(78000, $notif->data['data']['disbursed_amount']);

        // Collection Team sees alert card summary & closes project
        Sanctum::actingAs($collectionUser);
        $this->getJson('/api/collection/projects')
            ->assertOk()
            ->assertJsonPath('data.projects.data.0.collection_alert_summary.consumer_name', 'Aarti Kulkarni')
            ->assertJsonPath('data.projects.data.0.collection_alert_summary.phone', '9876501234')
            ->assertJsonPath('data.projects.data.0.collection_alert_summary.total_disbursed_amount', 78000);

        $this->patchJson("/api/collection/projects/{$project->id}/reconcile", [
            'central_received_amount' => 78000,
            'state_received_amount' => 0,
            'central_subsidy_status' => 'received',
            'state_subsidy_status' => 'in_progress',
        ])->assertOk()
            ->assertJsonPath('data.project.current_stage', 'closed')
            ->assertJsonPath('data.project.status', 'completed');
    }

    public function test_sales_exec_quotation_without_selfie_and_subsidy_reimbursed_notifies_all_unassigned_collectors(): void
    {
        \Illuminate\Support\Facades\Queue::fake();

        $salesExec = User::where('email', 'sales@ztrackenergy.com')->firstOrFail();
        $subsidyUser = User::where('sub_role', 'subsidy_team')->firstOrFail();
        $collector1 = User::where('sub_role', 'collection_team')->firstOrFail();
        $collector1->update(['fcm_token' => 'collector-token-1']);

        $collector2 = User::create([
            'name' => 'Second Collector',
            'email' => 'collection2@ztrackenergy.com',
            'phone' => '9876543999',
            'password' => bcrypt('Ztrack@123'),
            'role' => 'employee',
            'sub_role' => 'collection_team',
            'is_active' => true,
            'fcm_token' => 'collector-token-2',
        ]);
        $collector2->syncRoles(['collection_team']);

        $lead = Lead::create([
            'source' => 'tele_sales_call',
            'consumer_name' => 'Reimbursed Flow Consumer',
            'phone' => '9812345670',
            'ca_number' => 'CA-ZPL-4455',
            'address' => '22 Green Park, Noida',
            'city' => 'Noida',
            'state' => 'UP',
            'pincode' => '201301',
            'whatsapp_location_link' => 'https://maps.google.com/?q=28.5700,77.3200',
            'capacity_kw' => 3.00,
            'current_stage' => 'visit_assigned',
            'active_team' => 'sales_executive',
            'sales_executive_id' => $salesExec->id,
        ]);

        // 1. Sales Executive can generate quotation even before uploading GPS selfie, with null optional params
        Sanctum::actingAs($salesExec);
        $quoteRes = $this->postJson("/api/executive/visits/{$lead->id}/quotation", [
            'rate' => 54000,
            'no_of_modules' => null,
            'panel_capacity_wp' => null,
            'inverter_capacity' => null,
        ])->assertCreated()
            ->assertJsonPath('status', true);

        $this->assertNotEmpty($quoteRes->json('data.quote_number'));
        $this->assertNotEmpty($quoteRes->json('data.pdf_r2_url'));
        $this->assertNotEmpty($quoteRes->json('data.download_url'));
        $this->assertNotEmpty($quoteRes->json('data.whatsapp_share_url'));
        $this->assertDatabaseHas('quotations', [
            'lead_id' => $lead->id,
            'generated_stage' => 'on_site_executive',
            'no_of_modules' => 6,
            'panel_capacity_wp' => 550,
            'inverter_capacity' => '3 kW',
        ]);

        // 2. Unassigned project marked 'subsidy_reimbursed' transitions to subsidy_collection and notifies ALL active collection_team members
        $project = Project::create([
            'lead_id' => $lead->id,
            'sales_executive_id' => $salesExec->id,
            'subsidy_team_id' => $subsidyUser->id,
            'collection_team_id' => null,
            'current_stage' => 'subsidy_processing',
            'active_team' => 'subsidy_team',
            'status' => 'undergoing',
        ]);

        ProjectSubsidyAndCollection::create([
            'project_id' => $project->id,
            'central_subsidy_status' => 'pending',
            'state_subsidy_status' => 'pending',
            'central_expected_amount' => 78000,
            'state_expected_amount' => 30000,
        ]);

        Sanctum::actingAs($subsidyUser);
        $subRes = $this->patchJson("/api/subsidy/projects/{$project->id}/update-status", [
            'central_subsidy_status' => 'subsidy_reimbursed',
            'central_disbursed_amount' => 78000,
        ])->assertOk()
            ->assertJsonPath('data.subsidy.central_subsidy_status', 'subsidy_reimbursed')
            ->assertJsonPath('data.collection_alert_triggered', true)
            ->assertJsonPath('data.project.current_stage', 'subsidy_collection')
            ->assertJsonPath('data.project.active_team', 'collection_team');

        $this->assertArrayNotHasKey('whatsapp_location_link', $subRes->json('data.project.lead'));

        // Both active collectors received in-app notifications + queued FCM Push Job
        $this->assertDatabaseHas('notifications', ['notifiable_id' => $collector1->id]);
        $this->assertDatabaseHas('notifications', ['notifiable_id' => $collector2->id]);
        \Illuminate\Support\Facades\Queue::assertPushed(\App\Jobs\SendFcmPushJob::class, fn ($job) => $job->userId === $collector1->id);
        \Illuminate\Support\Facades\Queue::assertPushed(\App\Jobs\SendFcmPushJob::class, fn ($job) => $job->userId === $collector2->id);

        // CollectionProjectResource explicitly includes whatsapp_location_link, ca_number, pincode, and reimbursed amounts
        Sanctum::actingAs($collector2);
        $this->getJson('/api/collection/projects')
            ->assertOk()
            ->assertJsonPath('data.projects.data.0.whatsapp_location_link', 'https://maps.google.com/?q=28.5700,77.3200')
            ->assertJsonPath('data.projects.data.0.ca_number', 'CA-ZPL-4455')
            ->assertJsonPath('data.projects.data.0.collection_alert_summary.whatsapp_location_link', 'https://maps.google.com/?q=28.5700,77.3200')
            ->assertJsonPath('data.projects.data.0.collection_alert_summary.pincode', '201301')
            ->assertJsonPath('data.projects.data.0.collection_alert_summary.total_reimbursed_amount', 78000);
    }
}
