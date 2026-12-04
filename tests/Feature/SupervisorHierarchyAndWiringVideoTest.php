<?php

namespace Tests\Feature;

use App\Models\Lead;
use App\Models\Project;
use App\Models\ProjectInstallerProof;
use App\Models\ProjectSubsidyAndCollection;
use App\Models\User;
use App\Services\R2MediaService;
use Database\Seeders\InventorySeeder;
use Database\Seeders\RolePermissionSeeder;
use Database\Seeders\UserSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\URL;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class SupervisorHierarchyAndWiringVideoTest extends TestCase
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

    public function test_admin_can_create_and_toggle_individual_supervisor_and_member_credentials(): void
    {
        $admin = User::where('role', 'admin')->firstOrFail();
        $superAdmin = User::where('role', 'super_admin')->firstOrFail();

        Sanctum::actingAs($admin);

        // Create Department Supervisor for one of the 5 eligible teams (e.g. documentator)
        $createRes = $this->postJson('/api/admin/employees', [
            'name' => 'Rajesh Supervisor',
            'email' => 'doc.sup@ztrack.com',
            'phone' => '9811110001',
            'password' => 'Pass@1234',
            'role' => 'employee',
            'sub_role' => 'documentator',
            'is_supervisor' => true,
            'assigned_pincodes' => ['201301'],
        ])->assertCreated()
            ->assertJsonPath('data.employee.is_supervisor', true)
            ->assertJsonPath('data.employee.sub_role', 'documentator');

        $supId = (int) $createRes->json('data.employee.id');

        // Force is_supervisor = false for both manager and installer even if requested true
        $mgrRes = $this->postJson('/api/admin/employees', [
            'name' => 'Vikram Manager',
            'email' => 'mgr.sup@ztrack.com',
            'phone' => '9811110003',
            'password' => 'Pass@1234',
            'role' => 'employee',
            'sub_role' => 'manager',
            'is_supervisor' => true,
        ])->assertCreated()
            ->assertJsonPath('data.employee.sub_role', 'manager')
            ->assertJsonPath('data.employee.is_supervisor', false);

        $mgrId = (int) $mgrRes->json('data.employee.id');

        // Create installer with PIN — is_supervisor is always forced false even if passed true
        $regRes = $this->postJson('/api/admin/employees', [
            'name' => 'Manoj Installer',
            'email' => 'installer.reg@ztrack.com',
            'phone' => '9811110002',
            'password' => 'Pass@1234',
            'pin_code' => '4321',
            'role' => 'employee',
            'sub_role' => 'installer',
            'is_supervisor' => true,
            'assigned_pincodes' => ['201301'],
        ])->assertCreated()
            ->assertJsonPath('data.employee.is_supervisor', false);

        $regId = (int) $regRes->json('data.employee.id');

        // Updating installer or manager with is_supervisor = true still keeps it false
        Sanctum::actingAs($superAdmin);
        $this->putJson("/api/admin/employees/{$regId}", [
            'is_supervisor' => true,
        ])->assertOk()
            ->assertJsonPath('data.employee.is_supervisor', false);

        $this->putJson("/api/admin/employees/{$mgrId}", [
            'is_supervisor' => true,
        ])->assertOk()
            ->assertJsonPath('data.employee.is_supervisor', false);

        // Eligible team member (e.g. collection_team) can toggle is_supervisor true/false
        $colRes = $this->postJson('/api/admin/employees', [
            'name' => 'Kavita Collection',
            'email' => 'collection.emp@ztrack.com',
            'phone' => '9811110004',
            'password' => 'Pass@1234',
            'role' => 'employee',
            'sub_role' => 'collection_team',
            'is_supervisor' => false,
        ])->assertCreated()
            ->assertJsonPath('data.employee.is_supervisor', false);

        $colId = (int) $colRes->json('data.employee.id');
        $this->putJson("/api/admin/employees/{$colId}", [
            'is_supervisor' => true,
        ])->assertOk()
            ->assertJsonPath('data.employee.is_supervisor', true);

        $this->putJson("/api/admin/employees/{$colId}", [
            'is_supervisor' => false,
        ])->assertOk()
            ->assertJsonPath('data.employee.is_supervisor', false);

        // Verify individual login returns exact is_supervisor state
        $this->postJson('/api/login', [
            'email' => 'doc.sup@ztrack.com',
            'password' => 'Pass@1234',
        ])->assertOk()->assertJsonPath('data.user.is_supervisor', true);

        $this->postJson('/api/installer/pin-login', [
            'phone' => '9811110002',
            'pin' => '4321',
        ])->assertOk()->assertJsonPath('data.user.is_supervisor', false);

        $this->assertDatabaseHas('users', ['id' => $supId, 'is_supervisor' => true]);
        $this->assertDatabaseHas('users', ['id' => $mgrId, 'is_supervisor' => false]);
        $this->assertDatabaseHas('users', ['id' => $regId, 'is_supervisor' => false]);
        $this->assertDatabaseHas('users', ['id' => $colId, 'is_supervisor' => false]);
    }

    public function test_regular_members_strictly_isolated_while_supervisors_see_stage_and_assign_with_workloads(): void
    {
        $manager = User::where('sub_role', 'manager')->firstOrFail();
        $manager->update(['is_supervisor' => false]);

        $installerA = User::where('sub_role', 'installer')->firstOrFail();
        $installerA->update(['is_supervisor' => false]);
        $installerB = User::factory()->employee('installer', false)->create(['name' => 'Installer Beta']);
        // Even if a legacy installer row ever had is_supervisor=true, Installer routes remain strictly scoped
        $legacyInstallerSup = User::factory()->supervisor('installer')->create(['name' => 'Installer Legacy']);

        $docA = User::where('sub_role', 'documentator')->firstOrFail();
        $docA->update(['is_supervisor' => false]);
        $docB = User::factory()->employee('documentator', false)->create(['name' => 'Doc Beta']);
        $docSup = User::factory()->supervisor('documentator')->create(['name' => 'Doc Supervisor']);

        $lead1 = Lead::create([
            'consumer_name' => 'Scope Consumer 1',
            'phone' => '9822220001',
            'address' => 'Sector 62, Noida',
            'pincode' => '201301',
            'capacity_kw' => 3.0,
        ]);
        $lead2 = Lead::create([
            'consumer_name' => 'Scope Consumer 2',
            'phone' => '9822220002',
            'address' => 'Sector 63, Noida',
            'pincode' => '201301',
            'capacity_kw' => 5.0,
        ]);
        $lead3 = Lead::create([
            'consumer_name' => 'Pending Review Consumer 3',
            'phone' => '9822220004',
            'address' => 'Sector 64, Noida',
            'pincode' => '201301',
            'capacity_kw' => 4.0,
        ]);

        $projectA = Project::create([
            'lead_id' => $lead1->id,
            'installer_id' => $installerA->id,
            'current_stage' => 'installers_onsite',
            'active_team' => 'installer',
            'status' => 'upcoming',
        ]);
        $projectB = Project::create([
            'lead_id' => $lead2->id,
            'installer_id' => $installerB->id,
            'current_stage' => 'installers_onsite',
            'active_team' => 'installer',
            'status' => 'undergoing',
        ]);
        $projectPending = Project::create([
            'lead_id' => $lead3->id,
            'manager_id' => null,
            'installer_id' => null,
            'current_stage' => 'manager_review',
            'active_team' => 'manager',
            'status' => 'upcoming',
        ]);

        // Regular installer A sees ONLY projectA, never projectB, and gets 403 on projectB + supervisor routes
        Sanctum::actingAs($installerA);
        $this->getJson('/api/installer/projects')
            ->assertOk()
            ->assertJsonCount(1, 'data.projects.data')
            ->assertJsonPath('data.projects.data.0.id', $projectA->id);

        $this->getJson("/api/installer/projects/{$projectB->id}")->assertStatus(403);
        $this->getJson('/api/supervisor/members')->assertStatus(403);
        $this->postJson("/api/supervisor/projects/{$projectB->id}/assign-member", [
            'member_id' => $installerA->id,
        ])->assertStatus(403);

        // Even an installer with stale is_supervisor=true cannot see other installers' projects or call supervisor routes
        Sanctum::actingAs($legacyInstallerSup);
        $this->getJson('/api/installer/projects')->assertOk()->assertJsonCount(0, 'data.projects.data');
        $this->getJson("/api/installer/projects/{$projectA->id}")->assertStatus(403);
        $this->getJson('/api/supervisor/members')->assertStatus(403);

        // Manager (is_supervisor = false) acts as Supervisor for Installers:
        // sees BOTH pending manager_review AND ongoing installers_onsite projects
        Sanctum::actingAs($manager);
        $mgrPending = $this->getJson('/api/manager/projects?tab=pending')->assertOk();
        $mgrPendingIds = array_column($mgrPending->json('data.projects.data'), 'id');
        $this->assertContains($projectPending->id, $mgrPendingIds);

        $mgrOngoing = $this->getJson('/api/manager/projects?tab=ongoing')->assertOk();
        $mgrOngoingIds = array_column($mgrOngoing->json('data.projects.data'), 'id');
        $this->assertContains($projectA->id, $mgrOngoingIds);
        $this->assertContains($projectB->id, $mgrOngoingIds);
        $this->assertSame(1, $mgrOngoing->json('data.counts.pending'));
        $this->assertSame(2, $mgrOngoing->json('data.counts.ongoing'));

        // Manager can view installer workload directory via both manager and supervisor endpoints
        $membersRes = $this->getJson('/api/supervisor/members?pincode=201301')->assertOk();
        $membersById = collect($membersRes->json('data.members'))->keyBy('id');
        $this->assertSame(1, $membersById[$installerA->id]['active_projects_count']);
        $this->assertSame(1, $membersById[$installerB->id]['active_projects_count']);
        $this->assertSame(0, $membersById[$legacyInstallerSup->id]['active_projects_count']);

        // Manager cannot query other managers as a supervisor
        $this->getJson('/api/supervisor/members?sub_role=manager')->assertStatus(403);

        // Manager reassigns ongoing projectA from installerA to installerB
        $this->postJson("/api/manager/projects/{$projectA->id}/assign-installer", [
            'installer_id' => $installerB->id,
            'remarks' => 'Balancing installation team workload',
        ])->assertOk()
            ->assertJsonPath('data.project.installer_id', $installerB->id);

        // Regular installer A now sees 0 projects; installer B now sees 2 projects
        Sanctum::actingAs($installerA);
        $this->getJson('/api/installer/projects')->assertOk()->assertJsonCount(0, 'data.projects.data');

        Sanctum::actingAs($installerB);
        $this->getJson('/api/installer/projects')->assertOk()->assertJsonCount(2, 'data.projects.data');

        // Documentator scoping: unassigned documentation project is invisible to regular docA, visible to docSup
        $docLead = Lead::create([
            'consumer_name' => 'Unassigned Doc Consumer',
            'phone' => '9822220003',
            'address' => 'Indirapuram',
            'pincode' => '201014',
            'capacity_kw' => 4.0,
        ]);
        $unassignedDocProject = Project::create([
            'lead_id' => $docLead->id,
            'documentator_id' => null,
            'current_stage' => 'documentation',
            'active_team' => 'documentator',
            'status' => 'undergoing',
        ]);

        Sanctum::actingAs($docA);
        $this->getJson('/api/documentator/projects')->assertOk()->assertJsonCount(0, 'data.projects.data');
        $this->getJson("/api/documentator/projects/{$unassignedDocProject->id}")->assertStatus(403);

        Sanctum::actingAs($docSup);
        $this->getJson('/api/documentator/projects')
            ->assertOk()
            ->assertJsonCount(1, 'data.projects.data')
            ->assertJsonPath('data.projects.data.0.id', $unassignedDocProject->id);

        // Cross-department restriction: docSup cannot assign an installers_onsite project
        $this->postJson("/api/supervisor/projects/{$projectA->id}/assign-member", [
            'member_id' => $docB->id,
        ])->assertStatus(422);

        // docSup assigns documentation project to docB -> docB sees it, docA still sees 0
        $this->postJson("/api/supervisor/projects/{$unassignedDocProject->id}/assign-member", [
            'member_id' => $docB->id,
        ])->assertOk();

        Sanctum::actingAs($docB);
        $this->getJson('/api/documentator/projects')->assertOk()->assertJsonCount(1, 'data.projects.data');
    }

    public function test_installer_60s_wiring_video_upload_retake_gate_and_downstream_exposure(): void
    {
        $installer = User::where('sub_role', 'installer')->firstOrFail();
        $documentator = User::where('sub_role', 'documentator')->firstOrFail();
        $admin = User::where('role', 'admin')->firstOrFail();
        $superAdmin = User::where('role', 'super_admin')->firstOrFail();

        $lead = Lead::create([
            'consumer_name' => 'Wiring Video Consumer',
            'phone' => '9833330001',
            'address' => 'Plot 21, Sector 50, Noida',
            'pincode' => '201301',
            'capacity_kw' => 5.0,
        ]);

        $project = Project::create([
            'lead_id' => $lead->id,
            'installer_id' => $installer->id,
            'documentator_id' => $documentator->id,
            'current_stage' => 'installers_onsite',
            'active_team' => 'installer',
            'status' => 'upcoming',
        ]);

        ProjectSubsidyAndCollection::create([
            'project_id' => $project->id,
            'central_subsidy_status' => 'not_processed',
            'state_subsidy_status' => 'not_processed',
        ]);

        Sanctum::actingAs($installer);

        // Upload all 21 mandatory photos
        foreach (ProjectInstallerProof::PROOF_CODES as $code) {
            $this->post("/api/installer/projects/{$project->id}/proofs/{$code}", [
                'photo' => UploadedFile::fake()->image("{$code}.jpg", 600, 400),
                'latitude' => 28.5701,
                'longitude' => 77.3201,
            ], ['Accept' => 'application/json'])->assertOk();
        }

        $checklistPayload = array_map(
            fn (array $item) => $item + ['checked' => true],
            ProjectInstallerProof::FINAL_CHECKLIST_ITEMS
        );

        // Even with 21/21 photos + 13/13 checklist checks, missing wiring_video_r2_url MUST block forwarding (422)
        $this->postJson("/api/installer/projects/{$project->id}/forward-to-documentation", [
            'checklist_verified' => true,
            'checklist_items' => $checklistPayload,
        ])->assertStatus(422)
            ->assertJsonPath('missing_wiring_video', true);

        // Non-video file rejected cleanly
        $this->post("/api/installer/projects/{$project->id}/wiring-video", [
            'video' => UploadedFile::fake()->create('bad.pdf', 100, 'application/pdf'),
        ], ['Accept' => 'application/json'])->assertStatus(422);

        // Valid .mp4 upload stores on R2 disk with GPS + capture timestamp
        $r2 = app(R2MediaService::class);
        $mp4Header = "\x00\x00\x00\x18ftypisom\x00\x00\x02\x00isomiso2mp41";
        $firstUpload = $this->post("/api/installer/projects/{$project->id}/wiring-video", [
            'video' => UploadedFile::fake()->createWithContent('wiring_first.mp4', $mp4Header . str_repeat("\x00", 1024)),
            'latitude' => 28.571234,
            'longitude' => 77.321234,
            'captured_at' => '2026-12-04T09:10:00+05:30',
        ], ['Accept' => 'application/json'])->assertOk()
            ->assertJsonPath('data.has_wiring_video', true);

        $firstUrl = $firstUpload->json('data.wiring_video_r2_url');
        $firstPath = $r2->extractPathFromUrl($firstUrl);
        Storage::disk('r2')->assertExists($firstPath);

        // Retake with .mov uploads new file to R2 and deletes previous clip cleanly
        $movHeader = "\x00\x00\x00\x14ftypqt  \x20\x05\x03\x00qt  ";
        $retakeRes = $this->post("/api/installer/projects/{$project->id}/wiring-video", [
            'video' => UploadedFile::fake()->createWithContent('wiring_retake.mov', $movHeader . str_repeat("\x00", 2048)),
            'latitude' => 28.579999,
            'longitude' => 77.329999,
            'captured_at' => '2026-12-04T09:15:30+05:30',
        ], ['Accept' => 'application/json'])->assertOk();

        $secondUrl = $retakeRes->json('data.wiring_video_r2_url');
        $secondPath = $r2->extractPathFromUrl($secondUrl);
        Storage::disk('r2')->assertMissing($firstPath);
        Storage::disk('r2')->assertExists($secondPath);

        $docSupervisor = User::create([
            'name' => 'Wiring Doc Supervisor',
            'email' => 'doc.sup.wiring@ztrack.test',
            'phone' => '9833330099',
            'password' => bcrypt('Ztrack@123'),
            'role' => 'employee',
            'sub_role' => 'documentator',
            'is_supervisor' => true,
            'is_active' => true,
        ]);
        $docSupervisor->syncRoles(['documentator']);

        // Forward to Documentation now succeeds and routes to Doc Supervisor first (documentator_id = null)
        $this->postJson("/api/installer/projects/{$project->id}/forward-to-documentation", [
            'checklist_verified' => true,
            'checklist_items' => $checklistPayload,
        ])->assertOk()
            ->assertJsonPath('data.current_stage', 'documentation')
            ->assertJsonPath('data.project.documentator_id', null)
            ->assertJsonPath('data.project.wiring_video_r2_url', $secondUrl);

        // Regular Documentator cannot access unassigned project until Doc Supervisor assigns it
        Sanctum::actingAs($documentator);
        $this->getJson("/api/documentator/projects/{$project->id}")->assertStatus(403);

        Sanctum::actingAs($docSupervisor);
        $this->getJson("/api/documentator/projects/{$project->id}")
            ->assertOk()
            ->assertJsonPath('data.project.wiring_video_r2_url', $secondUrl);
        $this->postJson("/api/supervisor/projects/{$project->id}/assign-member", [
            'member_id' => $documentator->id,
        ])->assertOk();

        // Exposed on Documentator, Admin, and Super Admin project detail endpoints + signed download URL
        Sanctum::actingAs($documentator);
        $docDetail = $this->getJson("/api/documentator/projects/{$project->id}")
            ->assertOk()
            ->assertJsonPath('data.project.wiring_video_r2_url', $secondUrl)
            ->assertJsonPath('data.project.wiring_video.video_r2_url', $secondUrl);
        $this->assertNotEmpty($docDetail->json('data.project.wiring_video_download_url'));

        foreach ([$admin, $superAdmin] as $adminUser) {
            Sanctum::actingAs($adminUser);
            $this->getJson("/api/admin/projects/{$project->id}")
                ->assertOk()
                ->assertJsonPath('data.media_summary.wiring_video_r2_url', $secondUrl)
                ->assertJsonPath('data.media_summary.wiring_video_lat', 28.579999);
        }

        // Signed wiring_video media download route works cleanly
        $signedDownload = URL::temporarySignedRoute('media.download', now()->addMinutes(10), [
            'type' => 'wiring_video',
            'id' => $project->id,
        ]);
        $this->get($signedDownload)->assertOk();
    }

    public function test_supervisor_first_queue_routing_across_all_departments(): void
    {
        $admin = User::where('role', 'admin')->firstOrFail();

        $mkUser = function (string $subRole, string $email, bool $isSupervisor, string $name) use ($admin): User {
            Sanctum::actingAs($admin);
            $id = (int) $this->postJson('/api/admin/employees', [
                'name' => $name,
                'email' => $email,
                'phone' => '9' . str_pad((string) random_int(100000000, 999999999), 9, '0', STR_PAD_LEFT),
                'password' => 'Pass@1234',
                'role' => 'employee',
                'sub_role' => $subRole,
                'is_supervisor' => $isSupervisor,
                'assigned_pincodes' => ['201301'],
            ])->assertCreated()->json('data.employee.id');

            return User::findOrFail($id);
        };

        $teleSup = $mkUser('tele_sales', 'sup.tele@ztrack.test', true, 'Tele Supervisor');
        $teleMem = $mkUser('tele_sales', 'mem.tele@ztrack.test', false, 'Tele Member');
        $execSup = $mkUser('sales_executive', 'sup.exec@ztrack.test', true, 'Exec Supervisor');
        $execMem = $mkUser('sales_executive', 'mem.exec@ztrack.test', false, 'Exec Member');
        $manager = $mkUser('manager', 'mgr.flow@ztrack.test', false, 'Ops Manager');
        $installerMem = $mkUser('installer', 'mem.inst@ztrack.test', false, 'Installer Member');
        $docSup = $mkUser('documentator', 'sup.doc@ztrack.test', true, 'Doc Supervisor');
        $docMem = $mkUser('documentator', 'mem.doc@ztrack.test', false, 'Doc Member');
        $subSup = $mkUser('subsidy_team', 'sup.sub@ztrack.test', true, 'Subsidy Supervisor');
        $subMem = $mkUser('subsidy_team', 'mem.sub@ztrack.test', false, 'Subsidy Member');
        $colSup = $mkUser('collection_team', 'sup.col@ztrack.test', true, 'Collection Supervisor');
        $colMem = $mkUser('collection_team', 'mem.col@ztrack.test', false, 'Collection Member');

        // 1. Website inquiry -> tele_sales_id = null -> ONLY tele_sales supervisor sees & gets notified
        $leadId = (int) $this->postJson('/api/public/inquiry', [
            'consumer_name' => 'Supervisor Queue Consumer',
            'phone' => '9800112233',
            'address' => 'Plot 99, Sector 62, Noida',
            'pincode' => '201301',
            'capacity_kw' => 3.0,
            'connection_type' => 'residential',
        ])->assertCreated()
            ->assertJsonPath('lead.tele_sales_id', null)
            ->json('lead.id');

        $this->assertGreaterThan(0, $teleSup->notifications()->count());
        $this->assertSame(0, $teleMem->notifications()->count());

        Sanctum::actingAs($teleMem);
        $this->getJson('/api/telesales/leads')->assertOk()->assertJsonCount(0, 'data.leads.data');
        $this->getJson("/api/telesales/leads/{$leadId}")->assertStatus(403);

        // Tele-Sales Supervisor sees it and assigns to member
        Sanctum::actingAs($teleSup);
        $this->getJson('/api/telesales/leads')->assertOk()->assertJsonPath('data.leads.data.0.id', $leadId);
        $this->postJson("/api/supervisor/leads/{$leadId}/assign-member", [
            'member_id' => $teleMem->id,
        ])->assertOk()->assertJsonPath('data.lead.tele_sales_id', $teleMem->id);

        // 2. Tele-Sales forwards to Sales Executive Team -> sales_executive_id = null -> ONLY execSup notified
        Sanctum::actingAs($teleMem);
        $this->postJson("/api/telesales/leads/{$leadId}/forward-to-sales")
            ->assertOk()
            ->assertJsonPath('data.lead.current_stage', 'visit_assigned')
            ->assertJsonPath('data.lead.active_team', 'sales_executive')
            ->assertJsonPath('data.lead.sales_executive_id', null);

        $this->assertGreaterThan(0, $execSup->notifications()->count());
        $this->assertSame(0, $execMem->notifications()->count());

        Sanctum::actingAs($execMem);
        $this->getJson('/api/executive/visits')->assertOk()->assertJsonCount(0, 'data.visits');
        $this->getJson("/api/executive/visits/{$leadId}")->assertStatus(403);

        // Sales Exec Supervisor sees unassigned visit, views team workloads, assigns member + date
        $visitDate = now()->addDays(2)->toDateString();
        Sanctum::actingAs($execSup);
        $this->getJson('/api/executive/visits')->assertOk()->assertJsonPath('data.visits.0.id', $leadId);
        $this->getJson('/api/supervisor/members')->assertOk()->assertJsonPath('data.sub_role', 'sales_executive');
        $this->postJson("/api/supervisor/leads/{$leadId}/assign-member", [
            'member_id' => $execMem->id,
            'scheduled_visit_date' => $visitDate,
        ])->assertOk()
            ->assertJsonPath('data.lead.sales_executive_id', $execMem->id);

        // 3. Sales Exec converts -> manager_review (installer_id = null) -> Manager assigns Installer
        Sanctum::actingAs($execMem);
        $this->getJson('/api/executive/visits')->assertOk()->assertJsonPath('data.visits.0.id', $leadId);
        $this->post("/api/executive/visits/{$leadId}/validate-selfie", [
            'selfie' => UploadedFile::fake()->image('selfie.jpg', 800, 600),
            'latitude' => 28.5700,
            'longitude' => 77.3200,
        ], ['Accept' => 'application/json'])->assertOk();
        $this->post("/api/executive/visits/{$leadId}/submit-assessment", [
            'roof_type' => 'rcc_flat',
            'latitude' => 28.5700,
            'longitude' => 77.3200,
        ], ['Accept' => 'application/json'])->assertCreated();
        $projectId = (int) $this->post("/api/executive/visits/{$leadId}/submit-agreement", [
            'aadhaar_front' => UploadedFile::fake()->image('af.jpg', 600, 400),
            'aadhaar_back' => UploadedFile::fake()->image('ab.jpg', 600, 400),
            'pan_front' => UploadedFile::fake()->image('pf.jpg', 600, 400),
            'cancelled_cheque_image' => UploadedFile::fake()->image('cc.jpg', 600, 400),
            'electricity_bill_pdf' => UploadedFile::fake()->create('bill.pdf', 100, 'application/pdf'),
            'vendor_customer_agreement_pdf' => UploadedFile::fake()->create('agr.pdf', 100, 'application/pdf'),
            'installation_site_image' => UploadedFile::fake()->image('site.jpg', 600, 400),
            'consumer_signature_image' => UploadedFile::fake()->image('sig.png', 300, 120),
            'latitude' => 28.5700,
            'longitude' => 77.3200,
        ], ['Accept' => 'application/json'])
            ->assertCreated()
            ->assertJsonPath('data.project.current_stage', 'manager_review')
            ->assertJsonPath('data.project.installer_id', null)
            ->json('data.project.id');

        Sanctum::actingAs($manager);
        $this->postJson("/api/manager/projects/{$projectId}/assign-installer", [
            'installer_id' => $installerMem->id,
        ])->assertOk()->assertJsonPath('data.project.installer_id', $installerMem->id);

        // 4. Installer forwards -> documentation (documentator_id = null) -> ONLY docSup notified
        Sanctum::actingAs($installerMem);
        foreach (ProjectInstallerProof::PROOF_CODES as $code) {
            $this->post("/api/installer/projects/{$projectId}/proofs/{$code}", [
                'photo' => UploadedFile::fake()->image("{$code}.jpg", 500, 400),
                'latitude' => 28.5700,
                'longitude' => 77.3200,
            ], ['Accept' => 'application/json'])->assertOk();
        }
        $mp4Header = "\x00\x00\x00\x18ftypisom\x00\x00\x02\x00isomiso2mp41";
        $this->post("/api/installer/projects/{$projectId}/wiring-video", [
            'video' => UploadedFile::fake()->createWithContent('w.mp4', $mp4Header . str_repeat("\x00", 512)),
            'latitude' => 28.5700,
            'longitude' => 77.3200,
            'captured_at' => '2026-12-04T10:00:00+05:30',
        ], ['Accept' => 'application/json'])->assertOk();

        $checklist = array_map(fn (array $item) => $item + ['checked' => true], ProjectInstallerProof::FINAL_CHECKLIST_ITEMS);
        $this->postJson("/api/installer/projects/{$projectId}/forward-to-documentation", [
            'checklist_verified' => true,
            'checklist_items' => $checklist,
        ])->assertOk()
            ->assertJsonPath('data.current_stage', 'documentation')
            ->assertJsonPath('data.active_team', 'documentator')
            ->assertJsonPath('data.project.documentator_id', null);

        $this->assertGreaterThan(0, $docSup->notifications()->count());
        $this->assertSame(0, $docMem->notifications()->count());
        Sanctum::actingAs($docMem);
        $this->getJson('/api/documentator/projects')->assertOk()->assertJsonCount(0, 'data.projects.data');
        $this->getJson("/api/documentator/projects/{$projectId}")->assertStatus(403);

        Sanctum::actingAs($docSup);
        $this->postJson("/api/supervisor/projects/{$projectId}/assign-member", [
            'member_id' => $docMem->id,
        ])->assertOk()->assertJsonPath('data.project.documentator_id', $docMem->id);

        // 5. Documentator forwards -> subsidy_processing (subsidy_team_id = null) -> ONLY subSup notified
        Sanctum::actingAs($docMem);
        $this->post("/api/documentator/projects/{$projectId}/upload-pdf", [
            'documentator_compiled_pdf' => UploadedFile::fake()->create('doc.pdf', 120, 'application/pdf'),
        ], ['Accept' => 'application/json'])->assertOk();
        $this->postJson("/api/documentator/projects/{$projectId}/forward-to-subsidy")
            ->assertOk()
            ->assertJsonPath('data.current_stage', 'subsidy_processing')
            ->assertJsonPath('data.active_team', 'subsidy_team')
            ->assertJsonPath('data.project.subsidy_team_id', null);

        $this->assertGreaterThan(0, $subSup->notifications()->count());
        $this->assertSame(0, $subMem->notifications()->count());
        Sanctum::actingAs($subMem);
        $this->getJson('/api/subsidy/projects')->assertOk()->assertJsonCount(0, 'data.projects.data');

        Sanctum::actingAs($subSup);
        $this->postJson("/api/supervisor/projects/{$projectId}/assign-member", [
            'member_id' => $subMem->id,
        ])->assertOk()->assertJsonPath('data.project.subsidy_team_id', $subMem->id);

        // 6. Subsidy Reimbursed -> subsidy_collection (collection_team_id = null) -> ONLY colSup notified
        Sanctum::actingAs($subMem);
        $this->patchJson("/api/subsidy/projects/{$projectId}/update-status", [
            'central_subsidy_status' => 'subsidy_reimbursed',
            'central_disbursed_amount' => 78000,
        ])->assertOk()
            ->assertJsonPath('data.project.current_stage', 'subsidy_collection')
            ->assertJsonPath('data.project.active_team', 'collection_team')
            ->assertJsonPath('data.project.collection_team_id', null);

        $this->assertGreaterThan(0, $colSup->notifications()->count());
        $this->assertSame(0, $colMem->notifications()->count());
        Sanctum::actingAs($colMem);
        $this->getJson('/api/collection/projects')->assertOk()->assertJsonCount(0, 'data.projects.data');

        Sanctum::actingAs($colSup);
        $this->postJson("/api/supervisor/projects/{$projectId}/assign-member", [
            'member_id' => $colMem->id,
        ])->assertOk()->assertJsonPath('data.project.collection_team_id', $colMem->id);

        Sanctum::actingAs($colMem);
        $this->getJson('/api/collection/projects')->assertOk()->assertJsonPath('data.projects.data.0.id', $projectId);
        $this->patchJson("/api/collection/projects/{$projectId}/reconcile", [
            'central_received_amount' => 78000,
            'central_subsidy_status' => 'received',
            'collection_remarks' => 'Verified and closed via supervisor workflow.',
        ])->assertOk()->assertJsonPath('data.project.current_stage', 'closed');
    }
}
