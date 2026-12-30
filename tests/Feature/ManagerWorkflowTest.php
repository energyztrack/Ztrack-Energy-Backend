<?php

namespace Tests\Feature;

use App\Jobs\SendFcmPushJob;
use App\Models\InventoryItem;
use App\Models\InventoryTransaction;
use App\Models\Project;
use App\Models\User;
use App\Notifications\ZtrackPushNotification;
use App\Support\InventoryStockGuard;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class ManagerWorkflowTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('r2');
        $this->seed();
    }

    public function test_seeded_manager_account_and_admin_rbacs_work_across_api_and_web(): void
    {
        $manager = User::where('email', 'manager@ztrack.com')->firstOrFail();
        $this->assertSame('employee', $manager->role);
        $this->assertSame('manager', $manager->sub_role);
        $this->assertSame('manager', $manager->effectiveRole());
        $this->assertTrue((bool) $manager->is_active);

        $admin = User::where('role', 'admin')->firstOrFail();
        $superAdmin = User::where('role', 'super_admin')->firstOrFail();

        // Manager login returns /manager/projects route
        $loginRes = $this->postJson('/api/login', [
            'email' => 'manager@ztrack.com',
            'password' => 'Ztrack@123',
        ])->assertOk();
        $loginRes->assertJsonPath('data.user.sub_role', 'manager');
        $loginRes->assertJsonPath('data.redirect_to', '/manager/projects');

        // Admin can create a new manager employee and filter
        Sanctum::actingAs($admin);
        $createRes = $this->postJson('/api/admin/employees', [
            'name' => 'Second Operations Manager',
            'email' => 'manager2@ztrack.com',
            'phone' => '9877665544',
            'password' => 'Ztrack@123',
            'role' => 'employee',
            'sub_role' => 'manager',
            'assigned_pincodes' => ['201301'],
        ])->assertCreated();
        $createRes->assertJsonPath('data.employee.sub_role', 'manager');

        // Web portal routes for manager, admin, and super_admin
        foreach ([$manager, $admin, $superAdmin] as $actor) {
            $this->actingAs($actor)->get('/manager/projects')->assertOk();
        }

        // Non-manager employee cannot access /api/manager/*
        $installer = User::where('sub_role', 'installer')->firstOrFail();
        Sanctum::actingAs($installer);
        $this->getJson('/api/manager/projects')->assertStatus(403);
    }

    public function test_full_sales_exec_to_manager_inventory_edit_delete_dispatch_and_installer_unavailable_flow(): void
    {
        Queue::fake();

        $teleSales = User::where('sub_role', 'tele_sales')->firstOrFail();
        $salesExec = User::where('email', 'sales@ztrackenergy.com')->firstOrFail();
        $manager = User::where('email', 'manager@ztrack.com')->firstOrFail();
        $manager->update(['fcm_token' => 'fake-manager-fcm-token', 'is_supervisor' => true]);
        $installerA = User::where('sub_role', 'installer')->firstOrFail();
        $installerA->update(['fcm_token' => 'fake-installer-fcm-token']);
        $admin = User::where('role', 'admin')->firstOrFail();

        // Second active installer with 0 workload
        Sanctum::actingAs($admin);
        $installerBId = (int) $this->postJson('/api/admin/employees', [
            'name' => 'Spare Installer Team',
            'email' => 'spare.installer@ztrack.com',
            'phone' => '9888776655',
            'password' => 'Ztrack@123',
            'role' => 'employee',
            'sub_role' => 'installer',
            'assigned_pincodes' => ['201301'],
        ])->assertCreated()->json('data.employee.id');
        $installerB = User::findOrFail($installerBId);

        // Create Lead -> Assign Visit -> Sales Exec converts WITHOUT installer_id -> lands in manager_review & notifies Manager
        $leadId = $this->postJson('/api/public/inquiry', [
            'consumer_name' => 'Manager Pipeline Consumer',
            'phone' => '9876504433',
            'address' => 'Sector 63, Noida',
            'pincode' => '201301',
            'capacity_kw' => 5.00,
            'connection_type' => 'commercial',
        ])->assertCreated()->json('data.lead.id');

        $teleSupervisor = User::create([
            'name' => 'Mgr Tele Supervisor',
            'email' => 'tele.sup.mgr@ztrack.test',
            'phone' => '9876504401',
            'password' => bcrypt('Ztrack@123'),
            'role' => 'employee',
            'sub_role' => 'tele_sales',
            'is_supervisor' => true,
            'is_active' => true,
        ]);
        $teleSupervisor->syncRoles(['tele_sales']);

        $execSupervisor = User::create([
            'name' => 'Mgr Exec Supervisor',
            'email' => 'exec.sup.mgr@ztrack.test',
            'phone' => '9876504402',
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
        $this->post("/api/executive/visits/{$leadId}/validate-selfie", [
            'selfie' => UploadedFile::fake()->image('selfie.jpg', 900, 700),
            'latitude' => 28.6280,
            'longitude' => 77.3650,
        ], ['Accept' => 'application/json'])->assertOk();

        $this->post("/api/executive/visits/{$leadId}/submit-assessment", [
            'roof_type' => 'rcc_flat',
            'project_capacity' => 5.00,
            'no_of_modules' => 9,
            'module_wp' => 550,
            'latitude' => 28.6280,
            'longitude' => 77.3650,
        ], ['Accept' => 'application/json'])->assertCreated();

        $agreeRes = $this->post("/api/executive/visits/{$leadId}/submit-agreement", [
            'aadhaar_front' => UploadedFile::fake()->image('af.jpg', 800, 600),
            'aadhaar_back' => UploadedFile::fake()->image('ab.jpg', 800, 600),
            'pan_front' => UploadedFile::fake()->image('pf.jpg', 800, 600),
            'cancelled_cheque_image' => UploadedFile::fake()->image('cc.jpg', 800, 600),
            'electricity_bill_pdf' => UploadedFile::fake()->create('bill.pdf', 120, 'application/pdf'),
            'vendor_customer_agreement_pdf' => UploadedFile::fake()->create('agr.pdf', 150, 'application/pdf'),
            'installation_site_image' => UploadedFile::fake()->image('site.jpg', 900, 700),
            'consumer_signature_image' => UploadedFile::fake()->image('sig.png', 300, 120),
            'latitude' => 28.6280,
            'longitude' => 77.3650,
        ], ['Accept' => 'application/json'])
            ->assertCreated()
            ->assertJsonPath('data.project.current_stage', 'manager_review')
            ->assertJsonPath('data.project.active_team', 'manager')
            ->assertJsonPath('data.project.installer_id', null);

        $projectId = (int) $agreeRes->json('data.project.id');

        // Verify Manager received DB + queued FCM notification
        $this->assertTrue(
            $manager->notifications()->where('type', ZtrackPushNotification::class)->exists()
        );
        Queue::assertPushed(SendFcmPushJob::class);

        // Manager queues & opens packet
        Sanctum::actingAs($manager);
        $this->getJson('/api/manager/projects?tab=pending')
            ->assertOk()
            ->assertJsonPath('data.counts.pending', 1)
            ->assertJsonPath('data.projects.data.0.id', $projectId);

        $this->getJson("/api/manager/projects/{$projectId}")
            ->assertOk()
            ->assertJsonPath('data.consumer_details.consumer_name', 'Manager Pipeline Consumer')
            ->assertJsonPath('data.solar_panel_quantity_taken', 0);

        $this->actingAs($manager)->get("/manager/projects/{$projectId}")->assertOk();

        // Multi-item batch issue -> PUT quantity update -> DELETE restock
        $panel = InventoryItem::where('category', 'solar_panel')->firstOrFail();
        $wire = InventoryItem::where('category', 'dc_wire')->firstOrFail();
        $panelStart = (int) $panel->available_quantity;
        $wireStart = (int) $wire->available_quantity;

        Cache::put('admin_overview_kpis', ['stale' => true], 60);

        $issueRes = $this->postJson("/api/manager/projects/{$projectId}/inventory-quantities", [
            'items' => [
                ['inventory_item_id' => $panel->id, 'quantity_used' => 9],
                ['inventory_item_id' => $wire->id, 'quantity_used' => 40],
            ],
        ])->assertCreated();

        $issueRes->assertJsonPath('data.solar_panel_quantity_taken', 9);
        $this->assertFalse(Cache::has('admin_overview_kpis'));
        $this->assertSame($panelStart - 9, (int) $panel->fresh()->available_quantity);
        $this->assertSame($wireStart - 40, (int) $wire->fresh()->available_quantity);

        $entries = collect($issueRes->json('data.inventory_issue_entries'));
        $panelTxId = (int) $entries->firstWhere('inventory_item_id', $panel->id)['transaction_id'];
        $wireTxId = (int) $entries->firstWhere('inventory_item_id', $wire->id)['transaction_id'];

        // PUT updates Panels from 9 -> 10 (deducts 1 more)
        $putRes = $this->putJson("/api/manager/projects/{$projectId}/inventory-quantities/{$panelTxId}", [
            'quantity_used' => 10,
        ])->assertOk();
        $putRes->assertJsonPath('data.solar_panel_quantity_taken', 10);
        $this->assertSame($panelStart - 10, (int) $panel->fresh()->available_quantity);

        // DELETE removes DC Wire allocation (restocks +40)
        $this->deleteJson("/api/manager/projects/{$projectId}/inventory-quantities/{$wireTxId}")->assertOk();
        $this->assertSame($wireStart, (int) $wire->fresh()->available_quantity);

        // Ledger integrity check: initial + SUM(quantity_change) == available_quantity
        $panelLedgerSum = (int) InventoryTransaction::where('project_id', $projectId)
            ->where('inventory_item_id', $panel->id)
            ->sum('quantity_change');
        $this->assertSame(-10, $panelLedgerSum);

        // Assign Installer A and dispatch -> installs_onsite
        $this->postJson("/api/manager/projects/{$projectId}/assign-installer", [
            'installer_id' => $installerA->id,
            'remarks' => 'Urgent Rooftop Site',
        ])
            ->assertOk()
            ->assertJsonPath('data.project.current_stage', 'installers_onsite')
            ->assertJsonPath('data.project.active_team', 'installer')
            ->assertJsonPath('data.project.installer_id', $installerA->id);

        // Installer marks Unavailable -> returns project to manager_review and notifies Manager
        Sanctum::actingAs($installerA);
        $this->postJson("/api/installer/projects/{$projectId}/mark-unavailable", [
            'reason' => 'Team busy on breakdown call',
        ])
            ->assertOk()
            ->assertJsonPath('data.project.current_stage', 'manager_review')
            ->assertJsonPath('data.project.active_team', 'manager')
            ->assertJsonPath('data.project.installer_id', null)
            ->assertJsonPath('data.reason', 'Team busy on breakdown call');

        $this->assertDatabaseHas('projects', [
            'id' => $projectId,
            'current_stage' => 'manager_review',
            'active_team' => 'manager',
            'installer_id' => null,
        ]);
        $this->assertDatabaseHas('project_updates', [
            'project_id' => $projectId,
            'update_type' => 'installer_unavailable',
        ]);

        // Manager queue & detail views surface the unavailability reason
        Sanctum::actingAs($manager);
        $this->getJson('/api/manager/projects?tab=pending')
            ->assertOk()
            ->assertJsonPath('data.projects.data.0.returned_by_installer', true)
            ->assertJsonPath('data.projects.data.0.installer_unavailable_reason', 'Team busy on breakdown call');

        $this->getJson("/api/manager/projects/{$projectId}")
            ->assertOk()
            ->assertJsonPath('data.returned_by_installer', true)
            ->assertJsonPath('data.installer_unavailable_reason', 'Team busy on breakdown call');

        // Manager reassigns to Installer B
        $availRes = $this->getJson('/api/manager/installers/available?pincode=201301')->assertOk();
        $this->assertNotEmpty($availRes->json('data.installers'));

        $this->postJson("/api/manager/projects/{$projectId}/assign-installer", [
            'installer_id' => $installerB->id,
        ])
            ->assertOk()
            ->assertJsonPath('data.project.installer_id', $installerB->id)
            ->assertJsonPath('data.project.current_stage', 'installers_onsite');

        // Once reassigned, returned_by_installer flag clears
        $this->getJson("/api/manager/projects/{$projectId}")
            ->assertOk()
            ->assertJsonPath('data.returned_by_installer', false)
            ->assertJsonPath('data.installer_unavailable_reason', null);

        // Admin can also reassign manager_id cleanly
        Sanctum::actingAs($admin);
        $this->patchJson("/api/admin/projects/{$projectId}/assignments", [
            'manager_id' => $manager->id,
        ])->assertOk()->assertJsonPath('data.project.manager_id', $manager->id);
    }

    public function test_manager_creation_handles_missing_spatie_role_employee_code_collisions_and_422_duplicates(): void
    {
        $admin = User::where('role', 'admin')->firstOrFail();
        Sanctum::actingAs($admin);

        // Simulate a stale DB where Spatie's `manager` role was not yet seeded
        \Spatie\Permission\Models\Role::where('name', 'manager')->delete();
        app(\Spatie\Permission\PermissionRegistrar::class)->forgetCachedPermissions();

        // Pre-occupy a future sequential ZEMP code to verify collision-free auto-generation
        $otherUser = User::factory()->employee('installer')->create();
        $nextId = (int) (\App\Models\EmployeeProfile::max('id') ?? 0) + 1;
        $occupiedCode = 'ZEMP-' . str_pad((string) $nextId, 4, '0', STR_PAD_LEFT);
        $otherUser->employeeProfile()->update(['employee_code' => $occupiedCode]);

        $res = $this->postJson('/api/admin/employees', [
            'name' => 'Resilient Ops Manager',
            'email' => 'Resilient.Manager@ztrack.com',
            'phone' => '9811223344',
            'password' => 'Ztrack@123',
            'role' => 'employee',
            'sub_role' => 'manager',
            'is_supervisor' => true,
        ])->assertCreated()
            ->assertJsonPath('data.employee.role', 'employee')
            ->assertJsonPath('data.employee.sub_role', 'manager')
            ->assertJsonPath('data.employee.is_supervisor', false);

        $generatedCode = $res->json('data.employee.employee_profile.employee_code');
        $this->assertMatchesRegularExpression('/^ZEMP-\d{4}$/', (string) $generatedCode);
        $this->assertNotSame($occupiedCode, $generatedCode);

        // Duplicate email (case-insensitive) returns 422 with clear field message
        $this->postJson('/api/admin/employees', [
            'name' => 'Dup Email',
            'email' => 'resilient.manager@ztrack.com',
            'phone' => '9811223399',
            'password' => 'Ztrack@123',
            'role' => 'employee',
            'sub_role' => 'manager',
        ])->assertStatus(422)
            ->assertJsonPath('message', 'This email address is already registered.')
            ->assertJsonPath('errors.email.0', 'This email address is already registered.');

        // Duplicate phone returns 422 with clear field message
        $this->postJson('/api/admin/employees', [
            'name' => 'Dup Phone',
            'email' => 'unique.manager@ztrack.com',
            'phone' => '9811223344',
            'password' => 'Ztrack@123',
            'role' => 'employee',
            'sub_role' => 'manager',
        ])->assertStatus(422)
            ->assertJsonPath('message', 'This phone number is already registered.')
            ->assertJsonPath('errors.phone.0', 'This phone number is already registered.');
    }
}
