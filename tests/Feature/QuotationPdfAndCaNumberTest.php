<?php

namespace Tests\Feature;

use App\Models\Lead;
use App\Models\Project;
use App\Models\SiteAssessmentForm;
use App\Models\User;
use App\Services\QuotationCalculatorService;
use Database\Seeders\InventorySeeder;
use Database\Seeders\RolePermissionSeeder;
use Database\Seeders\UserSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class QuotationPdfAndCaNumberTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed([RolePermissionSeeder::class, UserSeeder::class, InventorySeeder::class]);
        Storage::fake('r2_local_fallback');
    }

    public function test_indian_number_to_words_and_formatting_helpers(): void
    {
        $this->assertSame('Two Lakh', QuotationCalculatorService::numberToIndianRupeesWords(200000));
        $this->assertSame('One Lakh Sixty Five Thousand', QuotationCalculatorService::numberToIndianRupeesWords(165000));
        $this->assertSame('Twelve Lakh Thirty Four Thousand Five Hundred Sixty Seven', QuotationCalculatorService::numberToIndianRupeesWords(1234567));
        $this->assertSame('2,00,000', QuotationCalculatorService::formatIndianNumber(200000));
    }

    public function test_official_ztrack_quotation_blade_renders_single_page_a4_and_all_required_sections(): void
    {
        $teleSales = User::where('sub_role', 'tele_sales')->firstOrFail();

        $lead = Lead::create([
            'source' => 'tele_sales_call',
            'consumer_name' => 'Imran Khan',
            'phone' => '9811223344',
            'ca_number' => 'CA-99112233',
            'address' => 'Civil Lines, Sambhal, UP - 244302',
            'state' => 'UP',
            'pincode' => '244302',
            'capacity_kw' => 3.0,
            'panel_capacity_wp' => 550,
            'current_stage' => 'lead',
            'active_team' => 'tele_sales',
            'tele_sales_id' => $teleSales->id,
        ]);

        Sanctum::actingAs($teleSales);

        $res = $this->postJson("/api/telesales/leads/{$lead->id}/quotation", [
            'capacity' => 3,
            'panel_capacity_wp' => 550,
            'rate' => 60000,
            'installation_charge' => 15000,
            'other_charge' => 5000,
        ])->assertStatus(201);

        $res->assertJsonPath('data.calculations.solar_work_amount', 180000);
        $res->assertJsonPath('data.calculations.installation_charge', 15000);
        $res->assertJsonPath('data.calculations.other_charge', 5000);
        $res->assertJsonPath('data.calculations.total_price', 200000);
        $res->assertJsonPath('data.calculations.amount_in_words', 'Two Lakh');

        $quoteNumber = $res->json('data.quote_number');
        $safeQuote = preg_replace('/[^A-Za-z0-9_-]/', '_', $quoteNumber);
        $pdfPath = "quotations/{$safeQuote}.pdf";

        Storage::disk('r2_local_fallback')->assertExists($pdfPath);
        $binary = Storage::disk('r2_local_fallback')->get($pdfPath);
        $pageCount = preg_match_all('/\/Type\s*\/Page(?!s)/', $binary);
        $this->assertSame(1, $pageCount, 'Quotation PDF must fit cleanly on a single A4 page.');

        $html = view('pdf.quotation', [
            'data' => [
                'name' => 'Imran Khan',
                'mobile' => '9811223344',
                'address' => 'Civil Lines, Sambhal, UP - 244302',
                'ca_number' => 'CA-99112233',
                'rate' => 60000,
            ],
            'user' => $teleSales,
            'calculations' => $res->json('data.calculations'),
            'images' => ['logo' => '', 'iso' => ''],
            'quote_number' => $quoteNumber,
            'quote_sequence_no' => QuotationCalculatorService::extractQuoteSequenceNo($quoteNumber),
            'financial_year' => QuotationCalculatorService::financialYearLabel(),
            'quote_date' => '02 Dec 2026',
            'consumer_name' => 'IMRAN KHAN',
            'consumer_address' => 'Civil Lines, Sambhal, UP - 244302',
            'ca_number' => 'CA-99112233',
            'capacity_kw' => '3',
            'no_of_modules' => 6,
            'rate_per_kwp' => '60,000',
            'solar_work_amount' => '1,80,000',
            'installation_charge' => '15,000',
            'other_charge' => '5,000',
            'total_payable' => '2,00,000',
            'amount_in_words' => 'Two Lakh',
            'payment_terms' => 'Pay After Connection (Up to 3 kW)',
            'quote_for_title' => 'Residential',
            'system_type_label' => 'ONGRID',
        ])->render();

        foreach ([
            'GSTNO.09AACCZ6168K1ZN',
            'VENDOR CODE -SMB25052726',
            'ZTRACK ENERGY PRIVATE LIMITED',
            'Residential Rooftop Quotation 3 KW ONGRID Solar Power Plant',
            'IMRAN KHAN',
            'CA-99112233',
            'ATAMNIRBHAR /Available',
            'SELEC AVAILABLE',
            '6 PANEL',
            'Rupees Two Lakh Only',
            'Inclusive of GST',
            'Pay After Connection (Up to 3 kW)',
            '44030555620',
            'SBIN0000711',
            'June 1, 2026',
            'Lucknow jurisdiction',
        ] as $needle) {
            $this->assertStringContainsString($needle, $html);
        }
    }

    public function test_ca_number_persists_across_assessment_edit_admin_and_resources(): void
    {
        $teleSales = User::where('sub_role', 'tele_sales')->firstOrFail();
        $salesExec = User::where('sub_role', 'sales_executive')->firstOrFail();
        $installer = User::where('sub_role', 'installer')->firstOrFail();
        $documentator = User::where('sub_role', 'documentator')->firstOrFail();
        $subsidy = User::where('sub_role', 'subsidy_team')->firstOrFail();
        $admin = User::where('role', 'admin')->firstOrFail();

        $lead = Lead::create([
            'source' => 'tele_sales_call',
            'consumer_name' => 'Asha Verma',
            'phone' => '9876543201',
            'address' => 'Sector 45, Noida',
            'state' => 'UP',
            'pincode' => '201301',
            'capacity_kw' => 3.0,
            'connection_type' => 'residential',
            'current_stage' => 'visit_assigned',
            'active_team' => 'sales_executive',
            'tele_sales_id' => $teleSales->id,
            'sales_executive_id' => $salesExec->id,
        ]);

        Sanctum::actingAs($salesExec);
        $this->post("/api/executive/visits/{$lead->id}/validate-selfie", [
            'selfie' => UploadedFile::fake()->image('selfie.jpg', 640, 480),
            'latitude' => 28.5355,
            'longitude' => 77.3910,
        ])->assertOk();

        $assessRes = $this->post("/api/executive/visits/{$lead->id}/submit-assessment", [
            'ca_number' => 'CA-UP-11223344',
            'roof_type' => 'rcc_flat',
            'project_capacity' => 3.0,
            'no_of_modules' => 6,
            'module_wp' => 550,
            'latitude' => 28.5355,
            'longitude' => 77.3910,
        ])->assertCreated();

        $assessRes->assertJsonPath('data.site_assessment_form.ca_number', 'CA-UP-11223344');
        $formId = $assessRes->json('data.site_assessment_form.id');
        $this->assertDatabaseHas('site_assessment_forms', [
            'id' => $formId,
            'ca_number' => 'CA-UP-11223344',
        ]);
        $this->assertDatabaseHas('leads', [
            'id' => $lead->id,
            'ca_number' => 'CA-UP-11223344',
        ]);

        // Assessment PDF Blade contains CA Number
        $pdfHtml = view('pdfs.site_assessment', [
            'form' => SiteAssessmentForm::findOrFail($formId),
            'lead' => $lead->fresh(),
            'executive' => $salesExec,
            'generatedAt' => '02-Dec-2026 11:30:00 PM IST',
        ])->render();
        $this->assertStringContainsString('CA-UP-11223344', $pdfHtml);

        // Edit CA number via FormEditController
        $this->putJson("/api/site-assessments/{$formId}", [
            'ca_number' => 'CA-UP-99887766',
        ])->assertOk()
            ->assertJsonPath('data.site_assessment_form.ca_number', 'CA-UP-99887766');
        $this->assertDatabaseHas('leads', [
            'id' => $lead->id,
            'ca_number' => 'CA-UP-99887766',
        ]);

        // Submit agreement to create Project
        $agreeRes = $this->post("/api/executive/visits/{$lead->id}/submit-agreement", [
            'aadhaar_front' => UploadedFile::fake()->image('af.jpg'),
            'aadhaar_back' => UploadedFile::fake()->image('ab.jpg'),
            'pan_front' => UploadedFile::fake()->image('pan.jpg'),
            'cancelled_cheque_image' => UploadedFile::fake()->image('cheque.jpg'),
            'electricity_bill_pdf' => UploadedFile::fake()->create('bill.pdf', 100, 'application/pdf'),
            'vendor_customer_agreement_pdf' => UploadedFile::fake()->create('agree.pdf', 100, 'application/pdf'),
            'installation_site_image' => UploadedFile::fake()->image('site.jpg'),
            'consumer_signature_image' => UploadedFile::fake()->image('sig.png'),
            'installer_id' => $installer->id,
        ])->assertCreated();

        $projectId = $agreeRes->json('data.project.id');
        $agreeRes->assertJsonPath('data.project.ca_number', 'CA-UP-99887766');

        // Move project to documentation & subsidy_processing to verify resources
        $project = Project::findOrFail($projectId);
        $project->update([
            'current_stage' => 'documentation',
            'active_team' => 'documentator',
            'documentator_id' => $documentator->id,
        ]);

        Sanctum::actingAs($documentator);
        $this->getJson("/api/documentator/projects/{$projectId}")
            ->assertOk()
            ->assertJsonPath('data.project.ca_number', 'CA-UP-99887766')
            ->assertJsonPath('data.project.consumer_details.ca_number', 'CA-UP-99887766');

        $project->update([
            'current_stage' => 'subsidy_processing',
            'active_team' => 'subsidy_team',
            'subsidy_team_id' => $subsidy->id,
        ]);

        Sanctum::actingAs($subsidy);
        $this->getJson('/api/subsidy/projects')
            ->assertOk()
            ->assertJsonPath('data.projects.data.0.ca_number', 'CA-UP-99887766')
            ->assertJsonPath('data.projects.data.0.lead.ca_number', 'CA-UP-99887766');

        // Admin project edit updates CA number in both leads and site_assessment_forms
        Sanctum::actingAs($admin);
        $this->putJson("/api/admin/projects/{$projectId}", [
            'ca_number' => 'CA-UP-77778888',
        ])->assertOk()
            ->assertJsonPath('data.project.ca_number', 'CA-UP-77778888');

        $this->assertDatabaseHas('site_assessment_forms', [
            'id' => $formId,
            'ca_number' => 'CA-UP-77778888',
        ]);
        $this->assertDatabaseHas('leads', [
            'id' => $lead->id,
            'ca_number' => 'CA-UP-77778888',
        ]);
    }

    /**
     * Regression: MANUAL_TEST_FLOW_REPORT Issue 1 — assigned visit list fataled with 512 MB OOM
     * because Quotation::toArray() recursed through a circular lead <-> quotations relation.
     */
    public function test_assigned_visits_with_existing_quotation_serializes_without_recursion(): void
    {
        $teleSales = User::where('sub_role', 'tele_sales')->firstOrFail();
        $salesExec = User::where('sub_role', 'sales_executive')->firstOrFail();

        $lead = Lead::create([
            'source' => 'tele_sales_call',
            'consumer_name' => 'Ravi Sharma',
            'phone' => '9876501234',
            'address' => 'Sector 12, Noida',
            'state' => 'UP',
            'pincode' => '201301',
            'capacity_kw' => 3.0,
            'panel_capacity_wp' => 550,
            'current_stage' => 'lead',
            'active_team' => 'tele_sales',
            'tele_sales_id' => $teleSales->id,
        ]);

        Sanctum::actingAs($teleSales);
        $quoteNumber = $this->postJson("/api/telesales/leads/{$lead->id}/quotation", [
            'capacity' => 3,
            'panel_capacity_wp' => 550,
            'rate' => 60000,
            'installation_charge' => 15000,
            'other_charge' => 5000,
        ])->assertStatus(201)->json('data.quote_number');

        $lead->forceFill([
            'current_stage' => 'visit_assigned',
            'active_team' => 'sales_executive',
            'sales_executive_id' => $salesExec->id,
        ])->save();

        Sanctum::actingAs($salesExec);
        $res = $this->getJson('/api/executive/visits?tab=assigned')->assertOk();

        $visit = collect($res->json('data.visits'))->firstWhere('id', $lead->id);
        $this->assertNotNull($visit, 'Lead with quotation must appear in assigned visits.');
        $this->assertSame($quoteNumber, $visit['quotations'][0]['quote_number']);
        $this->assertArrayNotHasKey('lead', $visit['quotations'][0]);
        $this->assertStringContainsString('919876501234', $visit['quotations'][0]['whatsapp_share_url']);
    }

    public function test_delhi_subsidy_scheme_calculates_exact_slabs_for_delhi_and_up(): void
    {
        $teleSales = User::where('sub_role', 'tele_sales')->firstOrFail();

        $expectedMatrix = [
            // [kw, central, delhiState, delhiTotal, upState, upTotal]
            [1, 30000, 26000, 56000, 15000, 45000],
            [2, 60000, 52000, 112000, 30000, 90000],
            [2.5, 69000, 65000, 134000, 30000, 99000],
            [3, 78000, 78000, 156000, 30000, 108000],
            [4, 78000, 78000, 156000, 30000, 108000],
            [5, 78000, 78000, 156000, 30000, 108000],
            [6, 78000, 78000, 156000, 30000, 108000],
            [10, 78000, 78000, 156000, 30000, 108000],
        ];

        foreach ($expectedMatrix as [$kw, $central, $delhiState, $delhiTotal, $upState, $upTotal]) {
            $delhiCalc = QuotationCalculatorService::calculateSubsidies([
                'capacity' => $kw,
                'quoteFor' => 'RESIDENTIAL',
                'systemType' => 'On-Grid',
                'state' => 'Delhi',
                'statesubsidy' => 'Yes',
                'centralsubsidy' => 'Yes',
                'rate' => 60000,
            ]);
            $this->assertEquals($central, $delhiCalc['central_subsidy_amount'], "Delhi central mismatch at {$kw} kW");
            $this->assertEquals($delhiState, $delhiCalc['state_subsidy_amount'], "Delhi state mismatch at {$kw} kW");
            $this->assertEquals($delhiTotal, $delhiCalc['total_subsidy'], "Delhi total mismatch at {$kw} kW");

            $upCalc = QuotationCalculatorService::calculateSubsidies([
                'capacity' => $kw,
                'quoteFor' => 'RESIDENTIAL',
                'systemType' => 'On-Grid',
                'state' => 'UP',
                'statesubsidy' => 'Yes',
                'centralsubsidy' => 'Yes',
                'rate' => 60000,
            ]);
            $this->assertEquals($central, $upCalc['central_subsidy_amount'], "UP central mismatch at {$kw} kW");
            $this->assertEquals($upState, $upCalc['state_subsidy_amount'], "UP state mismatch at {$kw} kW");
            $this->assertEquals($upTotal, $upCalc['total_subsidy'], "UP total mismatch at {$kw} kW");
        }

        $delhiLead = Lead::create([
            'source' => 'website_form',
            'consumer_name' => 'Karan Malhotra',
            'phone' => '9811002233',
            'address' => 'Rohini Sector 7, New Delhi',
            'state' => 'Delhi',
            'pincode' => '110085',
            'capacity_kw' => 2.0,
            'panel_capacity_wp' => 550,
            'connection_type' => 'residential',
            'current_stage' => 'lead',
            'active_team' => 'tele_sales',
            'tele_sales_id' => $teleSales->id,
        ]);

        Sanctum::actingAs($teleSales);
        $this->postJson("/api/telesales/leads/{$delhiLead->id}/quotation", [
            'capacity' => 2,
            'rate' => 70000,
        ])->assertCreated()
            ->assertJsonPath('data.quotation.state', 'Delhi')
            ->assertJsonPath('data.calculations.central_subsidy_amount', 60000)
            ->assertJsonPath('data.calculations.state_subsidy_amount', 52000)
            ->assertJsonPath('data.calculations.total_subsidy', 112000)
            ->assertJsonPath('data.calculations.net_payable', 28000);
    }
}
