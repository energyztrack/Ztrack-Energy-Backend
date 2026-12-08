<?php

namespace Tests\Feature;

use App\Models\Lead;
use App\Models\Project;
use App\Models\ProjectInstallerProof;
use App\Models\ProjectKycDocument;
use App\Models\SiteAssessmentForm;
use App\Models\SiteVisit;
use App\Models\User;
use App\Support\SimpleXlsxWriter;
use Database\Seeders\InventorySeeder;
use Database\Seeders\RolePermissionSeeder;
use Database\Seeders\UserSeeder;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class ExcelImportUniqueCodeAndSecurityChequeTest extends TestCase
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

    public function test_telesales_supervisor_excel_and_csv_bulk_import_permissions_mapping_and_xxe_safety(): void
    {
        $tsMember = User::where('sub_role', 'tele_sales')->where('is_supervisor', false)->firstOrFail();
        $tsSupervisor = User::where('sub_role', 'tele_sales')->where('is_supervisor', true)->first()
            ?? User::factory()->create([
                'name' => 'TS Supervisor',
                'email' => 'ts.sup@ztrack.test',
                'role' => 'employee',
                'sub_role' => 'tele_sales',
                'is_supervisor' => true,
                'is_active' => true,
            ]);
        $salesExec = User::where('sub_role', 'sales_executive')->where('is_supervisor', false)->first()
            ?? User::where('sub_role', 'sales_executive')->firstOrFail();

        // 1. Strict authorization check: regular tele_sales employee and sales_executive receive 403
        Sanctum::actingAs($tsMember);
        $this->get('/api/telesales/supervisor/import-template')->assertStatus(403);
        $this->postJson('/api/telesales/supervisor/import-excel')->assertStatus(403);

        Sanctum::actingAs($salesExec);
        $this->postJson('/api/telesales/supervisor/import-excel')->assertStatus(403);

        // 2. Tele-Sales Supervisor downloads valid .xlsx template
        Sanctum::actingAs($tsSupervisor);
        $tplRes = $this->get('/api/telesales/supervisor/import-template')->assertOk();
        $this->assertStringContainsString(
            'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
            (string) $tplRes->headers->get('Content-Type')
        );
        $this->assertStringStartsWith("PK\x03\x04", (string) $tplRes->getContent());

        // 3. Seed one pre-existing lead to verify duplicate phone skipping
        Lead::create([
            'consumer_name' => 'Existing Lead',
            'phone' => '9999900000',
            'address' => 'Existing Addr',
            'pincode' => '201301',
            'capacity_kw' => 2.5,
            'connection_type' => 'residential',
            'payment_mode' => 'post_connection',
            'source' => 'website_form',
            'current_stage' => 'lead',
            'active_team' => 'tele_sales',
        ]);

        // 4. Upload real .xlsx with flexible case-insensitive headers, mixed connection_type, duplicates & invalid rows
        $xlsxBinary = SimpleXlsxWriter::build(
            ['Name', 'MOBILE', 'Address', 'Pin_Code', 'Capacity', 'Panel_WP', 'Connection_Type', 'Location_Link', 'Remarks'],
            [
                ['Asha Verma', '9811100001', 'B-12 Sector 15 Noida', '201301', '3.0', '550', 'Residential', 'https://maps.google.com/?q=28.57,77.31', 'Interested'],
                ['Metro Cold Storage', '9811100002', 'Plot 7 Okhla Phase 2', '110020', '8.5', '580', 'Commercial Plant', '', 'High capacity'],
                ['Green Valley Apt', '9811100003', 'Sector 50 Gurugram', '122018', '15', '545', 'RWA Society', '', ''],
                ['Dup Existing', '9999900000', 'Some address', '201301', '4', '550', 'Residential', '', ''],
                ['Dup In Batch', '9811100001', 'Duplicate in same sheet', '201301', '2', '550', 'Residential', '', ''],
                ['Bad Phone Row', '12345', 'Missing digits', '201301', '3', '550', 'Residential', '', ''],
            ],
            'Leads'
        );
        $xlsxFile = UploadedFile::fake()->createWithContent('leads_batch.xlsx', $xlsxBinary);

        $importRes = $this->post('/api/telesales/supervisor/import-excel', [
            'file' => $xlsxFile,
        ], ['Accept' => 'application/json'])->assertOk();

        $importRes->assertJsonPath('data.imported_count', 3)
            ->assertJsonPath('data.skipped_count', 3);
        $this->assertCount(3, $importRes->json('data.skipped_reasons'));

        $this->assertDatabaseHas('leads', [
            'phone' => '9811100001',
            'source' => 'excel_import',
            'current_stage' => 'lead',
            'active_team' => 'tele_sales',
            'tele_sales_id' => null,
            'connection_type' => 'residential',
            'payment_mode' => 'post_connection',
            'remark' => 'Interested',
        ]);
        $this->assertDatabaseHas('leads', [
            'phone' => '9811100002',
            'source' => 'excel_import',
            'connection_type' => 'commercial',
            'payment_mode' => 'pre_payment',
        ]);
        $this->assertDatabaseHas('leads', [
            'phone' => '9811100003',
            'source' => 'excel_import',
            'connection_type' => 'rwa_society',
            'payment_mode' => 'pre_payment',
        ]);

        // 5. CSV bulk upload support
        $csvContent = "consumer_name,phone,address,pincode,capacity_kw,connection_type,remark\n"
            . "CSV Consumer,9811100004,\"14 Patel Nagar, Delhi\",110008,2.5,residential,From CSV\n";
        $csvFile = UploadedFile::fake()->createWithContent('leads.csv', $csvContent);
        $this->post('/api/telesales/supervisor/import-excel', ['file' => $csvFile], ['Accept' => 'application/json'])
            ->assertOk()
            ->assertJsonPath('data.imported_count', 1)
            ->assertJsonPath('data.skipped_count', 0);

        $this->assertDatabaseHas('leads', [
            'phone' => '9811100004',
            'source' => 'excel_import',
            'payment_mode' => 'post_connection',
        ]);

        // 6. XXE payload inside XML Spreadsheet (.xls) MUST be rejected safely
        $xxeXls = '<?xml version="1.0"?><!DOCTYPE foo [<!ENTITY xxe SYSTEM "file:///etc/passwd">]><Workbook><Worksheet><Table><Row><Cell><Data>&xxe;</Data></Cell></Row></Table></Worksheet></Workbook>';
        $xxeFile = UploadedFile::fake()->createWithContent('xxe_attempt.xls', $xxeXls);
        $this->post('/api/telesales/supervisor/import-excel', ['file' => $xxeFile], ['Accept' => 'application/json'])
            ->assertStatus(422);

        // 7. Web Portal dashboard renders Upload Excel Sheet button & Download Sample Template link
        $this->actingAs($tsSupervisor)
            ->get('/telesales/dashboard')
            ->assertOk()
            ->assertSee('Upload Excel Sheet')
            ->assertSee('Download Sample Template');
    }

    public function test_manager_handover_generates_atomic_sequential_unique_ztr_project_code_and_security_cheque_relocation(): void
    {
        $salesExec = User::where('sub_role', 'sales_executive')->firstOrFail();
        $manager = User::where('sub_role', 'manager')->firstOrFail();
        $installer = User::where('sub_role', 'installer')->firstOrFail();
        $docSupervisor = User::where('sub_role', 'documentator')->where('is_supervisor', true)->first()
            ?? User::factory()->create([
                'name' => 'Doc Supervisor',
                'email' => 'doc.sup@ztrack.test',
                'role' => 'employee',
                'sub_role' => 'documentator',
                'is_supervisor' => true,
                'is_active' => true,
            ]);
        $admin = User::where('role', 'admin')->firstOrFail();

        // Part 3 check: PROOF_CODES has 19 proofs and no security cheques
        $this->assertCount(19, ProjectInstallerProof::PROOF_CODES);
        $this->assertNotContains('state_subsidy_security_cheque', ProjectInstallerProof::PROOF_CODES);
        $this->assertNotContains('central_subsidy_security_cheque', ProjectInstallerProof::PROOF_CODES);

        $createLeadAndSubmitToManager = function (string $phone, string $name, bool $uploadCheques) use ($salesExec): Project {
            $lead = Lead::create([
                'consumer_name' => $name,
                'phone' => $phone,
                'address' => 'Plot 44, Sector 62, Noida',
                'pincode' => '201301',
                'capacity_kw' => 3.0,
                'connection_type' => 'residential',
                'payment_mode' => 'post_connection',
                'source' => 'tele_sales_call',
                'current_stage' => 'visit_assigned',
                'active_team' => 'sales_executive',
                'sales_executive_id' => $salesExec->id,
            ]);

            SiteVisit::create([
                'lead_id' => $lead->id,
                'sales_executive_id' => $salesExec->id,
                'executive_selfie_r2_url' => 'https://r2.test/selfie.jpg',
                'visit_lat' => 28.6280,
                'visit_lng' => 77.3650,
                'visited_at' => now(),
            ]);

            Sanctum::actingAs($salesExec);
            $this->postJson("/api/executive/visits/{$lead->id}/submit-assessment", [
                'roof_type' => 'rcc_flat',
                'ca_number' => 'CA-' . $phone,
                'latitude' => 28.6280,
                'longitude' => 77.3650,
            ])->assertCreated();

            $payload = [
                'aadhaar_front' => UploadedFile::fake()->image('af.jpg', 600, 400),
                'aadhaar_back' => UploadedFile::fake()->image('ab.jpg', 600, 400),
                'pan_front' => UploadedFile::fake()->image('pf.jpg', 600, 400),
                'cancelled_cheque_image' => UploadedFile::fake()->image('cc.jpg', 600, 400),
                'electricity_bill_pdf' => UploadedFile::fake()->create('bill.pdf', 120, 'application/pdf'),
                'vendor_customer_agreement_pdf' => UploadedFile::fake()->create('agr.pdf', 120, 'application/pdf'),
                'installation_site_image' => UploadedFile::fake()->image('site.jpg', 600, 400),
                'consumer_signature_image' => UploadedFile::fake()->image('sig.png', 400, 200),
                'latitude' => 28.6281,
                'longitude' => 77.3651,
            ];
            if ($uploadCheques) {
                $payload['state_subsidy_security_cheque'] = UploadedFile::fake()->image('state_sc.jpg', 800, 500);
                $payload['central_subsidy_security_cheque'] = UploadedFile::fake()->image('central_sc.jpg', 800, 500);
            }

            $res = $this->post("/api/executive/visits/{$lead->id}/submit-agreement", $payload, [
                'Accept' => 'application/json',
            ])->assertCreated();

            return Project::findOrFail($res->json('data.project.id'));
        };

        $year = now('Asia/Kolkata')->format('Y');
        $project1 = $createLeadAndSubmitToManager('9811190001', 'First Project Consumer', true);
        $project2 = $createLeadAndSubmitToManager('9811190002', 'Second Project Consumer', false);

        // Sequential unique ZTR-{YEAR}-0001 and ZTR-{YEAR}-0002
        $this->assertSame("ZTR-{$year}-0001", $project1->project_code);
        $this->assertSame("ZTR-{$year}-0002", $project2->project_code);
        $this->assertSame('manager_review', $project1->current_stage);
        $this->assertSame('manager', $project1->active_team);

        // DB-level UNIQUE constraint on project_code MUST reject duplicate project_code
        $this->expectException(QueryException::class);
        try {
            Project::create([
                'project_code' => $project1->project_code,
                'lead_id' => $project2->lead_id,
                'current_stage' => 'manager_review',
                'active_team' => 'manager',
            ]);
        } catch (QueryException $e) {
            // Also verify rest of flow before rethrowing to satisfy expectException
            Sanctum::actingAs($manager);
            $this->getJson("/api/manager/projects/{$project1->id}")
                ->assertOk()
                ->assertJsonPath('data.project.project_code', "ZTR-{$year}-0001")
                ->assertJsonPath('data.sales_executive_files.state_subsidy_security_cheque_filename', "Ztrack_State_Security_Cheque_ZTR-{$year}-0001.jpg")
                ->assertJsonPath('data.sales_executive_files.central_subsidy_security_cheque_filename', "Ztrack_Central_Security_Cheque_ZTR-{$year}-0001.jpg");

            // Assign installer from Manager & verify Installer cannot upload removed security cheque codes
            $this->postJson("/api/manager/projects/{$project1->id}/assign-installer", [
                'installer_id' => $installer->id,
            ])->assertOk();

            Sanctum::actingAs($installer);
            $this->post("/api/installer/projects/{$project1->id}/proofs/state_subsidy_security_cheque", [
                'photo' => UploadedFile::fake()->image('legacy_block.jpg', 500, 400),
            ], ['Accept' => 'application/json'])->assertStatus(422);

            // Upload all 19 proofs + 60s video + 13-point checklist -> forward to Documentation cleanly
            foreach (ProjectInstallerProof::PROOF_CODES as $code) {
                $this->post("/api/installer/projects/{$project1->id}/proofs/{$code}", [
                    'photo' => UploadedFile::fake()->image("{$code}.jpg", 600, 400),
                    'latitude' => 28.6285,
                    'longitude' => 77.3655,
                ], ['Accept' => 'application/json'])->assertOk();
            }

            $mp4Header = "\x00\x00\x00\x18ftypisom\x00\x00\x02\x00isomiso2mp41";
            $this->post("/api/installer/projects/{$project1->id}/wiring-video", [
                'video' => UploadedFile::fake()->createWithContent('wiring.mp4', $mp4Header . str_repeat("\x00", 512)),
                'latitude' => 28.6285,
                'longitude' => 77.3655,
            ], ['Accept' => 'application/json'])->assertOk();

            $checklist = array_map(fn ($item) => $item + ['checked' => true], ProjectInstallerProof::FINAL_CHECKLIST_ITEMS);
            $this->postJson("/api/installer/projects/{$project1->id}/forward-to-documentation", [
                'checklist_verified' => true,
                'checklist_items' => $checklist,
            ])->assertOk()
                ->assertJsonPath('current_stage', 'documentation')
                ->assertJsonPath('data.project.project_code', "ZTR-{$year}-0001");

            // Documentator sees both Sales Executive security cheques cleanly
            Sanctum::actingAs($docSupervisor);
            $this->getJson("/api/documentator/projects/{$project1->id}")
                ->assertOk()
                ->assertJsonPath('data.project.project_code', "ZTR-{$year}-0001")
                ->assertJsonPath('data.project.security_cheques.state_subsidy_security_cheque.source', 'sales_executive_kyc')
                ->assertJsonPath('data.project.security_cheques.state_subsidy_security_cheque.download_filename', "Ztrack_State_Security_Cheque_ZTR-{$year}-0001.jpg")
                ->assertJsonPath('data.project.security_cheques.central_subsidy_security_cheque.source', 'sales_executive_kyc')
                ->assertJsonPath('data.project.security_cheques.central_subsidy_security_cheque.download_filename', "Ztrack_Central_Security_Cheque_ZTR-{$year}-0001.jpg");

            // Admin sees both Sales Executive security cheques + 19 proof checklist
            Sanctum::actingAs($admin);
            $this->getJson("/api/admin/projects/{$project1->id}")
                ->assertOk()
                ->assertJsonCount(19, 'data.media_summary.proof_checklist')
                ->assertJsonPath('data.media_summary.security_cheques.state_subsidy_security_cheque.source', 'sales_executive_kyc')
                ->assertJsonPath('data.media_summary.security_cheques.central_subsidy_security_cheque.source', 'sales_executive_kyc');

            throw $e;
        }
    }
}
