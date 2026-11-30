<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Lead;
use App\Models\LeadFollowUp;
use App\Models\User;
use App\Services\FcmNotificationService;
use App\Services\MediaStorageService;
use App\Services\QuotationCalculatorService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class LeadController extends Controller
{
    public function __construct(
        private FcmNotificationService $fcm,
        private MediaStorageService $media
    ) {}

    /**
     * Stage 4.1: Public consumer inquiry form API.
     * Auto-enforces payment gate: <= 3.00 kW => post_connection, > 3.00 kW => pre_payment.
     */
    public function storePublic(Request $request)
    {
        $validated = $request->validate([
            'consumer_name' => 'required|string|max:255',
            'consumer_phone' => 'required|string|regex:/^[0-9]{10,15}$/',
            'consumer_email' => 'nullable|email|max:255',
            'consumer_address' => 'required|string|max:1000',
            'city' => 'nullable|string|max:100',
            'state' => 'nullable|string|max:60',
            'pincode' => 'required|string|regex:/^[0-9]{6}$/',
            'whatsapp_location_url' => 'nullable|url|max:512',
            'latitude' => 'nullable|numeric|between:-90,90',
            'longitude' => 'nullable|numeric|between:-180,180',
            'capacity_kw' => 'required|numeric|min:0.5|max:1000',
            'system_type' => 'nullable|in:On-Grid,Off-Grid,Hybrid',
            'property_type' => 'nullable|in:RESIDENTIAL,COMMERCIAL,RWA',
            'source' => 'nullable|in:website,direct_call,referral,walk_in',
            'remarks' => 'nullable|string|max:1000',
        ]);

        $capacity = (float) $validated['capacity_kw'];
        $paymentMode = Lead::determinePaymentMode($capacity);

        // Auto-route to available tele-sales user covering this pincode (fallback to any active tele_sales)
        $teleSales = User::active()->bySubRole('tele_sales')->byPincode($validated['pincode'])->first()
            ?? User::active()->bySubRole('tele_sales')->first();

        $lead = Lead::create([
            'consumer_name' => $validated['consumer_name'],
            'consumer_phone' => $validated['consumer_phone'],
            'consumer_email' => $validated['consumer_email'] ?? null,
            'consumer_address' => $validated['consumer_address'],
            'city' => $validated['city'] ?? null,
            'state' => $validated['state'] ?? 'UP',
            'pincode' => $validated['pincode'],
            'whatsapp_location_url' => $validated['whatsapp_location_url'] ?? null,
            'latitude' => $validated['latitude'] ?? null,
            'longitude' => $validated['longitude'] ?? null,
            'capacity_kw' => $capacity,
            'system_type' => $validated['system_type'] ?? 'On-Grid',
            'property_type' => $validated['property_type'] ?? 'RESIDENTIAL',
            'payment_mode' => $paymentMode,
            'source' => $validated['source'] ?? 'website',
            'assigned_tele_sales_id' => $teleSales?->id,
            'status' => 'new',
            'remarks' => $validated['remarks'] ?? null,
        ]);

        if ($teleSales) {
            $this->fcm->notifyUser(
                $teleSales,
                'New Solar Consumer Lead',
                "{$lead->consumer_name} ({$lead->capacity_kw} kW, Pincode {$lead->pincode}) submitted an inquiry.",
                ['lead_id' => $lead->id, 'custom_id' => $lead->custom_id, 'type' => 'new_lead']
            );
        }

        return response()->json([
            'success' => true,
            'message' => 'Thank you! Your solar inquiry has been registered with Ztrack Energy.',
            'lead' => [
                'id' => $lead->id,
                'custom_id' => $lead->custom_id,
                'capacity_kw' => $lead->capacity_kw,
                'payment_mode' => $lead->payment_mode,
                'payment_mode_label' => $lead->payment_mode === Lead::PAYMENT_POST_CONNECTION
                    ? 'Pay After Connection (<= 3 kW)'
                    : 'Pre-Payment Required (> 3 kW)',
                'status' => $lead->status,
            ],
        ], 201);
    }

    /**
     * Stage 4.2: Tele-Sales list leads with filters (status, date, pincode, search).
     */
    public function index(Request $request)
    {
        $user = $request->user();
        $query = Lead::with([
            'teleSales:id,custom_id,name,phone',
            'salesExecutive:id,custom_id,name,phone',
            'latestFollowUp',
            'quotations:id,lead_id,quotation_number,quotation_type,capacity,effective_cost,file_path,created_at',
        ])->latest();

        if ($user->role !== 'admin') {
            if ($user->sub_role === 'tele_sales') {
                $query->forTeleSales($user->id);
            } elseif ($user->sub_role === 'sales_executive') {
                $query->forSalesExecutive($user->id);
            }
        }

        if ($request->filled('status')) {
            $query->where('status', $request->status);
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
                    ->orWhere('consumer_phone', 'like', $term)
                    ->orWhere('custom_id', 'like', $term)
                    ->orWhere('pincode', 'like', $term);
            });
        }

        return response()->json([
            'success' => true,
            'leads' => $query->paginate($request->integer('per_page', 20)),
        ]);
    }

    public function show(Lead $lead)
    {
        $lead->load([
            'teleSales:id,custom_id,name,phone',
            'salesExecutive:id,custom_id,name,phone,assigned_pincodes',
            'followUps.revertedBy:id,custom_id,name',
            'quotations',
            'siteAssessments',
            'project:id,custom_id,status,progress',
        ]);

        return response()->json([
            'success' => true,
            'lead' => $lead,
            'site_selfie_url' => $this->media->url($lead->site_selfie_path),
        ]);
    }

    /**
     * Stage 4.7: Tele-Sales / Admin updates lead status & remarks with workflow guardrails.
     */
    public function updateStatus(Request $request, Lead $lead)
    {
        $validated = $request->validate([
            'status' => 'required|in:new,contacted,visit_assigned,visit_completed,quotation_sent,follow_up,reverted,converted,lost',
            'remarks' => 'nullable|string|max:1000',
            'capacity_kw' => 'nullable|numeric|min:0.5|max:1000',
        ]);

        $allowedTransitions = [
            'new' => ['contacted', 'quotation_sent', 'visit_assigned', 'follow_up', 'lost'],
            'contacted' => ['quotation_sent', 'visit_assigned', 'follow_up', 'lost'],
            'quotation_sent' => ['visit_assigned', 'follow_up', 'lost', 'contacted'],
            'visit_assigned' => ['visit_completed', 'reverted', 'follow_up', 'lost'],
            'visit_completed' => ['quotation_sent', 'converted', 'reverted', 'follow_up', 'lost'],
            'reverted' => ['contacted', 'follow_up', 'visit_assigned', 'quotation_sent', 'lost'],
            'follow_up' => ['contacted', 'visit_assigned', 'quotation_sent', 'lost'],
            'converted' => ['converted'],
            'lost' => ['contacted', 'follow_up'],
        ];

        $nextStatus = $validated['status'];
        if ($nextStatus !== $lead->status) {
            $allowed = $allowedTransitions[$lead->status] ?? [];
            if (!in_array($nextStatus, $allowed, true) && $request->user()->role !== 'admin') {
                return response()->json([
                    'message' => "Invalid status transition from '{$lead->status}' to '{$nextStatus}'.",
                ], 422);
            }
        }

        $updates = [
            'status' => $nextStatus,
            'remarks' => $validated['remarks'] ?? $lead->remarks,
        ];

        if (!empty($validated['capacity_kw'])) {
            $updates['capacity_kw'] = $validated['capacity_kw'];
        }

        if ($nextStatus === 'contacted' && !$lead->contacted_at) {
            $updates['contacted_at'] = now();
        }

        if ($request->user()->sub_role === 'tele_sales' && !$lead->assigned_tele_sales_id) {
            $updates['assigned_tele_sales_id'] = $request->user()->id;
        }

        $lead->update($updates);

        return response()->json([
            'success' => true,
            'lead' => $lead->fresh(),
            'message' => 'Lead status updated successfully',
        ]);
    }

    /**
     * Stage 4.4: Get available Sales Executives filtered by pincode + daily visit occupancy.
     */
    public function availableSalesExecutives(Request $request)
    {
        $request->validate([
            'pincode' => 'nullable|string|max:10',
            'visit_date' => 'nullable|date',
        ]);

        $date = $request->input('visit_date', now()->toDateString());
        $pincode = $request->input('pincode');

        $query = User::active()->bySubRole('sales_executive');
        if ($pincode) {
            $query->byPincode($pincode);
        }

        $executives = $query->get()->map(function (User $exec) use ($date) {
            $booked = $exec->dailyVisitCount($date);
            $max = $exec->max_daily_visits ?: 5;

            return [
                'id' => $exec->id,
                'custom_id' => $exec->custom_id,
                'name' => $exec->name,
                'phone' => $exec->phone,
                'assigned_pincodes' => $exec->assigned_pincodes ?? [],
                'visit_date' => $date,
                'booked_visits' => $booked,
                'max_daily_visits' => $max,
                'remaining_slots' => max(0, $max - $booked),
                'is_available' => $booked < $max,
            ];
        })->sortByDesc('remaining_slots')->values();

        return response()->json([
            'success' => true,
            'date' => $date,
            'pincode' => $pincode,
            'sales_executives' => $executives,
        ]);
    }

    /**
     * Stage 4.4 + 4.6: Assign visit to a Sales Executive (enforces pincode + daily occupancy + FCM notification).
     */
    public function assignVisit(Request $request, Lead $lead)
    {
        $validated = $request->validate([
            'sales_executive_id' => 'required|exists:users,id',
            'visit_scheduled_date' => 'nullable|date',
            'visit_slot' => 'nullable|string|max:50',
            'remarks' => 'nullable|string|max:500',
            'override_pincode' => 'nullable|boolean',
        ]);

        $salesExec = User::active()->where('id', $validated['sales_executive_id'])
            ->where('sub_role', 'sales_executive')
            ->first();

        if (!$salesExec) {
            return response()->json(['message' => 'Selected user is not an active Sales Executive.'], 422);
        }

        $visitDate = $validated['visit_scheduled_date'] ?? now()->toDateString();

        // Pincode routing check (unless explicitly overridden by Admin)
        $pincodes = $salesExec->assigned_pincodes ?? [];
        $overridePincode = (bool) ($validated['override_pincode'] ?? false) && $request->user()->role === 'admin';
        if (!$overridePincode && !empty($pincodes) && !in_array($lead->pincode, $pincodes, true)) {
            return response()->json([
                'message' => "Sales Executive {$salesExec->name} does not cover pincode {$lead->pincode}.",
                'assigned_pincodes' => $pincodes,
            ], 422);
        }

        // Daily occupancy check
        if (!$salesExec->hasVisitCapacity($visitDate)) {
            return response()->json([
                'message' => "Daily visit limit reached for {$salesExec->name} on {$visitDate}.",
                'max_daily_visits' => $salesExec->max_daily_visits,
                'booked_visits' => $salesExec->dailyVisitCount($visitDate),
            ], 422);
        }

        DB::transaction(function () use ($lead, $salesExec, $visitDate, $validated, $request) {
            $lead->update([
                'assigned_tele_sales_id' => $lead->assigned_tele_sales_id ?? $request->user()->id,
                'assigned_sales_exec_id' => $salesExec->id,
                'visit_scheduled_date' => $visitDate,
                'visit_slot' => $validated['visit_slot'] ?? '10:00 AM - 01:00 PM',
                'visit_assigned_at' => now(),
                'status' => 'visit_assigned',
                'remarks' => $validated['remarks'] ?? $lead->remarks,
            ]);

            // Resolve any pending reverted follow-up when reassigned
            LeadFollowUp::where('lead_id', $lead->id)
                ->whereIn('status', ['pending', 'contacted'])
                ->update(['status' => 'resolved', 'resolved_at' => now()]);
        });

        $this->fcm->notifyUser(
            $salesExec,
            'New Solar Site Visit Assigned',
            "Visit {$lead->consumer_name} ({$lead->capacity_kw} kW) at Pincode {$lead->pincode} on {$visitDate}.",
            [
                'lead_id' => $lead->id,
                'custom_id' => $lead->custom_id,
                'pincode' => $lead->pincode,
                'visit_date' => $visitDate,
                'type' => 'visit_assigned',
            ]
        );

        return response()->json([
            'success' => true,
            'message' => "Visit assigned to {$salesExec->name} and push notification dispatched.",
            'lead' => $lead->fresh(['salesExecutive:id,custom_id,name,phone']),
        ]);
    }

    /**
     * Stage 4.3: Tele-Sales generates initial PDF quotation for a lead.
     */
    public function generateInitialQuotation(Request $request, Lead $lead)
    {
        $validated = $request->validate([
            'rate' => 'required|numeric|min:1',
            'maintenance' => 'nullable|string|max:50',
            'statesubsidy' => 'nullable|in:Yes,No',
            'centralsubsidy' => 'nullable|in:Yes,No',
            'tataKit' => 'nullable|in:Yes,No',
            'battery' => 'nullable|in:VRLA,Li-Ion',
            'hour' => 'nullable|integer|min:1|max:24',
        ]);

        $mergedRequest = new Request(array_merge([
            'lead_id' => $lead->id,
            'quotation_type' => 'tele_sales',
            'name' => $lead->consumer_name,
            'mobile' => $lead->consumer_phone,
            'state' => in_array($lead->state, ['Delhi', 'UP'], true) ? $lead->state : 'UP',
            'quoteFor' => $lead->property_type,
            'systemType' => $lead->system_type,
            'capacity' => $lead->capacity_kw,
            'maintenance' => $validated['maintenance'] ?? '5 Years',
            'statesubsidy' => $validated['statesubsidy'] ?? 'Yes',
            'centralsubsidy' => $validated['centralsubsidy'] ?? 'Yes',
            'tataKit' => $validated['tataKit'] ?? 'No',
        ], $validated));
        $mergedRequest->setUserResolver(fn () => $request->user());

        return app(QuotationController::class)->generate($mergedRequest);
    }

    /**
     * Stage 4.5: Tele-Sales views and handles reverted follow-up leads.
     */
    public function revertedFollowUps(Request $request)
    {
        $user = $request->user();
        $query = LeadFollowUp::with([
            'lead',
            'revertedBy:id,custom_id,name,phone',
            'assignedTo:id,custom_id,name',
        ])->latest();

        if ($user->role !== 'admin') {
            $query->where(function ($q) use ($user) {
                $q->where('assigned_to', $user->id)
                    ->orWhereHas('lead', fn ($lq) => $lq->where('assigned_tele_sales_id', $user->id));
            });
        }

        if ($request->filled('status')) {
            $query->where('status', $request->status);
        }

        return response()->json([
            'success' => true,
            'follow_ups' => $query->paginate($request->integer('per_page', 20)),
        ]);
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
            $followUp->lead->update(['status' => 'lost']);
        } elseif ($validated['status'] === 'contacted') {
            $followUp->lead->update(['status' => 'follow_up', 'contacted_at' => now()]);
        }

        return response()->json([
            'success' => true,
            'follow_up' => $followUp->fresh('lead'),
            'message' => 'Follow-up updated successfully',
        ]);
    }
}
