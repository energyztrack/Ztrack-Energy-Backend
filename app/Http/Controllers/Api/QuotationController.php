<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Lead;
use App\Models\Quotation;
use App\Services\PdfDocumentService;
use App\Services\QuotationCalculatorService;
use App\Services\R2MediaService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class QuotationController extends Controller
{
    public function __construct(
        private R2MediaService $r2,
        private PdfDocumentService $pdf
    ) {}

    public function generate(Request $request)
    {
        $validated = $request->validate([
            'lead_id' => 'nullable|exists:leads,id',
            'project_id' => 'nullable|exists:projects,id',
            'generated_stage' => 'nullable|in:tele_sales,on_site_executive',
            'name' => 'required|string|max:255',
            'mobile' => 'required|string|regex:/^[0-9]{10,15}$/',
            'state' => 'required|string|max:60',
            'quoteFor' => 'required|string|in:RESIDENTIAL,COMMERCIAL,RWA',
            'systemType' => 'required|string|in:On-Grid,Off-Grid,Hybrid',
            'capacity' => 'required|numeric|min:0.5|max:1000',
            'panel_capacity_wp' => 'nullable|integer|min:100|max:2000',
            'no_of_modules' => 'nullable|integer|min:1',
            'inverter_capacity' => 'nullable|string|max:60',
            'rate' => 'required|numeric|min:1',
            'maintenance' => 'nullable|string|max:50',
            'statesubsidy' => 'nullable|string|in:Yes,No',
            'centralsubsidy' => 'nullable|string|in:Yes,No',
            'tataKit' => 'nullable|string|in:Yes,No',
            'battery' => 'nullable|string|in:VRLA,Li-Ion',
            'hour' => 'nullable|integer|min:1|max:24',
        ]);

        $user = $request->user();
        $payload = array_merge([
            'maintenance' => '5 Years',
            'statesubsidy' => 'Yes',
            'centralsubsidy' => 'Yes',
            'tataKit' => 'No',
            'panel_capacity_wp' => 550,
        ], $validated);

        $generatedStage = $validated['generated_stage']
            ?? ($user->sub_role === 'sales_executive' ? 'on_site_executive' : 'tele_sales');

        [$quotation, $pdfResult, $calculations] = DB::transaction(function () use ($validated, $payload, $user, $generatedStage) {
            $quoteNumber = Quotation::nextQuoteNumber();
            $pdfResult = $this->pdf->generateQuotationPdf($payload, $user, $quoteNumber);
            $calculations = $pdfResult['calculations'];

            $quotation = Quotation::create([
                'quote_number' => $quoteNumber,
                'lead_id' => $validated['lead_id'] ?? null,
                'project_id' => $validated['project_id'] ?? null,
                'created_by_user_id' => $user->id,
                'generated_stage' => $generatedStage,
                'capacity_kw' => $payload['capacity'],
                'panel_capacity_wp' => $calculations['panel_capacity_wp'],
                'no_of_modules' => $calculations['no_of_modules'],
                'inverter_capacity' => $calculations['inverter_capacity'],
                'system_type' => $payload['systemType'],
                'quote_for' => $payload['quoteFor'],
                'state' => $payload['state'],
                'rate' => $payload['rate'],
                'base_amount' => $calculations['base_amount'],
                'gst_amount' => $calculations['gst_amount'],
                'central_subsidy_est' => $calculations['central_subsidy_amount'],
                'state_subsidy_est' => $calculations['state_subsidy_amount'],
                'net_payable' => $calculations['net_payable'],
                'pdf_r2_url' => $pdfResult['url'],
                'calculations_json' => $calculations,
            ]);

            return [$quotation, $pdfResult, $calculations];
        });

        $whatsappUrl = QuotationCalculatorService::buildWhatsAppShareUrl($quotation->load('lead'), $pdfResult['url']);

        return $this->apiSuccess([
            'quotation' => $quotation,
            'quotation_id' => $quotation->id,
            'quote_number' => $quotation->quote_number,
            'pdf_r2_url' => $pdfResult['url'],
            'pdf_url' => $pdfResult['url'],
            'download_url' => $this->r2->signedDownloadUrl('quotation', $quotation->id),
            'whatsapp_share_url' => $whatsappUrl,
            'calculations' => $calculations,
        ], 'Quotation generated and uploaded to R2 successfully.', 201);
    }

    public function shareViaWhatsapp(Request $request, Quotation $quotation)
    {
        $quotation->update([
            'shared_via_whatsapp' => true,
            'whatsapp_shared_at' => now(),
        ]);

        return $this->apiSuccess([
            'quotation' => $quotation->fresh(),
            'whatsapp_share_url' => QuotationCalculatorService::buildWhatsAppShareUrl($quotation->load('lead'), $quotation->pdf_r2_url),
        ], 'WhatsApp share link generated.');
    }

    public function index(Request $request)
    {
        $query = Quotation::with(['createdBy:id,custom_id,name,sub_role', 'lead:id,reference_no,consumer_name,phone,current_stage'])
            ->orderByDesc('created_at');

        if ($request->filled('generated_stage')) {
            $query->where('generated_stage', $request->generated_stage);
        }

        if ($request->filled('lead_id')) {
            $query->where('lead_id', $request->lead_id);
        }

        return $this->apiSuccess([
            'quotations' => $query->paginate($request->integer('per_page', 20)),
        ], 'Quotations fetched.');
    }

    public function myQuotations(Request $request)
    {
        $quotations = Quotation::with('lead:id,reference_no,consumer_name,pincode')
            ->where('created_by_user_id', $request->user()->id)
            ->orderByDesc('created_at')
            ->paginate($request->integer('per_page', 20));

        return $this->apiSuccess([
            'quotations' => $quotations,
        ], 'My quotations fetched.');
    }

    public function show($id)
    {
        $quotation = Quotation::with(['createdBy:id,custom_id,name,sub_role', 'lead'])->find($id);
        if (!$quotation) {
            return $this->apiError('Quotation not found', 404);
        }

        return $this->apiSuccess([
            'quotation' => $quotation,
            'pdf_r2_url' => $quotation->pdf_r2_url,
            'pdf_url' => $quotation->pdf_r2_url,
            'download_url' => $this->r2->signedDownloadUrl('quotation', $quotation->id),
            'whatsapp_share_url' => QuotationCalculatorService::buildWhatsAppShareUrl($quotation, $quotation->pdf_r2_url),
        ], 'Quotation fetched.');
    }

    public function destroy($id)
    {
        $quotation = Quotation::find($id);
        if (!$quotation) {
            return $this->apiError('Quotation not found', 404);
        }

        $this->r2->delete($quotation->pdf_r2_url);
        $quotation->delete();

        return $this->apiSuccess([], 'Quotation deleted successfully');
    }
}
