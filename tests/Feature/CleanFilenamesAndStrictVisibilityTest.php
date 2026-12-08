<?php

namespace Tests\Feature;

use App\Models\ConsumerDetailDiscrepancy;
use App\Models\Lead;
use App\Models\Project;
use App\Models\ProjectInstallerProof;
use App\Models\ProjectKycDocument;
use App\Models\ProjectSubsidyAndCollection;
use App\Models\Quotation;
use App\Models\SiteAssessmentForm;
use App\Models\User;
use App\Services\PdfDocumentService;
use App\Services\R2MediaService;
use App\Support\DocumentFilenameHelper;
use Database\Seeders\RolePermissionSeeder;
use Database\Seeders\UserSeeder;
use Illuminate\Filesystem\FilesystemAdapter;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\URL;
use Laravel\Sanctum\Sanctum;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Tests\TestCase;

class CleanFilenamesAndStrictVisibilityTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed([RolePermissionSeeder::class, UserSeeder::class]);
    }

    public function test_document_filename_helper_generates_exact_sanitized_semantic_filenames(): void
    {
        $this->assertSame(
            'Ztrack_Quotation_ZT-2026-0012_Ramesh_Kumar_Noida.pdf',
            DocumentFilenameHelper::quotation('ZT-2026-0012', 'Ramesh Kumar (Noida)!')
        );
        $this->assertSame(
            'Ztrack_Site_Assessment_ZT-2026-0012_Ramesh_Kumar.pdf',
            DocumentFilenameHelper::siteAssessment('ZT-2026-0012', 'Ramesh / Kumar')
        );
        $this->assertSame(
            'Ztrack_Consumer_Discrepancy_ZT-2026-0012_Ramesh_Kumar.pdf',
            DocumentFilenameHelper::consumerDiscrepancy('ZT-2026-0012', 'Ramesh@Kumar')
        );
        $this->assertSame(
            'Ztrack_Vendor_Agreement_ZT-2026-0012_Ramesh_Kumar.pdf',
            DocumentFilenameHelper::vendorAgreement('ZT-2026-0012', 'Ramesh Kumar')
        );
        $this->assertSame(
            'Ztrack_Electricity_Bill_ZT-2026-0012_Ramesh_Kumar.pdf',
            DocumentFilenameHelper::electricityBill('ZT-2026-0012', 'Ramesh Kumar')
        );
        $this->assertSame(
            'Ztrack_Compliance_Packet_PRJ-0012_Ramesh_Kumar.pdf',
            DocumentFilenameHelper::compliancePacket('PRJ-0012', 'Ramesh Kumar')
        );
        $this->assertSame(
            'Ztrack_Aadhaar_Front_ZT-2026-0012.jpg',
            DocumentFilenameHelper::labeledDocument('Aadhaar Front', 'ZT-2026-0012')
        );
        $this->assertSame(
            'Ztrack_State_Security_Cheque_PRJ-0012.jpg',
            DocumentFilenameHelper::installerProof('state_subsidy_security_cheque', 'PRJ-0012')
        );
    }

    public function test_r2_upload_passes_inline_content_disposition_and_proxy_download_streams_exact_attachment_filename(): void
    {
        config(['filesystems.disks.r2.key' => 'test-key', 'filesystems.disks.r2.url' => 'https://cdn.ztrack.test']);

        $capturedPuts = [];
        $fakeDisk = Storage::fake('r2');

        $spyAdapter = new class($fakeDisk, $capturedPuts) {
            public function __construct(private FilesystemAdapter $inner, private array &$puts) {}

            public function __call(string $method, array $arguments)
            {
                if ($method === 'put') {
                    $this->puts[] = [
                        'path' => $arguments[0] ?? null,
                        'options' => $arguments[2] ?? [],
                    ];
                }

                return $this->inner->{$method}(...$arguments);
            }
        };

        Storage::set('r2', $spyAdapter);

        $r2 = app(R2MediaService::class);
        $pdf = app(PdfDocumentService::class);
        $admin = User::where('role', 'admin')->firstOrFail();

        $lead = Lead::create([
            'reference_no' => 'ZT-2026-0012',
            'consumer_name' => 'Ramesh Kumar',
            'phone' => '9876501112',
            'address' => 'Sector 62, Noida',
            'pincode' => '201301',
            'capacity_kw' => 3.0,
            'connection_type' => 'residential',
            'payment_mode' => 'post_connection',
            'source' => 'tele_sales_call',
            'current_stage' => 'subsidy_processing',
            'active_team' => 'subsidy_team',
            'tele_sales_id' => $admin->id,
        ]);

        $project = Project::create([
            'project_code' => 'PRJ-0012',
            'lead_id' => $lead->id,
            'current_stage' => 'subsidy_processing',
            'active_team' => 'subsidy_team',
            'status' => 'undergoing',
        ]);

        $quotePdf = $pdf->generateQuotationPdf([
            'lead_id' => $lead->id,
            'name' => 'Ramesh Kumar',
            'mobile' => '9876501112',
            'capacity' => 3,
            'quoteFor' => 'RESIDENTIAL',
            'systemType' => 'On-Grid',
            'rate' => 58000,
        ], $admin, 'QT-2026-0012', $lead);

        $quotation = Quotation::create([
            'quote_number' => 'QT-2026-0012',
            'lead_id' => $lead->id,
            'project_id' => $project->id,
            'created_by_user_id' => $admin->id,
            'generated_stage' => 'tele_sales',
            'capacity_kw' => 3,
            'system_type' => 'On-Grid',
            'quote_for' => 'RESIDENTIAL',
            'state' => 'Delhi',
            'rate' => 58000,
            'base_amount' => 155357,
            'gst_amount' => 18643,
            'net_payable' => 174000,
            'pdf_r2_url' => $quotePdf['url'],
        ]);

        $assessment = SiteAssessmentForm::create([
            'lead_id' => $lead->id,
            'project_id' => $project->id,
            'filled_by_user_id' => $admin->id,
            'date_of_dev_done' => now()->toDateString(),
            'client_name' => 'Ramesh Kumar',
            'roof_type' => 'RCC',
            'project_capacity' => 3,
        ]);
        $assessPdf = $pdf->generateSiteAssessmentPdf($assessment, $lead, $admin);
        $assessment->update(['assessment_pdf_r2_url' => $assessPdf['url']]);

        $discrepancyPdf = $pdf->generateConsumerDiscrepancyPdf(
            $lead,
            ['consumer_name' => 'Ramesh Kumar'],
            ['consumer_name' => 'Ramesh Kr'],
            ['consumer_name'],
            $admin,
            $project
        );
        $discrepancy = ConsumerDetailDiscrepancy::create([
            'lead_id' => $lead->id,
            'project_id' => $project->id,
            'reported_by_user_id' => $admin->id,
            'mismatched_fields' => ['consumer_name'],
            'telesales_data_json' => ['consumer_name' => 'Ramesh Kumar'],
            'onsite_data_json' => ['consumer_name' => 'Ramesh Kr'],
            'discrepancy_pdf_r2_url' => $discrepancyPdf['url'],
        ]);

        $compiledStored = $r2->uploadRawFile(
            UploadedFile::fake()->create('raw_scan_001.pdf', 120, 'application/pdf'),
            "projects/{$project->id}/documents/compiled",
            null,
            DocumentFilenameHelper::compliancePacket($project->project_code, $lead->consumer_name)
        );
        $billStored = $r2->uploadRawFile(
            UploadedFile::fake()->create('bill_upload.pdf', 90, 'application/pdf'),
            "leads/{$lead->id}/kyc/electricity_bill",
            null,
            DocumentFilenameHelper::electricityBill($lead->reference_no, $lead->consumer_name)
        );
        $agrStored = $r2->uploadRawFile(
            UploadedFile::fake()->create('agreement_scan.pdf', 110, 'application/pdf'),
            "leads/{$lead->id}/kyc/agreement",
            null,
            DocumentFilenameHelper::vendorAgreement($lead->reference_no, $lead->consumer_name)
        );
        $aadhaarStored = $r2->stampAndUpload(
            UploadedFile::fake()->image('raw_aadhaar.jpg', 300, 200),
            "leads/{$lead->id}/kyc/aadhaar_front",
            28.6139,
            77.2090,
            null,
            null,
            $lead,
            null,
            DocumentFilenameHelper::labeledDocument('Aadhaar_Front', $lead->reference_no)
        );
        $chequeStored = $r2->stampAndUpload(
            UploadedFile::fake()->image('raw_cheque.jpg', 300, 200),
            "projects/{$project->id}/proofs/state_subsidy_security_cheque",
            28.6139,
            77.2090,
            null,
            null,
            $lead,
            null,
            DocumentFilenameHelper::installerProof('state_subsidy_security_cheque', $project->project_code)
        );

        $kyc = ProjectKycDocument::create([
            'lead_id' => $lead->id,
            'project_id' => $project->id,
            'uploaded_by_user_id' => $admin->id,
            'aadhaar_front_r2_url' => $aadhaarStored['url'],
            'electricity_bill_pdf_r2_url' => $billStored['url'],
            'vendor_customer_agreement_pdf_r2_url' => $agrStored['url'],
            'documentator_compiled_pdf_r2_url' => $compiledStored['url'],
        ]);

        $chequeProof = ProjectInstallerProof::create([
            'project_id' => $project->id,
            'installer_id' => $admin->id,
            'proof_code' => 'state_subsidy_security_cheque',
            'photo_r2_url' => $chequeStored['url'],
            'latitude' => 28.6139,
            'longitude' => 77.2090,
            'captured_at' => now(),
        ]);

        $dispositions = collect($capturedPuts)->pluck('options.ContentDisposition')->filter()->values()->all();
        $this->assertContains('inline; filename="Ztrack_Quotation_ZT-2026-0012_Ramesh_Kumar.pdf"', $dispositions);
        $this->assertContains('inline; filename="Ztrack_Site_Assessment_ZT-2026-0012_Ramesh_Kumar.pdf"', $dispositions);
        $this->assertContains('inline; filename="Ztrack_Consumer_Discrepancy_ZT-2026-0012_Ramesh_Kumar.pdf"', $dispositions);
        $this->assertContains('inline; filename="Ztrack_Compliance_Packet_PRJ-0012_Ramesh_Kumar.pdf"', $dispositions);
        $this->assertContains('inline; filename="Ztrack_Electricity_Bill_ZT-2026-0012_Ramesh_Kumar.pdf"', $dispositions);
        $this->assertContains('inline; filename="Ztrack_Vendor_Agreement_ZT-2026-0012_Ramesh_Kumar.pdf"', $dispositions);
        $this->assertContains('inline; filename="Ztrack_Aadhaar_Front_ZT-2026-0012.jpg"', $dispositions);
        $this->assertContains('inline; filename="Ztrack_State_Security_Cheque_PRJ-0012.jpg"', $dispositions);

        Sanctum::actingAs($admin);

        $expectedDownloads = [
            ['quotation', $quotation->id, 'Ztrack_Quotation_ZT-2026-0012_Ramesh_Kumar.pdf'],
            ['site_assessment', $assessment->id, 'Ztrack_Site_Assessment_ZT-2026-0012_Ramesh_Kumar.pdf'],
            ['discrepancy', $discrepancy->id, 'Ztrack_Consumer_Discrepancy_ZT-2026-0012_Ramesh_Kumar.pdf'],
            ['kyc_agreement', $kyc->id, 'Ztrack_Vendor_Agreement_ZT-2026-0012_Ramesh_Kumar.pdf'],
            ['kyc_electricity_bill', $kyc->id, 'Ztrack_Electricity_Bill_ZT-2026-0012_Ramesh_Kumar.pdf'],
            ['documentator_compiled', $kyc->id, 'Ztrack_Compliance_Packet_PRJ-0012_Ramesh_Kumar.pdf'],
            ['kyc_aadhaar_front', $kyc->id, 'Ztrack_Aadhaar_Front_ZT-2026-0012.jpg'],
            ['proof', $chequeProof->id, 'Ztrack_State_Security_Cheque_PRJ-0012.jpg'],
        ];

        foreach ($expectedDownloads as [$type, $id, $expectedName]) {
            $signedUrl = URL::temporarySignedRoute('media.download', now()->addMinutes(15), [
                'type' => $type,
                'id' => $id,
            ]);
            $res = $this->get($signedUrl)->assertOk();
            $this->assertInstanceOf(StreamedResponse::class, $res->baseResponse);
            $this->assertSame(
                'attachment; filename="' . $expectedName . '"',
                $res->headers->get('Content-Disposition'),
                "Failed exact Content-Disposition header for {$type}"
            );
        }
    }

    public function test_strict_supervisor_and_manager_vs_regular_member_visibility_and_403_isolation(): void
    {
        Storage::fake('r2');

        $teleSup = User::factory()->supervisor('tele_sales')->create(['email' => 'ts.sup@strict.test']);
        $teleA = User::factory()->employee('tele_sales')->create(['email' => 'ts.a@strict.test']);
        $teleB = User::factory()->employee('tele_sales')->create(['email' => 'ts.b@strict.test']);

        $execSup = User::factory()->supervisor('sales_executive')->create(['email' => 'se.sup@strict.test']);
        $execA = User::factory()->employee('sales_executive')->create(['email' => 'se.a@strict.test']);
        $execB = User::factory()->employee('sales_executive')->create(['email' => 'se.b@strict.test']);

        $manager = User::factory()->employee('manager')->create(['email' => 'mgr@strict.test', 'is_supervisor' => false]);
        $instA = User::factory()->employee('installer')->create(['email' => 'inst.a@strict.test']);
        $instB = User::factory()->employee('installer')->create(['email' => 'inst.b@strict.test']);

        $docSup = User::factory()->supervisor('documentator')->create(['email' => 'doc.sup@strict.test']);
        $docA = User::factory()->employee('documentator')->create(['email' => 'doc.a@strict.test']);
        $docB = User::factory()->employee('documentator')->create(['email' => 'doc.b@strict.test']);

        $subSup = User::factory()->supervisor('subsidy_team')->create(['email' => 'sub.sup@strict.test']);
        $subA = User::factory()->employee('subsidy_team')->create(['email' => 'sub.a@strict.test']);
        $subB = User::factory()->employee('subsidy_team')->create(['email' => 'sub.b@strict.test']);

        $colSup = User::factory()->supervisor('collection_team')->create(['email' => 'col.sup@strict.test']);
        $colA = User::factory()->employee('collection_team')->create(['email' => 'col.a@strict.test']);
        $colB = User::factory()->employee('collection_team')->create(['email' => 'col.b@strict.test']);

        // 1. Tele-Sales Leads: unassigned + assigned to A + assigned to B
        $leadUnassigned = Lead::create([
            'consumer_name' => 'TS Unassigned',
            'phone' => '9800000001',
            'address' => 'Addr 1',
            'pincode' => '201301',
            'capacity_kw' => 3.0,
            'connection_type' => 'residential',
            'source' => 'website_form',
            'current_stage' => 'lead',
            'active_team' => 'tele_sales',
            'tele_sales_id' => null,
        ]);
        $leadA = Lead::create([
            'consumer_name' => 'TS Member A',
            'phone' => '9800000002',
            'address' => 'Addr 2',
            'pincode' => '201301',
            'capacity_kw' => 3.0,
            'connection_type' => 'residential',
            'source' => 'tele_sales_call',
            'current_stage' => 'lead',
            'active_team' => 'tele_sales',
            'tele_sales_id' => $teleA->id,
        ]);
        $leadB = Lead::create([
            'consumer_name' => 'TS Member B',
            'phone' => '9800000003',
            'address' => 'Addr 3',
            'pincode' => '201301',
            'capacity_kw' => 3.0,
            'connection_type' => 'residential',
            'source' => 'tele_sales_call',
            'current_stage' => 'lead',
            'active_team' => 'tele_sales',
            'tele_sales_id' => $teleB->id,
        ]);

        Storage::disk('r2')->put('quotations/QT-B.pdf', '%PDF-B');
        $quoteB = Quotation::create([
            'quote_number' => 'QT-B',
            'lead_id' => $leadB->id,
            'created_by_user_id' => $teleB->id,
            'generated_stage' => 'tele_sales',
            'capacity_kw' => 3,
            'system_type' => 'On-Grid',
            'quote_for' => 'RESIDENTIAL',
            'state' => 'Delhi',
            'rate' => 58000,
            'base_amount' => 155357,
            'gst_amount' => 18643,
            'net_payable' => 174000,
            'pdf_r2_url' => app(R2MediaService::class)->url('quotations/QT-B.pdf'),
        ]);

        Sanctum::actingAs($teleSup);
        $tsSupIds = collect($this->getJson('/api/telesales/leads?tab=current')->assertOk()->json('data.leads.data'))->pluck('id')->all();
        $this->assertContains($leadUnassigned->id, $tsSupIds);
        $this->assertContains($leadA->id, $tsSupIds);
        $this->assertContains($leadB->id, $tsSupIds);

        Sanctum::actingAs($teleA);
        $tsAIds = collect($this->getJson('/api/telesales/leads?tab=current')->assertOk()->json('data.leads.data'))->pluck('id')->all();
        $this->assertSame([$leadA->id], $tsAIds);
        $this->getJson("/api/telesales/leads/{$leadA->id}")->assertOk();
        $this->getJson("/api/telesales/leads/{$leadUnassigned->id}")->assertStatus(403);
        $this->getJson("/api/telesales/leads/{$leadB->id}")->assertStatus(403);
        $this->putJson("/api/telesales/leads/{$leadB->id}", ['consumer_name' => 'Hack'])->assertStatus(403);
        $this->get("/portal/media/quotation/{$quoteB->id}")->assertStatus(403);

        // 2. Sales Executive Visits
        $visitUnassigned = Lead::create([
            'consumer_name' => 'SE Unassigned',
            'phone' => '9800000011',
            'address' => 'Visit 1',
            'pincode' => '201301',
            'capacity_kw' => 3.0,
            'connection_type' => 'residential',
            'source' => 'tele_sales_call',
            'current_stage' => 'visit_assigned',
            'active_team' => 'sales_executive',
            'sales_executive_id' => null,
        ]);
        $visitA = Lead::create([
            'consumer_name' => 'SE Member A',
            'phone' => '9800000012',
            'address' => 'Visit 2',
            'pincode' => '201301',
            'capacity_kw' => 3.0,
            'connection_type' => 'residential',
            'source' => 'tele_sales_call',
            'current_stage' => 'visit_assigned',
            'active_team' => 'sales_executive',
            'sales_executive_id' => $execA->id,
        ]);
        $visitB = Lead::create([
            'consumer_name' => 'SE Member B',
            'phone' => '9800000013',
            'address' => 'Visit 3',
            'pincode' => '201301',
            'capacity_kw' => 3.0,
            'connection_type' => 'residential',
            'source' => 'tele_sales_call',
            'current_stage' => 'visit_assigned',
            'active_team' => 'sales_executive',
            'sales_executive_id' => $execB->id,
        ]);

        Sanctum::actingAs($execSup);
        $seSupIds = collect($this->getJson('/api/executive/visits')->assertOk()->json('data.visits'))->pluck('id')->all();
        $this->assertContains($visitUnassigned->id, $seSupIds);
        $this->assertContains($visitA->id, $seSupIds);
        $this->assertContains($visitB->id, $seSupIds);

        Sanctum::actingAs($execA);
        $seAIds = collect($this->getJson('/api/executive/visits')->assertOk()->json('data.visits'))->pluck('id')->all();
        $this->assertSame([$visitA->id], $seAIds);
        $this->getJson("/api/executive/visits/{$visitA->id}")->assertOk();
        $this->getJson("/api/executive/visits/{$visitUnassigned->id}")->assertStatus(403);
        $this->getJson("/api/executive/visits/{$visitB->id}")->assertStatus(403);

        // 3. Manager & Installers: Manager sees all manager_review & installers_onsite; Installer strictly own
        $projMgrReview = Project::create([
            'project_code' => 'PRJ-MGR-REV',
            'lead_id' => $visitUnassigned->id,
            'current_stage' => 'manager_review',
            'active_team' => 'manager',
            'status' => 'upcoming',
            'installer_id' => null,
        ]);
        $projInstA = Project::create([
            'project_code' => 'PRJ-INST-A',
            'lead_id' => $visitA->id,
            'current_stage' => 'installers_onsite',
            'active_team' => 'installer',
            'status' => 'undergoing',
            'installer_id' => $instA->id,
        ]);
        $projInstB = Project::create([
            'project_code' => 'PRJ-INST-B',
            'lead_id' => $visitB->id,
            'current_stage' => 'installers_onsite',
            'active_team' => 'installer',
            'status' => 'undergoing',
            'installer_id' => $instB->id,
        ]);

        Sanctum::actingAs($manager);
        $mgrAllIds = collect($this->getJson('/api/manager/projects?tab=all')->assertOk()->json('data.projects.data'))->pluck('id')->all();
        $this->assertContains($projMgrReview->id, $mgrAllIds);
        $this->assertContains($projInstA->id, $mgrAllIds);
        $this->assertContains($projInstB->id, $mgrAllIds);
        $sharedMgrProjIds = collect($this->getJson('/api/projects')->assertOk()->json('data.projects.data'))->pluck('id')->all();
        $this->assertContains($projMgrReview->id, $sharedMgrProjIds);
        $this->assertContains($projInstB->id, $sharedMgrProjIds);
        $this->getJson("/api/manager/projects/{$projInstB->id}")->assertOk();

        Sanctum::actingAs($instA);
        $instAIds = collect($this->getJson('/api/installer/projects')->assertOk()->json('data.projects.data'))->pluck('id')->all();
        $this->assertSame([$projInstA->id], $instAIds);
        $this->getJson("/api/installer/projects/{$projInstA->id}")->assertOk();
        $this->getJson("/api/installer/projects/{$projMgrReview->id}")->assertStatus(403);
        $this->getJson("/api/installer/projects/{$projInstB->id}")->assertStatus(403);
        $this->getJson("/api/projects/{$projInstB->id}")->assertStatus(403);
        $this->getJson("/api/projects/{$projInstB->id}/updates")->assertStatus(403);

        // 4. Documentator, Subsidy Team, Collection Team: supervisor sees all in department vs regular strict
        $projDocUnassigned = Project::create([
            'project_code' => 'PRJ-DOC-U',
            'lead_id' => Lead::create([
                'consumer_name' => 'Doc Unassigned', 'phone' => '9800000021', 'address' => 'D1',
                'pincode' => '201301', 'capacity_kw' => 3.0, 'connection_type' => 'residential', 'source' => 'tele_sales_call',
            ])->id,
            'current_stage' => 'documentation',
            'active_team' => 'documentator',
            'status' => 'undergoing',
            'documentator_id' => null,
        ]);
        $projDocB = Project::create([
            'project_code' => 'PRJ-DOC-B',
            'lead_id' => Lead::create([
                'consumer_name' => 'Doc B', 'phone' => '9800000022', 'address' => 'D2',
                'pincode' => '201301', 'capacity_kw' => 3.0, 'connection_type' => 'residential', 'source' => 'tele_sales_call',
            ])->id,
            'current_stage' => 'documentation',
            'active_team' => 'documentator',
            'status' => 'undergoing',
            'documentator_id' => $docB->id,
        ]);

        Sanctum::actingAs($docSup);
        $docSupIds = collect($this->getJson('/api/documentator/projects')->assertOk()->json('data.projects.data'))->pluck('id')->all();
        $this->assertContains($projDocUnassigned->id, $docSupIds);
        $this->assertContains($projDocB->id, $docSupIds);

        Sanctum::actingAs($docA);
        $docAIds = collect($this->getJson('/api/documentator/projects')->assertOk()->json('data.projects.data'))->pluck('id')->all();
        $this->assertSame([], $docAIds);
        $this->getJson("/api/documentator/projects/{$projDocUnassigned->id}")->assertStatus(403);
        $this->getJson("/api/documentator/projects/{$projDocB->id}")->assertStatus(403);
        $this->postJson("/api/documentator/projects/{$projDocB->id}/forward-to-subsidy")->assertStatus(403);

        // Subsidy Team
        $projSubUnassigned = Project::create([
            'project_code' => 'PRJ-SUB-U',
            'lead_id' => Lead::create([
                'consumer_name' => 'Sub U', 'phone' => '9800000031', 'address' => 'S1',
                'pincode' => '201301', 'capacity_kw' => 3.0, 'connection_type' => 'residential', 'source' => 'tele_sales_call',
            ])->id,
            'current_stage' => 'subsidy_processing',
            'active_team' => 'subsidy_team',
            'status' => 'undergoing',
            'subsidy_team_id' => null,
        ]);
        $projSubB = Project::create([
            'project_code' => 'PRJ-SUB-B',
            'lead_id' => Lead::create([
                'consumer_name' => 'Sub B', 'phone' => '9800000032', 'address' => 'S2',
                'pincode' => '201301', 'capacity_kw' => 3.0, 'connection_type' => 'residential', 'source' => 'tele_sales_call',
            ])->id,
            'current_stage' => 'subsidy_processing',
            'active_team' => 'subsidy_team',
            'status' => 'undergoing',
            'subsidy_team_id' => $subB->id,
        ]);
        ProjectSubsidyAndCollection::create(['project_id' => $projSubB->id]);

        Sanctum::actingAs($subSup);
        $subSupIds = collect($this->getJson('/api/subsidy/projects')->assertOk()->json('data.projects.data'))->pluck('id')->all();
        $this->assertContains($projSubUnassigned->id, $subSupIds);
        $this->assertContains($projSubB->id, $subSupIds);

        Sanctum::actingAs($subA);
        $this->assertSame([], collect($this->getJson('/api/subsidy/projects')->assertOk()->json('data.projects.data'))->pluck('id')->all());
        $this->patchJson("/api/subsidy/projects/{$projSubUnassigned->id}/update-status", ['central_subsidy_status' => 'pending'])->assertStatus(403);
        $this->patchJson("/api/subsidy/projects/{$projSubB->id}/update-status", ['central_subsidy_status' => 'pending'])->assertStatus(403);
        $this->getJson("/api/projects/{$projSubB->id}")->assertStatus(403);

        // Collection Team
        $projColUnassigned = Project::create([
            'project_code' => 'PRJ-COL-U',
            'lead_id' => Lead::create([
                'consumer_name' => 'Col U', 'phone' => '9800000041', 'address' => 'C1',
                'pincode' => '201301', 'capacity_kw' => 3.0, 'connection_type' => 'residential', 'source' => 'tele_sales_call',
            ])->id,
            'current_stage' => 'subsidy_collection',
            'active_team' => 'collection_team',
            'status' => 'undergoing',
            'collection_team_id' => null,
        ]);
        $projColB = Project::create([
            'project_code' => 'PRJ-COL-B',
            'lead_id' => Lead::create([
                'consumer_name' => 'Col B', 'phone' => '9800000042', 'address' => 'C2',
                'pincode' => '201301', 'capacity_kw' => 3.0, 'connection_type' => 'residential', 'source' => 'tele_sales_call',
            ])->id,
            'current_stage' => 'subsidy_collection',
            'active_team' => 'collection_team',
            'status' => 'undergoing',
            'collection_team_id' => $colB->id,
        ]);

        Sanctum::actingAs($colSup);
        $colSupIds = collect($this->getJson('/api/collection/projects')->assertOk()->json('data.projects.data'))->pluck('id')->all();
        $this->assertContains($projColUnassigned->id, $colSupIds);
        $this->assertContains($projColB->id, $colSupIds);

        Sanctum::actingAs($colA);
        $this->assertSame([], collect($this->getJson('/api/collection/projects')->assertOk()->json('data.projects.data'))->pluck('id')->all());
        $this->patchJson("/api/collection/projects/{$projColUnassigned->id}/reconcile", ['central_received_amount' => 1000])->assertStatus(403);
        $this->patchJson("/api/collection/projects/{$projColB->id}/reconcile", ['central_received_amount' => 1000])->assertStatus(403);
        $this->getJson("/api/projects/{$projColB->id}")->assertStatus(403);
    }

    public function test_web_portal_views_render_explicit_download_filename_attributes(): void
    {
        $admin = User::where('role', 'admin')->firstOrFail();
        $html = $this->actingAs($admin)->get('/admin/dashboard')->assertOk()->getContent();

        $this->assertStringContainsString(':download="cleanDocFilename(', $html);
        $this->assertStringContainsString(':download="q.download_filename || cleanDocFilename(', $html);
        $this->assertStringContainsString(':download="docDetailPage.project.documentator_files.documentator_compiled_pdf_filename', $html);
    }
}
