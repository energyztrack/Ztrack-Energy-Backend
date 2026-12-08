<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Resources\LeadResource;
use App\Models\Lead;
use App\Models\LeadFollowUp;
use App\Models\User;
use App\Rules\SafeExternalUrl;
use App\Services\AuditLogService;
use App\Services\FcmNotificationService;
use App\Services\ProjectWorkflowService;
use App\Support\EditPermissions;
use App\Support\LocationLinkVisibility;
use App\Support\SimpleXlsxWriter;
use App\Support\SpreadsheetLeadReader;
use Illuminate\Database\QueryException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

class LeadController extends Controller
{
    public function __construct(
        private FcmNotificationService $fcm,
        private ProjectWorkflowService $workflow
    ) {}

    /**
     * Public Consumer Inquiry Form (POST /api/public/inquiry).
     * Auto-calculates <= 3.00 kW => post_connection, > 3.00 kW => pre_payment, notifies Tele-Sales.
     */
    public function storePublic(Request $request)
    {
        $validated = $this->validateLeadPayload($request, 'website_form');
        $lead = $this->createLeadWithRouting($validated, 'website_form');
        Cache::forget('ztrack:admin:overview:v1');

        return $this->apiSuccess([
            'reference_no' => $lead->reference_no,
            'lead' => $this->formatPublicLeadPayload($lead),
        ], 'Thank you! Your solar inquiry has been registered with Ztrack Energy.', 201);
    }

    /**
     * Web Form fallback handler (POST / and POST /inquiry) saving directly into leads.
     */
    public function storePublicWeb(Request $request)
    {
        $validated = $this->validateLeadPayload($request, 'website_form');
        $lead = $this->createLeadWithRouting($validated, 'website_form');
        Cache::forget('ztrack:admin:overview:v1');

        $payload = $this->formatPublicLeadPayload($lead);

        if ($request->expectsJson()) {
            return $this->apiSuccess([
                'reference_no' => $lead->reference_no,
                'lead' => $payload,
            ], 'Thank you! Your solar inquiry has been registered with Ztrack Energy.', 201);
        }

        return redirect()->route('public.inquiry')->with('submitted_lead', $payload);
    }

    private function formatPublicLeadPayload(Lead $lead): array
    {
        return [
            'id' => $lead->id,
            'reference_no' => $lead->reference_no,
            'custom_id' => $lead->reference_no,
            'source' => $lead->source,
            'consumer_name' => $lead->consumer_name,
            'phone' => $lead->phone,
            'address' => $lead->address,
            'pincode' => $lead->pincode,
            'whatsapp_location_link' => $lead->whatsapp_location_link,
            'capacity_kw' => $lead->capacity_kw,
            'panel_capacity_wp' => $lead->panel_capacity_wp,
            'connection_type' => $lead->connection_type,
            'system_type' => $lead->system_type,
            'property_type' => $lead->property_type,
            'payment_mode' => $lead->payment_mode,
            'payment_mode_label' => $lead->payment_mode === Lead::PAYMENT_POST_CONNECTION
                ? 'Pay After Connection (<= 3 kW)'
                : 'Pre-Payment Required (> 3 kW)',
            'current_stage' => $lead->current_stage,
            'active_team' => $lead->active_team,
            'status' => 'new',
            'tele_sales_id' => $lead->tele_sales_id,
            'claimed_at' => optional($lead->claimed_at)->toIso8601String(),
            'remark' => $lead->remark,
        ];
    }

    /**
     * Tele-Sales Lead Queue (filters: tab/queue [current, new, follow_up, reverted_follow_up, visit_assigned, converted, all], pincode, date, search).
     */
    public function index(Request $request)
    {
        $user = $request->user();
        $baseQuery = Lead::query();

        if (!$user->isAdmin() && $user->sub_role === 'tele_sales') {
            $baseQuery->forTeleSales($user);
        }

        $countsRow = (clone $baseQuery)->selectRaw("
            SUM(CASE WHEN active_team = 'tele_sales' AND current_stage IN ('lead', 'new') THEN 1 ELSE 0 END) as current_count,
            SUM(CASE WHEN current_stage IN ('follow_up', 'tele_follow_up', 'reverted_follow_up') THEN 1 ELSE 0 END) as follow_up_count,
            SUM(CASE WHEN current_stage = 'visit_assigned' THEN 1 ELSE 0 END) as visit_assigned_count,
            SUM(CASE WHEN current_stage IN ('manager_review', 'installers_onsite', 'documentation', 'subsidy_processing', 'subsidy_collection', 'closed') THEN 1 ELSE 0 END) as converted_count
        ")->first();

        $isSupervisorOrAdmin = $user->isAdmin() || ($user->sub_role === 'tele_sales' && $user->isSupervisor());

        $counts = [
            'current' => (int) ($countsRow->current_count ?? 0),
            'follow_up' => (int) ($countsRow->follow_up_count ?? 0),
            'visit_assigned' => (int) ($countsRow->visit_assigned_count ?? 0),
            'converted' => (int) ($countsRow->converted_count ?? 0),
            'website_unclaimed' => $isSupervisorOrAdmin
                ? Lead::where('source', 'website_form')->whereNull('tele_sales_id')->count()
                : 0,
        ];

        $query = (clone $baseQuery)->select([
            'id', 'reference_no', 'source', 'consumer_name', 'phone', 'ca_number', 'email',
            'address', 'city', 'state', 'pincode', 'whatsapp_location_link',
            'capacity_kw', 'panel_capacity_wp', 'connection_type', 'system_type',
            'property_type', 'payment_mode', 'current_stage', 'active_team',
            'tele_sales_id', 'claimed_at', 'sales_executive_id', 'scheduled_visit_date',
            'scheduled_visit_time', 'visit_slot', 'next_follow_up_at', 'follow_up_remarks', 'remark',
            'created_at', 'updated_at',
        ])->with([
            'teleSales:id,custom_id,name,phone',
            'salesExecutive:id,custom_id,name,phone',
            'latestFollowUp:lead_follow_ups.id,lead_follow_ups.lead_id,lead_follow_ups.callback_date,lead_follow_ups.reason,lead_follow_ups.remarks,lead_follow_ups.status,lead_follow_ups.created_at',
            'quotations:id,lead_id,quote_number,generated_stage,capacity_kw,net_payable,pdf_r2_url,created_at',
            'project:id,lead_id,project_code,current_stage,active_team,status',
        ]);

        $tab = $request->input('tab') ?? $request->input('queue');
        $stageFilter = $request->input('current_stage') ?: $request->input('status');

        if ($tab === null && empty($stageFilter)) {
            $tab = 'current';
        }

        if (in_array($tab, ['current', 'new'], true)) {
            $query->where('active_team', 'tele_sales')
                ->whereIn('current_stage', ['lead', 'new'])
                ->latest();
        } elseif ($tab === 'follow_up') {
            $query->whereIn('current_stage', Lead::FOLLOW_UP_STAGES)
                ->orderByRaw('CASE WHEN next_follow_up_at IS NULL THEN 1 ELSE 0 END ASC')
                ->orderBy('next_follow_up_at', 'asc')
                ->orderByDesc('updated_at');
        } elseif ($tab === 'reverted_follow_up') {
            $query->whereIn('current_stage', Lead::FOLLOW_UP_STAGES)
                ->whereHas('followUps', fn ($q) => $q->whereIn('status', ['pending', 'contacted']))
                ->orderByRaw('CASE WHEN next_follow_up_at IS NULL THEN 1 ELSE 0 END ASC')
                ->orderBy('next_follow_up_at', 'asc')
                ->orderByDesc('updated_at');
        } elseif ($tab === 'visit_assigned') {
            $query->where('current_stage', 'visit_assigned')->latest();
        } elseif ($tab === 'converted') {
            $query->converted()->latest();
        } else {
            if (!empty($stageFilter)) {
                if (in_array($stageFilter, ['new', 'lead'], true)) {
                    $query->where('active_team', 'tele_sales')
                        ->whereIn('current_stage', ['lead', 'new'])
                        ->latest();
                } elseif ($stageFilter === 'follow_up') {
                    $query->whereIn('current_stage', Lead::FOLLOW_UP_STAGES)
                        ->orderByRaw('CASE WHEN next_follow_up_at IS NULL THEN 1 ELSE 0 END ASC')
                        ->orderBy('next_follow_up_at', 'asc')
                        ->orderByDesc('updated_at');
                } else {
                    $query->where('current_stage', $stageFilter)->latest();
                }
            } else {
                $query->latest();
            }
        }

        if ($request->filled('pincode')) {
            $query->where('pincode', $request->pincode);
        }
        if ($request->filled('date')) {
            $query->whereDate('created_at', $request->date);
        }
        if ($request->filled('payment_mode')) {
            $query->where('payment_mode', $request->payment_mode);
        }
        if ($request->filled('search')) {
            $term = '%' . trim($request->search) . '%';
            $query->where(function ($q) use ($term) {
                $q->where('consumer_name', 'like', $term)
                    ->orWhere('phone', 'like', $term)
                    ->orWhere('ca_number', 'like', $term)
                    ->orWhere('reference_no', 'like', $term)
                    ->orWhere('pincode', 'like', $term);
            });
        }

        $leads = $query->paginate($this->resolvePerPage($request))->withQueryString();
        $leads->getCollection()->transform(fn (Lead $lead) => (new LeadResource($lead))->withTeleSalesInitial(true)->toArray($request));

        return $this->apiSuccess([
            'active_tab' => $tab ?? 'all',
            'counts' => $counts,
            'leads' => $leads,
        ], 'Leads queue fetched.');
    }

    /**
     * GET /api/telesales/website-data
     * Dedicated pool of all landing-page submissions (source = website_form) with occupancy status.
     */
    public function websiteData(Request $request)
    {
        $user = $request->user();
        if (!$user->isAdmin() && !($user->sub_role === 'tele_sales' && $user->isSupervisor())) {
            abort(403, 'Only Tele-Sales Supervisors or Admins can view Website Form Data.');
        }

        $baseQuery = Lead::query()->where('source', 'website_form');

        $countsRow = (clone $baseQuery)->selectRaw('
            COUNT(*) as total_count,
            SUM(CASE WHEN tele_sales_id IS NULL THEN 1 ELSE 0 END) as unclaimed_count,
            SUM(CASE WHEN tele_sales_id IS NOT NULL THEN 1 ELSE 0 END) as occupied_count,
            SUM(CASE WHEN tele_sales_id = ? THEN 1 ELSE 0 END) as my_claimed_count
        ', [$user->id])->first();

        $query = (clone $baseQuery)->select([
            'id', 'reference_no', 'source', 'consumer_name', 'phone', 'ca_number', 'email',
            'address', 'city', 'state', 'pincode', 'whatsapp_location_link',
            'capacity_kw', 'panel_capacity_wp', 'connection_type', 'system_type',
            'property_type', 'payment_mode', 'current_stage', 'active_team',
            'tele_sales_id', 'claimed_at', 'sales_executive_id', 'scheduled_visit_date',
            'scheduled_visit_time', 'visit_slot', 'next_follow_up_at', 'follow_up_remarks', 'remark',
            'created_at', 'updated_at',
        ])->with([
            'teleSales:id,custom_id,name,phone',
            'salesExecutive:id,custom_id,name,phone',
            'project:id,lead_id,project_code,current_stage,active_team,status',
        ])->orderByDesc('created_at')->orderByDesc('id');

        $occupancy = strtolower(trim((string) ($request->input('occupancy') ?? $request->input('status') ?? 'all')));
        if (in_array($occupancy, ['unclaimed', 'available', 'unassigned'], true)) {
            $query->whereNull('tele_sales_id');
        } elseif (in_array($occupancy, ['occupied', 'claimed', 'assigned'], true)) {
            $query->whereNotNull('tele_sales_id');
        } elseif ($occupancy === 'mine') {
            $query->where('tele_sales_id', $user->id);
        }

        if ($request->filled('pincode')) {
            $query->where('pincode', trim((string) $request->pincode));
        }
        if ($request->filled('date')) {
            $query->whereDate('created_at', $request->date);
        }
        if ($request->filled('date_from')) {
            $query->whereDate('created_at', '>=', $request->date_from);
        }
        if ($request->filled('date_to')) {
            $query->whereDate('created_at', '<=', $request->date_to);
        }
        if ($request->filled('search')) {
            $term = '%' . trim((string) $request->search) . '%';
            $query->where(function ($q) use ($term) {
                $q->where('consumer_name', 'like', $term)
                    ->orWhere('phone', 'like', $term)
                    ->orWhere('reference_no', 'like', $term)
                    ->orWhere('pincode', 'like', $term)
                    ->orWhere('address', 'like', $term)
                    ->orWhere('remark', 'like', $term);
            });
        }

        $leads = $query->paginate($this->resolvePerPage($request))->withQueryString();
        $offset = ($leads->currentPage() - 1) * $leads->perPage();

        $leads->setCollection(
            $leads->getCollection()->values()->map(function (Lead $lead, int $idx) use ($request, $offset, $user) {
                $data = (new LeadResource($lead))->withTeleSalesInitial(true)->toArray($request);
                $data['serial_no'] = $offset + $idx + 1;
                $data['is_occupied'] = $lead->tele_sales_id !== null;
                $data['occupancy_status'] = $lead->tele_sales_id !== null ? 'occupied' : 'unclaimed';
                $data['occupied_by_name'] = $lead->teleSales?->name;
                $data['occupied_by_id'] = $lead->tele_sales_id;
                $data['is_claimed_by_me'] = $lead->tele_sales_id !== null && (int) $lead->tele_sales_id === (int) $user->id;
                $data['submitted_at'] = optional($lead->created_at)->toIso8601String();

                return $data;
            })
        );

        return $this->apiSuccess([
            'counts' => [
                'total' => (int) ($countsRow->total_count ?? 0),
                'unclaimed' => (int) ($countsRow->unclaimed_count ?? 0),
                'occupied' => (int) ($countsRow->occupied_count ?? 0),
                'my_claimed' => (int) ($countsRow->my_claimed_count ?? 0),
            ],
            'leads' => $leads,
        ], 'Website form data fetched.');
    }

    /**
     * POST /api/telesales/website-data/{id}/claim
     * Atomically lock and claim an unclaimed website inquiry for the current Tele-Sales employee.
     */
    public function claimWebsiteData(Request $request, int $id)
    {
        $user = $request->user();
        if (!$user->isAdmin() && !($user->sub_role === 'tele_sales' && $user->isSupervisor())) {
            abort(403, 'Only Tele-Sales Supervisors or Admins can claim Website Form Data.');
        }

        $outcome = DB::transaction(function () use ($id, $user) {
            $lead = Lead::with('teleSales:id,custom_id,name,phone')
                ->where('id', $id)
                ->lockForUpdate()
                ->firstOrFail();

            if ($lead->source !== 'website_form') {
                return [
                    'error' => 'Only website inquiry leads can be claimed from Data from Website.',
                    'code' => 422,
                ];
            }

            if ($lead->tele_sales_id !== null) {
                $occupantName = $lead->teleSales?->name ?: 'another Tele-Sales employee';

                return [
                    'error' => "Already occupied by {$occupantName}",
                    'code' => 409,
                    'extra' => [
                        'occupied_by' => $occupantName,
                        'tele_sales_id' => $lead->tele_sales_id,
                        'claimed_at' => optional($lead->claimed_at)->toIso8601String(),
                    ],
                ];
            }

            $lead->tele_sales_id = $user->id;
            $lead->claimed_at = now();
            if (empty($lead->active_team) || $lead->active_team === 'none') {
                $lead->active_team = 'tele_sales';
            }
            $lead->save();

            AuditLogService::record($user, 'CLAIMED_WEBSITE_LEAD', 'leads', $lead->id, [
                'reference_no' => $lead->reference_no,
                'tele_sales_id' => $user->id,
                'claimed_at' => optional($lead->claimed_at)->toIso8601String(),
            ]);

            return ['lead' => $lead];
        });

        if (isset($outcome['error'])) {
            return $this->apiError($outcome['error'], $outcome['code'], $outcome['extra'] ?? []);
        }

        Cache::forget('ztrack:admin:overview:v1');

        $freshLead = $outcome['lead']->fresh([
            'teleSales:id,custom_id,name,phone',
            'salesExecutive:id,custom_id,name,phone',
            'latestFollowUp:lead_follow_ups.id,lead_follow_ups.lead_id,lead_follow_ups.callback_date,lead_follow_ups.reason,lead_follow_ups.remarks,lead_follow_ups.status,lead_follow_ups.created_at',
            'quotations:id,lead_id,quote_number,generated_stage,capacity_kw,net_payable,pdf_r2_url,created_at',
            'project:id,lead_id,project_code,current_stage,active_team,status',
        ]);

        $payload = (new LeadResource($freshLead))->withTeleSalesInitial(true)->toArray($request);
        $payload['is_occupied'] = true;
        $payload['occupancy_status'] = 'occupied';
        $payload['occupied_by_name'] = $freshLead->teleSales?->name ?? $user->name;
        $payload['occupied_by_id'] = $freshLead->tele_sales_id;
        $payload['is_claimed_by_me'] = (int) $freshLead->tele_sales_id === (int) $user->id;
        $payload['submitted_at'] = optional($freshLead->created_at)->toIso8601String();

        return $this->apiSuccess([
            'lead' => $payload,
        ], 'Lead claimed successfully and moved to your Current / My Leads workspace.');
    }

    /**
     * Tele-Sales creates direct call lead (POST /api/telesales/leads).
     */
    public function storeDirect(Request $request)
    {
        $validated = $this->validateLeadPayload($request, 'tele_sales_call');
        $lead = $this->createLeadWithRouting($validated, 'tele_sales_call', $request->user());

        AuditLogService::record($request->user(), 'CREATED_TELESALES_LEAD', 'leads', $lead->id, [
            'reference_no' => $lead->reference_no,
            'capacity_kw' => $lead->capacity_kw,
            'payment_mode' => $lead->payment_mode,
        ]);

        Cache::forget('ztrack:admin:overview:v1');

        return $this->apiSuccess([
            'reference_no' => $lead->reference_no,
            'lead' => (new LeadResource($lead))->withTeleSalesInitial(true)->toArray($request),
        ], 'Direct call lead created successfully.', 201);
    }

    public function show(Request $request, int $id)
    {
        $lead = Lead::with([
            'teleSales:id,custom_id,name,phone',
            'salesExecutive:id,custom_id,name,phone',
            'salesExecutive.employeeProfile',
            'followUps.revertedBy:id,custom_id,name',
            'quotations',
            'siteVisits',
            'siteAssessmentForm',
            'kycDocument',
            'discrepancies',
            'project:id,lead_id,project_code,current_stage,active_team,status',
        ])->findOrFail($id);

        $this->authorizeTeleSalesLead($request->user(), $lead);

        return $this->apiSuccess([
            'lead' => (new LeadResource($lead))->withTeleSalesInitial(true)->toArray($request),
            'has_valid_site_selfie' => $lead->hasValidSiteSelfie(),
            'has_site_assessment' => $lead->siteAssessmentForm !== null,
            'has_vendor_agreement' => $lead->kycDocument !== null && !empty($lead->kycDocument->vendor_customer_agreement_pdf_r2_url),
            'edit_permissions' => EditPermissions::forLead($request->user(), $lead),
        ], 'Lead fetched.');
    }

    public function update(Request $request, int $id)
    {
        $lead = Lead::with('project')->findOrFail($id);
        abort_unless(EditPermissions::canEditLead($request->user(), $lead), 403, 'You are not permitted to edit this lead at its current stage.');

        $validated = $request->validate([
            'consumer_name' => 'sometimes|string|max:255',
            'phone' => 'sometimes|string|regex:/^[0-9]{10,15}$/',
            'ca_number' => 'sometimes|nullable|string|max:60',
            'email' => 'nullable|email|max:255',
            'address' => 'sometimes|string|max:1000',
            'city' => 'nullable|string|max:100',
            'state' => 'sometimes|string|max:60',
            'pincode' => 'sometimes|string|regex:/^[0-9]{6}$/',
            'whatsapp_location_link' => ['nullable', 'string', 'max:1000', new SafeExternalUrl()],
            'capacity_kw' => 'sometimes|numeric|min:0.5|max:1000',
            'panel_capacity_wp' => 'nullable|integer|min:100|max:2000',
            'connection_type' => 'sometimes|in:residential,commercial,rwa_society',
            'system_type' => 'sometimes|in:On-Grid,Off-Grid,Hybrid',
            'property_type' => 'sometimes|in:RESIDENTIAL,COMMERCIAL,RWA',
            'current_stage' => 'sometimes|in:lead,follow_up,tele_follow_up,reverted_follow_up,visit_assigned,lost',
            'scheduled_visit_date' => 'nullable|date',
            'scheduled_visit_time' => 'nullable|string|max:30',
            'next_follow_up_at' => 'nullable|date',
            'follow_up_remarks' => 'nullable|string|max:1000',
            'remark' => 'nullable|string|max:2000',
            'custom_fields_json' => 'nullable|array',
        ]);

        if (isset($validated['custom_fields_json'])) {
            $this->workflow->validateDynamicFields('lead_form', $validated['custom_fields_json']);
        }

        if (!$request->user()->isAdmin() && (!in_array($lead->current_stage, Lead::ASSIGNABLE_STAGES, true) || $lead->project !== null)) {
            unset($validated['whatsapp_location_link']);
        }

        if ($request->user()->sub_role === 'tele_sales' && !$lead->tele_sales_id) {
            $validated['tele_sales_id'] = $request->user()->id;
            $validated['claimed_at'] = now();
        }

        if (array_key_exists('ca_number', $validated)) {
            $trimmedCa = trim((string) ($validated['ca_number'] ?? ''));
            $validated['ca_number'] = $trimmedCa !== '' ? $trimmedCa : null;
        }

        $auditFields = array_values(array_unique(array_merge(array_keys($validated), ['payment_mode'])));
        $before = $lead->only($auditFields);

        $lead->update($validated);
        if (array_key_exists('ca_number', $validated) && $lead->siteAssessmentForm) {
            $lead->siteAssessmentForm->update(['ca_number' => $validated['ca_number']]);
        }
        $freshLead = $lead->fresh(['project', 'quotations', 'siteAssessmentForm']);

        AuditLogService::record($request->user(), 'EDITED_LEAD', 'leads', $lead->id, [
            'before' => $before,
            'after' => $freshLead->only($auditFields),
        ]);

        Cache::forget('ztrack:admin:overview:v1');

        return $this->apiSuccess([
            'lead' => (new LeadResource($freshLead))->withTeleSalesInitial(true)->toArray($request),
            'edit_permissions' => EditPermissions::forLead($request->user(), $freshLead),
        ], 'Lead updated successfully.');
    }

    public function generateQuotation(Request $request, int $id)
    {
        $lead = Lead::with('siteAssessmentForm:id,lead_id,ca_number')->findOrFail($id);
        $this->authorizeTeleSalesLead($request->user(), $lead);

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
            'quoteFor' => 'nullable|in:RESIDENTIAL,COMMERCIAL,RWA',
            'systemType' => 'nullable|in:On-Grid,Off-Grid,Hybrid',
            'maintenance' => 'nullable|string|max:50',
            'statesubsidy' => 'nullable|in:Yes,No',
            'centralsubsidy' => 'nullable|in:Yes,No',
            'tataKit' => 'nullable|in:Yes,No',
            'battery' => 'nullable|in:VRLA,Li-Ion',
            'hour' => 'nullable|integer|min:1|max:24',
        ]);

        $cleanValidated = array_filter($validated, fn ($v) => $v !== null && $v !== '');
        $capacity = (float) ($cleanValidated['capacity'] ?? ($lead->capacity_kw > 0 ? $lead->capacity_kw : 3));
        $panelWp = (int) ($cleanValidated['panel_capacity_wp'] ?? $lead->panel_capacity_wp ?? 550);
        $noOfModules = (int) ($cleanValidated['no_of_modules'] ?? max(1, (int) ceil(($capacity * 1000) / max(1, $panelWp))));
        $capDisplay = fmod($capacity, 1.0) === 0.0
            ? number_format($capacity, 0, '.', '')
            : rtrim(rtrim(number_format($capacity, 2, '.', ''), '0'), '.');

        $mergedRequest = new Request(array_merge([
            'lead_id' => $lead->id,
            'generated_stage' => 'tele_sales',
            'name' => $lead->consumer_name ?: 'Valued Consumer',
            'mobile' => $lead->phone,
            'address' => $lead->address,
            'ca_number' => $lead->siteAssessmentForm?->ca_number ?: $lead->ca_number,
            'state' => $lead->state ?: 'Delhi',
            'quoteFor' => $lead->property_type ?: 'RESIDENTIAL',
            'systemType' => $lead->system_type ?: 'On-Grid',
            'capacity' => $capacity,
            'panel_capacity_wp' => $panelWp,
            'no_of_modules' => $noOfModules,
            'inverter_capacity' => $capDisplay . ' kW',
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

    public function availableExecutives(Request $request)
    {
        $request->validate([
            'pincode' => 'nullable|string|max:10',
            'visit_date' => 'nullable|date',
        ]);

        $date = $request->input('visit_date', now()->toDateString());
        $pincode = $request->input('pincode');

        $query = User::with('employeeProfile')
            ->withCount([
                'salesExecutiveLeads as booked_visits' => fn ($q) => $q
                    ->whereDate('scheduled_visit_date', $date)
                    ->whereNotIn('current_stage', array_merge(['lost'], Lead::FOLLOW_UP_STAGES)),
                'salesExecutiveLeads as total_visits_assigned',
            ])
            ->active()
            ->bySubRole('sales_executive');
        if ($pincode) {
            $query->byPincode($pincode);
        }

        $executives = $query->get()->map(function (User $exec) use ($date) {
            $booked = (int) ($exec->booked_visits ?? 0);
            $max = $exec->max_daily_visits ?: 5;

            return [
                'id' => $exec->id,
                'custom_id' => $exec->custom_id,
                'employee_code' => $exec->employeeProfile?->employee_code,
                'name' => $exec->name,
                'phone' => $exec->phone,
                'assigned_pincodes' => $exec->assigned_pincodes,
                'visit_date' => $date,
                'booked_visits' => $booked,
                'total_visits_assigned' => (int) ($exec->total_visits_assigned ?? 0),
                'max_daily_visits' => $max,
                'remaining_slots' => max(0, $max - $booked),
                'is_available' => $booked < $max,
            ];
        })->sortByDesc('remaining_slots')->values();

        return $this->apiSuccess([
            'date' => $date,
            'pincode' => $pincode,
            'sales_executives' => $executives,
        ], 'Available executives fetched.');
    }

    public function forwardToSales(Request $request, int $id)
    {
        $lead = Lead::findOrFail($id);
        $this->authorizeTeleSalesLead($request->user(), $lead);

        if (!$lead->canAssignVisit()) {
            return $this->apiError(
                "Lead is already forwarded or processed ({$lead->current_stage}). Forward to Sales is only available for new or follow-up leads.",
                422
            );
        }

        $validated = $request->validate([
            'scheduled_visit_date' => 'nullable|date',
            'visit_scheduled_date' => 'nullable|date',
            'scheduled_visit_time' => 'nullable|string|max:30',
            'visit_slot' => 'nullable|string|max:50',
            'remarks' => 'nullable|string|max:500',
        ]);

        $visitDate = $validated['scheduled_visit_date'] ?? $validated['visit_scheduled_date'] ?? null;
        $visitTime = isset($validated['scheduled_visit_time']) && trim((string) $validated['scheduled_visit_time']) !== ''
            ? trim((string) $validated['scheduled_visit_time'])
            : null;

        DB::transaction(function () use ($lead, $visitDate, $visitTime, $validated, $request) {
            $lockedLead = Lead::where('id', $lead->id)->lockForUpdate()->firstOrFail();

            $lockedLead->update([
                'tele_sales_id' => $lockedLead->tele_sales_id
                    ?? ($request->user()->sub_role === 'tele_sales' && !$request->user()->isSupervisor()
                        ? $request->user()->id
                        : null),
                'sales_executive_id' => null,
                'scheduled_visit_date' => $visitDate ?? $lockedLead->scheduled_visit_date,
                'scheduled_visit_time' => $visitTime ?? $lockedLead->scheduled_visit_time,
                'visit_slot' => $validated['visit_slot'] ?? null,
                'current_stage' => 'visit_assigned',
                'active_team' => 'sales_executive',
                'follow_up_remarks' => $validated['remarks'] ?? $lockedLead->follow_up_remarks,
            ]);

            LeadFollowUp::where('lead_id', $lockedLead->id)
                ->whereIn('status', ['pending', 'contacted'])
                ->update(['status' => 'resolved', 'resolved_at' => now()]);

            \App\Models\SiteVisit::where('lead_id', $lockedLead->id)
                ->where('visit_outcome', 'postponed_follow_up')
                ->update(['visit_outcome' => 'pending']);

            AuditLogService::record($request->user(), 'FORWARDED_TO_SALES_SUPERVISOR', 'leads', $lockedLead->id, [
                'current_stage' => 'visit_assigned',
                'active_team' => 'sales_executive',
                'sales_executive_id' => null,
                'scheduled_visit_date' => $visitDate ?? $lockedLead->scheduled_visit_date?->toDateString(),
                'scheduled_visit_time' => $visitTime ?? $lockedLead->scheduled_visit_time,
            ]);
        });

        $this->fcm->notifySupervisors(
            'sales_executive',
            'New Site Visit Request (Assignment Required)',
            "Lead {$lead->reference_no} — {$lead->consumer_name} ({$lead->capacity_kw} kW, Pincode {$lead->pincode}) forwarded for Sales Executive assignment.",
            [
                'lead_id' => $lead->id,
                'reference_no' => $lead->reference_no,
                'pincode' => $lead->pincode,
                'type' => 'sales_supervisor_assignment_pending',
            ]
        );

        Cache::forget('ztrack:admin:overview:v1');

        return $this->apiSuccess([
            'lead' => (new LeadResource($lead->fresh(['teleSales:id,custom_id,name,phone', 'salesExecutive:id,custom_id,name,phone', 'project'])))->withTeleSalesInitial(true)->toArray($request),
        ], 'Lead forwarded to Sales Executive Supervisor for team assignment.');
    }

    public function assignVisit(Request $request, int $id)
    {
        return $this->forwardToSales($request, $id);
    }

    public function revertedFollowUps(Request $request)
    {
        $user = $request->user();
        $query = LeadFollowUp::with([
            'lead:id,reference_no,consumer_name,phone,address,pincode,capacity_kw,payment_mode,current_stage,active_team,tele_sales_id,sales_executive_id,next_follow_up_at,follow_up_remarks',
            'revertedBy:id,custom_id,name,phone',
            'assignedTo:id,custom_id,name',
        ]);

        if (!$user->isAdmin()) {
            $query->whereHas('lead', fn ($lq) => $lq->forTeleSales($user));
        }

        if ($request->filled('status')) {
            $query->where('status', $request->status);
        } else {
            $query->whereIn('status', ['pending', 'contacted'])
                ->whereHas('lead', fn ($lq) => $lq->whereIn('current_stage', Lead::FOLLOW_UP_STAGES));
        }

        $query->orderBy('callback_date', 'asc')->latest('id');

        $followUps = $query->paginate($this->resolvePerPage($request))->withQueryString();
        $followUps->getCollection()->each(function (LeadFollowUp $followUp) use ($user) {
            LocationLinkVisibility::redactLead($followUp->lead, $user, null, true);
        });

        return $this->apiSuccess([
            'follow_ups' => $followUps,
        ], 'Follow-ups fetched.');
    }

    public function handleFollowUp(Request $request, LeadFollowUp $followUp)
    {
        $followUp->loadMissing('lead');
        abort_unless($followUp->lead, 404, 'The lead for this follow-up no longer exists.');
        $this->authorizeTeleSalesLead($request->user(), $followUp->lead);

        $validated = $request->validate([
            'status' => 'required|in:contacted,resolved,lost',
            'remarks' => 'nullable|string|max:1000',
            'callback_date' => 'nullable|date',
        ]);

        $followUp->update([
            'status' => $validated['status'],
            'remarks' => $validated['remarks'] ?? $followUp->remarks,
            'callback_date' => $validated['callback_date'] ?? $followUp->callback_date,
            'resolved_at' => in_array($validated['status'], ['resolved', 'lost'], true) ? now() : null,
        ]);

        if ($validated['status'] === 'lost') {
            $followUp->lead->update([
                'current_stage' => 'lost',
                'active_team' => 'none',
            ]);
        } elseif ($validated['status'] === 'contacted') {
            $followUp->lead->update([
                'current_stage' => 'follow_up',
                'active_team' => 'tele_sales',
                'next_follow_up_at' => $validated['callback_date'] ?? $followUp->lead->next_follow_up_at,
                'follow_up_remarks' => $validated['remarks'] ?? $followUp->lead->follow_up_remarks,
            ]);
        }

        Cache::forget('ztrack:admin:overview:v1');

        $freshFollowUp = $followUp->fresh('lead');
        LocationLinkVisibility::redactLead($freshFollowUp->lead, $request->user(), null, true);

        return $this->apiSuccess([
            'follow_up' => $freshFollowUp,
        ], 'Follow-up updated successfully');
    }

    /**
     * POST /api/telesales/leads/{id}/follow-up
     * Allows Tele-Sales to log a follow-up and transition a lead into tele_follow_up state.
     */
    public function logFollowUp(Request $request, int $id)
    {
        $lead = Lead::findOrFail($id);
        $this->authorizeTeleSalesLead($request->user(), $lead);

        $validated = $request->validate([
            'callback_date' => 'required_without:next_follow_up_at|nullable|date|after_or_equal:today',
            'next_follow_up_at' => 'nullable|date',
            'scheduled_visit_time' => 'nullable|string|max:30',
            'reason' => 'required|in:not_reachable,price_concern,need_time,site_issue,other',
            'remarks' => 'required|string|max:1000',
        ]);

        $callbackDate = !empty($validated['callback_date'])
            ? $validated['callback_date']
            : \Carbon\Carbon::parse($validated['next_follow_up_at'])->toDateString();
        $nextFollowUpAt = !empty($validated['next_follow_up_at'])
            ? \Carbon\Carbon::parse($validated['next_follow_up_at'])->format('Y-m-d H:i:s')
            : ($callbackDate . ' 10:00:00');
        $visitTime = isset($validated['scheduled_visit_time']) && trim((string) $validated['scheduled_visit_time']) !== ''
            ? trim((string) $validated['scheduled_visit_time'])
            : null;

        $followUp = DB::transaction(function () use ($lead, $request, $validated, $callbackDate, $nextFollowUpAt, $visitTime) {
            $lockedLead = Lead::where('id', $lead->id)->lockForUpdate()->firstOrFail();

            $followUp = LeadFollowUp::create([
                'lead_id' => $lockedLead->id,
                'reverted_by' => $request->user()->id,
                'assigned_to' => $lockedLead->tele_sales_id ?? $request->user()->id,
                'callback_date' => $callbackDate,
                'reason' => $validated['reason'],
                'remarks' => $validated['remarks'],
                'status' => 'pending',
            ]);

            $leadUpdates = [
                'tele_sales_id' => $lockedLead->tele_sales_id ?? ($request->user()->sub_role === 'tele_sales' ? $request->user()->id : null),
                'current_stage' => 'tele_follow_up',
                'active_team' => 'tele_sales',
                'next_follow_up_at' => $nextFollowUpAt,
                'follow_up_remarks' => $validated['remarks'],
            ];
            if ($visitTime !== null) {
                $leadUpdates['scheduled_visit_time'] = $visitTime;
            }
            $lockedLead->update($leadUpdates);

            AuditLogService::record($request->user(), 'LOGGED_TELESALES_FOLLOW_UP', 'leads', $lockedLead->id, [
                'callback_date' => $callbackDate,
                'next_follow_up_at' => $nextFollowUpAt,
                'reason' => $validated['reason'],
            ]);

            return $followUp;
        });

        Cache::forget('ztrack:admin:overview:v1');

        return $this->apiSuccess([
            'follow_up' => $followUp,
            'lead' => (new LeadResource($lead->fresh(['salesExecutive:id,custom_id,name,phone', 'latestFollowUp', 'quotations', 'project'])))->withTeleSalesInitial(true)->toArray($request),
        ], 'Follow-up logged. Lead moved to Follow-Up list and ready for visit assignment.');
    }

    private function validateLeadPayload(Request $request, string $defaultSource): array
    {
        // Map friendly alias inputs cleanly
        $mapped = [];
        if ($request->has('consumer_phone') && !$request->has('phone')) {
            $mapped['phone'] = $request->input('consumer_phone');
        }
        if ($request->has('consumer_email') && !$request->has('email')) {
            $mapped['email'] = $request->input('consumer_email');
        }
        if ($request->has('consumer_address') && !$request->has('address')) {
            $mapped['address'] = $request->input('consumer_address');
        }
        if ($request->has('whatsapp_location_url') && !$request->has('whatsapp_location_link')) {
            $mapped['whatsapp_location_link'] = $request->input('whatsapp_location_url');
        }
        if ($request->input('source') === 'website') {
            $mapped['source'] = 'website_form';
        } elseif ($request->input('source') === 'direct_call') {
            $mapped['source'] = 'tele_sales_call';
        }
        if (is_string($request->input('custom_fields_json')) && $request->input('custom_fields_json') !== '') {
            $decoded = json_decode($request->input('custom_fields_json'), true);
            if (is_array($decoded)) {
                $mapped['custom_fields_json'] = $decoded;
            }
        }
        if (!empty($mapped)) {
            $request->merge($mapped);
        }

        $validated = $request->validate([
            'consumer_name' => 'required|string|max:255',
            'phone' => 'required|string|regex:/^[0-9]{10,15}$/',
            'ca_number' => 'nullable|string|max:60',
            'email' => 'nullable|email|max:255',
            'address' => 'required|string|max:1000',
            'city' => 'nullable|string|max:100',
            'state' => 'nullable|string|max:60',
            'pincode' => 'required|string|regex:/^[0-9]{6}$/',
            'whatsapp_location_link' => ['nullable', 'string', 'max:1000', new SafeExternalUrl()],
            'latitude' => 'nullable|numeric|between:-90,90',
            'longitude' => 'nullable|numeric|between:-180,180',
            'capacity_kw' => 'required|numeric|min:0.5|max:1000',
            'panel_capacity_wp' => 'nullable|integer|min:100|max:2000',
            'connection_type' => $defaultSource === 'website_form'
                ? 'required|in:residential,commercial,rwa_society'
                : 'nullable|in:residential,commercial,rwa_society',
            'system_type' => 'nullable|in:On-Grid,Off-Grid,Hybrid',
            'property_type' => 'nullable|in:RESIDENTIAL,COMMERCIAL,RWA',
            'source' => 'nullable|in:website_form,tele_sales_call',
            'follow_up_remarks' => 'nullable|string|max:1000',
            'remark' => 'nullable|string|max:2000',
            'remarks' => 'nullable|string|max:2000',
            'custom_fields_json' => 'nullable|array',
            'dpdp_consent_required' => 'nullable|boolean',
            'dpdp_consent' => ($request->boolean('dpdp_consent_required') || $request->has('dpdp_consent'))
                ? 'required|accepted'
                : 'nullable',
        ], [
            'dpdp_consent.required' => 'Please consent to Ztrack Energy processing your details & KYC documents.',
            'dpdp_consent.accepted' => 'Please consent to Ztrack Energy processing your details & KYC documents.',
        ]);

        if (!empty($validated['custom_fields_json'])) {
            $this->workflow->validateDynamicFields('lead_form', $validated['custom_fields_json']);
        }

        if (!empty($validated['dpdp_consent'])) {
            $custom = is_array($validated['custom_fields_json'] ?? null) ? $validated['custom_fields_json'] : [];
            $custom['dpdp_consent'] = true;
            $custom['dpdp_consent_at'] = now()->toIso8601String();
            $validated['custom_fields_json'] = $custom;
        }

        $validated['source'] = $defaultSource;

        return $validated;
    }

    private function createLeadWithRouting(array $validated, string $source, ?User $creator = null): Lead
    {
        $capacity = (float) $validated['capacity_kw'];
        $paymentMode = Lead::determinePaymentMode($capacity);

        $teleSales = ($creator && $creator->sub_role === 'tele_sales')
            ? $creator
            : null;

        $connectionType = $validated['connection_type'] ?? 'residential';
        $defaultPropertyType = match ($connectionType) {
            'commercial' => 'COMMERCIAL',
            'rwa_society' => 'RWA',
            default => 'RESIDENTIAL',
        };

        $payload = [
            'source' => $source,
            'consumer_name' => $validated['consumer_name'],
            'phone' => $validated['phone'],
            'ca_number' => !empty($validated['ca_number']) ? trim((string) $validated['ca_number']) : null,
            'email' => $validated['email'] ?? null,
            'address' => $validated['address'],
            'city' => $validated['city'] ?? null,
            'state' => !empty(trim((string) ($validated['state'] ?? ''))) ? trim((string) $validated['state']) : 'Delhi',
            'pincode' => $validated['pincode'],
            'whatsapp_location_link' => $validated['whatsapp_location_link'] ?? null,
            'latitude' => $validated['latitude'] ?? null,
            'longitude' => $validated['longitude'] ?? null,
            'capacity_kw' => $capacity,
            'panel_capacity_wp' => $validated['panel_capacity_wp'] ?? null,
            'connection_type' => $connectionType,
            'system_type' => $validated['system_type'] ?? 'On-Grid',
            'property_type' => $validated['property_type'] ?? $defaultPropertyType,
            'payment_mode' => $paymentMode,
            'current_stage' => 'lead',
            'active_team' => 'tele_sales',
            'tele_sales_id' => $teleSales?->id,
            'claimed_at' => $teleSales ? now() : null,
            'follow_up_remarks' => $validated['follow_up_remarks'] ?? ($source === 'tele_sales_call' ? ($validated['remarks'] ?? null) : null),
            'remark' => $validated['remark'] ?? ($source === 'website_form' ? ($validated['remarks'] ?? null) : null),
            'custom_fields_json' => $validated['custom_fields_json'] ?? null,
        ];

        $lead = null;
        for ($attempt = 0; $attempt < 12; $attempt++) {
            try {
                if ($attempt > 0) {
                    $payload['reference_no'] = Lead::generateUniqueReferenceNo($attempt + random_int(1, 5));
                }
                $lead = Lead::create($payload);
                break;
            } catch (QueryException $e) {
                $isDupRef = str_contains($e->getMessage(), 'reference_no')
                    || in_array((string) ($e->errorInfo[0] ?? $e->getCode()), ['23000', '23505'], true);
                if (!$isDupRef || $attempt === 11) {
                    throw $e;
                }
                usleep(random_int(3000, 18000));
            }
        }

        if ($teleSales === null) {
            $notified = $this->fcm->notifySupervisors(
                'tele_sales',
                'New Solar Consumer Lead',
                "{$lead->consumer_name} ({$lead->capacity_kw} kW, Pincode {$lead->pincode}) submitted an inquiry.",
                ['lead_id' => $lead->id, 'reference_no' => $lead->reference_no, 'type' => 'new_lead']
            );
            if ($notified === 0) {
                $this->fcm->notifySubRole(
                    'tele_sales',
                    'New Solar Consumer Lead',
                    "{$lead->consumer_name} ({$lead->capacity_kw} kW, Pincode {$lead->pincode}) submitted an inquiry.",
                    ['lead_id' => $lead->id, 'reference_no' => $lead->reference_no, 'type' => 'new_lead']
                );
            }
        }

        return $lead;
    }

    /**
     * GET /api/telesales/supervisor/import-template
     * Downloadable sample Excel (.xlsx) template for Tele-Sales Supervisor bulk upload.
     */
    public function downloadImportTemplate(Request $request)
    {
        $user = $request->user();
        if (!$user->isAdmin() && !($user->sub_role === 'tele_sales' && $user->isSupervisor())) {
            abort(403, 'Only Tele-Sales Supervisors or Admins can download the bulk import template.');
        }

        $headers = [
            'consumer_name',
            'phone',
            'address',
            'pincode',
            'capacity_kw',
            'panel_capacity_wp',
            'connection_type',
            'whatsapp_location_link',
            'remark',
        ];

        $sampleRows = [
            [
                'Ramesh Sharma',
                '9876543210',
                'House 42, Sector 18, Noida, UP',
                '201301',
                3.0,
                550,
                'residential',
                'https://maps.google.com/?q=28.570633,77.326056',
                'Interested in 3kW post-connection subsidy plan',
            ],
            [
                'Sunita Traders Pvt Ltd',
                '9811223344',
                'Plot 9, Industrial Area, Okhla Phase 2, New Delhi',
                '110020',
                10.0,
                580,
                'commercial',
                '',
                'Rooftop commercial quote needed urgently',
            ],
        ];

        $xlsx = SimpleXlsxWriter::build(
            $headers,
            $sampleRows,
            'Leads Import Template'
        );

        return response($xlsx, 200, [
            'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
            'Content-Disposition' => 'attachment; filename="ztrack_telesales_leads_template.xlsx"',
            'Cache-Control' => 'no-store',
        ]);
    }

    /**
     * POST /api/telesales/supervisor/import-excel
     * Bulk upload .xlsx, .xls, or .csv leads strictly by Tele-Sales Supervisor (or Admin / Super Admin).
     */
    public function importExcel(Request $request, SpreadsheetLeadReader $reader)
    {
        $user = $request->user();
        if (!$user->isAdmin() && !($user->sub_role === 'tele_sales' && $user->isSupervisor())) {
            abort(403, 'Only Tele-Sales Supervisors or Admins can bulk import Excel leads.');
        }

        $request->validate([
            'file' => 'required|file|max:10240',
        ]);

        $file = $request->file('file');
        $extension = strtolower((string) $file->getClientOriginalExtension());
        if (!in_array($extension, ['xlsx', 'xls', 'csv'], true)) {
            return $this->apiError('Unsupported file extension. Please upload a .xlsx, .xls, or .csv spreadsheet.', 422);
        }

        try {
            $rawRows = $reader->readRows($file->getRealPath(), $extension);
            $parsed = $reader->mapLeadRows($rawRows);
        } catch (\InvalidArgumentException $e) {
            return $this->apiError($e->getMessage(), 422);
        }

        $safeUrlRule = new SafeExternalUrl();
        $importedCount = 0;
        $skippedReasons = [];
        $importedLeadIds = [];

        DB::transaction(function () use ($parsed, $user, $file, $safeUrlRule, &$importedCount, &$skippedReasons, &$importedLeadIds) {
            $existingPhones = Lead::whereNull('deleted_at')
                ->pluck('phone')
                ->map(fn ($p) => $this->normalizePhoneKey((string) $p))
                ->filter(fn ($p) => $p !== '')
                ->flip()
                ->all();

            $seenInBatch = [];
            $lastLead = Lead::withTrashed()
                ->where('reference_no', 'like', 'ZTL%')
                ->orderBy('id', 'desc')
                ->lockForUpdate()
                ->first();
            $nextRefNumber = ($lastLead && $lastLead->reference_no)
                ? ((int) substr($lastLead->reference_no, 3)) + 1
                : 1;

            foreach ($parsed['rows'] as $entry) {
                $rowNum = $entry['row_number'];
                $row = $entry['data'];

                $consumerName = trim((string) ($row['consumer_name'] ?? ''));
                if ($consumerName === '') {
                    $skippedReasons[] = "Row {$rowNum}: Missing consumer_name.";
                    continue;
                }
                if (mb_strlen($consumerName) > 120) {
                    $consumerName = mb_substr($consumerName, 0, 120);
                }

                $rawPhone = trim((string) ($row['phone'] ?? ''));
                $digits = preg_replace('/\D+/', '', $rawPhone) ?? '';
                if (strlen($digits) === 12 && str_starts_with($digits, '91')) {
                    $digits = substr($digits, 2);
                } elseif (strlen($digits) === 11 && str_starts_with($digits, '0')) {
                    $digits = substr($digits, 1);
                }

                if (strlen($digits) < 10 || strlen($digits) > 15) {
                    $skippedReasons[] = "Row {$rowNum}: Invalid phone number ('{$rawPhone}').";
                    continue;
                }

                $phoneKey = $this->normalizePhoneKey($digits);
                if (isset($existingPhones[$phoneKey]) || isset($seenInBatch[$phoneKey])) {
                    $skippedReasons[] = "Row {$rowNum}: Duplicate phone number ({$digits}).";
                    continue;
                }

                $address = trim((string) ($row['address'] ?? ''));
                if ($address === '') {
                    $skippedReasons[] = "Row {$rowNum}: Missing address.";
                    continue;
                }

                $rawPincode = preg_replace('/\s+/', '', (string) ($row['pincode'] ?? '')) ?? '';
                if ($rawPincode === '' || !preg_match('/^\d{4,10}$/', $rawPincode)) {
                    $skippedReasons[] = "Row {$rowNum}: Invalid or missing pincode ('{$rawPincode}').";
                    continue;
                }

                $rawCapacity = preg_replace('/[^0-9.]/', '', (string) ($row['capacity_kw'] ?? '')) ?? '';
                if ($rawCapacity === '' || !is_numeric($rawCapacity)) {
                    $skippedReasons[] = "Row {$rowNum}: Invalid or missing capacity_kw.";
                    continue;
                }
                $capacityKw = round((float) $rawCapacity, 2);
                if ($capacityKw <= 0 || $capacityKw > 1000) {
                    $skippedReasons[] = "Row {$rowNum}: capacity_kw ({$capacityKw}) must be between 0.1 and 1000.";
                    continue;
                }

                $panelWp = null;
                if (!empty($row['panel_capacity_wp'])) {
                    $rawWp = preg_replace('/\D+/', '', (string) $row['panel_capacity_wp']) ?? '';
                    if ($rawWp !== '') {
                        $wpInt = (int) $rawWp;
                        if ($wpInt >= 100 && $wpInt <= 2000) {
                            $panelWp = $wpInt;
                        }
                    }
                }

                $locationLink = trim((string) ($row['whatsapp_location_link'] ?? ''));
                if ($locationLink !== '') {
                    if (!$safeUrlRule->passes('whatsapp_location_link', $locationLink)) {
                        $skippedReasons[] = "Row {$rowNum}: Unsafe or invalid whatsapp_location_link URL.";
                        continue;
                    }
                    if (mb_strlen($locationLink) > 500) {
                        $locationLink = mb_substr($locationLink, 0, 500);
                    }
                } else {
                    $locationLink = null;
                }

                $connectionType = SpreadsheetLeadReader::normalizeConnectionType($row['connection_type'] ?? null);
                $paymentMode = SpreadsheetLeadReader::resolvePaymentMode($capacityKw);
                $propertyType = match ($connectionType) {
                    'commercial' => 'COMMERCIAL',
                    'rwa_society' => 'RWA',
                    default => 'RESIDENTIAL',
                };
                $remark = trim((string) ($row['remark'] ?? ''));
                $remark = $remark !== '' ? mb_substr($remark, 0, 1000) : null;

                $referenceNo = 'ZTL' . str_pad((string) $nextRefNumber, 4, '0', STR_PAD_LEFT);
                while (Lead::withTrashed()->where('reference_no', $referenceNo)->exists()) {
                    $nextRefNumber++;
                    $referenceNo = 'ZTL' . str_pad((string) $nextRefNumber, 4, '0', STR_PAD_LEFT);
                }
                $nextRefNumber++;

                $lead = Lead::create([
                    'reference_no' => $referenceNo,
                    'source' => 'excel_import',
                    'consumer_name' => $consumerName,
                    'phone' => $digits,
                    'address' => $address,
                    'state' => 'Delhi',
                    'pincode' => $rawPincode,
                    'whatsapp_location_link' => $locationLink,
                    'capacity_kw' => $capacityKw,
                    'panel_capacity_wp' => $panelWp,
                    'connection_type' => $connectionType,
                    'system_type' => 'On-Grid',
                    'property_type' => $propertyType,
                    'payment_mode' => $paymentMode,
                    'current_stage' => 'lead',
                    'active_team' => 'tele_sales',
                    'tele_sales_id' => null,
                    'claimed_at' => null,
                    'remark' => $remark,
                ]);

                $seenInBatch[$phoneKey] = true;
                $existingPhones[$phoneKey] = true;
                $importedCount++;
                $importedLeadIds[] = $lead->id;
            }

            AuditLogService::record($user, 'TELESALES_EXCEL_IMPORTED', 'leads', $importedLeadIds[0] ?? 0, [
                'imported_count' => $importedCount,
                'skipped_count' => count($skippedReasons),
                'file_name' => $file->getClientOriginalName(),
                'lead_ids' => array_slice($importedLeadIds, 0, 50),
            ]);
        });

        Cache::forget('ztrack:admin:overview:v1');

        if ($importedCount > 0) {
            $notified = $this->fcm->notifySupervisors(
                'tele_sales',
                'Excel Leads Bulk Imported',
                "{$importedCount} new leads imported via Excel sheet by {$user->name}.",
                ['type' => 'excel_import', 'imported_count' => $importedCount]
            );
            if ($notified === 0) {
                $this->fcm->notifySubRole(
                    'tele_sales',
                    'Excel Leads Bulk Imported',
                    "{$importedCount} new leads imported via Excel sheet.",
                    ['type' => 'excel_import', 'imported_count' => $importedCount]
                );
            }
        }

        $skippedCount = count($skippedReasons);

        return $this->apiSuccess([
            'imported_count' => $importedCount,
            'skipped_count' => $skippedCount,
            'skipped_reasons' => $skippedReasons,
            'headers_detected' => array_keys($parsed['headers_found']),
        ], "Imported {$importedCount} lead(s), skipped {$skippedCount} row(s).", 200);
    }

    private function normalizePhoneKey(string $phone): string
    {
        $digits = preg_replace('/\D+/', '', $phone) ?? '';
        if (strlen($digits) > 10) {
            return substr($digits, -10);
        }
        return $digits;
    }

    private function authorizeTeleSalesLead(User $user, Lead $lead): void
    {
        if ($user->isAdmin()) {
            return;
        }

        if ($user->sub_role !== 'tele_sales') {
            abort(403, 'Tele-Sales access required.');
        }

        if ($user->isSupervisor()) {
            if (
                (int) $lead->tele_sales_id === (int) $user->id
                || $lead->tele_sales_id === null
                || $lead->active_team === 'tele_sales'
                || in_array($lead->current_stage, ['lead', 'new', 'follow_up', 'tele_follow_up', 'reverted_follow_up', 'visit_assigned'], true)
            ) {
                return;
            }
            abort(403, 'This lead is outside your department stage.');
        }

        if ((int) $lead->tele_sales_id === (int) $user->id) {
            return;
        }

        abort(403, 'This lead is not assigned to you.');
    }
}
