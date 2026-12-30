<?php

namespace Tests\Feature;

use App\Jobs\SendFcmPushJob;
use App\Models\CustomerComplaint;
use App\Models\Lead;
use App\Models\Project;
use App\Models\ProjectKycDocument;
use App\Models\User;
use App\Notifications\ZtrackPushNotification;
use App\Services\R2MediaService;
use Database\Seeders\RolePermissionSeeder;
use Database\Seeders\UserSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class CustomerComplaintAndPdfTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('r2');
        $this->seed([RolePermissionSeeder::class, UserSeeder::class]);
    }

    public function test_public_complaints_page_and_navbar_footer_links_render_cleanly(): void
    {
        $home = $this->get('/')->assertOk()->getContent();
        $this->assertStringContainsString('/complaints', $home);
        $this->assertStringContainsString('Customer Support / Complaint', $home);

        $complaintsHtml = $this->get('/complaints')->assertOk()->getContent();
        $this->assertStringContainsString('Customer Support &amp; Complaint Portal', $complaintsHtml);
        $this->assertStringContainsString('Submit a Complaint', $complaintsHtml);
        $this->assertStringContainsString('Track Complaint Status', $complaintsHtml);
        $this->assertStringContainsString('dpdp_consent', $complaintsHtml);
    }

    public function test_public_complaint_submission_auto_links_project_notifies_managers_and_admins_and_dispatches_installer(): void
    {
        Queue::fake();

        $admin = User::where('role', 'admin')->firstOrFail();
        $admin->update(['fcm_token' => 'admin-fcm-token-1']);
        $manager = User::where('email', 'manager@ztrack.com')->firstOrFail();
        $manager->update(['fcm_token' => 'manager-fcm-token-1']);
        $installerA = User::where('sub_role', 'installer')->firstOrFail();
        $installerA->update(['fcm_token' => 'installer-fcm-token-1']);
        $installerB = User::factory()->create([
            'name' => 'Second Installer',
            'email' => 'installer2@ztrack.test',
            'phone' => '9876540011',
            'role' => 'employee',
            'sub_role' => 'installer',
            'is_active' => true,
        ]);
        $installerB->syncRoles(['installer']);

        $lead = Lead::create([
            'reference_no' => 'ZTL-2026-8801',
            'consumer_name' => 'Anil Sharma',
            'phone' => '9811223344',
            'ca_number' => 'CA-UP-778899',
            'address' => 'Civil Lines, Sambhal',
            'pincode' => '244302',
            'capacity_kw' => 3.0,
            'connection_type' => 'residential',
            'payment_mode' => 'post_connection',
            'current_stage' => 'closed',
            'active_team' => 'none',
        ]);

        $project = Project::create([
            'project_code' => 'ZTR-2026-8801',
            'lead_id' => $lead->id,
            'current_stage' => 'closed',
            'active_team' => 'none',
            'status' => 'completed',
        ]);

        // Public complaint with PDF attachment auto-links via CA number
        $pdfAttachment = UploadedFile::fake()->create('inverter_error.pdf', 1200, 'application/pdf');
        $submitRes = $this->post('/api/public/complaints', [
            'consumer_name' => 'Anil Sharma',
            'phone' => '9811223344',
            'ca_number' => 'CA-UP-778899',
            'address' => 'Civil Lines, Sambhal',
            'pincode' => '244302',
            'category' => 'inverter_fault',
            'description' => 'Inverter showing grid over-voltage fault code since morning.',
            'attachment' => $pdfAttachment,
            'dpdp_consent' => '1',
        ], ['Accept' => 'application/json'])->assertCreated();

        $complaintCode = $submitRes->json('data.complaint_code');
        $this->assertStringStartsWith('ZTC-', $complaintCode);
        $submitRes->assertJsonPath('data.complaint.project_code', 'ZTR-2026-8801');
        $submitRes->assertJsonPath('data.complaint.status', 'open');

        $complaint = CustomerComplaint::where('complaint_code', $complaintCode)->firstOrFail();
        $this->assertSame($project->id, $complaint->project_id);
        $this->assertNotNull($complaint->attachment_r2_path);
        Storage::disk('r2')->assertExists($complaint->attachment_r2_path);

        // Manager & Admin received in-app + FCM push notifications
        $this->assertDatabaseHas('notifications', [
            'notifiable_id' => $manager->id,
            'type' => ZtrackPushNotification::class,
        ]);
        $this->assertDatabaseHas('notifications', [
            'notifiable_id' => $admin->id,
            'type' => ZtrackPushNotification::class,
        ]);
        Queue::assertPushed(SendFcmPushJob::class);

        // Public tracking by complaint code & phone
        $this->getJson("/api/public/complaints/track?query={$complaintCode}")
            ->assertOk()
            ->assertJsonPath('data.complaints.0.complaint_code', $complaintCode)
            ->assertJsonPath('data.complaints.0.status', 'open');

        $this->getJson('/api/public/complaints/track?query=9811223344')
            ->assertOk()
            ->assertJsonPath('data.complaints.0.complaint_code', $complaintCode);

        // Manager views complaints & assigns Installer A
        Sanctum::actingAs($manager);
        $this->getJson('/api/manager/complaints')
            ->assertOk()
            ->assertJsonPath('data.counts.open', 1);

        $this->postJson("/api/manager/complaints/{$complaint->id}/assign-installer", [
            'installer_id' => $installerA->id,
            'resolution_notes' => 'Check AC SPD and grid voltage.',
        ])->assertOk()
            ->assertJsonPath('data.complaint.status', 'installer_assigned')
            ->assertJsonPath('data.complaint.assigned_installer.id', $installerA->id);

        // Workload endpoint reflects active repair ticket for Installer A
        $availRes = $this->getJson('/api/manager/installers/available?pincode=244302')->assertOk();
        $instAData = collect($availRes->json('data.installers'))->firstWhere('id', $installerA->id);
        $this->assertSame(1, $instAData['active_repair_tickets_count']);

        // Installer B cannot see or complete Installer A's repair ticket (strict scoping)
        Sanctum::actingAs($installerB);
        $this->getJson('/api/installer/complaints')
            ->assertOk()
            ->assertJsonCount(0, 'data.complaints.data');
        $this->postJson("/api/installer/complaints/{$complaint->id}/complete", [
            'resolution_notes' => 'Unauthorized',
        ])->assertStatus(403);

        // Installer A sees ticket and completes with GPS repair proof photo
        Sanctum::actingAs($installerA);
        $this->getJson('/api/installer/complaints')
            ->assertOk()
            ->assertJsonCount(1, 'data.complaints.data')
            ->assertJsonPath('data.complaints.data.0.complaint_code', $complaintCode);

        $proofImg = UploadedFile::fake()->image('repair_proof.jpg', 900, 700);
        $this->post("/api/installer/complaints/{$complaint->id}/complete", [
            'resolution_notes' => 'Tightened AC isolator terminal and verified 230V output.',
            'repair_proof' => $proofImg,
            'latitude' => 28.5844,
            'longitude' => 78.5718,
        ], ['Accept' => 'application/json'])
            ->assertOk()
            ->assertJsonPath('data.complaint.status', 'resolved');

        $complaint->refresh();
        $this->assertNotNull($complaint->resolved_at);
        $this->assertNotNull($complaint->repair_proof_r2_path);
        Storage::disk('r2')->assertExists($complaint->repair_proof_r2_path);

        // Public track shows Resolved & technician notes
        $this->getJson("/api/public/complaints/track?query={$complaintCode}")
            ->assertOk()
            ->assertJsonPath('data.complaints.0.status', 'resolved')
            ->assertJsonPath('data.complaints.0.status_label', 'Resolved');
    }

    public function test_pdf_upload_accepts_up_to_25mb_across_executive_documentator_and_admin_endpoints(): void
    {
        $admin = User::where('role', 'admin')->firstOrFail();
        $salesExec = User::where('email', 'sales@ztrackenergy.com')->firstOrFail();
        $documentator = User::where('sub_role', 'documentator')->firstOrFail();

        $lead = Lead::create([
            'reference_no' => 'ZTL-2026-9001',
            'consumer_name' => 'PDF Limit Consumer',
            'phone' => '9811229900',
            'address' => 'Sector 18, Noida',
            'pincode' => '201301',
            'capacity_kw' => 5.0,
            'connection_type' => 'commercial',
            'payment_mode' => 'pre_payment',
            'current_stage' => 'visit_assigned',
            'active_team' => 'sales_executive',
            'sales_executive_id' => $salesExec->id,
        ]);

        $project = Project::create([
            'project_code' => 'ZTR-2026-9001',
            'lead_id' => $lead->id,
            'sales_executive_id' => $salesExec->id,
            'documentator_id' => $documentator->id,
            'current_stage' => 'documentation',
            'active_team' => 'documentator',
            'status' => 'undergoing',
        ]);

        $kyc = ProjectKycDocument::create([
            'lead_id' => $lead->id,
            'project_id' => $project->id,
            'uploaded_by_user_id' => $salesExec->id,
        ]);

        // Sales Exec uploads a 24 MB PDF (>20MB old limit, <=25MB new limit)
        Sanctum::actingAs($salesExec);
        $pdf24Mb = UploadedFile::fake()->create('electricity_bill_24mb.pdf', 24576, 'application/pdf');
        $execRes = $this->post("/api/executive/visits/{$lead->id}/upload-artifact", [
            'field' => 'electricity_bill_pdf',
            'file' => $pdf24Mb,
        ], ['Accept' => 'application/json'])->assertOk();
        $this->assertStringStartsWith('Ztrack_Electricity_Bill_', $execRes->json('data.filename'));

        // Exceeding 25 MB is cleanly rejected with 422
        $pdf26Mb = UploadedFile::fake()->create('too_big.pdf', 26624, 'application/pdf');
        $this->post("/api/executive/visits/{$lead->id}/upload-artifact", [
            'field' => 'electricity_bill_pdf',
            'file' => $pdf26Mb,
        ], ['Accept' => 'application/json'])->assertStatus(422);

        // Documentator uploads a 24 MB compiled compliance PDF
        Sanctum::actingAs($documentator);
        $doc24Mb = UploadedFile::fake()->create('compiled_24mb.pdf', 24576, 'application/pdf');
        $docRes = $this->post("/api/documentator/projects/{$project->id}/upload-pdf", [
            'documentator_compiled_pdf' => $doc24Mb,
        ], ['Accept' => 'application/json'])->assertOk();
        $this->assertStringStartsWith('Ztrack_Compliance_Packet_', $docRes->json('data.documentator_compiled_pdf_filename'));

        // Admin uploads/replaces PDF slot directly via KYC Vault endpoint
        Sanctum::actingAs($admin);
        $admin24Mb = UploadedFile::fake()->create('agreement_24mb.pdf', 24576, 'application/pdf');
        $adminRes = $this->post("/api/admin/kyc-vault/{$kyc->id}/upload-pdf", [
            'slot' => 'vendor_customer_agreement_pdf',
            'file' => $admin24Mb,
        ], ['Accept' => 'application/json'])->assertOk();
        $this->assertStringStartsWith('Ztrack_Vendor_Agreement_', $adminRes->json('data.filename'));
        $this->assertNotEmpty($adminRes->json('data.url'));
    }
}
