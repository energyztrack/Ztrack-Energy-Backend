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
            'connection_type' => 'residential',
        ])->assertCreated()->json('lead.id');

        $teleSupervisor = User::create([
            'name' => 'Bug2 Tele Supervisor',
            'email' => 'tele.sup.bug2@ztrack.test',
            'phone' => '9871110001',
            'password' => bcrypt('Ztrack@123'),
            'role' => 'employee',
            'sub_role' => 'tele_sales',
            'is_supervisor' => true,
            'is_active' => true,
        ]);
        $teleSupervisor->syncRoles(['tele_sales']);

        $execSupervisor = User::create([
            'name' => 'Bug2 Exec Supervisor',
            'email' => 'exec.sup.bug2@ztrack.test',
            'phone' => '9871110002',
            'password' => bcrypt('Ztrack@123'),
            'role' => 'employee',
            'sub_role' => 'sales_executive',
            'is_supervisor' => true,
            'is_active' => true,
        ]);
        $execSupervisor->syncRoles(['sales_executive']);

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
            'site_connection_type' => 'residential',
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

        // Step 2: Now submit Vendor-Customer Agreement & KYC -> succeeds and creates project at manager_review
        $agreeRes = $this->post("/api/executive/visits/{$leadId}/submit-agreement", $agreementPayload, ['Accept' => 'application/json'])
            ->assertCreated()
            ->assertJsonPath('data.has_site_assessment', true)
            ->assertJsonPath('data.has_vendor_agreement', true)
            ->assertJsonPath('data.project.current_stage', 'manager_review')
            ->assertJsonPath('data.project.active_team', 'manager');

        $this->assertDatabaseHas('projects', [
            'lead_id' => $leadId,
            'current_stage' => 'manager_review',
            'active_team' => 'manager',
        ]);

        $projectId = (int) $agreeRes->json('data.project.id');
        $manager = User::where('sub_role', 'manager')->firstOrFail();
        $manager->update(['is_supervisor' => true]);
        Sanctum::actingAs($manager);
        $this->postJson("/api/manager/projects/{$projectId}/assign-installer", [
            'installer_id' => $installer->id,
        ])
            ->assertOk()
            ->assertJsonPath('data.project.current_stage', 'installers_onsite');

        $this->assertDatabaseHas('projects', ['lead_id' => $leadId, 'current_stage' => 'installers_onsite']);
    }

    public function test_bug3_telesales_assign_visit_state_machine_and_followup_reversion(): void
    {
        $teleSales = User::where('sub_role', 'tele_sales')->firstOrFail();
        $salesExec = User::where('email', 'sales@ztrackenergy.com')->firstOrFail();
        $installer = User::where('sub_role', 'installer')->where('is_active', true)->firstOrFail();

        $teleSupervisor = User::create([
            'name' => 'Bug3 Tele Supervisor',
            'email' => 'tele.sup.bug3@ztrack.test',
            'phone' => '9872220001',
            'password' => bcrypt('Ztrack@123'),
            'role' => 'employee',
            'sub_role' => 'tele_sales',
            'is_supervisor' => true,
            'is_active' => true,
        ]);
        $teleSupervisor->syncRoles(['tele_sales']);

        $execSupervisor = User::create([
            'name' => 'Bug3 Exec Supervisor',
            'email' => 'exec.sup.bug3@ztrack.test',
            'phone' => '9872220002',
            'password' => bcrypt('Ztrack@123'),
            'role' => 'employee',
            'sub_role' => 'sales_executive',
            'is_supervisor' => true,
            'is_active' => true,
        ]);
        $execSupervisor->syncRoles(['sales_executive']);

        $leadId = $this->postJson('/api/public/inquiry', [
            'consumer_name' => 'State Machine Lead',
            'phone' => '9872223344',
            'address' => 'Sector 18, Noida',
            'pincode' => '201301',
            'capacity_kw' => 4.00,
            'connection_type' => 'residential',
        ])->assertCreated()->json('lead.id');

        Sanctum::actingAs($teleSupervisor);
        $this->postJson("/api/supervisor/leads/{$leadId}/assign-member", [
            'member_id' => $teleSales->id,
        ])->assertOk();

        Sanctum::actingAs($teleSales);

        // 1. New lead -> can_assign_visit is true
        $this->getJson("/api/telesales/leads/{$leadId}")
            ->assertOk()
            ->assertJsonPath('data.lead.can_assign_visit', true);

        // 2. Forward to Sales Exec Team -> stage becomes visit_assigned, sales_executive_id = null, can_assign_visit becomes false
        $this->postJson("/api/telesales/leads/{$leadId}/forward-to-sales")
            ->assertOk()
            ->assertJsonPath('data.lead.sales_executive_id', null)
            ->assertJsonPath('data.lead.can_assign_visit', false);

        // Duplicate forward while active MUST be rejected with 422
        $this->postJson("/api/telesales/leads/{$leadId}/forward-to-sales")
            ->assertStatus(422);

        // Sales Exec Supervisor assigns visit to $salesExec with date
        Sanctum::actingAs($execSupervisor);
        $this->postJson("/api/supervisor/leads/{$leadId}/assign-member", [
            'member_id' => $salesExec->id,
            'scheduled_visit_date' => now()->toDateString(),
        ])->assertOk();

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

        // 4. Re-forward -> can_assign_visit becomes false again
        $this->postJson("/api/telesales/leads/{$leadId}/forward-to-sales")
            ->assertOk()
            ->assertJsonPath('data.lead.can_assign_visit', false);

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
            'connection_type' => 'residential',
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

        $subSupervisor = User::create([
            'name' => 'Bug5 Sub Supervisor',
            'email' => 'sub.sup.bug5@ztrack.test',
            'phone' => '9873330001',
            'password' => bcrypt('Ztrack@123'),
            'role' => 'employee',
            'sub_role' => 'subsidy_team',
            'is_supervisor' => true,
            'is_active' => true,
        ]);
        $subSupervisor->syncRoles(['subsidy_team']);

        $colSupervisor = User::create([
            'name' => 'Bug5 Col Supervisor',
            'email' => 'col.sup.bug5@ztrack.test',
            'phone' => '9873330002',
            'password' => bcrypt('Ztrack@123'),
            'role' => 'employee',
            'sub_role' => 'collection_team',
            'is_supervisor' => true,
            'is_active' => true,
        ]);
        $colSupervisor->syncRoles(['collection_team']);

        $this->post("/api/documentator/projects/{$project->id}/submit-pdf", [
            'documentator_compiled_pdf' => UploadedFile::fake()->create('aarti_compiled.pdf', 200, 'application/pdf'),
        ], ['Accept' => 'application/json'])
            ->assertOk()
            ->assertJsonPath('data.project.current_stage', 'subsidy_processing')
            ->assertJsonPath('data.project.subsidy_team_id', null);

        // Subsidy Supervisor assigns project to Subsidy member first
        Sanctum::actingAs($subSupervisor);
        $this->postJson("/api/supervisor/projects/{$project->id}/assign-member", [
            'member_id' => $subsidyUser->id,
        ])->assertOk();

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

        $this->assertDatabaseMissing('notifications', ['notifiable_id' => $colSupervisor->id]);
        $this->assertDatabaseMissing('notifications', ['notifiable_id' => $collectionUser->id]);

        // Marking 'disbursed' MUST transition to subsidy_collection (collection_team_id = null) & alert Collection Supervisor ONLY
        $this->patchJson("/api/subsidy/projects/{$project->id}/update-status", [
            'central_subsidy_status' => 'disbursed',
            'central_disbursed_amount' => 78000,
        ])->assertOk()
            ->assertJsonPath('data.collection_alert_triggered', true)
            ->assertJsonPath('data.project.current_stage', 'subsidy_collection')
            ->assertJsonPath('data.project.active_team', 'collection_team')
            ->assertJsonPath('data.project.collection_team_id', null);

        $this->assertDatabaseMissing('notifications', ['notifiable_id' => $collectionUser->id]);
        $notif = $colSupervisor->notifications()->latest()->first();
        $this->assertNotNull($notif);
        $this->assertSame('Aarti Kulkarni', $notif->data['data']['consumer_name']);
        $this->assertSame('9876501234', $notif->data['data']['consumer_phone']);
        $this->assertStringContainsString('Plot 45, Sector 62, Noida', $notif->data['data']['consumer_address']);
        $this->assertSame($project->project_code, $notif->data['data']['project_code']);
        $this->assertEquals(78000, $notif->data['data']['disbursed_amount']);

        // Collection Supervisor assigns regular collector before reconciliation
        Sanctum::actingAs($colSupervisor);
        $this->postJson("/api/supervisor/projects/{$project->id}/assign-member", [
            'member_id' => $collectionUser->id,
        ])->assertOk();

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

        $collector2->update(['is_supervisor' => true]);

        Sanctum::actingAs($subsidyUser);
        $subRes = $this->patchJson("/api/subsidy/projects/{$project->id}/update-status", [
            'central_subsidy_status' => 'subsidy_reimbursed',
            'central_disbursed_amount' => 78000,
        ])->assertOk()
            ->assertJsonPath('data.subsidy.central_subsidy_status', 'subsidy_reimbursed')
            ->assertJsonPath('data.collection_alert_triggered', true)
            ->assertJsonPath('data.project.current_stage', 'subsidy_collection')
            ->assertJsonPath('data.project.active_team', 'collection_team')
            ->assertJsonPath('data.project.collection_team_id', null);

        $this->assertArrayNotHasKey('whatsapp_location_link', $subRes->json('data.project.lead'));

        // ONLY Collection Supervisor received in-app + queued FCM Push Job; regular collector did NOT until assigned
        $this->assertDatabaseMissing('notifications', ['notifiable_id' => $collector1->id]);
        $this->assertDatabaseHas('notifications', ['notifiable_id' => $collector2->id]);
        \Illuminate\Support\Facades\Queue::assertNotPushed(\App\Jobs\SendFcmPushJob::class, fn ($job) => $job->userId === $collector1->id);
        \Illuminate\Support\Facades\Queue::assertPushed(\App\Jobs\SendFcmPushJob::class, fn ($job) => $job->userId === $collector2->id);

        // Regular collector sees 0 projects before assignment; Supervisor collector sees unassigned alert with location link
        Sanctum::actingAs($collector1);
        $this->getJson('/api/collection/projects')->assertOk()->assertJsonCount(0, 'data.projects.data');

        Sanctum::actingAs($collector2);
        $this->getJson('/api/collection/projects')
            ->assertOk()
            ->assertJsonPath('data.projects.data.0.whatsapp_location_link', 'https://maps.google.com/?q=28.5700,77.3200')
            ->assertJsonPath('data.projects.data.0.ca_number', 'CA-ZPL-4455')
            ->assertJsonPath('data.projects.data.0.collection_alert_summary.whatsapp_location_link', 'https://maps.google.com/?q=28.5700,77.3200')
            ->assertJsonPath('data.projects.data.0.collection_alert_summary.pincode', '201301')
            ->assertJsonPath('data.projects.data.0.collection_alert_summary.total_reimbursed_amount', 78000);

        $this->getJson("/api/collection/projects/{$project->id}")
            ->assertOk()
            ->assertJsonPath('data.project.whatsapp_location_link', 'https://maps.google.com/?q=28.5700,77.3200')
            ->assertJsonPath('data.project.ca_number', 'CA-ZPL-4455');
    }

    public function test_documentator_subsidy_and_collection_show_endpoints_serialize_normalized_fields_and_location_fallbacks(): void
    {
        $docUser = User::where('sub_role', 'documentator')->firstOrFail();
        $subUser = User::where('sub_role', 'subsidy_team')->firstOrFail();
        $colUser = User::where('sub_role', 'collection_team')->firstOrFail();
        $admin = User::where('role', 'admin')->firstOrFail();

        $lead = Lead::create([
            'source' => 'tele_sales_call',
            'consumer_name' => 'Normalized Detail Consumer',
            'phone' => '9812340001',
            'ca_number' => 'CA-NORM-7788',
            'address' => 'Plot 9, Sector 62, Noida',
            'city' => 'Noida',
            'state' => 'UP',
            'pincode' => '201301',
            'whatsapp_location_link' => null,
            'capacity_kw' => 3.00,
            'current_stage' => 'documentation',
            'active_team' => 'documentator',
        ]);

        \App\Models\SiteVisit::create([
            'lead_id' => $lead->id,
            'sales_executive_id' => $admin->id,
            'executive_selfie_r2_url' => 'https://r2.test/selfie.jpg',
            'visit_lat' => 28.6270,
            'visit_lng' => 77.3650,
            'latitude' => 28.6270,
            'longitude' => 77.3650,
            'location_map_url' => 'https://maps.google.com/?q=28.6270,77.3650',
            'visited_at' => now(),
        ]);

        $project = Project::create([
            'project_code' => 'SRP-NORM-01',
            'lead_id' => $lead->id,
            'documentator_id' => $docUser->id,
            'subsidy_team_id' => $subUser->id,
            'collection_team_id' => $colUser->id,
            'current_stage' => 'documentation',
            'active_team' => 'documentator',
            'status' => 'undergoing',
            'wiring_video_r2_url' => 'https://r2.test/projects/1/wiring.mp4',
        ]);

        \App\Models\SiteAssessmentForm::create([
            'lead_id' => $lead->id,
            'project_id' => $project->id,
            'filled_by_user_id' => $admin->id,
            'date_of_dev_done' => now()->toDateString(),
            'client_name' => 'Normalized Detail Consumer',
            'ca_number' => 'CA-NORM-7788',
            'project_capacity' => 3.00,
            'roof_type' => 'rcc_flat',
            'no_of_floors' => 2,
            'assessment_pdf_r2_url' => 'https://r2.test/assessment.pdf',
            'location_map_url' => 'https://maps.google.com/?q=28.6270,77.3650',
        ]);

        \App\Models\ProjectKycDocument::create([
            'lead_id' => $lead->id,
            'project_id' => $project->id,
            'uploaded_by_user_id' => $admin->id,
            'aadhaar_front_r2_url' => 'https://r2.test/af.jpg',
            'aadhaar_back_r2_url' => 'https://r2.test/ab.jpg',
            'pan_front_r2_url' => 'https://r2.test/pan.jpg',
            'cancelled_cheque_image_r2_url' => 'https://r2.test/cheque.jpg',
            'electricity_bill_pdf_r2_url' => 'https://r2.test/bill.pdf',
            'vendor_customer_agreement_pdf_r2_url' => 'https://r2.test/agr.pdf',
            'installation_site_image_r2_url' => 'https://r2.test/site.jpg',
            'consumer_signature_image_r2_url' => 'https://r2.test/sig.png',
            'documentator_compiled_pdf_r2_url' => 'https://r2.test/compiled.pdf',
        ]);

        \App\Models\ConsumerDetailDiscrepancy::create([
            'lead_id' => $lead->id,
            'project_id' => $project->id,
            'reported_by_user_id' => $admin->id,
            'mismatched_fields' => ['address'],
            'telesales_data_json' => ['address' => 'Plot 9'],
            'onsite_data_json' => ['address' => 'Plot 9A'],
            'discrepancy_pdf_r2_url' => 'https://r2.test/discrepancy.pdf',
        ]);

        $panelSku = \App\Models\InventoryItem::where('category', 'solar_panel')->firstOrFail();
        \App\Models\ProjectEquipmentSerial::create([
            'project_id' => $project->id,
            'inventory_item_id' => $panelSku->id,
            'installer_id' => $admin->id,
            'equipment_type' => 'solar_panel',
            'serial_number' => 'PNL-NORM-01',
            'quantity_used' => 1,
            'equipment_photo_r2_url' => 'https://r2.test/panel.jpg',
            'scanned_at' => now(),
        ]);

        \App\Models\ProjectInstallerProof::create([
            'project_id' => $project->id,
            'installer_id' => $admin->id,
            'proof_code' => 'earthing_pit_connection',
            'photo_r2_url' => 'https://r2.test/earthing.jpg',
            'latitude' => 28.6270,
            'longitude' => 77.3650,
            'captured_at' => now(),
        ]);
        \App\Models\ProjectInstallerProof::create([
            'project_id' => $project->id,
            'installer_id' => $admin->id,
            'proof_code' => 'state_subsidy_security_cheque',
            'photo_r2_url' => 'https://r2.test/state-cheque.jpg',
            'latitude' => 28.6270,
            'longitude' => 77.3650,
            'captured_at' => now(),
        ]);

        ProjectSubsidyAndCollection::create([
            'project_id' => $project->id,
            'central_subsidy_status' => 'subsidy_reimbursed',
            'central_disbursed_amount' => 78000,
        ]);

        Sanctum::actingAs($docUser);
        $docShow = $this->getJson("/api/documentator/projects/{$project->id}")
            ->assertOk()
            ->assertJsonPath('data.project.equipment_serials.solar_panel.0.serial_number', 'PNL-NORM-01')
            ->assertJsonPath('data.project.earthing_pit_photos.0.proof_code', 'earthing_pit_connection')
            ->assertJsonPath('data.project.security_cheques.state_subsidy_security_cheque.photo_r2_url', 'https://r2.test/state-cheque.jpg')
            ->assertJsonPath('data.project.kyc_and_assessment_files.assessment_pdf_r2_url', 'https://r2.test/assessment.pdf')
            ->assertJsonPath('data.project.kyc_and_assessment_files.discrepancy_pdf_r2_url', 'https://r2.test/discrepancy.pdf')
            ->assertJsonPath('data.project.kyc_and_assessment_files.ca_number', 'CA-NORM-7788')
            ->assertJsonPath('data.project.kyc_and_assessment_files.site_assessment.roof_type', 'rcc_flat');
        $this->assertArrayNotHasKey('whatsapp_location_link', $docShow->json('data.project'));
        $this->assertArrayNotHasKey('whatsapp_location_link', $docShow->json('data.project.consumer_details'));

        $project->update(['current_stage' => 'subsidy_processing', 'active_team' => 'subsidy_team']);
        Sanctum::actingAs($subUser);
        $subShow = $this->getJson("/api/subsidy/projects/{$project->id}")
            ->assertOk()
            ->assertJsonPath('data.project.ca_number', 'CA-NORM-7788')
            ->assertJsonPath('data.project.tagged_compliance_pdf.label', '[SRP-NORM-01] Normalized Detail Consumer — Compliance Document.pdf');
        $this->assertArrayNotHasKey('whatsapp_location_link', $subShow->json('data.project'));
        $this->assertArrayNotHasKey('whatsapp_location_link', $subShow->json('data.project.lead'));

        $project->update(['current_stage' => 'subsidy_collection', 'active_team' => 'collection_team']);
        Sanctum::actingAs($colUser);
        $this->getJson("/api/collection/projects/{$project->id}")
            ->assertOk()
            ->assertJsonPath('data.project.whatsapp_location_link', null)
            ->assertJsonPath('data.project.location_map_url', 'https://maps.google.com/?q=28.6270,77.3650')
            ->assertJsonPath('data.project.collection_alert_summary.location_map_url', 'https://maps.google.com/?q=28.6270,77.3650')
            ->assertJsonPath('data.project.ca_number', 'CA-NORM-7788');
    }
}
