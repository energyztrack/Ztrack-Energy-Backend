<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\KycDocument;
use App\Models\Lead;
use App\Models\LeadFollowUp;
use App\Models\User;
use App\Services\FcmNotificationService;
use App\Services\MediaStorageService;
use App\Services\ProjectWorkflowService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

class SalesExecutiveController extends Controller
{
    public function __construct(
        private MediaStorageService $media,
        private ProjectWorkflowService $workflow,
        private FcmNotificationService $fcm
    ) {}

    /**
     * Stage 5.1: View assigned site visits grouped by pincode.
     */
    public function assignedVisits(Request $request)
    {
        $user = $request->user();
        $date = $request->input('date');

        $query = Lead::with(['quotations', 'latestFollowUp', 'project:id,lead_id,custom_id,status'])
            ->whereIn('status', ['visit_assigned', 'visit_completed', 'quotation_sent', 'follow_up', 'converted']);

        if ($user->role !== 'admin') {
            $query->where('assigned_sales_exec_id', $user->id);
        } elseif ($request->filled('sales_executive_id')) {
            $query->where('assigned_sales_exec_id', $request->sales_executive_id);
        }

        if ($date) {
            $query->whereDate('visit_scheduled_date', $date);
        }

        if ($request->filled('pincode')) {
            $query->where('pincode', $request->pincode);
        }

        $leads = $query->orderBy('visit_scheduled_date')->orderByDesc('updated_at')->get();

        $grouped = $leads->groupBy('pincode')->map(function ($items, $pincode) {
            return [
                'pincode' => $pincode,
                'count' => $items->count(),
                'visits' => $items->map(function (Lead $lead) {
                    $arr = $lead->toArray();
                    $arr['site_selfie_url'] = $this->media->url($lead->site_selfie_path);
                    $arr['has_valid_site_selfie'] = $lead->hasValidSiteSelfie();
                    return $arr;
                })->values(),
            ];
        })->values();

        return response()->json([
            'success' => true,
            'today_booked_visits' => $user->dailyVisitCount(),
            'max_daily_visits' => $user->max_daily_visits,
            'grouped_by_pincode' => $grouped,
            'total_visits' => $leads->count(),
        ]);
    }

    /**
     * Stage 5.2: Mandatory GPS site selfie with server timestamp & geo-stamp (<300KB).
     */
    public function uploadSiteSelfie(Request $request, Lead $lead)
    {
        $this->authorizeSalesExecLead($request->user(), $lead);

        $validated = $request->validate([
            'selfie' => 'required|image|mimes:jpeg,jpg,png,webp|max:10240',
            'latitude' => 'required|numeric|between:-90,90',
            'longitude' => 'required|numeric|between:-180,180',
        ]);

        $lat = (float) $validated['latitude'];
        $lng = (float) $validated['longitude'];

        $stored = $this->media->storeCompressedImage(
            $request->file('selfie'),
            "leads/{$lead->id}/selfie",
            $lat,
            $lng,
            "SITE VISIT SELFIE - {$lead->custom_id}"
        );

        $lead->update([
            'site_selfie_path' => $stored['path'],
            'site_selfie_latitude' => $lat,
            'site_selfie_longitude' => $lng,
            'site_selfie_captured_at' => now(),
            'visit_completed_at' => $lead->visit_completed_at ?? now(),
            'status' => $lead->status === 'visit_assigned' ? 'visit_completed' : $lead->status,
        ]);

        return response()->json([
            'success' => true,
            'message' => 'GPS site selfie verified and stored.',
            'selfie_url' => $stored['url'],
            'size_kb' => $stored['size_kb'],
            'captured_at' => $lead->site_selfie_captured_at,
            'lead' => $lead->fresh(),
        ]);
    }

    /**
     * Stage 5.3 & 5.4: Generate on-site live PDF quotation and return WhatsApp share link.
     */
    public function generateOnSiteQuotation(Request $request, Lead $lead)
    {
        $this->authorizeSalesExecLead($request->user(), $lead);

        if (!$lead->hasValidSiteSelfie()) {
            return response()->json([
                'message' => 'Upload your GPS site selfie first before generating an on-site quotation.',
            ], 422);
        }

        $validated = $request->validate([
            'rate' => 'required|numeric|min:1',
            'capacity' => 'nullable|numeric|min:0.5|max:1000',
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
            'quotation_type' => 'on_site',
            'name' => $lead->consumer_name,
            'mobile' => $lead->consumer_phone,
            'state' => in_array($lead->state, ['Delhi', 'UP'], true) ? $lead->state : 'UP',
            'quoteFor' => $validated['quoteFor'] ?? $lead->property_type,
            'systemType' => $validated['systemType'] ?? $lead->system_type,
            'capacity' => $capacity,
            'maintenance' => $validated['maintenance'] ?? '5 Years',
            'statesubsidy' => $validated['statesubsidy'] ?? 'Yes',
            'centralsubsidy' => $validated['centralsubsidy'] ?? 'Yes',
            'tataKit' => $validated['tataKit'] ?? 'No',
        ], $validated));
        $mergedRequest->setUserResolver(fn () => $request->user());

        return app(QuotationController::class)->generate($mergedRequest);
    }

    /**
     * Stage 5.5: Revert lead to Tele-Sales with callback date & reason + push notification.
     */
    public function revertToTeleSales(Request $request, Lead $lead)
    {
        $this->authorizeSalesExecLead($request->user(), $lead);

        $validated = $request->validate([
            'callback_date' => 'required|date|after_or_equal:today',
            'reason' => 'required|in:not_reachable,price_concern,need_time,site_issue,other',
            'remarks' => 'required|string|max:1000',
        ]);

        $teleSales = $lead->assigned_tele_sales_id
            ? User::find($lead->assigned_tele_sales_id)
            : User::active()->bySubRole('tele_sales')->first();

        $followUp = DB::transaction(function () use ($lead, $request, $validated, $teleSales) {
            $followUp = LeadFollowUp::create([
                'lead_id' => $lead->id,
                'reverted_by' => $request->user()->id,
                'assigned_to' => $teleSales?->id,
                'callback_date' => $validated['callback_date'],
                'reason' => $validated['reason'],
                'remarks' => $validated['remarks'],
                'status' => 'pending',
            ]);

            $lead->update([
                'status' => 'reverted',
                'remarks' => $validated['remarks'],
            ]);

            return $followUp;
        });

        if ($teleSales) {
            $this->fcm->notifyUser(
                $teleSales,
                'Lead Reverted for Follow-Up',
                "{$lead->consumer_name} ({$lead->custom_id}) reverted by {$request->user()->name}. Callback: {$validated['callback_date']}.",
                [
                    'lead_id' => $lead->id,
                    'follow_up_id' => $followUp->id,
                    'callback_date' => $validated['callback_date'],
                    'type' => 'lead_reverted',
                ]
            );
        }

        return response()->json([
            'success' => true,
            'message' => 'Lead reverted to Tele-Sales successfully.',
            'follow_up' => $followUp,
            'lead' => $lead->fresh(),
        ]);
    }

    /**
     * Stage 5.6 & 5.7: Proceed to Installation gate.
     * Enforces mandatory: GPS selfie, 6 KYC docs (incl. 2 cancelled cheques + signature),
     * building + roof photos, and Ztrack Site Assessment Form -> Creates Project in transaction.
     */
    public function proceedToInstallation(Request $request, Lead $lead)
    {
        $this->authorizeSalesExecLead($request->user(), $lead);

        if (!$lead->hasValidSiteSelfie()) {
            return response()->json([
                'message' => 'Mandatory GPS site selfie is missing. Upload site selfie first.',
            ], 422);
        }

        $validated = $request->validate([
            // KYC Files
            'electricity_bill' => 'required|file|mimes:jpeg,jpg,png,pdf|max:10240',
            'cancelled_cheque_1' => 'required|file|mimes:jpeg,jpg,png,pdf|max:10240',
            'cancelled_cheque_2' => 'required|file|mimes:jpeg,jpg,png,pdf|max:10240',
            'aadhaar_card' => 'required|file|mimes:jpeg,jpg,png,pdf|max:10240',
            'pan_card' => 'required|file|mimes:jpeg,jpg,png,pdf|max:10240',
            'consumer_signature' => 'nullable|file|mimes:jpeg,jpg,png,svg|max:5120',
            'consumer_signature_base64' => 'nullable|string',
            'aadhaar_number' => 'nullable|string|max:20',
            'pan_number' => 'nullable|string|max:20',
            'electricity_consumer_number' => 'nullable|string|max:60',

            // Site Photos
            'building_photo' => 'required|image|mimes:jpeg,jpg,png,webp|max:10240',
            'roof_photo' => 'required|image|mimes:jpeg,jpg,png,webp|max:10240',
            'meter_photo' => 'nullable|image|mimes:jpeg,jpg,png,webp|max:10240',
            'latitude' => 'nullable|numeric|between:-90,90',
            'longitude' => 'nullable|numeric|between:-180,180',

            // Ztrack Site Assessment Form
            'roof_type' => 'required|in:rcc_flat,tin_shed,asbestos,ground_mount,elevated_structure,other',
            'roof_area_sqft' => 'required|numeric|min:50|max:500000',
            'usable_area_sqft' => 'nullable|numeric|min:30|max:500000',
            'floors_count' => 'nullable|integer|min:1|max:50',
            'structure_type' => 'nullable|in:standard,elevated,super_elevated,rail_mount',
            'structure_height_ft' => 'nullable|numeric|min:1|max:30',
            'roof_orientation' => 'nullable|in:south,south_east,south_west,east,west,north',
            'tilt_angle_deg' => 'nullable|numeric|min:0|max:60',
            'shading_obstructions' => 'nullable|array',
            'shading_percentage' => 'nullable|integer|min:0|max:100',
            'discom_name' => 'required|string|max:100',
            'consumer_account_number' => 'nullable|string|max:60',
            'sanctioned_load_kw' => 'required|numeric|min:0.5|max:2000',
            'meter_phase' => 'required|in:single_phase,three_phase',
            'monthly_avg_bill' => 'nullable|numeric|min:0',
            'monthly_avg_units' => 'nullable|integer|min:0',
            'inverter_location' => 'nullable|string|max:150',
            'ac_cable_length_m' => 'nullable|numeric|min:0|max:500',
            'dc_cable_length_m' => 'nullable|numeric|min:0|max:500',
            'earthing_pit_feasible' => 'nullable|boolean',
            'wifi_available' => 'nullable|boolean',
            'net_metering_feasible' => 'nullable|boolean',
            'total_value' => 'nullable|numeric|min:0',
            'assigned_installer_id' => 'nullable|exists:users,id',
            'remarks' => 'nullable|string|max:1000',
        ]);

        if (!$request->hasFile('consumer_signature') && empty($validated['consumer_signature_base64'])) {
            return response()->json([
                'message' => 'Consumer signature (file or base64 pad capture) is mandatory.',
                'errors' => ['consumer_signature' => ['Consumer signature is required.']],
            ], 422);
        }

        $lat = isset($validated['latitude']) ? (float) $validated['latitude'] : ($lead->site_selfie_latitude ? (float) $lead->site_selfie_latitude : null);
        $lng = isset($validated['longitude']) ? (float) $validated['longitude'] : ($lead->site_selfie_longitude ? (float) $lead->site_selfie_longitude : null);

        $kycFiles = [];
        $docFields = [
            'electricity_bill' => $validated['electricity_consumer_number'] ?? null,
            'cancelled_cheque_1' => null,
            'cancelled_cheque_2' => null,
            'aadhaar_card' => $validated['aadhaar_number'] ?? null,
            'pan_card' => $validated['pan_number'] ?? null,
        ];

        foreach ($docFields as $field => $docNum) {
            $file = $request->file($field);
            $isImage = str_starts_with((string) $file->getMimeType(), 'image/');
            $stored = $isImage
                ? $this->media->storeCompressedImage($file, "leads/{$lead->id}/kyc/{$field}")
                : $this->media->storeRawFile($file, "leads/{$lead->id}/kyc/{$field}");

            $kycFiles[$field] = [
                'path' => $stored['path'],
                'size_kb' => $stored['size_kb'],
                'mime_type' => $isImage ? 'image/jpeg' : ($stored['mime_type'] ?? 'application/pdf'),
                'document_number' => $docNum,
            ];
        }

        if ($request->hasFile('consumer_signature')) {
            $sigStored = $this->media->storeRawFile($request->file('consumer_signature'), "leads/{$lead->id}/kyc/signature");
            $kycFiles['consumer_signature'] = [
                'path' => $sigStored['path'],
                'size_kb' => $sigStored['size_kb'],
                'mime_type' => $sigStored['mime_type'],
            ];
        } else {
            $rawSig = $validated['consumer_signature_base64'];
            if (str_contains($rawSig, ',')) {
                [, $rawSig] = explode(',', $rawSig, 2);
            }
            $binarySig = base64_decode($rawSig, true);
            if ($binarySig === false) {
                return response()->json(['message' => 'Invalid base64 signature data.'], 422);
            }
            $sigStored = $this->media->storeBinary($binarySig, "leads/{$lead->id}/kyc/signature/" . Str::uuid() . '.png');
            $kycFiles['consumer_signature'] = [
                'path' => $sigStored['path'],
                'size_kb' => $sigStored['size_kb'],
                'mime_type' => 'image/png',
            ];
        }

        $buildingStored = $this->media->storeCompressedImage(
            $request->file('building_photo'),
            "leads/{$lead->id}/site",
            $lat,
            $lng,
            "BUILDING PHOTO - {$lead->custom_id}"
        );
        $roofStored = $this->media->storeCompressedImage(
            $request->file('roof_photo'),
            "leads/{$lead->id}/site",
            $lat,
            $lng,
            "ROOF PHOTO - {$lead->custom_id}"
        );

        $sitePhotoPaths = [
            'building' => $buildingStored['path'],
            'roof' => $roofStored['path'],
        ];

        if ($request->hasFile('meter_photo')) {
            $meterStored = $this->media->storeCompressedImage(
                $request->file('meter_photo'),
                "leads/{$lead->id}/site",
                $lat,
                $lng,
                "METER PHOTO - {$lead->custom_id}"
            );
            $sitePhotoPaths['meter'] = $meterStored['path'];
        }

        $assessmentData = [
            'roof_type' => $validated['roof_type'],
            'roof_area_sqft' => $validated['roof_area_sqft'],
            'usable_area_sqft' => $validated['usable_area_sqft'] ?? $validated['roof_area_sqft'],
            'floors_count' => $validated['floors_count'] ?? 1,
            'structure_type' => $validated['structure_type'] ?? 'standard',
            'structure_height_ft' => $validated['structure_height_ft'] ?? null,
            'roof_orientation' => $validated['roof_orientation'] ?? 'south',
            'tilt_angle_deg' => $validated['tilt_angle_deg'] ?? 18,
            'shading_obstructions' => $validated['shading_obstructions'] ?? [],
            'shading_percentage' => $validated['shading_percentage'] ?? 0,
            'discom_name' => $validated['discom_name'],
            'consumer_account_number' => $validated['consumer_account_number'] ?? $validated['electricity_consumer_number'] ?? null,
            'sanctioned_load_kw' => $validated['sanctioned_load_kw'],
            'meter_phase' => $validated['meter_phase'],
            'monthly_avg_bill' => $validated['monthly_avg_bill'] ?? null,
            'monthly_avg_units' => $validated['monthly_avg_units'] ?? null,
            'inverter_location' => $validated['inverter_location'] ?? null,
            'ac_cable_length_m' => $validated['ac_cable_length_m'] ?? null,
            'dc_cable_length_m' => $validated['dc_cable_length_m'] ?? null,
            'earthing_pit_feasible' => $validated['earthing_pit_feasible'] ?? true,
            'wifi_available' => $validated['wifi_available'] ?? true,
            'net_metering_feasible' => $validated['net_metering_feasible'] ?? true,
            'latitude' => $lat,
            'longitude' => $lng,
            'remarks' => $validated['remarks'] ?? null,
        ];

        $project = $this->workflow->convertLeadToProject(
            $lead,
            $request->user(),
            $assessmentData,
            $kycFiles,
            $sitePhotoPaths,
            [
                'total_value' => $validated['total_value'] ?? null,
                'assigned_installer_id' => $validated['assigned_installer_id'] ?? null,
                'notes' => $validated['remarks'] ?? null,
            ]
        );

        return response()->json([
            'success' => true,
            'message' => "Project {$project->custom_id} created and pushed to Installation team.",
            'project' => $project,
        ], 201);
    }

    private function authorizeSalesExecLead($user, Lead $lead): void
    {
        if ($user->role === 'admin') {
            return;
        }

        if ($lead->assigned_sales_exec_id && (int) $lead->assigned_sales_exec_id !== (int) $user->id) {
            abort(403, 'This site visit is not assigned to you.');
        }
    }
}
