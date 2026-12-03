<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Resources\LeadResource;
use App\Http\Resources\ProjectResource;
use App\Models\Lead;
use App\Models\LeadFollowUp;
use App\Models\Project;
use App\Models\SiteVisit;
use App\Models\User;
use App\Services\AuditLogService;
use App\Services\FcmNotificationService;
use App\Services\ProjectWorkflowService;
use App\Services\QuotationCalculatorService;
use App\Services\R2MediaService;
use App\Support\EditPermissions;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

class SalesExecutiveController extends Controller
{
    public function __construct(
        private R2MediaService $r2,
        private ProjectWorkflowService $workflow,
        private FcmNotificationService $fcm
    ) {}

    /**
     * GET /api/executive/installers/available
     * List active installer teams sorted by lowest active installation workload first.
     */
    public function availableInstallers(Request $request)
    {
        $installers = User::with('employeeProfile')
            ->active()
            ->bySubRole('installer')
            ->withCount([
                'installerProjects as upcoming_count' => fn ($q) => $q
                    ->where('current_stage', 'installers_onsite')
                    ->where('status', 'upcoming'),
                'installerProjects as undergoing_count' => fn ($q) => $q
                    ->where('current_stage', 'installers_onsite')
                    ->where('status', 'undergoing'),
            ])
            ->get()
            ->map(function (User $u) {
                $upcoming = (int) ($u->upcoming_count ?? 0);
                $undergoing = (int) ($u->undergoing_count ?? 0);

                return [
                    'id' => $u->id,
                    'name' => $u->name,
                    'employee_code' => $u->employeeProfile?->employee_code,
                    'phone' => $u->phone,
                    'active_installations_count' => $upcoming + $undergoing,
                    'upcoming_count' => $upcoming,
                    'undergoing_count' => $undergoing,
                ];
            })
            ->sortBy([
                ['active_installations_count', 'asc'],
                ['name', 'asc'],
            ])
            ->values();

        return $this->apiSuccess([
            'installers' => $installers,
        ], 'Available installation teams fetched (lowest workload first).');
    }

    /**
     * GET /api/executive/visits — Assigned site visits (tab=assigned) or follow-up history (tab=follow_up).
     */
    public function assignedVisits(Request $request)
    {
        $user = $request->user();
        $date = $request->input('date');
        $tab = $request->input('tab', 'assigned');

        $baseQuery = Lead::query();

        if (!$user->isAdmin()) {
            $baseQuery->where('sales_executive_id', $user->id);
        } elseif ($request->filled('sales_executive_id')) {
            $baseQuery->where('sales_executive_id', $request->sales_executive_id);
        }

        if ($date) {
            $baseQuery->whereDate('scheduled_visit_date', $date);
        }
        if ($request->filled('pincode')) {
            $baseQuery->where('pincode', $request->pincode);
        }

        $assignedBase = (clone $baseQuery)
            ->where('current_stage', 'visit_assigned')
            ->where(function ($q) {
                $q->whereDoesntHave('siteVisits')
                    ->orWhereHas('latestSiteVisit', fn ($sv) => $sv->where('visit_outcome', 'pending'));
            });

        $followUpBase = (clone $baseQuery)
            ->whereIn('current_stage', Lead::FOLLOW_UP_STAGES);

        $counts = [
            'assigned' => (clone $assignedBase)->count(),
            'follow_up' => (clone $followUpBase)->count(),
        ];

        $relations = [
            'quotations:id,lead_id,quote_number,generated_stage,capacity_kw,net_payable,pdf_r2_url,created_at',
            'latestSiteVisit:site_visits.id,site_visits.lead_id,site_visits.sales_executive_id,site_visits.executive_selfie_r2_url,site_visits.visit_lat,site_visits.visit_lng,site_visits.latitude,site_visits.longitude,site_visits.location_map_url,site_visits.stamped_at,site_visits.visited_at,site_visits.visit_outcome',
            'latestFollowUp:lead_follow_ups.id,lead_follow_ups.lead_id,lead_follow_ups.callback_date,lead_follow_ups.reason,lead_follow_ups.remarks,lead_follow_ups.status,lead_follow_ups.created_at',
            'siteAssessmentForm:id,lead_id,project_id,ca_number,client_name,roof_type,project_capacity,dev_done_by_sign_url,assessment_pdf_r2_url,location_map_url,stamped_at',
            'kycDocument:id,lead_id,project_id,aadhaar_front_r2_url,aadhaar_back_r2_url,pan_front_r2_url,cancelled_cheque_image_r2_url,electricity_bill_pdf_r2_url,vendor_customer_agreement_pdf_r2_url,installation_site_image_r2_url,consumer_signature_image_r2_url,latitude,longitude,location_map_url,stamped_at,artifact_locations_json,verification_status',
            'project:id,lead_id,project_code,current_stage,status',
        ];

        $perPage = $this->resolvePerPage($request);

        if ($tab === 'follow_up') {
            $paginator = $followUpBase->with($relations)
                ->withExists([
                    'siteVisits as has_valid_site_selfie' => fn ($q) => $q->whereNotNull('executive_selfie_r2_url'),
                ])
                ->orderByRaw('CASE WHEN next_follow_up_at IS NULL THEN 1 ELSE 0 END ASC')
                ->orderBy('next_follow_up_at', 'asc')
                ->orderByDesc('updated_at')
                ->paginate($perPage)
                ->withQueryString();
        } else {
            $paginator = $assignedBase->with($relations)
                ->withExists([
                    'siteVisits as has_valid_site_selfie' => fn ($q) => $q->whereNotNull('executive_selfie_r2_url'),
                ])
                ->orderBy('scheduled_visit_date')
                ->orderByDesc('updated_at')
                ->paginate($perPage)
                ->withQueryString();
        }

        $leads = $paginator->getCollection();
        $serializedVisits = $leads->map(fn (Lead $lead) => $this->serializeVisitLead($lead, $request))->values();

        $grouped = $serializedVisits->groupBy('pincode')->map(function ($items, $pincode) {
            return [
                'pincode' => $pincode,
                'count' => $items->count(),
                'visits' => $items->values(),
            ];
        })->values();

        return $this->apiSuccess([
            'active_tab' => $tab,
            'counts' => $counts,
            'today_booked_visits' => $user->dailyVisitCount(),
            'max_daily_visits' => $user->max_daily_visits,
            'grouped_by_pincode' => $grouped,
            'visits' => $serializedVisits,
            'total_visits' => $paginator->total(),
            'pagination' => [
                'current_page' => $paginator->currentPage(),
                'last_page' => $paginator->lastPage(),
                'per_page' => $paginator->perPage(),
                'total' => $paginator->total(),
                'prev_page_url' => $paginator->previousPageUrl(),
                'next_page_url' => $paginator->nextPageUrl(),
            ],
        ], $tab === 'follow_up' ? 'Follow-up history fetched.' : 'Assigned site visits fetched.');
    }

    /**
     * GET /api/executive/visits/{leadId} — Fetch single visit state including 2-step form progress.
     */
    public function showVisit(Request $request, int $leadId)
    {
        $lead = Lead::with([
            'quotations',
            'latestSiteVisit',
            'latestFollowUp',
            'siteAssessmentForm',
            'kycDocument',
            'discrepancies',
            'project:id,lead_id,project_code,current_stage,status',
        ])->withExists([
            'siteVisits as has_valid_site_selfie' => fn ($q) => $q->whereNotNull('executive_selfie_r2_url'),
        ])->findOrFail($leadId);

        $this->authorizeSalesExecLead($request->user(), $lead);

        $payload = $this->serializeVisitLead($lead, $request);

        return $this->apiSuccess([
            'visit' => $payload,
            'has_site_assessment' => $payload['has_site_assessment'],
            'has_vendor_agreement' => $payload['has_vendor_agreement'],
            'edit_permissions' => EditPermissions::forLead($request->user(), $lead),
        ], 'Site visit details fetched.');
    }

    /**
     * POST /api/executive/visits/{leadId}/validate-selfie
     * Upload mandatory live GPS Map Camera selfie to R2 at visits/{leadId}/selfie.jpg.
     */
    public function validateSelfie(Request $request, int $leadId)
    {
        $lead = Lead::findOrFail($leadId);
        $this->authorizeSalesExecLead($request->user(), $lead);

        $validated = $request->validate([
            'selfie' => 'required|image|mimes:jpeg,jpg,png,webp|max:10240',
            'latitude' => 'required|numeric|between:-90,90',
            'longitude' => 'required|numeric|between:-180,180',
            'captured_at' => 'nullable|date',
            'captured_at_formatted' => 'nullable|string|max:120',
            'remarks' => 'nullable|string|max:500',
        ]);

        $lat = (float) $validated['latitude'];
        $lng = (float) $validated['longitude'];

        $stored = $this->r2->stampAndUpload(
            $request->file('selfie'),
            "visits/{$lead->id}",
            $lat,
            $lng,
            $validated['captured_at'] ?? null,
            "visits/{$lead->id}/selfie.jpg",
            $lead,
            $validated['captured_at_formatted'] ?? null
        );

        $siteVisit = DB::transaction(function () use ($lead, $request, $stored, $lat, $lng, $validated) {
            $visit = SiteVisit::create([
                'lead_id' => $lead->id,
                'sales_executive_id' => $request->user()->id,
                'executive_selfie_r2_url' => $stored['url'],
                'visit_lat' => $lat,
                'visit_lng' => $lng,
                'latitude' => $lat,
                'longitude' => $lng,
                'location_map_url' => $stored['location_map_url'],
                'stamped_at' => $stored['stamped_at'],
                'visited_at' => now(),
                'visit_outcome' => 'pending',
                'remarks' => $validated['remarks'] ?? null,
            ]);

            AuditLogService::record($request->user(), 'VALIDATED_SITE_VISIT_SELFIE', 'site_visits', $visit->id, [
                'lead_id' => $lead->id,
                'lat' => $lat,
                'lng' => $lng,
                'location_map_url' => $stored['location_map_url'],
                'selfie_r2_url' => $stored['url'],
            ]);

            return $visit;
        });

        return $this->apiSuccess([
            'site_visit' => $siteVisit,
            'executive_selfie_r2_url' => $stored['url'],
            'location_map_url' => $stored['location_map_url'],
            'stamped_at' => $stored['stamped_at'],
            'stamp_text' => $stored['stamp_text'],
            'size_kb' => $stored['size_kb'],
        ], 'GPS site selfie verified and stored on R2.');
    }

    /**
     * POST /api/executive/visits/{leadId}/upload-artifact
     * Instant direct upload for Sales Executive Step 1/Step 2 camera captures (KYC & assessment sign).
     */
    public function uploadArtifact(Request $request, int $leadId)
    {
        $lead = Lead::with(['latestSiteVisit', 'kycDocument', 'project'])->findOrFail($leadId);
        $this->authorizeSalesExecLead($request->user(), $lead);

        $fieldMap = [
            'aadhaar_front' => ['col' => 'aadhaar_front_r2_url', 'dir' => "leads/{$lead->id}/kyc/aadhaar_front", 'pdf' => false],
            'aadhaar_back' => ['col' => 'aadhaar_back_r2_url', 'dir' => "leads/{$lead->id}/kyc/aadhaar_back", 'pdf' => false],
            'pan_front' => ['col' => 'pan_front_r2_url', 'dir' => "leads/{$lead->id}/kyc/pan_front", 'pdf' => false],
            'cancelled_cheque_image' => ['col' => 'cancelled_cheque_image_r2_url', 'dir' => "leads/{$lead->id}/kyc/cancelled_cheque", 'pdf' => false],
            'installation_site_image' => ['col' => 'installation_site_image_r2_url', 'dir' => "leads/{$lead->id}/site", 'pdf' => false],
            'consumer_signature_image' => ['col' => 'consumer_signature_image_r2_url', 'dir' => "leads/{$lead->id}/kyc/signature", 'pdf' => false],
            'electricity_bill_pdf' => ['col' => 'electricity_bill_pdf_r2_url', 'dir' => "leads/{$lead->id}/kyc/electricity_bill", 'pdf' => true],
            'vendor_customer_agreement_pdf' => ['col' => 'vendor_customer_agreement_pdf_r2_url', 'dir' => "leads/{$lead->id}/kyc/agreement", 'pdf' => true],
            'dev_done_by_sign' => ['col' => null, 'dir' => "leads/{$lead->id}/assessments/sign", 'pdf' => false],
        ];

        $fieldKeys = implode(',', array_keys($fieldMap));
        $validated = $request->validate([
            'field' => "required|string|in:{$fieldKeys}",
            'file' => 'required|file|mimes:jpeg,jpg,png,webp,pdf|max:15360',
            'latitude' => 'nullable|numeric|between:-90,90',
            'longitude' => 'nullable|numeric|between:-180,180',
            'captured_at' => 'nullable|date',
            'captured_at_formatted' => 'nullable|string|max:120',
        ]);

        $field = $validated['field'];
        $meta = $fieldMap[$field];
        $file = $request->file('file');
        $mime = strtolower((string) $file->getMimeType());
        if (!$meta['pdf'] && !str_starts_with($mime, 'image/')) {
            return $this->apiError("The {$field} upload must be an image.", 422);
        }

        [$lat, $lng] = $this->resolveCoordinates($validated, $lead);
        $capturedAt = $validated['captured_at'] ?? null;
        $capturedAtFormatted = $validated['captured_at_formatted'] ?? null;

        $stored = $meta['pdf']
            ? $this->r2->uploadPhotoOrPdf($file, $meta['dir'], $lat, $lng, $capturedAt, $lead, $capturedAtFormatted)
            : $this->r2->stampAndUpload($file, $meta['dir'], $lat, $lng, $capturedAt, null, $lead, $capturedAtFormatted);

        $mapUrl = $stored['location_map_url'] ?? $this->r2->buildGoogleMapsUrl($lat, $lng);
        $stampedAt = $stored['stamped_at'] ?? now('Asia/Kolkata')->toIso8601String();

        if ($field === 'dev_done_by_sign') {
            return $this->apiSuccess([
                'field' => $field,
                'url' => $stored['url'],
                'location_map_url' => $mapUrl,
                'stamped_at' => $stampedAt,
                'stamp_text' => $stored['stamp_text'] ?? null,
                'size_kb' => $stored['size_kb'],
            ], 'Assessment sign uploaded and geo-stamped.');
        }

        $kyc = DB::transaction(function () use ($lead, $meta, $field, $stored, $lat, $lng, $mapUrl, $stampedAt, $request) {
            $existing = \App\Models\ProjectKycDocument::where('lead_id', $lead->id)->lockForUpdate()->first();
            $locations = is_array($existing?->artifact_locations_json) ? $existing->artifact_locations_json : [];
            $locations[$field] = [
                'url' => $stored['url'],
                'location_map_url' => $mapUrl,
                'latitude' => $lat,
                'longitude' => $lng,
                'stamped_at' => $stampedAt,
            ];

            return \App\Models\ProjectKycDocument::updateOrCreate(
                ['lead_id' => $lead->id],
                [
                    'project_id' => $existing?->project_id ?? $lead->project?->id,
                    'uploaded_by_user_id' => $request->user()->id,
                    $meta['col'] => $stored['url'],
                    'latitude' => $lat,
                    'longitude' => $lng,
                    'location_map_url' => $mapUrl,
                    'stamped_at' => $stampedAt,
                    'artifact_locations_json' => $locations,
                ]
            );
        });

        return $this->apiSuccess([
            'field' => $field,
            'url' => $stored['url'],
            'location_map_url' => $mapUrl,
            'stamped_at' => $stampedAt,
            'stamp_text' => $stored['stamp_text'] ?? null,
            'size_kb' => $stored['size_kb'],
            'kyc_documents' => $kyc->fresh(),
        ], "Artifact '{$field}' uploaded and stamped.");
    }

    /**
     * POST /api/executive/visits/{leadId}/quotation
     */
    public function generateOnSiteQuotation(Request $request, int $leadId)
    {
        $lead = Lead::with('siteAssessmentForm:id,lead_id,ca_number,project_capacity,module_wp,no_of_modules,inverter_capacity')
            ->findOrFail($leadId);
        $this->authorizeSalesExecLead($request->user(), $lead);

        $validated = $request->validate([
            'rate' => 'required|numeric|min:1',
            'capacity' => 'nullable|numeric|min:0.5|max:1000',
            'panel_capacity_wp' => 'nullable|integer|min:100|max:2000',
            'no_of_modules' => 'nullable|integer|min:1',
            'inverter_capacity' => 'nullable|string|max:60',
            'address' => 'nullable|string|max:1000',
            'ca_number' => 'nullable|string|max:60',
            'installation_charge' => 'nullable|numeric|min:0',
            'other_charge' => 'nullable|numeric|min:0',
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

        $cleanValidated = array_filter($validated, fn ($v) => $v !== null && $v !== '');

        $fallbackCap = (float) ($lead->siteAssessmentForm?->project_capacity ?: $lead->capacity_kw ?: 3);
        $capacity = (float) ($cleanValidated['capacity'] ?? ($fallbackCap >= 0.5 ? $fallbackCap : 3));
        if ($capacity !== (float) $lead->capacity_kw) {
            $lead->update(['capacity_kw' => $capacity]);
        }

        $panelWp = (int) ($cleanValidated['panel_capacity_wp']
            ?? $lead->siteAssessmentForm?->module_wp
            ?? $lead->panel_capacity_wp
            ?? 550);
        $noOfModules = (int) ($cleanValidated['no_of_modules']
            ?? $lead->siteAssessmentForm?->no_of_modules
            ?? max(1, (int) ceil(($capacity * 1000) / max(1, $panelWp))));
        $capacityDisplay = fmod($capacity, 1.0) === 0.0
            ? number_format($capacity, 0, '.', '')
            : rtrim(rtrim(number_format($capacity, 2, '.', ''), '0'), '.');
        $inverterCapacity = (string) ($cleanValidated['inverter_capacity']
            ?? $lead->siteAssessmentForm?->inverter_capacity
            ?? ($capacityDisplay . ' kW'));

        $digitsPhone = preg_replace('/\D+/', '', (string) ($lead->phone ?? ''));
        if (strlen($digitsPhone) > 15) {
            $digitsPhone = substr($digitsPhone, -10);
        } elseif (strlen($digitsPhone) < 10) {
            $digitsPhone = str_pad($digitsPhone, 10, '0', STR_PAD_LEFT);
        }

        $mergedRequest = new Request(array_merge([
            'lead_id' => $lead->id,
            'generated_stage' => 'on_site_executive',
            'name' => $lead->consumer_name ?: 'Valued Consumer',
            'mobile' => $digitsPhone,
            'address' => $lead->address,
            'ca_number' => $lead->siteAssessmentForm?->ca_number ?: $lead->ca_number,
            'state' => $lead->state ?: 'UP',
            'quoteFor' => $lead->property_type ?: 'RESIDENTIAL',
            'systemType' => $lead->system_type ?: 'On-Grid',
            'capacity' => $capacity,
            'panel_capacity_wp' => $panelWp,
            'no_of_modules' => $noOfModules,
            'inverter_capacity' => $inverterCapacity,
            'installation_charge' => 0,
            'other_charge' => 0,
            'maintenance' => '5 Years',
            'statesubsidy' => 'Yes',
            'centralsubsidy' => 'Yes',
            'tataKit' => 'No',
        ], $cleanValidated));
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
            'callback_date' => 'required_without:next_follow_up_at|nullable|date|after_or_equal:today',
            'next_follow_up_at' => 'nullable|date',
            'reason' => 'required|in:not_reachable,price_concern,need_time,site_issue,other',
            'remarks' => 'required|string|max:1000',
        ]);

        $callbackDate = !empty($validated['callback_date'])
            ? $validated['callback_date']
            : \Carbon\Carbon::parse($validated['next_follow_up_at'])->toDateString();
        $nextFollowUpAt = !empty($validated['next_follow_up_at'])
            ? \Carbon\Carbon::parse($validated['next_follow_up_at'])->format('Y-m-d H:i:s')
            : ($callbackDate . ' 10:00:00');

        $teleSales = $lead->tele_sales_id
            ? User::find($lead->tele_sales_id)
            : User::active()->bySubRole('tele_sales')->first();

        $followUp = DB::transaction(function () use ($lead, $request, $validated, $teleSales, $callbackDate, $nextFollowUpAt) {
            $lockedLead = Lead::where('id', $lead->id)->lockForUpdate()->firstOrFail();

            $followUp = LeadFollowUp::create([
                'lead_id' => $lockedLead->id,
                'reverted_by' => $request->user()->id,
                'assigned_to' => $teleSales?->id,
                'callback_date' => $callbackDate,
                'reason' => $validated['reason'],
                'remarks' => $validated['remarks'],
                'status' => 'pending',
            ]);

            $latestVisit = SiteVisit::where('lead_id', $lockedLead->id)
                ->latest('visited_at')
                ->latest('id')
                ->first();
            if ($latestVisit) {
                $latestVisit->update([
                    'visit_outcome' => 'postponed_follow_up',
                    'remarks' => $validated['remarks'],
                ]);
            }

            $lockedLead->update([
                'current_stage' => 'follow_up',
                'active_team' => 'tele_sales',
                'next_follow_up_at' => $nextFollowUpAt,
                'follow_up_remarks' => $validated['remarks'],
            ]);

            AuditLogService::record($request->user(), 'POSTPONED_VISIT_FOLLOW_UP', 'leads', $lockedLead->id, [
                'callback_date' => $callbackDate,
                'next_follow_up_at' => $nextFollowUpAt,
                'reason' => $validated['reason'],
            ]);

            return $followUp;
        });

        if ($teleSales) {
            $this->fcm->notifyUser(
                $teleSales,
                'Lead Reverted for Follow-Up',
                "{$lead->consumer_name} ({$lead->reference_no}) reverted by {$request->user()->name}. Callback: {$callbackDate}.",
                [
                    'lead_id' => $lead->id,
                    'follow_up_id' => $followUp->id,
                    'callback_date' => $callbackDate,
                    'type' => 'follow_up',
                ]
            );
        }

        Cache::forget('ztrack:admin:overview:v1');

        return $this->apiSuccess([
            'follow_up' => $followUp,
            'lead' => (new LeadResource($lead->fresh(['latestSiteVisit', 'latestFollowUp', 'project'])))->withTeleSalesInitial(false)->toArray($request),
        ], 'Visit postponed and tagged back to Tele-Sales for follow-up.');
    }

    /**
     * POST /api/executive/visits/{leadId}/submit-assessment
     * Step 1 (Sequential Gate): Saves Site Assessment Form + Assessment PDF on R2.
     * Also supports legacy combined submission when KYC + Agreement files are explicitly attached.
     */
    public function submitAssessment(Request $request, int $leadId)
    {
        $lead = Lead::with(['latestSiteVisit', 'siteAssessmentForm', 'kycDocument'])->findOrFail($leadId);
        $this->authorizeSalesExecLead($request->user(), $lead);

        if (!$lead->hasValidSiteSelfie()) {
            return $this->apiError('Mandatory GPS site selfie is missing. Validate selfie first.', 422);
        }

        $isCombinedLegacySubmission = $request->hasFile('vendor_customer_agreement_pdf') || $request->hasFile('aadhaar_front');

        if ($isCombinedLegacySubmission) {
            if ($existingProject = Project::where('lead_id', $lead->id)->with(['lead', 'siteAssessmentForm', 'kycDocuments', 'discrepancies', 'subsidyAndCollection'])->first()) {
                return $this->apiSuccess([
                    'project' => (new ProjectResource($existingProject))->toArray($request),
                    'discrepancy_detected' => $existingProject->discrepancies->isNotEmpty(),
                    'discrepancy' => $existingProject->discrepancies->first(),
                    'assessment_pdf_r2_url' => $existingProject->siteAssessmentForm?->assessment_pdf_r2_url,
                    'discrepancy_pdf_r2_url' => $existingProject->discrepancies->first()?->discrepancy_pdf_r2_url,
                    'has_site_assessment' => true,
                    'has_vendor_agreement' => $existingProject->kycDocuments !== null && !empty($existingProject->kycDocuments->vendor_customer_agreement_pdf_r2_url),
                    'site_assessment_submitted' => true,
                    'vendor_agreement_submitted' => $existingProject->kycDocuments !== null && !empty($existingProject->kycDocuments->vendor_customer_agreement_pdf_r2_url),
                ], "Project {$existingProject->project_code} already created.");
            }
        }

        if (is_string($request->input('custom_fields_json')) && $request->input('custom_fields_json') !== '') {
            $decoded = json_decode($request->input('custom_fields_json'), true);
            if (is_array($decoded)) {
                $request->merge(['custom_fields_json' => $decoded]);
            }
        }

        $assessmentRules = [
            // Optional sign-off & GPS
            'dev_done_by_sign' => 'nullable|image|mimes:jpeg,jpg,png,webp|max:5120',
            'dev_done_by_sign_base64' => 'nullable|string',
            'dev_done_by_sign_url' => 'nullable|string|max:512',
            'latitude' => 'nullable|numeric|between:-90,90',
            'longitude' => 'nullable|numeric|between:-180,180',
            'captured_at' => 'nullable|date',
            'captured_at_formatted' => 'nullable|string|max:120',
            'location_map_url' => 'nullable|string|max:512',

            // On-Site Consumer Verification (4 mismatch comparison fields)
            'site_consumer_name' => 'nullable|string|max:255',
            'site_phone' => 'nullable|string|regex:/^[0-9]{10,15}$/',
            'site_address' => 'nullable|string|max:1000',
            'site_connection_type' => 'nullable|in:single_phase,three_phase,domestic,commercial',

            // Exact Ztrack Site Assessment Form Fields
            'date_of_dev_done' => 'nullable|date',
            'client_name' => 'nullable|string|max:255',
            'ca_number' => 'nullable|string|max:60',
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
        ];

        $kycRules = [
            'aadhaar_front' => 'required|image|mimes:jpeg,jpg,png,webp|max:10240',
            'aadhaar_back' => 'required|image|mimes:jpeg,jpg,png,webp|max:10240',
            'pan_front' => 'required|image|mimes:jpeg,jpg,png,webp|max:10240',
            'cancelled_cheque_image' => 'required|image|mimes:jpeg,jpg,png,webp|max:10240',
            'electricity_bill_pdf' => 'required|file|mimes:pdf,jpeg,jpg,png|max:15360',
            'vendor_customer_agreement_pdf' => 'required|file|mimes:pdf,jpeg,jpg,png|max:15360',
            'installation_site_image' => 'required|image|mimes:jpeg,jpg,png,webp|max:10240',
            'consumer_signature_image' => 'nullable|image|mimes:jpeg,jpg,png,webp|max:5120',
            'consumer_signature_base64' => 'nullable|string',
            'total_value' => 'nullable|numeric|min:0',
            'installer_id' => $this->installerIdRule(),
            'approved_quote_id' => 'nullable|exists:quotations,id',
        ];

        $validated = $request->validate(
            $isCombinedLegacySubmission ? array_merge($assessmentRules, $kycRules) : $assessmentRules,
            $isCombinedLegacySubmission ? $this->installerIdMessages() : []
        );

        $customFields = $validated['custom_fields_json'] ?? [];
        $this->workflow->validateDynamicFields('site_assessment_form', $customFields);

        [$lat, $lng] = $this->resolveCoordinates($validated, $lead);
        $capturedAt = $validated['captured_at'] ?? null;
        $capturedAtFormatted = $validated['captured_at_formatted'] ?? null;

        $devSignUrl = $validated['dev_done_by_sign_url'] ?? null;
        $assessmentMapUrl = $validated['location_map_url'] ?? $this->r2->buildGoogleMapsUrl($lat, $lng);
        $assessmentStampedAt = now('Asia/Kolkata')->toIso8601String();
        if ($request->hasFile('dev_done_by_sign')) {
            $storedSign = $this->r2->stampAndUpload($request->file('dev_done_by_sign'), "leads/{$lead->id}/assessments/sign", $lat, $lng, $capturedAt, null, $lead, $capturedAtFormatted);
            $devSignUrl = $storedSign['url'];
            $assessmentMapUrl = $storedSign['location_map_url'] ?? $assessmentMapUrl;
            $assessmentStampedAt = $storedSign['stamped_at'] ?? $assessmentStampedAt;
        } elseif (!empty($validated['dev_done_by_sign_base64'])) {
            $storedSign = $this->r2->uploadStampedBase64Image($validated['dev_done_by_sign_base64'], "leads/{$lead->id}/assessments/sign", $lat, $lng, null, $capturedAt, $lead, $capturedAtFormatted);
            $devSignUrl = $storedSign['url'];
            $assessmentMapUrl = $storedSign['location_map_url'] ?? $assessmentMapUrl;
            $assessmentStampedAt = $storedSign['stamped_at'] ?? $assessmentStampedAt;
        }

        $caNumber = array_key_exists('ca_number', $validated)
            ? (trim((string) ($validated['ca_number'] ?? '')) ?: null)
            : ($lead->siteAssessmentForm?->ca_number ?: $lead->ca_number);

        $assessmentInput = [
            'date_of_dev_done' => $validated['date_of_dev_done'] ?? now()->toDateString(),
            'client_name' => $validated['client_name'] ?? $validated['site_consumer_name'] ?? $lead->consumer_name,
            'ca_number' => $caNumber,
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
            'location_map_url' => $assessmentMapUrl,
            'stamped_at' => $assessmentStampedAt,
            'custom_fields_json' => $customFields ?: null,
        ];

        $onsiteConsumerData = [
            'site_consumer_name' => $validated['site_consumer_name'] ?? $lead->consumer_name,
            'site_phone' => $validated['site_phone'] ?? $lead->phone,
            'site_address' => $validated['site_address'] ?? $lead->address,
            'site_connection_type' => $validated['site_connection_type'] ?? $lead->connection_type,
        ];

        if (!$isCombinedLegacySubmission) {
            $assessmentForm = $this->workflow->saveSiteAssessment(
                $lead,
                $request->user(),
                $assessmentInput,
                $onsiteConsumerData,
                ['custom_fields_json' => $customFields ?: null]
            );

            $hasAgreement = $lead->kycDocument !== null
                && !empty($lead->kycDocument->project_id)
                && !empty($lead->kycDocument->vendor_customer_agreement_pdf_r2_url);
            Cache::forget('ztrack:admin:overview:v1');

            return $this->apiSuccess([
                'site_assessment_submitted' => true,
                'has_site_assessment' => true,
                'has_vendor_agreement' => $hasAgreement,
                'vendor_agreement_submitted' => $hasAgreement,
                'site_assessment_form' => $assessmentForm,
                'assessment_pdf_r2_url' => $assessmentForm->assessment_pdf_r2_url,
            ], 'Site Assessment Form submitted. Step 2 (Vendor-Customer Agreement & KYC) is now unlocked.', 201);
        }

        if (!$request->hasFile('consumer_signature_image') && empty($validated['consumer_signature_base64'])) {
            return $this->apiError('Consumer signature (image or base64 canvas) is mandatory.', 422, [
                'errors' => ['consumer_signature_image' => ['Consumer signature is required.']],
            ]);
        }

        try {
            $kycR2Urls = $this->uploadKycArtifacts($request, $lead, $validated, $lat, $lng, $capturedAt, $capturedAtFormatted);
        } catch (\InvalidArgumentException $e) {
            return $this->apiError($e->getMessage(), 422);
        }

        $assessmentInput['client_signature_url'] = $kycR2Urls['consumer_signature_image_r2_url'];

        $result = $this->workflow->convertLeadToProject(
            $lead,
            $request->user(),
            $assessmentInput,
            $kycR2Urls,
            $onsiteConsumerData,
            [
                'total_value' => $validated['total_value'] ?? null,
                'installer_id' => (int) $validated['installer_id'],
                'approved_quote_id' => $validated['approved_quote_id'] ?? null,
                'custom_fields_json' => $customFields ?: null,
            ]
        );

        Cache::forget('ztrack:admin:overview:v1');

        return $this->apiSuccess([
            'project' => (new ProjectResource($result['project']))->toArray($request),
            'discrepancy_detected' => $result['discrepancy'] !== null,
            'discrepancy' => $result['discrepancy'],
            'assessment_pdf_r2_url' => $result['project']->siteAssessmentForm?->assessment_pdf_r2_url,
            'discrepancy_pdf_r2_url' => $result['discrepancy']?->discrepancy_pdf_r2_url,
            'kyc_documents' => $result['project']->kycDocuments,
            'site_assessment_submitted' => true,
            'has_site_assessment' => true,
            'has_vendor_agreement' => true,
            'vendor_agreement_submitted' => true,
        ], "Project {$result['project']->project_code} created (installers_onsite) and pushed to Installers.", 201);
    }

    /**
     * POST /api/executive/visits/{leadId}/submit-agreement
     * Step 2 (Sequential Gate): Requires Step 1 Site Assessment Form saved in DB,
     * uploads Vendor-Customer Agreement & KYC files to R2, generates Discrepancy PDF if needed,
     * creates Project (installers_onsite) & notifies Installer.
     */
    public function submitAgreement(Request $request, int $leadId)
    {
        $lead = Lead::with(['latestSiteVisit', 'siteAssessmentForm', 'kycDocument', 'project'])->findOrFail($leadId);
        $this->authorizeSalesExecLead($request->user(), $lead);

        if (!$lead->hasValidSiteSelfie()) {
            return $this->apiError('Mandatory GPS site selfie is missing. Validate selfie first.', 422);
        }

        if (!$lead->siteAssessmentForm) {
            return $this->apiError('Complete and submit Step 1 (Site Analysis / Assessment Form) before uploading the Vendor-Customer Agreement & KYC.', 422);
        }

        if ($existingProject = Project::where('lead_id', $lead->id)->with(['lead', 'siteAssessmentForm', 'kycDocuments', 'discrepancies', 'subsidyAndCollection'])->first()) {
            $hasAgreement = $existingProject->kycDocuments !== null && !empty($existingProject->kycDocuments->vendor_customer_agreement_pdf_r2_url);
            if ($hasAgreement) {
                return $this->apiSuccess([
                    'project' => (new ProjectResource($existingProject))->toArray($request),
                    'discrepancy_detected' => $existingProject->discrepancies->isNotEmpty(),
                    'discrepancy' => $existingProject->discrepancies->first(),
                    'assessment_pdf_r2_url' => $existingProject->siteAssessmentForm?->assessment_pdf_r2_url,
                    'discrepancy_pdf_r2_url' => $existingProject->discrepancies->first()?->discrepancy_pdf_r2_url,
                    'kyc_documents' => $existingProject->kycDocuments,
                    'has_site_assessment' => true,
                    'has_vendor_agreement' => true,
                    'site_assessment_submitted' => true,
                    'vendor_agreement_submitted' => true,
                ], "Project {$existingProject->project_code} already created.");
            }
        }

        $existingKyc = $lead->kycDocument;
        $reqOrExisting = static fn (string $col, string $rule) => empty($existingKyc?->{$col}) ? "required|{$rule}" : "nullable|{$rule}";

        $validated = $request->validate([
            'aadhaar_front' => $reqOrExisting('aadhaar_front_r2_url', 'image|mimes:jpeg,jpg,png,webp|max:10240'),
            'aadhaar_back' => $reqOrExisting('aadhaar_back_r2_url', 'image|mimes:jpeg,jpg,png,webp|max:10240'),
            'pan_front' => $reqOrExisting('pan_front_r2_url', 'image|mimes:jpeg,jpg,png,webp|max:10240'),
            'cancelled_cheque_image' => $reqOrExisting('cancelled_cheque_image_r2_url', 'image|mimes:jpeg,jpg,png,webp|max:10240'),
            'electricity_bill_pdf' => $reqOrExisting('electricity_bill_pdf_r2_url', 'file|mimes:pdf,jpeg,jpg,png|max:15360'),
            'vendor_customer_agreement_pdf' => $reqOrExisting('vendor_customer_agreement_pdf_r2_url', 'file|mimes:pdf,jpeg,jpg,png|max:15360'),
            'installation_site_image' => $reqOrExisting('installation_site_image_r2_url', 'image|mimes:jpeg,jpg,png,webp|max:10240'),
            'consumer_signature_image' => 'nullable|image|mimes:jpeg,jpg,png,webp|max:5120',
            'consumer_signature_base64' => 'nullable|string',
            'latitude' => 'nullable|numeric|between:-90,90',
            'longitude' => 'nullable|numeric|between:-180,180',
            'captured_at' => 'nullable|date',
            'captured_at_formatted' => 'nullable|string|max:120',
            'site_consumer_name' => 'nullable|string|max:255',
            'site_phone' => 'nullable|string|regex:/^[0-9]{10,15}$/',
            'site_address' => 'nullable|string|max:1000',
            'site_connection_type' => 'nullable|in:single_phase,three_phase,domestic,commercial',
            'total_value' => 'nullable|numeric|min:0',
            'installer_id' => $this->installerIdRule(),
            'approved_quote_id' => 'nullable|exists:quotations,id',
        ], $this->installerIdMessages());

        if (
            !$request->hasFile('consumer_signature_image')
            && empty($validated['consumer_signature_base64'])
            && empty($existingKyc?->consumer_signature_image_r2_url)
        ) {
            return $this->apiError('Consumer signature (image or base64 canvas) is mandatory.', 422, [
                'errors' => ['consumer_signature_image' => ['Consumer signature is required.']],
            ]);
        }

        [$lat, $lng] = $this->resolveCoordinates($validated, $lead);
        $capturedAt = $validated['captured_at'] ?? null;
        $capturedAtFormatted = $validated['captured_at_formatted'] ?? null;

        try {
            $kycR2Urls = $this->uploadKycArtifacts($request, $lead, $validated, $lat, $lng, $capturedAt, $capturedAtFormatted);
        } catch (\InvalidArgumentException $e) {
            return $this->apiError($e->getMessage(), 422);
        }

        $storedOnsite = is_array($lead->siteAssessmentForm->onsite_consumer_json)
            ? $lead->siteAssessmentForm->onsite_consumer_json
            : [];

        $onsiteConsumerData = [
            'site_consumer_name' => $validated['site_consumer_name'] ?? $storedOnsite['site_consumer_name'] ?? $lead->consumer_name,
            'site_phone' => $validated['site_phone'] ?? $storedOnsite['site_phone'] ?? $lead->phone,
            'site_address' => $validated['site_address'] ?? $storedOnsite['site_address'] ?? $lead->address,
            'site_connection_type' => $validated['site_connection_type'] ?? $storedOnsite['site_connection_type'] ?? $lead->connection_type,
        ];

        $result = $this->workflow->finalizeAgreementToProject(
            $lead,
            $request->user(),
            $kycR2Urls,
            $onsiteConsumerData,
            [
                'total_value' => $validated['total_value'] ?? null,
                'installer_id' => (int) $validated['installer_id'],
                'approved_quote_id' => $validated['approved_quote_id'] ?? null,
            ]
        );

        Cache::forget('ztrack:admin:overview:v1');

        return $this->apiSuccess([
            'project' => (new ProjectResource($result['project']))->toArray($request),
            'discrepancy_detected' => $result['discrepancy'] !== null,
            'discrepancy' => $result['discrepancy'],
            'assessment_pdf_r2_url' => $result['project']->siteAssessmentForm?->assessment_pdf_r2_url,
            'discrepancy_pdf_r2_url' => $result['discrepancy']?->discrepancy_pdf_r2_url,
            'kyc_documents' => $result['project']->kycDocuments,
            'site_assessment_submitted' => true,
            'has_site_assessment' => true,
            'has_vendor_agreement' => true,
            'vendor_agreement_submitted' => true,
        ], "Vendor-Customer Agreement submitted. Project {$result['project']->project_code} pushed to Installers.", 201);
    }

    private function serializeVisitLead(Lead $lead, ?Request $request = null): array
    {
        $arr = (new LeadResource($lead))
            ->withProject($lead->relationLoaded('project') ? $lead->project : null)
            ->withTeleSalesInitial(false)
            ->toArray($request ?? request());
        $hasSiteAssessment = $lead->siteAssessmentForm !== null;
        $hasVendorAgreement = $lead->kycDocument !== null
            && !empty($lead->kycDocument->project_id)
            && !empty($lead->kycDocument->vendor_customer_agreement_pdf_r2_url);

        $arr['executive_selfie_r2_url'] = $lead->latestSiteVisit?->executive_selfie_r2_url;
        $arr['executive_selfie_map_url'] = $lead->latestSiteVisit?->location_map_url;
        $arr['location_map_url'] = $lead->latestSiteVisit?->location_map_url;
        $arr['has_valid_site_selfie'] = $lead->hasValidSiteSelfie();
        $arr['has_site_assessment'] = $hasSiteAssessment;
        $arr['has_vendor_agreement'] = $hasVendorAgreement;
        $arr['site_assessment_submitted'] = $hasSiteAssessment;
        $arr['vendor_agreement_submitted'] = $hasVendorAgreement;
        $arr['site_assessment'] = $lead->siteAssessmentForm;
        $arr['ca_number'] = $lead->siteAssessmentForm?->ca_number ?: $lead->ca_number;
        $arr['kyc_documents'] = $lead->kycDocument;

        if ($lead->relationLoaded('quotations')) {
            $arr['quotations'] = $lead->quotations->map(function ($q) use ($lead) {
                // Serialize BEFORE attaching the parent lead: $lead already holds $q in
                // its 'quotations' relation, so toArray() with 'lead' set recurses
                // infinitely (lead -> quotations -> q -> lead ...) and exhausts memory.
                $qArr = $q->toArray();
                $qArr['download_url'] = $this->r2->signedDownloadUrl('quotation', $q->id);
                // Attach lead only for the WhatsApp builder (avoids a lazy-load query), then detach.
                $q->setRelation('lead', $lead);
                $qArr['whatsapp_share_url'] = QuotationCalculatorService::buildWhatsAppShareUrl($q, $q->pdf_r2_url);
                $q->unsetRelation('lead');
                return $qArr;
            })->values()->all();
        }

        return $arr;
    }

    private function resolveCoordinates(array $validated, Lead $lead): array
    {
        $latestVisit = $lead->latestSiteVisit;
        $lat = isset($validated['latitude'])
            ? (float) $validated['latitude']
            : ($latestVisit?->visit_lat !== null ? (float) $latestVisit->visit_lat : null);
        $lng = isset($validated['longitude'])
            ? (float) $validated['longitude']
            : ($latestVisit?->visit_lng !== null ? (float) $latestVisit->visit_lng : null);

        return [$lat, $lng];
    }

    private function uploadKycArtifacts(
        Request $request,
        Lead $lead,
        array $validated,
        ?float $lat,
        ?float $lng,
        ?string $capturedAt = null,
        ?string $capturedAtFormatted = null
    ): array {
        $existingKyc = $lead->kycDocument;
        $artifactLocations = is_array($existingKyc?->artifact_locations_json) ? $existingKyc->artifact_locations_json : [];

        $uploadOrReuse = function (string $field, string $col, string $dir, bool $allowPdf) use (
            $request,
            $lead,
            $existingKyc,
            $lat,
            $lng,
            $capturedAt,
            $capturedAtFormatted,
            &$artifactLocations
        ): array {
            if ($request->hasFile($field)) {
                $stored = $allowPdf
                    ? $this->r2->uploadPhotoOrPdf($request->file($field), $dir, $lat, $lng, $capturedAt, $lead, $capturedAtFormatted)
                    : $this->r2->stampAndUpload($request->file($field), $dir, $lat, $lng, $capturedAt, null, $lead, $capturedAtFormatted);

                $mapUrl = $stored['location_map_url'] ?? $this->r2->buildGoogleMapsUrl($lat, $lng);
                $stampedAt = $stored['stamped_at'] ?? now('Asia/Kolkata')->toIso8601String();
                $artifactLocations[$field] = [
                    'url' => $stored['url'],
                    'location_map_url' => $mapUrl,
                    'latitude' => $lat,
                    'longitude' => $lng,
                    'stamped_at' => $stampedAt,
                ];

                return [$stored['url'], $mapUrl, $stampedAt];
            }

            return [
                (string) ($existingKyc?->{$col} ?? ''),
                $artifactLocations[$field]['location_map_url'] ?? $existingKyc?->location_map_url ?? $this->r2->buildGoogleMapsUrl($lat, $lng),
                $artifactLocations[$field]['stamped_at'] ?? optional($existingKyc?->stamped_at)->toIso8601String() ?? now('Asia/Kolkata')->toIso8601String(),
            ];
        };

        [$aadhaarFrontUrl, $lastMapUrl, $lastStampedAt] = $uploadOrReuse('aadhaar_front', 'aadhaar_front_r2_url', "leads/{$lead->id}/kyc/aadhaar_front", false);
        [$aadhaarBackUrl] = $uploadOrReuse('aadhaar_back', 'aadhaar_back_r2_url', "leads/{$lead->id}/kyc/aadhaar_back", false);
        [$panFrontUrl] = $uploadOrReuse('pan_front', 'pan_front_r2_url', "leads/{$lead->id}/kyc/pan_front", false);
        [$chequeUrl] = $uploadOrReuse('cancelled_cheque_image', 'cancelled_cheque_image_r2_url', "leads/{$lead->id}/kyc/cancelled_cheque", false);
        [$billUrl] = $uploadOrReuse('electricity_bill_pdf', 'electricity_bill_pdf_r2_url', "leads/{$lead->id}/kyc/electricity_bill", true);
        [$agreementUrl] = $uploadOrReuse('vendor_customer_agreement_pdf', 'vendor_customer_agreement_pdf_r2_url', "leads/{$lead->id}/kyc/agreement", true);
        [$siteImageUrl, $siteMapUrl, $siteStampedAt] = $uploadOrReuse('installation_site_image', 'installation_site_image_r2_url', "leads/{$lead->id}/site", false);

        if ($request->hasFile('consumer_signature_image')) {
            $sigStored = $this->r2->stampAndUpload(
                $request->file('consumer_signature_image'),
                "leads/{$lead->id}/kyc/signature",
                $lat,
                $lng,
                $capturedAt,
                null,
                $lead,
                $capturedAtFormatted
            );
            $sigUrl = $sigStored['url'];
            $artifactLocations['consumer_signature_image'] = [
                'url' => $sigUrl,
                'location_map_url' => $sigStored['location_map_url'],
                'latitude' => $lat,
                'longitude' => $lng,
                'stamped_at' => $sigStored['stamped_at'],
            ];
        } elseif (!empty($validated['consumer_signature_base64'])) {
            $sigStored = $this->r2->uploadStampedBase64Image(
                $validated['consumer_signature_base64'],
                "leads/{$lead->id}/kyc/signature",
                $lat,
                $lng,
                null,
                $capturedAt,
                $lead,
                $capturedAtFormatted
            );
            $sigUrl = $sigStored['url'];
            $artifactLocations['consumer_signature_image'] = [
                'url' => $sigUrl,
                'location_map_url' => $sigStored['location_map_url'],
                'latitude' => $lat,
                'longitude' => $lng,
                'stamped_at' => $sigStored['stamped_at'],
            ];
        } else {
            $sigUrl = (string) ($existingKyc?->consumer_signature_image_r2_url ?? '');
        }

        return [
            'aadhaar_front_r2_url' => $aadhaarFrontUrl,
            'aadhaar_back_r2_url' => $aadhaarBackUrl,
            'pan_front_r2_url' => $panFrontUrl,
            'cancelled_cheque_image_r2_url' => $chequeUrl,
            'electricity_bill_pdf_r2_url' => $billUrl,
            'vendor_customer_agreement_pdf_r2_url' => $agreementUrl,
            'installation_site_image_r2_url' => $siteImageUrl,
            'consumer_signature_image_r2_url' => $sigUrl,
            'latitude' => $lat,
            'longitude' => $lng,
            'location_map_url' => $siteMapUrl ?? $lastMapUrl ?? $this->r2->buildGoogleMapsUrl($lat, $lng),
            'stamped_at' => $siteStampedAt ?? $lastStampedAt ?? now('Asia/Kolkata')->toIso8601String(),
            'artifact_locations_json' => $artifactLocations,
        ];
    }

    private function installerIdRule(): array
    {
        return [
            'required',
            'integer',
            Rule::exists('users', 'id')->where(
                fn ($q) => $q
                    ->where('role', 'employee')
                    ->where('sub_role', 'installer')
                    ->where('is_active', true)
            ),
        ];
    }

    private function installerIdMessages(): array
    {
        return [
            'installer_id.required' => 'Select an Installation Team before forwarding to Installers.',
            'installer_id.exists' => 'Selected user is not an active Installer team.',
        ];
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
