<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Lead;
use App\Models\LeadFollowUp;
use App\Models\Project;
use App\Models\SiteVisit;
use App\Models\User;
use App\Services\AuditLogService;
use App\Services\FcmNotificationService;
use App\Services\ProjectWorkflowService;
use App\Services\R2MediaService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class SalesExecutiveController extends Controller
{
    public function __construct(
        private R2MediaService $r2,
        private ProjectWorkflowService $workflow,
        private FcmNotificationService $fcm
    ) {}

    /**
     * GET /api/executive/visits — Assigned site visits grouped by pincode.
     */
    public function assignedVisits(Request $request)
    {
        $user = $request->user();
        $date = $request->input('date');

        $query = Lead::with(['quotations', 'latestSiteVisit', 'latestFollowUp', 'project:id,lead_id,project_code,current_stage,status'])
            ->whereIn('current_stage', ['visit_assigned', 'follow_up', 'installers_onsite']);

        if (!$user->isAdmin()) {
            $query->where('sales_executive_id', $user->id);
        } elseif ($request->filled('sales_executive_id')) {
            $query->where('sales_executive_id', $request->sales_executive_id);
        }

        if ($date) {
            $query->whereDate('scheduled_visit_date', $date);
        }
        if ($request->filled('pincode')) {
            $query->where('pincode', $request->pincode);
        }

        $leads = $query->orderBy('scheduled_visit_date')->orderByDesc('updated_at')->get();

        $grouped = $leads->groupBy('pincode')->map(function ($items, $pincode) {
            return [
                'pincode' => $pincode,
                'count' => $items->count(),
                'visits' => $items->map(function (Lead $lead) {
                    $arr = $lead->toArray();
                    $arr['executive_selfie_r2_url'] = $lead->latestSiteVisit?->executive_selfie_r2_url;
                    $arr['has_valid_site_selfie'] = $lead->hasValidSiteSelfie();
                    return $arr;
                })->values(),
            ];
        })->values();

        return $this->apiSuccess([
            'today_booked_visits' => $user->dailyVisitCount(),
            'max_daily_visits' => $user->max_daily_visits,
            'grouped_by_pincode' => $grouped,
            'total_visits' => $leads->count(),
        ], 'Assigned site visits fetched.');
    }

    /**
     * POST /api/executive/visits/{leadId}/validate-selfie
     * Upload mandatory live GPS + IST datetime thin-bar selfie to R2 at visits/{leadId}/selfie.jpg.
     */
    public function validateSelfie(Request $request, int $leadId)
    {
        $lead = Lead::findOrFail($leadId);
        $this->authorizeSalesExecLead($request->user(), $lead);

        $validated = $request->validate([
            'selfie' => 'required|image|mimes:jpeg,jpg,png,webp|max:10240',
            'latitude' => 'required|numeric|between:-90,90',
            'longitude' => 'required|numeric|between:-180,180',
            'remarks' => 'nullable|string|max:500',
        ]);

        $lat = (float) $validated['latitude'];
        $lng = (float) $validated['longitude'];

        $stored = $this->r2->uploadGeoTaggedPhoto(
            $request->file('selfie'),
            "visits/{$lead->id}",
            $lat,
            $lng,
            null,
            "visits/{$lead->id}/selfie.jpg"
        );

        $siteVisit = DB::transaction(function () use ($lead, $request, $stored, $lat, $lng, $validated) {
            $visit = SiteVisit::create([
                'lead_id' => $lead->id,
                'sales_executive_id' => $request->user()->id,
                'executive_selfie_r2_url' => $stored['url'],
                'visit_lat' => $lat,
                'visit_lng' => $lng,
                'visited_at' => now(),
                'visit_outcome' => 'pending',
                'remarks' => $validated['remarks'] ?? null,
            ]);

            AuditLogService::record($request->user(), 'VALIDATED_SITE_VISIT_SELFIE', 'site_visits', $visit->id, [
                'lead_id' => $lead->id,
                'lat' => $lat,
                'lng' => $lng,
                'selfie_r2_url' => $stored['url'],
            ]);

            return $visit;
        });

        return $this->apiSuccess([
            'site_visit' => $siteVisit,
            'executive_selfie_r2_url' => $stored['url'],
            'stamp_text' => $stored['stamp_text'],
            'size_kb' => $stored['size_kb'],
        ], 'GPS site selfie verified and stored on R2.');
    }

    /**
     * POST /api/executive/visits/{leadId}/quotation
     */
    public function generateOnSiteQuotation(Request $request, int $leadId)
    {
        $lead = Lead::findOrFail($leadId);
        $this->authorizeSalesExecLead($request->user(), $lead);

        if (!$lead->hasValidSiteSelfie()) {
            return $this->apiError('Upload your GPS site selfie first before generating an on-site quotation.', 422);
        }

        $validated = $request->validate([
            'rate' => 'required|numeric|min:1',
            'capacity' => 'nullable|numeric|min:0.5|max:1000',
            'panel_capacity_wp' => 'nullable|integer|min:100|max:2000',
            'no_of_modules' => 'nullable|integer|min:1',
            'inverter_capacity' => 'nullable|string|max:60',
            'state' => 'nullable|string|max:60',
            'systemType' => 'nullable|in:On-Grid,Off-Grid,Hybrid',
            'quoteFor' => 'nullable|in:RESIDENTIAL,COMMERCIAL,RWA',
            'maintenance' => 'nullable|string|max:50',
            'statesubsidy' => 'nullable|in:Yes,No',
            'centralsubsidy' => 'nullable|in:Yes,No',
            'tataKit' => 'nullable|in:Yes,No',
            'battery' => 'nullable|in:VRLA,Li-Ion',
            'hour' => 'nullable|integer|min:1|max:24',
        ]);

        $capacity = (float) ($validated['capacity'] ?? $lead->capacity_kw);
        if ($capacity !== (float) $lead->capacity_kw) {
            $lead->update(['capacity_kw' => $capacity]);
        }

        $mergedRequest = new Request(array_merge([
            'lead_id' => $lead->id,
            'generated_stage' => 'on_site_executive',
            'name' => $lead->consumer_name,
            'mobile' => $lead->phone,
            'state' => $validated['state'] ?? ($lead->state ?: 'UP'),
            'quoteFor' => $validated['quoteFor'] ?? $lead->property_type,
            'systemType' => $validated['systemType'] ?? $lead->system_type,
            'capacity' => $capacity,
            'panel_capacity_wp' => $validated['panel_capacity_wp'] ?? $lead->panel_capacity_wp ?? 550,
            'maintenance' => $validated['maintenance'] ?? '5 Years',
            'statesubsidy' => $validated['statesubsidy'] ?? 'Yes',
            'centralsubsidy' => $validated['centralsubsidy'] ?? 'Yes',
            'tataKit' => $validated['tataKit'] ?? 'No',
        ], $validated));
        $mergedRequest->setUserResolver(fn () => $request->user());

        return app(QuotationController::class)->generate($mergedRequest);
    }

    /**
     * POST /api/executive/visits/{leadId}/follow-up
     * Postpone and tag lead back to Tele-Sales for follow-up with callback date.
     */
    public function postponeFollowUp(Request $request, int $leadId)
    {
        $lead = Lead::findOrFail($leadId);
        $this->authorizeSalesExecLead($request->user(), $lead);

        $validated = $request->validate([
            'callback_date' => 'required|date|after_or_equal:today',
            'next_follow_up_at' => 'nullable|date',
            'reason' => 'required|in:not_reachable,price_concern,need_time,site_issue,other',
            'remarks' => 'required|string|max:1000',
        ]);

        $teleSales = $lead->tele_sales_id
            ? User::find($lead->tele_sales_id)
            : User::active()->bySubRole('tele_sales')->first();

        $followUp = DB::transaction(function () use ($lead, $request, $validated, $teleSales) {
            $lockedLead = Lead::where('id', $lead->id)->lockForUpdate()->firstOrFail();

            $followUp = LeadFollowUp::create([
                'lead_id' => $lockedLead->id,
                'reverted_by' => $request->user()->id,
                'assigned_to' => $teleSales?->id,
                'callback_date' => $validated['callback_date'],
                'reason' => $validated['reason'],
                'remarks' => $validated['remarks'],
                'status' => 'pending',
            ]);

            SiteVisit::where('lead_id', $lockedLead->id)
                ->latest('visited_at')
                ->limit(1)
                ->update(['visit_outcome' => 'postponed_follow_up', 'remarks' => $validated['remarks']]);

            $lockedLead->update([
                'current_stage' => 'follow_up',
                'active_team' => 'tele_sales',
                'next_follow_up_at' => $validated['next_follow_up_at'] ?? ($validated['callback_date'] . ' 10:00:00'),
                'follow_up_remarks' => $validated['remarks'],
            ]);

            AuditLogService::record($request->user(), 'POSTPONED_VISIT_FOLLOW_UP', 'leads', $lockedLead->id, [
                'callback_date' => $validated['callback_date'],
                'reason' => $validated['reason'],
            ]);

            return $followUp;
        });

        if ($teleSales) {
            $this->fcm->notifyUser(
                $teleSales,
                'Lead Reverted for Follow-Up',
                "{$lead->consumer_name} ({$lead->reference_no}) reverted by {$request->user()->name}. Callback: {$validated['callback_date']}.",
                [
                    'lead_id' => $lead->id,
                    'follow_up_id' => $followUp->id,
                    'callback_date' => $validated['callback_date'],
                    'type' => 'follow_up',
                ]
            );
        }

        return $this->apiSuccess([
            'follow_up' => $followUp,
            'lead' => $lead->fresh(),
        ], 'Visit postponed and tagged back to Tele-Sales for follow-up.');
    }

    /**
     * POST /api/executive/visits/{leadId}/submit-assessment
     * Uploads KYC + Site Assessment Form + generates Discrepancy PDF if any consumer details differ,
     * creates upcoming Project (installers_onsite) & notifies Installer.
     */
    public function submitAssessment(Request $request, int $leadId)
    {
        $lead = Lead::with('latestSiteVisit')->findOrFail($leadId);
        $this->authorizeSalesExecLead($request->user(), $lead);

        if (!$lead->hasValidSiteSelfie()) {
            return $this->apiError('Mandatory GPS site selfie is missing. Validate selfie first.', 422);
        }

        if ($existingProject = Project::where('lead_id', $lead->id)->with(['lead', 'siteAssessmentForm', 'kycDocuments', 'discrepancies', 'subsidyAndCollection'])->first()) {
            return $this->apiSuccess([
                'project' => $existingProject,
                'discrepancy_detected' => $existingProject->discrepancies->isNotEmpty(),
                'discrepancy' => $existingProject->discrepancies->first(),
                'assessment_pdf_r2_url' => $existingProject->siteAssessmentForm?->assessment_pdf_r2_url,
                'discrepancy_pdf_r2_url' => $existingProject->discrepancies->first()?->discrepancy_pdf_r2_url,
            ], "Project {$existingProject->project_code} already created.");
        }

        if (is_string($request->input('custom_fields_json')) && $request->input('custom_fields_json') !== '') {
            $decoded = json_decode($request->input('custom_fields_json'), true);
            if (is_array($decoded)) {
                $request->merge(['custom_fields_json' => $decoded]);
            }
        }

        $validated = $request->validate([
            // Sales Executive Collected KYC & Site Files
            'aadhaar_front' => 'required|image|mimes:jpeg,jpg,png,webp|max:10240',
            'aadhaar_back' => 'required|image|mimes:jpeg,jpg,png,webp|max:10240',
            'pan_front' => 'required|image|mimes:jpeg,jpg,png,webp|max:10240',
            'cancelled_cheque_image' => 'required|image|mimes:jpeg,jpg,png,webp|max:10240',
            'electricity_bill_pdf' => 'required|file|mimes:pdf,jpeg,jpg,png|max:15360',
            'vendor_customer_agreement_pdf' => 'required|file|mimes:pdf,jpeg,jpg,png|max:15360',
            'installation_site_image' => 'required|image|mimes:jpeg,jpg,png,webp|max:10240',
            'consumer_signature_image' => 'nullable|image|mimes:jpeg,jpg,png,webp|max:5120',
            'consumer_signature_base64' => 'nullable|string',
            'dev_done_by_sign' => 'nullable|image|mimes:jpeg,jpg,png,webp|max:5120',
            'dev_done_by_sign_base64' => 'nullable|string',

            // GPS for thin geotag bar
            'latitude' => 'nullable|numeric|between:-90,90',
            'longitude' => 'nullable|numeric|between:-180,180',

            // On-Site Consumer Verification (4 mismatch comparison fields)
            'site_consumer_name' => 'nullable|string|max:255',
            'site_phone' => 'nullable|string|regex:/^[0-9]{10,15}$/',
            'site_address' => 'nullable|string|max:1000',
            'site_connection_type' => 'nullable|in:single_phase,three_phase,domestic,commercial',

            // Exact Ztrack Site Assessment Form Fields
            'date_of_dev_done' => 'nullable|date',
            'client_name' => 'nullable|string|max:255',
            'state_name' => 'nullable|string|max:80',
            'location' => 'nullable|string|max:255',
            'no_of_floors' => 'nullable|integer|min:1|max:50',
            'project_capacity' => 'nullable|numeric|min:0.5|max:2000',
            'no_of_modules' => 'nullable|integer|min:1',
            'module_wp' => 'nullable|integer|min:100|max:2000',
            'inverter_capacity' => 'nullable|string|max:60',
            'inverter_make' => 'nullable|string|max:120',
            'module_make' => 'nullable|string|max:120',
            'rcc_slab_thickness' => 'nullable|string|max:60',
            'ac_cable_length' => 'nullable|string|max:60',
            'dc_cable_length' => 'nullable|string|max:60',
            'conduit_length' => 'nullable|string|max:60',
            'earthing_cable_length' => 'nullable|string|max:60',
            'existing_battery_dg' => 'nullable|string|max:120',
            'la_cable_length' => 'nullable|string|max:60',
            'metallic_shed_tilt' => 'nullable|string|max:60',
            'shed_structure_type' => 'nullable|string|max:100',
            'roof_type' => 'required|string|max:100',
            'shed_tilt_direction' => 'nullable|string|max:60',
            'structure_type_rcc' => 'nullable|string|max:100',
            'overhang_possibility' => 'nullable|string|max:100',
            'structure_height' => 'nullable|string|max:60',
            'remark_details' => 'nullable|string|max:2000',
            'solar_consultant' => 'nullable|string|max:150',
            'project_coordinator' => 'nullable|string|max:150',
            'custom_fields_json' => 'nullable|array',

            // Optional overrides
            'total_value' => 'nullable|numeric|min:0',
            'installer_id' => 'nullable|exists:users,id',
            'approved_quote_id' => 'nullable|exists:quotations,id',
        ]);

        if (!$request->hasFile('consumer_signature_image') && empty($validated['consumer_signature_base64'])) {
            return $this->apiError('Consumer signature (image or base64 canvas) is mandatory.', 422, [
                'errors' => ['consumer_signature_image' => ['Consumer signature is required.']],
            ]);
        }

        $customFields = $validated['custom_fields_json'] ?? [];
        $this->workflow->validateDynamicFields('site_assessment_form', $customFields);

        $latestVisit = $lead->latestSiteVisit;
        $lat = isset($validated['latitude'])
            ? (float) $validated['latitude']
            : ($latestVisit?->visit_lat !== null ? (float) $latestVisit->visit_lat : null);
        $lng = isset($validated['longitude'])
            ? (float) $validated['longitude']
            : ($latestVisit?->visit_lng !== null ? (float) $latestVisit->visit_lng : null);

        $kycR2Urls = [
            'aadhaar_front_r2_url' => $this->r2->uploadGeoTaggedPhoto($request->file('aadhaar_front'), "leads/{$lead->id}/kyc/aadhaar_front", $lat, $lng)['url'],
            'aadhaar_back_r2_url' => $this->r2->uploadGeoTaggedPhoto($request->file('aadhaar_back'), "leads/{$lead->id}/kyc/aadhaar_back", $lat, $lng)['url'],
            'pan_front_r2_url' => $this->r2->uploadGeoTaggedPhoto($request->file('pan_front'), "leads/{$lead->id}/kyc/pan_front", $lat, $lng)['url'],
            'cancelled_cheque_image_r2_url' => $this->r2->uploadGeoTaggedPhoto($request->file('cancelled_cheque_image'), "leads/{$lead->id}/kyc/cancelled_cheque", $lat, $lng)['url'],
            'electricity_bill_pdf_r2_url' => $this->r2->uploadPhotoOrPdf($request->file('electricity_bill_pdf'), "leads/{$lead->id}/kyc/electricity_bill", $lat, $lng)['url'],
            'vendor_customer_agreement_pdf_r2_url' => $this->r2->uploadPhotoOrPdf($request->file('vendor_customer_agreement_pdf'), "leads/{$lead->id}/kyc/agreement", $lat, $lng)['url'],
            'installation_site_image_r2_url' => $this->r2->uploadGeoTaggedPhoto($request->file('installation_site_image'), "leads/{$lead->id}/site", $lat, $lng)['url'],
        ];

        if ($request->hasFile('consumer_signature_image')) {
            $kycR2Urls['consumer_signature_image_r2_url'] = $this->r2->uploadGeoTaggedPhoto(
                $request->file('consumer_signature_image'),
                "leads/{$lead->id}/kyc/signature",
                $lat,
                $lng
            )['url'];
        } else {
            try {
                $kycR2Urls['consumer_signature_image_r2_url'] = $this->r2->uploadStampedBase64Image(
                    $validated['consumer_signature_base64'],
                    "leads/{$lead->id}/kyc/signature",
                    $lat,
                    $lng
                )['url'];
            } catch (\InvalidArgumentException $e) {
                return $this->apiError($e->getMessage(), 422);
            }
        }

        $devSignUrl = null;
        if ($request->hasFile('dev_done_by_sign')) {
            $devSignUrl = $this->r2->uploadGeoTaggedPhoto($request->file('dev_done_by_sign'), "leads/{$lead->id}/assessments/sign", $lat, $lng)['url'];
        } elseif (!empty($validated['dev_done_by_sign_base64'])) {
            $devSignUrl = $this->r2->uploadStampedBase64Image($validated['dev_done_by_sign_base64'], "leads/{$lead->id}/assessments/sign", $lat, $lng)['url'];
        }

        $assessmentInput = [
            'date_of_dev_done' => $validated['date_of_dev_done'] ?? now()->toDateString(),
            'client_name' => $validated['client_name'] ?? $validated['site_consumer_name'] ?? $lead->consumer_name,
            'state_name' => $validated['state_name'] ?? $lead->state,
            'location' => $validated['location'] ?? $validated['site_address'] ?? $lead->address,
            'no_of_floors' => $validated['no_of_floors'] ?? 1,
            'project_capacity' => $validated['project_capacity'] ?? $lead->capacity_kw,
            'no_of_modules' => $validated['no_of_modules'] ?? null,
            'module_wp' => $validated['module_wp'] ?? $lead->panel_capacity_wp ?? 550,
            'inverter_capacity' => $validated['inverter_capacity'] ?? null,
            'inverter_make' => $validated['inverter_make'] ?? null,
            'module_make' => $validated['module_make'] ?? null,
            'rcc_slab_thickness' => $validated['rcc_slab_thickness'] ?? null,
            'ac_cable_length' => $validated['ac_cable_length'] ?? null,
            'dc_cable_length' => $validated['dc_cable_length'] ?? null,
            'conduit_length' => $validated['conduit_length'] ?? null,
            'earthing_cable_length' => $validated['earthing_cable_length'] ?? null,
            'existing_battery_dg' => $validated['existing_battery_dg'] ?? null,
            'la_cable_length' => $validated['la_cable_length'] ?? null,
            'metallic_shed_tilt' => $validated['metallic_shed_tilt'] ?? null,
            'shed_structure_type' => $validated['shed_structure_type'] ?? null,
            'roof_type' => $validated['roof_type'],
            'shed_tilt_direction' => $validated['shed_tilt_direction'] ?? null,
            'structure_type_rcc' => $validated['structure_type_rcc'] ?? null,
            'overhang_possibility' => $validated['overhang_possibility'] ?? null,
            'structure_height' => $validated['structure_height'] ?? null,
            'remark_details' => $validated['remark_details'] ?? null,
            'solar_consultant' => $validated['solar_consultant'] ?? $request->user()->name,
            'project_coordinator' => $validated['project_coordinator'] ?? null,
            'dev_done_by_sign_url' => $devSignUrl,
            'client_signature_url' => $kycR2Urls['consumer_signature_image_r2_url'],
            'custom_fields_json' => $customFields ?: null,
        ];

        $onsiteConsumerData = [
            'site_consumer_name' => $validated['site_consumer_name'] ?? $lead->consumer_name,
            'site_phone' => $validated['site_phone'] ?? $lead->phone,
            'site_address' => $validated['site_address'] ?? $lead->address,
            'site_connection_type' => $validated['site_connection_type'] ?? $lead->connection_type,
        ];

        $result = $this->workflow->convertLeadToProject(
            $lead,
            $request->user(),
            $assessmentInput,
            $kycR2Urls,
            $onsiteConsumerData,
            [
                'total_value' => $validated['total_value'] ?? null,
                'installer_id' => $validated['installer_id'] ?? null,
                'approved_quote_id' => $validated['approved_quote_id'] ?? null,
                'custom_fields_json' => $customFields ?: null,
            ]
        );

        return $this->apiSuccess([
            'project' => $result['project'],
            'discrepancy_detected' => $result['discrepancy'] !== null,
            'discrepancy' => $result['discrepancy'],
            'assessment_pdf_r2_url' => $result['project']->siteAssessmentForm?->assessment_pdf_r2_url,
            'discrepancy_pdf_r2_url' => $result['discrepancy']?->discrepancy_pdf_r2_url,
            'kyc_documents' => $result['project']->kycDocuments,
        ], "Project {$result['project']->project_code} created (installers_onsite) and pushed to Installers.", 201);
    }

    private function authorizeSalesExecLead($user, Lead $lead): void
    {
        if ($user->isAdmin()) {
            return;
        }

        if ($lead->sales_executive_id && (int) $lead->sales_executive_id !== (int) $user->id) {
            abort(403, 'This site visit is not assigned to you.');
        }
    }
}
