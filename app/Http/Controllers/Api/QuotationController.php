<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Lead;
use App\Models\Quotation;
use App\Services\AuditLogService;
use App\Services\PdfDocumentService;
use App\Services\QuotationCalculatorService;
use App\Services\R2MediaService;
use App\Support\EditPermissions;
use App\Support\DocumentFilenameHelper;
use App\Support\LocationLinkVisibility;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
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
            'address' => 'nullable|string|max:1000',
            'ca_number' => 'nullable|string|max:60',
            'state' => 'nullable|string|max:60',
            'quoteFor' => 'required|string|in:RESIDENTIAL,COMMERCIAL,RWA',
            'systemType' => 'required|string|in:On-Grid,Off-Grid,Hybrid',
            'capacity' => 'required|numeric|min:0.5|max:1000',
            'panel_capacity_wp' => 'nullable|integer|min:100|max:2000',
            'no_of_modules' => 'nullable|integer|min:1',
            'inverter_capacity' => 'nullable|string|max:60',
            'rate' => 'required|numeric|min:1',
            'installation_charge' => 'nullable|numeric|min:0',
            'other_charge' => 'nullable|numeric|min:0',
            'maintenance' => 'nullable|string|max:50',
            'statesubsidy' => 'nullable|string|in:Yes,No',
            'centralsubsidy' => 'nullable|string|in:Yes,No',
            'tataKit' => 'nullable|string|in:Yes,No',
            'battery' => 'nullable|string|in:VRLA,Li-Ion',
            'hour' => 'nullable|integer|min:1|max:24',
        ]);

        $user = $request->user();
        $lead = !empty($validated['lead_id'])
            ? Lead::with('siteAssessmentForm:id,lead_id,ca_number')->find($validated['lead_id'])
            : null;

        $cleanValidated = array_filter($validated, fn ($v) => $v !== null && $v !== '');
        $capacityVal = (float) $cleanValidated['capacity'];
        $panelWpDefault = (int) ($cleanValidated['panel_capacity_wp'] ?? $lead?->panel_capacity_wp ?? 550);
        $modulesDefault = max(1, (int) ceil(($capacityVal * 1000) / max(1, $panelWpDefault)));
        $capDisplay = fmod($capacityVal, 1.0) === 0.0
            ? number_format($capacityVal, 0, '.', '')
            : rtrim(rtrim(number_format($capacityVal, 2, '.', ''), '0'), '.');

        $payload = array_merge([
            'state' => 'Delhi',
            'address' => $lead?->address,
            'ca_number' => $lead?->siteAssessmentForm?->ca_number ?: $lead?->ca_number,
            'installation_charge' => 0,
            'other_charge' => 0,
            'maintenance' => '5 Years',
            'statesubsidy' => 'Yes',
            'centralsubsidy' => 'Yes',
            'tataKit' => 'No',
            'panel_capacity_wp' => $panelWpDefault,
            'no_of_modules' => $modulesDefault,
            'inverter_capacity' => $capDisplay . ' kW',
        ], $cleanValidated);

        $generatedStage = $validated['generated_stage']
            ?? ($user->sub_role === 'sales_executive' ? 'on_site_executive' : 'tele_sales');

        [$quotation, $pdfResult, $calculations] = DB::transaction(function () use ($validated, $payload, $user, $generatedStage, $lead) {
            $quoteNumber = Quotation::nextQuoteNumber();
            $pdfResult = $this->pdf->generateQuotationPdf($payload, $user, $quoteNumber, $lead);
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
                'pdf_r2_url' => $pdfResult['path'],
                'calculations_json' => $calculations,
            ]);

            return [$quotation, $pdfResult, $calculations];
        });

        Cache::forget('ztrack:admin:overview:v1');

        $signedPdfUrl = $this->r2->getSignedUrl($pdfResult['path']);
        $whatsappUrl = QuotationCalculatorService::buildWhatsAppShareUrl($quotation->load('lead'), $signedPdfUrl);
        LocationLinkVisibility::redactLead($quotation->lead, $request->user(), null, true);

        $quotationPayload = $quotation->toArray();
        $quotationPayload['pdf_r2_url'] = $signedPdfUrl;

        return $this->apiSuccess([
            'quotation' => $quotationPayload,
            'quotation_id' => $quotation->id,
            'quote_number' => $quotation->quote_number,
            'pdf_r2_url' => $signedPdfUrl,
            'pdf_url' => $signedPdfUrl,
            'download_url' => $this->r2->signedDownloadUrl('quotation', $quotation->id),
            'download_filename' => $pdfResult['filename'] ?? DocumentFilenameHelper::quotation(
                $quotation->lead?->reference_no ?: $quotation->quote_number,
                $quotation->lead?->consumer_name ?: ($payload['name'] ?? null)
            ),
            'whatsapp_share_url' => $whatsappUrl,
            'calculations' => $calculations,
        ], 'Quotation generated and uploaded to R2 successfully.', 201);
    }

    public function shareViaWhatsapp(Request $request, Quotation $quotation)
    {
        $quotation->loadMissing('lead');
        $this->authorize('view', $quotation);

        $quotation->update([
            'shared_via_whatsapp' => true,
            'whatsapp_shared_at' => now(),
        ]);

        $freshQuotation = $quotation->fresh();
        $signedPdfUrl = $this->r2->getSignedUrl($quotation->pdf_r2_url);
        $whatsappUrl = QuotationCalculatorService::buildWhatsAppShareUrl($quotation->load('lead'), $signedPdfUrl);
        LocationLinkVisibility::redactLead($quotation->lead, $request->user(), null, true);

        $quotationPayload = $freshQuotation->toArray();
        $quotationPayload['pdf_r2_url'] = $signedPdfUrl;

        return $this->apiSuccess([
            'quotation' => $quotationPayload,
            'whatsapp_share_url' => $whatsappUrl,
        ], 'WhatsApp share link generated.');
    }

    public function index(Request $request)
    {
        $query = Quotation::select([
            'id', 'quote_number', 'lead_id', 'project_id', 'created_by_user_id',
            'generated_stage', 'capacity_kw', 'panel_capacity_wp', 'no_of_modules',
            'inverter_capacity', 'system_type', 'quote_for', 'state', 'rate',
            'base_amount', 'gst_amount', 'central_subsidy_est', 'state_subsidy_est',
            'net_payable', 'pdf_r2_url', 'shared_via_whatsapp', 'whatsapp_shared_at',
            'created_at', 'updated_at',
        ])->with(['createdBy:id,custom_id,name,sub_role', 'lead:id,reference_no,consumer_name,phone,current_stage'])
            ->orderByDesc('created_at');

        if ($request->filled('generated_stage')) {
            $query->where('generated_stage', $request->generated_stage);
        }

        if ($request->filled('lead_id')) {
            $query->where('lead_id', $request->lead_id);
        }

        if ($request->filled('search')) {
            $term = '%' . trim($request->search) . '%';
            $query->where(function ($q) use ($term) {
                $q->where('quote_number', 'like', $term)
                    ->orWhereHas('lead', function ($lq) use ($term) {
                        $lq->where('consumer_name', 'like', $term)
                            ->orWhere('phone', 'like', $term)
                            ->orWhere('reference_no', 'like', $term);
                    });
            });
        }

        $paginator = $query->paginate($this->resolvePerPage($request))->withQueryString();
        $paginator->through(function (Quotation $q) {
            $q->setAttribute('pdf_r2_url', $this->r2->getSignedUrl($q->pdf_r2_url));
            $q->setAttribute('download_url', $this->r2->signedDownloadUrl('quotation', $q->id));
            $q->setAttribute('download_filename', DocumentFilenameHelper::quotation(
                $q->lead?->reference_no ?: $q->quote_number,
                $q->lead?->consumer_name
            ));

            return $q;
        });

        return $this->apiSuccess([
            'quotations' => $paginator,
        ], 'Quotations fetched.');
    }

    public function myQuotations(Request $request)
    {
        $quotations = Quotation::select([
            'id', 'quote_number', 'lead_id', 'project_id', 'created_by_user_id',
            'generated_stage', 'capacity_kw', 'panel_capacity_wp', 'no_of_modules',
            'inverter_capacity', 'system_type', 'quote_for', 'state', 'rate',
            'base_amount', 'gst_amount', 'central_subsidy_est', 'state_subsidy_est',
            'net_payable', 'pdf_r2_url', 'shared_via_whatsapp', 'whatsapp_shared_at',
            'created_at', 'updated_at',
        ])->with('lead:id,reference_no,consumer_name,pincode')
            ->where('created_by_user_id', $request->user()->id)
            ->orderByDesc('created_at')
            ->paginate($this->resolvePerPage($request))
            ->withQueryString();

        $quotations->through(function (Quotation $q) {
            $q->setAttribute('pdf_r2_url', $this->r2->getSignedUrl($q->pdf_r2_url));
            $q->setAttribute('download_url', $this->r2->signedDownloadUrl('quotation', $q->id));
            $q->setAttribute('download_filename', DocumentFilenameHelper::quotation(
                $q->lead?->reference_no ?: $q->quote_number,
                $q->lead?->consumer_name
            ));

            return $q;
        });

        return $this->apiSuccess([
            'quotations' => $quotations,
        ], 'My quotations fetched.');
    }

    public function show(Request $request, $id)
    {
        $quotation = Quotation::with(['createdBy:id,custom_id,name,sub_role', 'lead'])->find($id);
        if (!$quotation) {
            return $this->apiError('Quotation not found', 404);
        }

        $this->authorize('view', $quotation);

        $signedPdfUrl = $this->r2->getSignedUrl($quotation->pdf_r2_url);
        $whatsappUrl = QuotationCalculatorService::buildWhatsAppShareUrl($quotation, $signedPdfUrl);
        LocationLinkVisibility::redactLead($quotation->lead, $request->user(), null, true);

        $quotationPayload = $quotation->toArray();
        $quotationPayload['pdf_r2_url'] = $signedPdfUrl;

        return $this->apiSuccess([
            'quotation' => $quotationPayload,
            'pdf_r2_url' => $signedPdfUrl,
            'pdf_url' => $signedPdfUrl,
            'download_url' => $this->r2->signedDownloadUrl('quotation', $quotation->id),
            'download_filename' => DocumentFilenameHelper::quotation(
                $quotation->lead?->reference_no ?: $quotation->quote_number,
                $quotation->lead?->consumer_name
            ),
            'whatsapp_share_url' => $whatsappUrl,
            'can_edit' => EditPermissions::canEditQuotation($request->user(), $quotation),
        ], 'Quotation fetched.');
    }

    public function update(Request $request, $id)
    {
        $quotation = Quotation::with(['lead', 'createdBy'])->find($id);
        if (!$quotation) {
            return $this->apiError('Quotation not found', 404);
        }

        abort_unless(
            EditPermissions::canEditQuotation($request->user(), $quotation),
            403,
            'You are not permitted to edit this quotation.'
        );

        $validated = $request->validate([
            'name' => 'sometimes|string|max:255',
            'mobile' => 'sometimes|string|regex:/^[0-9]{10,15}$/',
            'address' => 'sometimes|nullable|string|max:1000',
            'ca_number' => 'sometimes|nullable|string|max:60',
            'state' => 'sometimes|string|max:60',
            'quoteFor' => 'sometimes|string|in:RESIDENTIAL,COMMERCIAL,RWA',
            'systemType' => 'sometimes|string|in:On-Grid,Off-Grid,Hybrid',
            'capacity' => 'sometimes|numeric|min:0.5|max:1000',
            'panel_capacity_wp' => 'sometimes|nullable|integer|min:100|max:2000',
            'no_of_modules' => 'sometimes|nullable|integer|min:1',
            'inverter_capacity' => 'sometimes|nullable|string|max:60',
            'rate' => 'sometimes|numeric|min:1',
            'installation_charge' => 'sometimes|nullable|numeric|min:0',
            'other_charge' => 'sometimes|nullable|numeric|min:0',
            'maintenance' => 'sometimes|nullable|string|max:50',
            'statesubsidy' => 'sometimes|nullable|string|in:Yes,No',
            'centralsubsidy' => 'sometimes|nullable|string|in:Yes,No',
            'tataKit' => 'sometimes|nullable|string|in:Yes,No',
            'battery' => 'sometimes|nullable|string|in:VRLA,Li-Ion',
            'hour' => 'sometimes|nullable|integer|min:1|max:24',
        ]);

        $calcJson = is_array($quotation->calculations_json) ? $quotation->calculations_json : [];
        $validatedNonNull = array_filter($validated, fn ($v) => $v !== null);

        $base = [
            'name' => $quotation->lead?->consumer_name ?? ($calcJson['name'] ?? 'Valued Consumer'),
            'mobile' => $quotation->lead?->phone ?? ($calcJson['mobile'] ?? '0000000000'),
            'address' => $quotation->lead?->address ?? ($calcJson['address'] ?? null),
            'ca_number' => $quotation->lead?->siteAssessmentForm?->ca_number ?: ($quotation->lead?->ca_number ?? ($calcJson['ca_number'] ?? null)),
            'state' => $quotation->state ?: 'Delhi',
            'quoteFor' => $quotation->quote_for ?: 'RESIDENTIAL',
            'systemType' => $quotation->system_type ?: 'On-Grid',
            'capacity' => (float) $quotation->capacity_kw,
            'panel_capacity_wp' => (int) ($quotation->panel_capacity_wp ?? 550),
            'no_of_modules' => $quotation->no_of_modules,
            'inverter_capacity' => $quotation->inverter_capacity,
            'rate' => (float) $quotation->rate,
            'installation_charge' => (float) ($calcJson['installation_charge'] ?? 0),
            'other_charge' => (float) ($calcJson['other_charge'] ?? 0),
            'maintenance' => $calcJson['maintenance'] ?? '5 Years',
            'statesubsidy' => $calcJson['statesubsidy'] ?? ((float) $quotation->state_subsidy_est > 0 ? 'Yes' : 'No'),
            'centralsubsidy' => $calcJson['centralsubsidy'] ?? ((float) $quotation->central_subsidy_est > 0 ? 'Yes' : 'No'),
            'tataKit' => $calcJson['tataKit'] ?? (($calcJson['tata_kit_selected'] ?? 'No') === 'Yes' ? 'Yes' : 'No'),
        ];

        if (array_key_exists('capacity', $validatedNonNull) || array_key_exists('panel_capacity_wp', $validatedNonNull)) {
            if (!array_key_exists('no_of_modules', $validatedNonNull)) {
                unset($base['no_of_modules']);
            }
            if (!array_key_exists('inverter_capacity', $validatedNonNull)) {
                unset($base['inverter_capacity']);
            }
        }
        if (($base['no_of_modules'] ?? null) === null) {
            unset($base['no_of_modules']);
        }
        if (($base['inverter_capacity'] ?? null) === null) {
            unset($base['inverter_capacity']);
        }

        $payload = array_merge($base, $validatedNonNull);
        $user = $request->user();
        $oldPdfUrl = $quotation->pdf_r2_url;
        $pdfResult = null;

        try {
            [$freshQuotation, $pdfResult, $calculations] = DB::transaction(function () use ($quotation, $payload, $user, &$pdfResult) {
                $locked = Quotation::where('id', $quotation->id)->lockForUpdate()->firstOrFail();
                $auditCols = ['rate', 'capacity_kw', 'panel_capacity_wp', 'no_of_modules', 'inverter_capacity', 'net_payable', 'pdf_r2_url'];
                $before = $locked->only($auditCols);

                $revQuote = $locked->quote_number . '_r' . now()->format('YmdHis');
                $pdfResult = $this->pdf->generateQuotationPdf($payload, $locked->createdBy ?? $user, $revQuote, $locked->lead);
                $calculations = $pdfResult['calculations'];

                $locked->update([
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
                    'pdf_r2_url' => $pdfResult['path'],
                    'calculations_json' => $calculations,
                ]);

                $fresh = $locked->fresh(['lead', 'createdBy']);
                AuditLogService::record($user, 'EDITED_QUOTATION', 'quotations', $locked->id, [
                    'before' => $before,
                    'after' => $fresh->only($auditCols),
                ]);

                return [$fresh, $pdfResult, $calculations];
            });
        } catch (\Throwable $e) {
            if (!empty($pdfResult['path'])) {
                $this->r2->delete($pdfResult['path']);
            }
            throw $e;
        }

        if ($oldPdfUrl && $oldPdfUrl !== $pdfResult['path']) {
            $this->r2->delete($oldPdfUrl);
        }

        Cache::forget('ztrack:admin:overview:v1');

        $signedPdfUrl = $this->r2->getSignedUrl($pdfResult['path']);
        $whatsappUrl = QuotationCalculatorService::buildWhatsAppShareUrl($freshQuotation, $signedPdfUrl);
        LocationLinkVisibility::redactLead($freshQuotation->lead, $user, null, true);

        $quotationPayload = $freshQuotation->toArray();
        $quotationPayload['pdf_r2_url'] = $signedPdfUrl;

        return $this->apiSuccess([
            'quotation' => $quotationPayload,
            'quotation_id' => $freshQuotation->id,
            'quote_number' => $freshQuotation->quote_number,
            'pdf_r2_url' => $signedPdfUrl,
            'pdf_url' => $signedPdfUrl,
            'download_url' => $this->r2->signedDownloadUrl('quotation', $freshQuotation->id),
            'download_filename' => $pdfResult['filename'] ?? DocumentFilenameHelper::quotation(
                $freshQuotation->lead?->reference_no ?: $freshQuotation->quote_number,
                $freshQuotation->lead?->consumer_name
            ),
            'whatsapp_share_url' => $whatsappUrl,
            'calculations' => $calculations,
        ], 'Quotation updated and PDF regenerated.');
    }

    public function destroy($id)
    {
        $quotation = Quotation::find($id);
        if (!$quotation) {
            return $this->apiError('Quotation not found', 404);
        }

        $this->r2->delete($quotation->pdf_r2_url);
        $quotation->delete();
        Cache::forget('ztrack:admin:overview:v1');

        return $this->apiSuccess([], 'Quotation deleted successfully');
    }
}
