<?php

namespace Tests\Feature;

use App\Models\InventoryItem;
use App\Models\Lead;
use App\Models\Project;
use App\Models\ProjectEquipmentSerial;
use App\Models\ProjectKycDocument;
use App\Models\SiteAssessmentForm;
use App\Models\User;
use Database\Seeders\InventorySeeder;
use Database\Seeders\RolePermissionSeeder;
use Database\Seeders\UserSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class AdminParityAndRbacTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed([RolePermissionSeeder::class, UserSeeder::class, InventorySeeder::class]);
        Storage::fake('r2_local_fallback');
    }

    public function test_admin_and_super_admin_can_access_all_operational_and_departmental_api_routes_without_403(): void
    {
        $superAdmin = User::where('role', 'super_admin')->firstOrFail();
        $admin = User::where('role', 'admin')->firstOrFail();
        $teleSales = User::where('sub_role', 'tele_sales')->firstOrFail();
        $salesExec = User::where('sub_role', 'sales_executive')->firstOrFail();
        $installer = User::where('sub_role', 'installer')->firstOrFail();
        $docUser = User::where('sub_role', 'documentator')->firstOrFail();
        $subUser = User::where('sub_role', 'subsidy_team')->firstOrFail();
        $collUser = User::where('sub_role', 'collection_team')->firstOrFail();

        $lead = Lead::create([
            'source' => 'tele_sales_call',
            'consumer_name' => 'Ramesh Parity Consumer',
            'phone' => '9876501111',
            'address' => 'Sector 18, Noida',
            'city' => 'Noida',
            'state' => 'UP',
            'pincode' => '201301',
            'capacity_kw' => 3.0,
            'current_stage' => 'visit_assigned',
            'active_team' => 'sales_executive',
            'tele_sales_id' => $teleSales->id,
            'sales_executive_id' => $salesExec->id,
            'scheduled_visit_date' => now()->toDateString(),
        ]);

        $project = Project::create([
            'lead_id' => $lead->id,
            'tele_sales_id' => $teleSales->id,
            'sales_executive_id' => $salesExec->id,
            'installer_id' => $installer->id,
            'documentator_id' => $docUser->id,
            'subsidy_team_id' => $subUser->id,
            'collection_team_id' => $collUser->id,
            'current_stage' => 'subsidy_processing',
            'active_team' => 'subsidy_team',
            'status' => 'undergoing',
            'total_value' => 165000,
        ]);

        foreach ([$superAdmin, $admin] as $actor) {
            Sanctum::actingAs($actor);

            // Admin oversight routes
            $this->getJson('/api/admin/overview')->assertOk();
            $this->getJson('/api/admin/daily-occupancy')->assertOk();
            $this->getJson('/api/admin/reports')->assertOk();
            $this->getJson('/api/admin/employees')->assertOk();
            $this->getJson('/api/admin/inventory')->assertOk();
            $this->getJson('/api/admin/inventory/transactions')->assertOk();
            $this->getJson('/api/admin/equipment-serials')->assertOk();
            $this->getJson('/api/admin/leads')->assertOk();
            $this->getJson('/api/admin/projects')->assertOk();
            $this->getJson("/api/admin/projects/{$project->id}")->assertOk();
            $this->getJson('/api/admin/quotations')->assertOk();
            $this->getJson('/api/admin/kyc-vault')->assertOk();
            $this->getJson('/api/admin/subsidies')->assertOk();

            // Departmental workspaces (even when assigned to specific other employees)
            $this->getJson('/api/telesales/leads')->assertOk();
            $this->getJson("/api/telesales/leads/{$lead->id}")->assertOk();
            $this->getJson('/api/telesales/follow-ups')->assertOk();
            $this->getJson('/api/telesales/executives/available?pincode=201301')->assertOk();

            $this->getJson('/api/executive/visits')->assertOk();
            $this->getJson("/api/executive/visits/{$lead->id}")->assertOk();

            $this->getJson('/api/installer/projects')->assertOk();
            $this->getJson("/api/installer/projects/{$project->id}")->assertOk();

            $this->getJson('/api/documentator/projects')->assertOk();
            $this->getJson("/api/documentator/projects/{$project->id}")->assertOk();

            $this->getJson('/api/subsidy/projects')->assertOk();
            $this->getJson('/api/collection/projects')->assertOk();
        }

        // Super Admin exclusive governance routes pass for super_admin
        Sanctum::actingAs($superAdmin);
        $this->getJson('/api/super-admin/admins')->assertOk();
        $this->getJson('/api/super-admin/form-definitions')->assertOk();
        $this->getJson('/api/super-admin/audit-logs')->assertOk();

        // Admin & Super Admin can trigger subsidy disbursement -> collection alert & reconcile
        Sanctum::actingAs($admin);
        $this->patchJson("/api/subsidy/projects/{$project->id}/update-status", [
            'central_subsidy_status' => 'disbursed',
            'central_expected_amount' => 78000,
        ])->assertOk()->assertJsonPath('data.collection_alert_triggered', true);

        $this->patchJson("/api/collection/projects/{$project->id}/reconcile", [
            'central_subsidy_status' => 'received',
            'state_subsidy_status' => 'received',
        ])->assertOk();
    }

    public function test_admin_parity_enhancements_pins_serials_follow_up_bucket_kyc_vault_and_21_checklist(): void
    {
        $admin = User::where('role', 'admin')->firstOrFail();
        Sanctum::actingAs($admin);

        // 1. Employee 4-digit PIN creation & deletion (clear_pin)
        $empRes = $this->postJson('/api/admin/employees', [
            'name' => 'PIN Test Installer',
            'phone' => '9876509988',
            'password' => 'Ztrack@123',
            'role' => 'employee',
            'sub_role' => 'installer',
            'pin_code' => '4567',
            'assigned_pincodes' => ['201301'],
        ])->assertCreated()->assertJsonPath('data.employee.has_pin', true);

        $empId = $empRes->json('data.employee.id');

        $this->putJson("/api/admin/employees/{$empId}", [
            'clear_pin' => true,
        ])->assertOk()->assertJsonPath('data.employee.has_pin', false);

        $this->postJson('/api/installer/pin-login', [
            'phone' => '9876509988',
            'pin_code' => '4567',
        ])->assertStatus(401);

        // 2. Follow-Up bucket on /api/admin/leads
        Sanctum::actingAs($admin);
        $followUpLead = Lead::create([
            'source' => 'tele_sales_call',
            'consumer_name' => 'FollowUp Filter Lead',
            'phone' => '9876502222',
            'address' => 'Indirapuram',
            'pincode' => '201014',
            'capacity_kw' => 3.0,
            'current_stage' => 'tele_follow_up',
            'active_team' => 'tele_sales',
        ]);

        $this->getJson('/api/admin/leads?bucket=follow_up')
            ->assertOk()
            ->assertJsonFragment(['reference_no' => $followUpLead->reference_no])
            ->assertJsonPath('data.analytics.follow_up', 1);

        // 3. Equipment serial search & 21-point proof checklist & KYC vault PDFs
        $inv = InventoryItem::firstOrFail();
        $installer = User::where('sub_role', 'installer')->firstOrFail();
        $project = Project::create([
            'lead_id' => $followUpLead->id,
            'installer_id' => $installer->id,
            'current_stage' => 'installers_onsite',
            'active_team' => 'installer',
            'status' => 'undergoing',
        ]);

        ProjectEquipmentSerial::create([
            'project_id' => $project->id,
            'inventory_item_id' => $inv->id,
            'installer_id' => $installer->id,
            'equipment_type' => 'solar_panel',
            'serial_number' => 'SN-ADMIN-SEARCH-999',
            'quantity_used' => 2,
            'equipment_photo_r2_url' => 'https://media.ztrackenergy.com/eq/999.jpg',
            'scanned_at' => now(),
        ]);

        $this->getJson('/api/admin/equipment-serials?search=ADMIN-SEARCH-999')
            ->assertOk()
            ->assertJsonFragment(['serial_number' => 'SN-ADMIN-SEARCH-999']);

        $this->getJson("/api/admin/projects/{$project->id}")
            ->assertOk()
            ->assertJsonCount(21, 'data.media_summary.proof_checklist');

        SiteAssessmentForm::create([
            'lead_id' => $followUpLead->id,
            'project_id' => $project->id,
            'filled_by_user_id' => $admin->id,
            'date_of_dev_done' => now()->toDateString(),
            'client_name' => $followUpLead->consumer_name,
            'project_capacity' => $followUpLead->capacity_kw,
            'roof_type' => 'rcc_flat',
            'assessment_pdf_r2_url' => 'https://media.ztrackenergy.com/assess/a1.pdf',
        ]);

        ProjectKycDocument::create([
            'lead_id' => $followUpLead->id,
            'project_id' => $project->id,
            'uploaded_by_user_id' => $admin->id,
            'aadhaar_front_r2_url' => 'https://media.ztrackenergy.com/kyc/af.jpg',
            'verification_status' => 'pending',
        ]);

        $this->getJson('/api/admin/kyc-vault')
            ->assertOk()
            ->assertJsonFragment(['assessment_pdf_r2_url' => 'https://media.ztrackenergy.com/assess/a1.pdf']);
    }
}
