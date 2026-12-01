<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Lead;
use App\Models\LeadFollowUp;
use App\Models\User;
use App\Services\AuditLogService;
use App\Services\FcmNotificationService;
use App\Services\ProjectWorkflowService;
use Illuminate\Http\Request;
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

        return $this->apiSuccess([
            'reference_no' => $lead->reference_no,
            'lead' => [
                'id' => $lead->id,
                'reference_no' => $lead->reference_no,
                'custom_id' => $lead->reference_no,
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
            ],
        ], 'Thank you! Your solar inquiry has been registered with Ztrack Energy.', 201);
    }

    /**
     * Tele-Sales Lead Queue (filters: queue [new, follow_up, reverted_follow_up, converted], pincode, date, search).
     */
    public function index(Request $request)
    {
        $user = $request->user();
        $query = Lead::with([
            'teleSales:id,custom_id,name,phone',
            'salesExecutive:id,custom_id,name,phone',
            'latestFollowUp',
            'quotations:id,lead_id,quote_number,generated_stage,capacity_kw,net_payable,pdf_r2_url,created_at',
        ])->latest();

        if (!$user->isAdmin() && $user->sub_role === 'tele_sales') {
            $query->forTeleSales($user->id);
        }

        $queue = $request->input('queue');
        if ($queue === 'new') {
            $query->where('current_stage', 'lead');
        } elseif ($queue === 'follow_up') {
            $query->where('current_stage', 'follow_up');
        } elseif ($queue === 'reverted_follow_up') {
            $query->where('current_stage', 'follow_up')
                ->whereHas('followUps', fn ($q) => $q->whereIn('status', ['pending', 'contacted']));
        } elseif ($queue === 'converted') {
            $query->converted();
        }

        $stageFilter = $request->input('current_stage') ?: $request->input('status');
        if (!empty($stageFilter)) {
            $query->where('current_stage', $stageFilter);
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
                    ->orWhere('reference_no', 'like', $term)
                    ->orWhere('pincode', 'like', $term);
            });
        }

        return $this->apiSuccess([
            'leads' => $query->paginate($request->integer('per_page', 20)),
        ], 'Leads queue fetched.');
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

        return $this->apiSuccess([
            'reference_no' => $lead->reference_no,
            'lead' => $lead,
        ], 'Direct call lead created successfully.', 201);
    }

    public function show(int $id)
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

        return $this->apiSuccess([
            'lead' => $lead,
            'has_valid_site_selfie' => $lead->hasValidSiteSelfie(),
        ], 'Lead fetched.');
    }

    public function update(Request $request, int $id)
    {
        $lead = Lead::findOrFail($id);

        $validated = $request->validate([
            'consumer_name' => 'sometimes|string|max:255',
            'phone' => 'sometimes|string|regex:/^[0-9]{10,15}$/',
            'email' => 'nullable|email|max:255',
            'address' => 'sometimes|string|max:1000',
            'city' => 'nullable|string|max:100',
            'state' => 'sometimes|string|max:60',
            'pincode' => 'sometimes|string|regex:/^[0-9]{6}$/',
            'whatsapp_location_link' => 'nullable|string|max:1000',
            'capacity_kw' => 'sometimes|numeric|min:0.5|max:1000',
            'panel_capacity_wp' => 'nullable|integer|min:100|max:2000',
            'connection_type' => 'sometimes|in:single_phase,three_phase,domestic,commercial',
            'system_type' => 'sometimes|in:On-Grid,Off-Grid,Hybrid',
            'property_type' => 'sometimes|in:RESIDENTIAL,COMMERCIAL,RWA',
            'current_stage' => 'sometimes|in:lead,follow_up,visit_assigned,lost',
            'next_follow_up_at' => 'nullable|date',
            'follow_up_remarks' => 'nullable|string|max:1000',
            'custom_fields_json' => 'nullable|array',
        ]);

        if (isset($validated['custom_fields_json'])) {
            $this->workflow->validateDynamicFields('lead_form', $validated['custom_fields_json']);
        }

        if ($request->user()->sub_role === 'tele_sales' && !$lead->tele_sales_id) {
            $validated['tele_sales_id'] = $request->user()->id;
        }

        $lead->update($validated);

        return $this->apiSuccess([
            'lead' => $lead->fresh(),
        ], 'Lead updated successfully.');
    }

    public function generateQuotation(Request $request, int $id)
    {
        $lead = Lead::findOrFail($id);

        $validated = $request->validate([
            'rate' => 'required|numeric|min:1',
            'capacity' => 'nullable|numeric|min:0.5|max:1000',
            'panel_capacity_wp' => 'nullable|integer|min:100|max:2000',
            'no_of_modules' => 'nullable|integer|min:1',
            'inverter_capacity' => 'nullable|string|max:60',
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

        $mergedRequest = new Request(array_merge([
            'lead_id' => $lead->id,
            'generated_stage' => 'tele_sales',
            'name' => $lead->consumer_name,
            'mobile' => $lead->phone,
            'state' => $validated['state'] ?? ($lead->state ?: 'UP'),
            'quoteFor' => $validated['quoteFor'] ?? $lead->property_type,
            'systemType' => $validated['systemType'] ?? $lead->system_type,
            'capacity' => $validated['capacity'] ?? $lead->capacity_kw,
            'panel_capacity_wp' => $validated['panel_capacity_wp'] ?? $lead->panel_capacity_wp ?? 550,
            'maintenance' => $validated['maintenance'] ?? '5 Years',
            'statesubsidy' => $validated['statesubsidy'] ?? 'Yes',
            'centralsubsidy' => $validated['centralsubsidy'] ?? 'Yes',
            'tataKit' => $validated['tataKit'] ?? 'No',
        ], $validated));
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

        $query = User::with('employeeProfile')->active()->bySubRole('sales_executive');
        if ($pincode) {
            $query->byPincode($pincode);
        }

        $executives = $query->get()->map(function (User $exec) use ($date) {
            $booked = $exec->dailyVisitCount($date);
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
                'total_visits_assigned' => $exec->totalVisitsAssignedCount(),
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

    public function assignVisit(Request $request, int $id)
    {
        $lead = Lead::findOrFail($id);

        $validated = $request->validate([
            'sales_executive_id' => 'required|exists:users,id',
            'scheduled_visit_date' => 'nullable|date',
            'visit_scheduled_date' => 'nullable|date',
            'visit_slot' => 'nullable|string|max:50',
            'remarks' => 'nullable|string|max:500',
            'override_pincode' => 'nullable|boolean',
        ]);

        $salesExec = User::with('employeeProfile')
            ->active()
            ->where('id', $validated['sales_executive_id'])
            ->where('sub_role', 'sales_executive')
            ->first();

        if (!$salesExec) {
            return $this->apiError('Selected user is not an active Sales Executive.', 422);
        }

        $visitDate = $validated['scheduled_visit_date'] ?? $validated['visit_scheduled_date'] ?? now()->toDateString();
        $pincodes = $salesExec->assigned_pincodes;
        $overridePincode = (bool) ($validated['override_pincode'] ?? false) && $request->user()->isAdmin();

        if (!$overridePincode && !empty($pincodes) && !in_array($lead->pincode, $pincodes, true)) {
            return $this->apiError(
                "Sales Executive {$salesExec->name} does not cover pincode {$lead->pincode}.",
                422,
                ['assigned_pincodes' => $pincodes]
            );
        }

        if (!$salesExec->hasVisitCapacity($visitDate)) {
            return $this->apiError(
                "Daily visit limit reached for {$salesExec->name} on {$visitDate}.",
                422,
                [
                    'max_daily_visits' => $salesExec->max_daily_visits,
                    'booked_visits' => $salesExec->dailyVisitCount($visitDate),
                ]
            );
        }

        DB::transaction(function () use ($lead, $salesExec, $visitDate, $validated, $request) {
            $lockedLead = Lead::where('id', $lead->id)->lockForUpdate()->firstOrFail();

            $lockedLead->update([
                'tele_sales_id' => $lockedLead->tele_sales_id ?? ($request->user()->sub_role === 'tele_sales' ? $request->user()->id : null),
                'sales_executive_id' => $salesExec->id,
                'scheduled_visit_date' => $visitDate,
                'visit_slot' => $validated['visit_slot'] ?? '10:00 AM - 01:00 PM',
                'current_stage' => 'visit_assigned',
                'active_team' => 'sales_executive',
                'follow_up_remarks' => $validated['remarks'] ?? $lockedLead->follow_up_remarks,
            ]);

            LeadFollowUp::where('lead_id', $lockedLead->id)
                ->whereIn('status', ['pending', 'contacted'])
                ->update(['status' => 'resolved', 'resolved_at' => now()]);

            AuditLogService::record($request->user(), 'ASSIGNED_SITE_VISIT', 'leads', $lockedLead->id, [
                'sales_executive_id' => $salesExec->id,
                'scheduled_visit_date' => $visitDate,
            ]);
        });

        $this->fcm->notifyUser(
            $salesExec,
            'New Solar Site Visit Assigned',
            "Visit {$lead->consumer_name} ({$lead->capacity_kw} kW) at Pincode {$lead->pincode} on {$visitDate}.",
            [
                'lead_id' => $lead->id,
                'reference_no' => $lead->reference_no,
                'pincode' => $lead->pincode,
                'visit_date' => $visitDate,
                'type' => 'visit_assigned',
            ]
        );

        return $this->apiSuccess([
            'lead' => $lead->fresh(['salesExecutive:id,custom_id,name,phone']),
        ], "Visit assigned to {$salesExec->name} and push notification dispatched.");
    }

    public function revertedFollowUps(Request $request)
    {
        $user = $request->user();
        $query = LeadFollowUp::with([
            'lead',
            'revertedBy:id,custom_id,name,phone',
            'assignedTo:id,custom_id,name',
        ])->latest();

        if (!$user->isAdmin()) {
            $query->where(function ($q) use ($user) {
                $q->where('assigned_to', $user->id)
                    ->orWhereHas('lead', fn ($lq) => $lq->where('tele_sales_id', $user->id));
            });
        }

        if ($request->filled('status')) {
            $query->where('status', $request->status);
        }

        return $this->apiSuccess([
            'follow_ups' => $query->paginate($request->integer('per_page', 20)),
        ], 'Follow-ups fetched.');
    }

    public function handleFollowUp(Request $request, LeadFollowUp $followUp)
    {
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

        return $this->apiSuccess([
            'follow_up' => $followUp->fresh('lead'),
        ], 'Follow-up updated successfully');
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
            'email' => 'nullable|email|max:255',
            'address' => 'required|string|max:1000',
            'city' => 'nullable|string|max:100',
            'state' => 'nullable|string|max:60',
            'pincode' => 'required|string|regex:/^[0-9]{6}$/',
            'whatsapp_location_link' => 'nullable|string|max:1000',
            'latitude' => 'nullable|numeric|between:-90,90',
            'longitude' => 'nullable|numeric|between:-180,180',
            'capacity_kw' => 'required|numeric|min:0.5|max:1000',
            'panel_capacity_wp' => 'nullable|integer|min:100|max:2000',
            'connection_type' => 'nullable|in:single_phase,three_phase,domestic,commercial',
            'system_type' => 'nullable|in:On-Grid,Off-Grid,Hybrid',
            'property_type' => 'nullable|in:RESIDENTIAL,COMMERCIAL,RWA',
            'source' => 'nullable|in:website_form,tele_sales_call',
            'follow_up_remarks' => 'nullable|string|max:1000',
            'remarks' => 'nullable|string|max:1000',
            'custom_fields_json' => 'nullable|array',
        ]);

        if (!empty($validated['custom_fields_json'])) {
            $this->workflow->validateDynamicFields('lead_form', $validated['custom_fields_json']);
        }

        $validated['source'] = $validated['source'] ?? $defaultSource;

        return $validated;
    }

    private function createLeadWithRouting(array $validated, string $source, ?User $creator = null): Lead
    {
        $capacity = (float) $validated['capacity_kw'];
        $paymentMode = Lead::determinePaymentMode($capacity);

        $teleSales = ($creator && $creator->sub_role === 'tele_sales')
            ? $creator
            : (User::active()->bySubRole('tele_sales')->byPincode($validated['pincode'])->first()
                ?? User::active()->bySubRole('tele_sales')->first());

        $lead = Lead::create([
            'source' => $source,
            'consumer_name' => $validated['consumer_name'],
            'phone' => $validated['phone'],
            'email' => $validated['email'] ?? null,
            'address' => $validated['address'],
            'city' => $validated['city'] ?? null,
            'state' => $validated['state'] ?? 'UP',
            'pincode' => $validated['pincode'],
            'whatsapp_location_link' => $validated['whatsapp_location_link'] ?? null,
            'latitude' => $validated['latitude'] ?? null,
            'longitude' => $validated['longitude'] ?? null,
            'capacity_kw' => $capacity,
            'panel_capacity_wp' => $validated['panel_capacity_wp'] ?? null,
            'connection_type' => $validated['connection_type'] ?? 'domestic',
            'system_type' => $validated['system_type'] ?? 'On-Grid',
            'property_type' => $validated['property_type'] ?? 'RESIDENTIAL',
            'payment_mode' => $paymentMode,
            'current_stage' => 'lead',
            'active_team' => 'tele_sales',
            'tele_sales_id' => $teleSales?->id,
            'follow_up_remarks' => $validated['follow_up_remarks'] ?? $validated['remarks'] ?? null,
            'custom_fields_json' => $validated['custom_fields_json'] ?? null,
        ]);

        if ($teleSales && (!$creator || $teleSales->id !== $creator->id)) {
            $this->fcm->notifyUser(
                $teleSales,
                'New Solar Consumer Lead',
                "{$lead->consumer_name} ({$lead->capacity_kw} kW, Pincode {$lead->pincode}) submitted an inquiry.",
                ['lead_id' => $lead->id, 'reference_no' => $lead->reference_no, 'type' => 'new_lead']
            );
        }

        return $lead;
    }
}
