<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Lead;
use App\Models\Quotation;
use App\Services\MediaStorageService;
use App\Services\QuotationCalculatorService;
use Illuminate\Http\Request;

class QuotationController extends Controller
{
    public function __construct(
        private MediaStorageService $media
    ) {}

    public function generate(Request $request)
    {
        $validated = $request->validate([
            'lead_id' => 'nullable|exists:leads,id',
            'project_id' => 'nullable|exists:projects,id',
            'quotation_type' => 'nullable|in:tele_sales,on_site',
            'name' => 'required|string|max:255',
            'mobile' => 'required|string|regex:/^[0-9]{10,15}$/',
            'state' => 'required|string|max:60',
            'quoteFor' => 'required|string|in:RESIDENTIAL,COMMERCIAL,RWA',
            'systemType' => 'required|string|in:On-Grid,Off-Grid,Hybrid',
            'capacity' => 'required|numeric|min:0.5|max:1000',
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
        ], $validated);

        $quotationType = $validated['quotation_type']
            ?? ($user->sub_role === 'sales_executive' ? 'on_site' : 'tele_sales');

        $calculations = QuotationCalculatorService::calculateSubsidies($payload);
        $pdfBinary = QuotationCalculatorService::generatePdfBinary($payload, $user, $calculations);

        $filename = 'quotations/quotation_' . time() . '_' . preg_replace('/[^A-Za-z0-9_-]/', '_', $payload['name']) . '.pdf';
        $stored = $this->media->storeBinary($pdfBinary, $filename);

        $quotation = Quotation::create([
            'user_id' => $user->id,
            'lead_id' => $validated['lead_id'] ?? null,
            'project_id' => $validated['project_id'] ?? null,
            'quotation_type' => $quotationType,
            'customer_name' => $payload['name'],
            'customer_mobile' => $payload['mobile'],
            'state' => $payload['state'],
            'quote_for' => $payload['quoteFor'],
            'system_type' => $payload['systemType'],
            'capacity' => $payload['capacity'],
            'rate' => $payload['rate'],
            'maintenance_period' => $payload['maintenance'],
            'tata_kit' => $payload['tataKit'],
            'battery_type' => $payload['battery'] ?? null,
            'battery_backup_hours' => $payload['hour'] ?? null,
            'state_subsidy' => $payload['statesubsidy'],
            'central_subsidy' => $payload['centralsubsidy'],
            'central_subsidy_amount' => $calculations['central_subsidy_amount'],
            'state_subsidy_amount' => $calculations['state_subsidy_amount'],
            'total_subsidy' => $calculations['total_subsidy'],
            'effective_cost' => $calculations['effective_cost'],
            'monthly_energy_generation' => $calculations['monthly_energy_generation'],
            'yearly_energy_generation' => $calculations['yearly_energy_generation'],
            'gbi_amount' => $calculations['gbi_amount'],
            'five_years_gbi' => $calculations['five_years_gbi'],
            'yearly_energy_savings' => $calculations['yearly_energy_savings'],
            'yearly_gbi_income' => $calculations['yearly_gbi_income'],
            'total_yearly_savings' => $calculations['total_yearly_savings'],
            'roi_years' => $calculations['roi_years'],
            'file_path' => $stored['path'],
            'total_amount' => $calculations['total_price'],
        ]);

        if (!empty($validated['lead_id']) && ($lead = Lead::find($validated['lead_id']))) {
            if (in_array($lead->status, ['new', 'contacted', 'visit_completed'], true)) {
                $lead->update(['status' => 'quotation_sent']);
            }
        }

        $whatsappUrl = QuotationCalculatorService::buildWhatsAppShareUrl($quotation, $stored['url']);

        return response()->json([
            'success' => true,
            'quotation' => $quotation,
            'quotation_id' => $quotation->id,
            'pdf_url' => $stored['url'],
            'whatsapp_share_url' => $whatsappUrl,
            'calculations' => $calculations,
            'message' => 'Quotation generated successfully',
        ], 201);
    }

    public function shareViaWhatsapp(Request $request, Quotation $quotation)
    {
        $quotation->update([
            'shared_via_whatsapp' => true,
            'whatsapp_shared_at' => now(),
        ]);

        $pdfUrl = $this->media->url($quotation->file_path);

        return response()->json([
            'success' => true,
            'quotation' => $quotation->fresh(),
            'whatsapp_share_url' => QuotationCalculatorService::buildWhatsAppShareUrl($quotation, $pdfUrl),
        ]);
    }

    public function index(Request $request)
    {
        $query = Quotation::with(['user:id,custom_id,name,sub_role', 'lead:id,custom_id,consumer_name,status'])
            ->orderByDesc('created_at');

        if ($request->filled('quotation_type')) {
            $query->where('quotation_type', $request->quotation_type);
        }

        if ($request->filled('lead_id')) {
            $query->where('lead_id', $request->lead_id);
        }

        return response()->json([
            'success' => true,
            'quotations' => $query->paginate($request->integer('per_page', 20)),
        ]);
    }

    public function myQuotations(Request $request)
    {
        $quotations = Quotation::with('lead:id,custom_id,consumer_name,pincode')
            ->where('user_id', $request->user()->id)
            ->orderByDesc('created_at')
            ->paginate($request->integer('per_page', 20));

        return response()->json([
            'success' => true,
            'quotations' => $quotations,
        ]);
    }

    public function show($id)
    {
        $quotation = Quotation::with(['user:id,custom_id,name,sub_role', 'lead'])->find($id);
        if (!$quotation) {
            return response()->json(['success' => false, 'message' => 'Quotation not found'], 404);
        }

        return response()->json([
            'success' => true,
            'quotation' => $quotation,
            'pdf_url' => $this->media->url($quotation->file_path),
            'whatsapp_share_url' => QuotationCalculatorService::buildWhatsAppShareUrl($quotation, $this->media->url($quotation->file_path)),
        ]);
    }

    public function destroy($id)
    {
        $quotation = Quotation::find($id);
        if (!$quotation) {
            return response()->json(['success' => false, 'message' => 'Quotation not found'], 404);
        }

        $this->media->delete($quotation->file_path);
        $quotation->delete();

        return response()->json(['success' => true, 'message' => 'Quotation deleted successfully']);
    }
}
