<?php

namespace Tests\Feature;

use App\Models\AuditLog;
use App\Models\ConsumerDetailDiscrepancy;
use App\Models\InventoryItem;
use App\Models\InventoryTransaction;
use App\Models\Lead;
use App\Models\Project;
use App\Models\ProjectEquipmentSerial;
use App\Models\ProjectKycDocument;
use App\Models\ProjectSubsidyAndCollection;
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

class FormEditabilityTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed([RolePermissionSeeder::class, UserSeeder::class, InventorySeeder::class]);
        Storage::fake('r2_local_fallback');
    }

    public function test_leads_editability_for_telesales_and_admin_with_payment_mode_recalculation(): void
    {
        $teleSales = User::where('sub_role', 'tele_sales')->firstOrFail();
        $admin = User::where('role', 'admin')->firstOrFail();

        $followUpLead = Lead::create([
            'source' => 'tele_sales_call',
            'consumer_name' => 'Editable Lead',
            'phone' => '9876543210',
            'address' => 'Sector 10, Noida',
            'city' => 'Noida',
            'state' => 'UP',
            'pincode' => '201301',
            'capacity_kw' => 3.0,
            'current_stage' => 'follow_up',
            'active_team' => 'tele_sales',
            'tele_sales_id' => $teleSales->id,
        ]);

        $this->assertSame(Lead::PAYMENT_POST_CONNECTION, $followUpLead->payment_mode);

        Sanctum::actingAs($teleSales);
        $res = $this->putJson("/api/leads/{$followUpLead->id}", [
            'consumer_name' => 'Updated Lead Name',
            'capacity_kw' => 5.0,
            'follow_up_remarks' => 'Customer upgraded system size',
        ]);
        $res->assertOk();
        $res->assertJsonPath('data.lead.consumer_name', 'Updated Lead Name');
        $res->assertJsonPath('data.lead.payment_mode', Lead::PAYMENT_PRE_PAYMENT);

        $this->assertDatabaseHas('audit_logs', [
            'action' => 'EDITED_LEAD',
            'target_table' => 'leads',
            'target_id' => $followUpLead->id,
        ]);

        // Tele-Sales cannot edit lead once it is installers_onsite
        $onsiteLead = Lead::create([
            'source' => 'tele_sales_call',
            'consumer_name' => 'Locked Lead',
            'phone' => '9876543211',
            'address' => 'Sector 12, Noida',
            'city' => 'Noida',
            'state' => 'UP',
            'pincode' => '201301',
            'capacity_kw' => 3.0,
            'current_stage' => 'installers_onsite',
            'active_team' => 'installer',
            'tele_sales_id' => $teleSales->id,
        ]);

        $this->putJson("/api/leads/{$onsiteLead->id}", [
            'consumer_name' => 'Blocked Edit',
        ])->assertStatus(403);

        // Admin can edit at any stage
        Sanctum::actingAs($admin);
        $this->putJson("/api/leads/{$onsiteLead->id}", [
            'consumer_name' => 'Admin Override Name',
        ])->assertOk()
            ->assertJsonPath('data.lead.consumer_name', 'Admin Override Name');
    }

    public function test_quotations_editability_and_r2_pdf_regeneration(): void
    {
        $teleSales = User::where('sub_role', 'tele_sales')->firstOrFail();
        $salesExec = User::where('sub_role', 'sales_executive')->firstOrFail();
        $superAdmin = User::where('role', 'super_admin')->firstOrFail();

        $lead = Lead::create([
            'source' => 'tele_sales_call',
            'consumer_name' => 'Quote Consumer',
            'phone' => '9876500001',
            'address' => 'Plot 5, Noida',
            'state' => 'UP',
            'pincode' => '201301',
            'capacity_kw' => 3.0,
            'current_stage' => 'lead',
            'active_team' => 'tele_sales',
            'tele_sales_id' => $teleSales->id,
        ]);

        Sanctum::actingAs($teleSales);
        $createRes = $this->postJson('/api/quotations/generate', [
            'lead_id' => $lead->id,
            'name' => $lead->consumer_name,
            'mobile' => $lead->phone,
            'state' => 'UP',
            'quoteFor' => 'RESIDENTIAL',
            'systemType' => 'On-Grid',
            'capacity' => 3,
            'rate' => 55000,
        ])->assertStatus(201);

        $quoteId = $createRes->json('data.quotation_id');
        $oldPdfUrl = $createRes->json('data.pdf_r2_url');
        $oldNetPayable = (float) $createRes->json('data.quotation.net_payable');

        // Creator edits rate -> 200, net_payable & pdf_r2_url change
        $editRes = $this->putJson("/api/quotations/{$quoteId}", [
            'rate' => 60000,
        ])->assertOk();

        $newPdfUrl = $editRes->json('data.pdf_r2_url');
        $newNetPayable = (float) $editRes->json('data.quotation.net_payable');
        $this->assertNotSame($oldPdfUrl, $newPdfUrl);
        $this->assertGreaterThan($oldNetPayable, $newNetPayable);
        $this->assertDatabaseHas('audit_logs', [
            'action' => 'EDITED_QUOTATION',
            'target_table' => 'quotations',
            'target_id' => $quoteId,
        ]);

        // Non-creator sales executive -> 403
        Sanctum::actingAs($salesExec);
        $this->putJson("/api/quotations/{$quoteId}", [
            'rate' => 50000,
        ])->assertStatus(403);

        // Super admin -> 200
        Sanctum::actingAs($superAdmin);
        $this->putJson("/api/quotations/{$quoteId}", [
            'rate' => 58000,
        ])->assertOk()
            ->assertJsonPath('data.quotation.rate', '58000.00');
    }

    public function test_site_assessment_editability_discrepancy_recheck_and_pdf_regeneration(): void
    {
        $teleSales = User::where('sub_role', 'tele_sales')->firstOrFail();
        $salesExec = User::where('sub_role', 'sales_executive')->firstOrFail();
        $admin = User::where('role', 'admin')->firstOrFail();

        $lead = Lead::create([
            'source' => 'tele_sales_call',
            'consumer_name' => 'Original Consumer',
            'phone' => '9876500002',
            'address' => 'Sector 21, Noida',
            'state' => 'UP',
            'pincode' => '201301',
            'capacity_kw' => 4.0,
            'connection_type' => 'residential',
            'current_stage' => 'visit_assigned',
            'active_team' => 'sales_executive',
            'tele_sales_id' => $teleSales->id,
            'sales_executive_id' => $salesExec->id,
        ]);

        $form = SiteAssessmentForm::create([
            'lead_id' => $lead->id,
            'filled_by_user_id' => $salesExec->id,
            'date_of_dev_done' => now()->toDateString(),
            'client_name' => 'Original Consumer',
            'state_name' => 'UP',
            'location' => 'Sector 21, Noida',
            'no_of_floors' => 1,
            'project_capacity' => 4.0,
            'module_wp' => 550,
            'roof_type' => 'rcc_flat',
            'onsite_consumer_json' => [
                'site_consumer_name' => 'Original Consumer',
                'site_phone' => '9876500002',
                'site_address' => 'Sector 21, Noida',
                'site_connection_type' => 'residential',
            ],
            'assessment_pdf_r2_url' => 'https://example.test/old-assessment.pdf',
        ]);

        // Assigned sales exec edits while in visit_assigned -> 200 & PDF regenerated
        Sanctum::actingAs($salesExec);
        $res = $this->putJson("/api/site-assessments/{$form->id}", [
            'roof_type' => 'metallic_shed',
            'remark_details' => 'Updated structure dimensions',
        ])->assertOk();

        $newAssessmentUrl = $res->json('data.assessment_pdf_r2_url');
        $this->assertNotEmpty($newAssessmentUrl);
        $this->assertNotSame('https://example.test/old-assessment.pdf', $newAssessmentUrl);

        // Once project moves to installers_onsite, exec can still edit & re-run discrepancy check
        $project = Project::create([
            'lead_id' => $lead->id,
            'tele_sales_id' => $teleSales->id,
            'sales_executive_id' => $salesExec->id,
            'current_stage' => 'installers_onsite',
            'active_team' => 'installer',
            'status' => 'upcoming',
            'total_value' => 200000,
        ]);
        $lead->update(['current_stage' => 'installers_onsite', 'active_team' => 'installer']);
        $form->update(['project_id' => $project->id]);

        $discRes = $this->putJson("/api/site-assessments/{$form->id}", [
            'site_consumer_name' => 'Changed Onsite Consumer',
        ])->assertOk();
        $discRes->assertJsonPath('data.discrepancy_detected', true);
        $this->assertNotEmpty($discRes->json('data.discrepancy_pdf_r2_url'));
        $this->assertDatabaseHas('consumer_detail_discrepancies', [
            'project_id' => $project->id,
        ]);

        // Lock once moved to documentation
        $project->update(['current_stage' => 'documentation', 'active_team' => 'documentator']);
        $lead->update(['current_stage' => 'documentation', 'active_team' => 'documentator']);

        $this->putJson("/api/site-assessments/{$form->id}", [
            'remark_details' => 'Should fail after doc lock',
        ])->assertStatus(403);

        // Admin can still edit at documentation stage
        Sanctum::actingAs($admin);
        $this->putJson("/api/site-assessments/{$form->id}", [
            'remark_details' => 'Admin edited after lock',
        ])->assertOk()
            ->assertJsonPath('data.site_assessment_form.remark_details', 'Admin edited after lock');
    }

    public function test_kyc_and_documentator_slot_replacements_and_permissions(): void
    {
        $salesExec = User::where('sub_role', 'sales_executive')->firstOrFail();
        $documentator = User::where('sub_role', 'documentator')->firstOrFail();
        $admin = User::where('role', 'admin')->firstOrFail();

        $lead = Lead::create([
            'source' => 'tele_sales_call',
            'consumer_name' => 'Doc Replace Consumer',
            'phone' => '9876500003',
            'address' => 'Sector 50, Noida',
            'pincode' => '201301',
            'capacity_kw' => 3.0,
            'current_stage' => 'installers_onsite',
            'active_team' => 'installer',
        ]);

        $project = Project::create([
            'lead_id' => $lead->id,
            'sales_executive_id' => $salesExec->id,
            'documentator_id' => $documentator->id,
            'current_stage' => 'installers_onsite',
            'active_team' => 'installer',
            'status' => 'undergoing',
            'total_value' => 150000,
        ]);

        $kyc = ProjectKycDocument::create([
            'lead_id' => $lead->id,
            'project_id' => $project->id,
            'uploaded_by_user_id' => $salesExec->id,
            'aadhaar_front_r2_url' => 'https://example.test/old-aadhaar.jpg',
            'verification_status' => 'verified',
        ]);

        // Sales Exec replaces aadhaar_front while installers_onsite
        Sanctum::actingAs($salesExec);
        $res = $this->post("/api/projects/{$project->id}/documents/update", [
            'aadhaar_front' => UploadedFile::fake()->image('new_aadhaar.jpg', 800, 600),
            'latitude' => 28.5355,
            'longitude' => 77.3910,
        ], ['Accept' => 'application/json'])->assertOk();

        $newAadhaarUrl = $res->json('data.kyc_documents.aadhaar_front_r2_url');
        $this->assertNotSame('https://example.test/old-aadhaar.jpg', $newAadhaarUrl);
        $this->assertSame('pending', $res->json('data.kyc_documents.verification_status'));

        // Sales Exec cannot replace documentator_compiled_pdf -> 403
        $this->post("/api/projects/{$project->id}/documents/update", [
            'documentator_compiled_pdf' => UploadedFile::fake()->create('compiled.pdf', 100, 'application/pdf'),
        ], ['Accept' => 'application/json'])->assertStatus(403);

        // Move project to documentation: Documentator replaces compiled PDF -> 200
        $project->update(['current_stage' => 'documentation', 'active_team' => 'documentator']);
        Sanctum::actingAs($documentator);
        $docRes = $this->post("/api/projects/{$project->id}/documents/update", [
            'documentator_compiled_pdf' => UploadedFile::fake()->create('compiled.pdf', 100, 'application/pdf'),
        ], ['Accept' => 'application/json'])->assertOk();
        $this->assertNotEmpty($docRes->json('data.kyc_documents.documentator_compiled_pdf_r2_url'));

        // Admin can replace any slot at any stage
        Sanctum::actingAs($admin);
        $this->post("/api/projects/{$project->id}/documents/update", [
            'aadhaar_back' => UploadedFile::fake()->image('admin_aadhaar_back.jpg', 640, 480),
            'notary_document_pdf' => UploadedFile::fake()->create('notary.pdf', 120, 'application/pdf'),
        ], ['Accept' => 'application/json'])->assertOk();

        $this->assertDatabaseHas('audit_logs', [
            'action' => 'REPLACED_PROJECT_DOCUMENTS',
            'target_table' => 'project_kyc_documents',
            'target_id' => $kyc->id,
        ]);
    }

    public function test_equipment_serial_edit_and_delete_adjusts_inventory_atomically(): void
    {
        $installer = User::where('sub_role', 'installer')->firstOrFail();
        $admin = User::where('role', 'admin')->firstOrFail();
        $item = InventoryItem::firstOrFail();
        $initialStock = (int) $item->available_quantity;

        $lead = Lead::create([
            'source' => 'tele_sales_call',
            'consumer_name' => 'Serial Consumer',
            'phone' => '9876500004',
            'address' => 'Sector 62, Noida',
            'pincode' => '201301',
            'capacity_kw' => 3.0,
            'current_stage' => 'installers_onsite',
            'active_team' => 'installer',
        ]);

        $project = Project::create([
            'lead_id' => $lead->id,
            'installer_id' => $installer->id,
            'current_stage' => 'installers_onsite',
            'active_team' => 'installer',
            'status' => 'undergoing',
            'total_value' => 150000,
        ]);

        // Observer deducts 1 unit on create
        $serial = ProjectEquipmentSerial::create([
            'project_id' => $project->id,
            'inventory_item_id' => $item->id,
            'installer_id' => $installer->id,
            'equipment_type' => 'solar_panel',
            'serial_number' => 'SN-EDIT-001',
            'quantity_used' => 1,
            'equipment_photo_r2_url' => 'https://example.test/serial.jpg',
            'scanned_at' => now(),
        ]);

        $this->assertSame($initialStock - 1, (int) $item->fresh()->available_quantity);

        // Installer updates quantity 1 -> 3: available drops by 2 more
        Sanctum::actingAs($installer);
        $this->putJson("/api/projects/{$project->id}/equipment-serials/{$serial->id}", [
            'serial_number' => 'sn-edit-001-rev',
            'quantity_used' => 3,
        ])->assertOk()
            ->assertJsonPath('data.equipment_serial.serial_number', 'SN-EDIT-001-REV')
            ->assertJsonPath('data.inventory_balance_after', $initialStock - 3);

        $this->assertSame($initialStock - 3, (int) $item->fresh()->available_quantity);
        $this->assertDatabaseHas('inventory_transactions', [
            'project_id' => $project->id,
            'inventory_item_id' => $item->id,
            'transaction_type' => 'installer_out',
            'quantity_change' => -2,
        ]);

        // Delete restores all 3 units
        $this->deleteJson("/api/projects/{$project->id}/equipment-serials/{$serial->id}")
            ->assertOk()
            ->assertJsonPath('data.inventory_balance_after', $initialStock);
        $this->assertSame($initialStock, (int) $item->fresh()->available_quantity);
        $this->assertDatabaseMissing('project_equipment_serials', ['id' => $serial->id]);
        $this->assertDatabaseHas('inventory_transactions', [
            'project_id' => $project->id,
            'inventory_item_id' => $item->id,
            'transaction_type' => 'installer_return',
            'quantity_change' => 3,
        ]);

        // Create another serial, move project to documentation -> installer blocked (403), admin allowed (200)
        $serial2 = ProjectEquipmentSerial::create([
            'project_id' => $project->id,
            'inventory_item_id' => $item->id,
            'installer_id' => $installer->id,
            'equipment_type' => 'solar_inverter',
            'serial_number' => 'INV-EDIT-002',
            'quantity_used' => 1,
            'equipment_photo_r2_url' => 'https://example.test/inv.jpg',
            'scanned_at' => now(),
        ]);

        $project->update(['current_stage' => 'documentation', 'active_team' => 'documentator']);
        $this->putJson("/api/projects/{$project->id}/equipment-serials/{$serial2->id}", [
            'serial_number' => 'INV-BLOCKED',
        ])->assertStatus(403);

        Sanctum::actingAs($admin);
        $this->putJson("/api/projects/{$project->id}/equipment-serials/{$serial2->id}", [
            'serial_number' => 'INV-ADMIN-FIXED',
        ])->assertOk()
            ->assertJsonPath('data.equipment_serial.serial_number', 'INV-ADMIN-FIXED');
    }

    public function test_subsidy_and_collection_field_level_edit_permissions(): void
    {
        $subsidyUser = User::where('sub_role', 'subsidy_team')->firstOrFail();
        $collectionUser = User::where('sub_role', 'collection_team')->firstOrFail();
        $admin = User::where('role', 'admin')->firstOrFail();

        $lead = Lead::create([
            'source' => 'tele_sales_call',
            'consumer_name' => 'Subsidy Consumer',
            'phone' => '9876500005',
            'address' => 'Sector 70, Noida',
            'pincode' => '201301',
            'capacity_kw' => 3.0,
            'current_stage' => 'subsidy_processing',
            'active_team' => 'subsidy_team',
        ]);

        $project = Project::create([
            'lead_id' => $lead->id,
            'subsidy_team_id' => $subsidyUser->id,
            'collection_team_id' => $collectionUser->id,
            'current_stage' => 'subsidy_processing',
            'active_team' => 'subsidy_team',
            'status' => 'undergoing',
            'total_value' => 160000,
        ]);

        ProjectSubsidyAndCollection::create([
            'project_id' => $project->id,
            'central_subsidy_status' => 'pending',
            'state_subsidy_status' => 'pending',
            'central_expected_amount' => 78000,
            'state_expected_amount' => 30000,
        ]);

        // subsidy_team can update central_app_no -> 200
        Sanctum::actingAs($subsidyUser);
        $this->putJson("/api/projects/{$project->id}/subsidy-details", [
            'central_app_no' => 'PM-SG-9988',
            'central_expected_amount' => 78000,
        ])->assertOk()
            ->assertJsonPath('data.subsidy.central_app_no', 'PM-SG-9988');

        // subsidy_team cannot update collection received amount -> 403
        $this->putJson("/api/projects/{$project->id}/subsidy-details", [
            'central_received_amount' => 50000,
        ])->assertStatus(403);

        // collection_team updates central_received_amount -> 200 & pending recalculated (78000 - 50000 = 28000)
        Sanctum::actingAs($collectionUser);
        $collRes = $this->putJson("/api/projects/{$project->id}/subsidy-details", [
            'central_received_amount' => 50000,
            'collection_remarks' => 'First tranche received',
        ])->assertOk();

        $this->assertEquals(28000.0, (float) $collRes->json('data.subsidy.central_pending_amount'));

        // Admin can edit all fields even after closed
        $project->update(['current_stage' => 'closed', 'active_team' => 'none', 'status' => 'completed']);
        Sanctum::actingAs($admin);
        $this->putJson("/api/projects/{$project->id}/subsidy-details", [
            'central_app_no' => 'PM-SG-FINAL',
            'central_received_amount' => 78000,
        ])->assertOk()
            ->assertJsonPath('data.subsidy.central_app_no', 'PM-SG-FINAL');
    }

    public function test_read_endpoints_expose_edit_permissions(): void
    {
        $teleSales = User::where('sub_role', 'tele_sales')->firstOrFail();
        $admin = User::where('role', 'admin')->firstOrFail();

        $lead = Lead::create([
            'source' => 'tele_sales_call',
            'consumer_name' => 'Perms Check',
            'phone' => '9876500006',
            'address' => 'Sector 75, Noida',
            'pincode' => '201301',
            'capacity_kw' => 3.0,
            'current_stage' => 'lead',
            'active_team' => 'tele_sales',
            'tele_sales_id' => $teleSales->id,
        ]);

        $project = Project::create([
            'lead_id' => $lead->id,
            'tele_sales_id' => $teleSales->id,
            'current_stage' => 'installers_onsite',
            'active_team' => 'installer',
            'status' => 'upcoming',
            'total_value' => 165000,
        ]);

        Sanctum::actingAs($teleSales);
        $this->getJson("/api/telesales/leads/{$lead->id}")
            ->assertOk()
            ->assertJsonStructure(['data' => ['edit_permissions' => ['lead', 'quotation_ids', 'site_assessment', 'kyc_slots']]]);

        Sanctum::actingAs($admin);
        $this->getJson("/api/admin/projects/{$project->id}")
            ->assertOk()
            ->assertJsonStructure(['data' => ['edit_permissions' => ['lead', 'site_assessment', 'quotation_ids', 'kyc_slots', 'equipment_serials', 'subsidy_fields']]]);
    }
}
