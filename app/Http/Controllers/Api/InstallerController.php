<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Resources\ProjectResource;
use App\Models\InventoryItem;
use App\Models\InventoryTransaction;
use App\Models\Project;
use App\Models\ProjectEquipmentSerial;
use App\Models\ProjectInstallerProof;
use App\Models\ProjectUpdate;
use App\Models\User;
use App\Services\AuditLogService;
use App\Services\FcmNotificationService;
use App\Services\ProjectWorkflowService;
use App\Services\R2MediaService;
use App\Support\DocumentFilenameHelper;
use App\Support\EditPermissions;
use App\Support\InventoryStockGuard;
use App\Support\ProjectInventorySummary;
use Illuminate\Database\QueryException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class InstallerController extends Controller
{
    public function __construct(
        private R2MediaService $r2,
        private ProjectWorkflowService $workflow,
        private FcmNotificationService $fcm
    ) {}

    /**
     * GET /api/installer/projects
     */
    public function assignedProjects(Request $request)
    {
        $user = $request->user();
        $tab = $request->input('tab', 'active');
        $query = Project::select([
            'id', 'project_code', 'lead_id', 'installer_id',
            'current_stage', 'active_team', 'status',
            'wiring_video_r2_url', 'wiring_video_lat', 'wiring_video_lng', 'wiring_video_captured_at',
            'wiring_video_watermark_text',
            'created_at', 'updated_at',
        ])->with([
            'lead:id,reference_no,consumer_name,phone,ca_number,address,city,state,pincode,whatsapp_location_link,capacity_kw,payment_mode',
            'siteAssessmentForm:id,lead_id,project_id,ca_number',
            'installerProofs:id,project_id,proof_code',
        ])->withCount('equipmentSerials')->latest();

        if (!$user->isAdmin()) {
            $query->where('installer_id', $user->id);
        }

        if ($request->filled('current_stage')) {
            $query->where('current_stage', $request->current_stage);
        } elseif ($tab === 'active') {
            $query->where('current_stage', 'installers_onsite');
        } elseif ($tab === 'forwarded') {
            $query->where('current_stage', '!=', 'installers_onsite');
        }

        if ($request->filled('status')) {
            $statusVal = trim((string) $request->input('status'));
            if (in_array($statusVal, Project::STATUSES, true)) {
                $query->where('status', $statusVal);
            } elseif (in_array($statusVal, Project::STAGES, true)) {
                $query->where('current_stage', $statusVal);
            }
        }

        $query->filterByQueueParams($request);

        $projects = $query->paginate($this->resolvePerPage($request))->withQueryString();
        $projects->getCollection()->transform(function (Project $project) use ($request) {
            $project->setAttribute('uploaded_proofs_count', $project->uploadedProofsCount());
            $project->setAttribute('total_required_proofs_count', $project->totalRequiredProofsCount());
            $project->setAttribute('proof_progress_percent', $project->proofProgressPercent());
            $project->setAttribute('missing_proof_codes', $project->missingProofCodes());
            $project->setAttribute('all_proofs_uploaded', $project->allMandatoryProofsUploaded());
            $project->setAttribute('has_wiring_video', $project->hasWiringVideo());
            return (new ProjectResource($project))->toArray($request);
        });

        return $this->apiSuccess([
            'projects' => $projects,
        ], 'Assigned installation projects fetched.');
    }

    /**
     * GET /api/installer/projects/{id}
     */
    public function showProject(Request $request, int $id)
    {
        $project = Project::with([
            'lead',
            'siteAssessmentForm',
            'equipmentSerials.inventoryItem:id,sku,item_name,category,available_quantity',
            'installerProofs',
            'installerChecklistVerifier:id,custom_id,name',
        ])->findOrFail($id);

        $this->authorizeInstallerProject($request->user(), $project);

        $uploadedByCode = $project->installerProofs->keyBy('proof_code');
        $proofChecklist = collect(ProjectInstallerProof::PROOF_DEFINITIONS)->map(function ($labels, $code) use ($uploadedByCode) {
            $record = $uploadedByCode->get($code);
            if ($record && !empty($record->photo_r2_url)) {
                $record->photo_r2_url = $this->r2->getSignedUrl($record->photo_r2_url);
            }
            return [
                'proof_code' => $code,
                'label_en' => $labels['en'],
                'label_hi' => $labels['hi'],
                'uploaded' => $record !== null,
                'proof' => $record,
            ];
        })->values();

        $projectPayload = (new ProjectResource($project))->toArray($request);
        if (!empty($projectPayload['equipment_serials']) && is_array($projectPayload['equipment_serials'])) {
            foreach ($projectPayload['equipment_serials'] as &$serialRow) {
                if (!empty($serialRow['equipment_photo_r2_url'])) {
                    $serialRow['equipment_photo_r2_url'] = $this->r2->getSignedUrl((string) $serialRow['equipment_photo_r2_url']);
                }
            }
            unset($serialRow);
        }

        $inventorySummary = $this->buildInventoryQuantitiesSummary($project->id);

        return $this->apiSuccess([
            'project' => $projectPayload,
            'proof_checklist' => $proofChecklist,
            'uploaded_proofs_count' => $project->uploadedProofsCount(),
            'total_required_proofs_count' => $project->totalRequiredProofsCount(),
            'proof_progress_percent' => $project->proofProgressPercent(),
            'missing_proof_codes' => $project->missingProofCodes(),
            'all_proofs_uploaded' => $project->allMandatoryProofsUploaded(),
            'has_wiring_video' => $project->hasWiringVideo(),
            'wiring_video_r2_url' => $projectPayload['wiring_video_r2_url'] ?? null,
            'wiring_video_download_url' => $projectPayload['wiring_video_download_url'] ?? null,
            'wiring_video_lat' => $project->wiring_video_lat !== null ? (float) $project->wiring_video_lat : null,
            'wiring_video_lng' => $project->wiring_video_lng !== null ? (float) $project->wiring_video_lng : null,
            'wiring_video_location_map_url' => $projectPayload['wiring_video_location_map_url'] ?? null,
            'wiring_video_captured_at' => optional($project->wiring_video_captured_at)->toIso8601String(),
            'wiring_video_watermark_text' => $project->wiring_video_watermark_text,
            'final_checklist_items' => ProjectInstallerProof::FINAL_CHECKLIST_ITEMS,
            'installer_checklist' => $project->installerChecklistSummary(),
            'inventory_quantities_taken' => $inventorySummary['items'],
            'solar_panel_quantity_taken' => $inventorySummary['solar_panel_quantity_taken'],
            'solar_inverter_quantity_taken' => $inventorySummary['solar_inverter_quantity_taken'],
            'data_logger_quantity_taken' => $inventorySummary['data_logger_quantity_taken'],
            'edit_permissions' => EditPermissions::forProject($request->user(), $project),
        ], 'Project work order fetched.');
    }

    /**
     * POST /api/installer/projects/{id}/unavailable
     * Installer declines / marks themselves unavailable for an assigned installation,
     * routing the project back to Manager Review for reassignment.
     */
    public function markUnavailable(Request $request, int $id)
    {
        $project = Project::with('lead')->findOrFail($id);
        $user = $request->user();
        $this->authorizeInstallerProject($user, $project);

        if ($project->current_stage !== 'installers_onsite') {
            return $this->apiError("Project in '{$project->current_stage}' cannot be marked unavailable by Installer.", 422);
        }

        $validated = $request->validate([
            'reason' => 'nullable|string|max:500',
            'remarks' => 'nullable|string|max:500',
        ]);
        $reasonText = trim((string) ($validated['reason'] ?? $validated['remarks'] ?? ''));

        $updated = DB::transaction(function () use ($project, $user, $reasonText) {
            $locked = Project::with('lead')->where('id', $project->id)->lockForUpdate()->firstOrFail();

            $locked->update([
                'installer_id' => null,
                'current_stage' => 'manager_review',
                'active_team' => 'manager',
                'status' => 'upcoming',
            ]);

            if ($locked->lead) {
                $locked->lead->update([
                    'current_stage' => 'manager_review',
                    'active_team' => 'manager',
                ]);
            }

            $detail = $reasonText !== '' ? " Reason: {$reasonText}" : '';
            ProjectUpdate::create([
                'project_id' => $locked->id,
                'user_id' => $user->id,
                'update_text' => "Installer {$user->name} marked unavailable. Returned to Manager Review for installer reassignment.{$detail}",
                'update_type' => 'installer_unavailable',
                'from_status' => 'installers_onsite',
                'to_status' => 'manager_review',
                'metadata' => [
                    'reason' => $reasonText !== '' ? $reasonText : null,
                    'installer_id' => $user->id,
                    'installer_name' => $user->name,
                ],
            ]);

            AuditLogService::record($user, 'INSTALLER_MARKED_UNAVAILABLE', 'projects', $locked->id, [
                'project_code' => $locked->project_code,
                'installer_id' => $user->id,
                'reason' => $reasonText ?: null,
            ]);

            return $locked->fresh(['lead', 'manager:id,custom_id,name']);
        });

        $title = 'Installer Unavailable — Reassignment Needed';
        $body = "Installer {$user->name} marked Project {$updated->project_code} as Unavailable."
            . ($reasonText !== '' ? " Reason: {$reasonText}" : '')
            . ' Please reassign another available Installer.';
        $payload = [
            'project_id' => $updated->id,
            'project_code' => $updated->project_code,
            'type' => 'manager_review',
            'reason' => $reasonText ?: null,
        ];

        if ($updated->manager_id && ($manager = User::find($updated->manager_id))) {
            $this->fcm->notifyUser($manager, $title, $body, $payload);
        } else {
            $this->fcm->notifySubRole('manager', $title, $body, $payload);
        }
        $this->fcm->notifyAdminsAndSuperAdmins($title, $body, $payload);

        InventoryStockGuard::flushAdminKpiCache();

        return $this->apiSuccess([
            'project' => (new ProjectResource($updated))->toArray($request),
            'reason' => $reasonText !== '' ? $reasonText : null,
        ], "Project {$updated->project_code} returned to Manager Review for installer reassignment.");
    }

    /**
     * POST /api/installer/projects/{id}/serials
     * Dedicated 3-option on-site serial scanner endpoint (solar_panel / solar_inverter / data_logger).
     * Never double-deducts warehouse stock because inventory quantities are depleted by Manager.
     */
    public function storeSerials(Request $request, int $id)
    {
        $project = Project::with('lead')->findOrFail($id);
        $this->authorizeInstallerProject($request->user(), $project);

        if ($request->has('serials')) {
            return $this->storeBatchSerializedEquipment($request, $project);
        }

        if ($request->has('serial_number') && is_string($request->input('serial_number'))) {
            $request->merge(['serial_number' => strtoupper(trim($request->input('serial_number')))]);
        }

        $validated = $request->validate([
            'equipment_type' => ['required', Rule::in(ProjectEquipmentSerial::SERIALIZED_EQUIPMENT_TYPES)],
            'serial_number' => 'required|string|max:120|unique:project_equipment_serials,serial_number',
            'panel_capacity_wp' => 'nullable|integer|min:1|max:5000',
            'make_and_type' => 'nullable|string|max:150',
            'inventory_item_id' => 'nullable|integer|exists:inventory_items,id',
            'quantity_used' => 'nullable|integer|min:1|max:10000',
            'latitude' => 'nullable|numeric|between:-90,90',
            'longitude' => 'nullable|numeric|between:-180,180',
        ]);

        $type = $validated['equipment_type'];
        $serialNormalized = strtoupper(trim($validated['serial_number']));
        $lat = isset($validated['latitude']) && $validated['latitude'] !== '' ? (float) $validated['latitude'] : 0.0;
        $lng = isset($validated['longitude']) && $validated['longitude'] !== '' ? (float) $validated['longitude'] : 0.0;
        $mapUrl = ($lat || $lng) ? $this->r2->buildGoogleMapsUrl($lat, $lng) : null;
        $user = $request->user();

        try {
            $created = DB::transaction(function () use ($project, $validated, $type, $serialNormalized, $lat, $lng, $mapUrl, $user) {
                $lockedProject = Project::where('id', $project->id)->lockForUpdate()->firstOrFail();

                $resolvedItem = $this->resolveInventoryItemForSerializedType(
                    $lockedProject->id,
                    $type,
                    isset($validated['inventory_item_id']) ? (int) $validated['inventory_item_id'] : null
                );

                $panelCapacity = $validated['panel_capacity_wp']
                    ?? ($type === 'solar_panel' ? ($resolvedItem->panel_capacity_wp ?? $project->lead?->panel_capacity_wp) : null);

                $serial = new ProjectEquipmentSerial([
                    'project_id' => $lockedProject->id,
                    'inventory_item_id' => $resolvedItem->id,
                    'installer_id' => $user->id,
                    'equipment_type' => $type,
                    'panel_capacity_wp' => $panelCapacity,
                    'make_and_type' => $validated['make_and_type'] ?? $resolvedItem->make_model,
                    'serial_number' => $serialNormalized,
                    'quantity_used' => (int) ($validated['quantity_used'] ?? 1),
                    'equipment_photo_r2_url' => '',
                    'latitude' => $lat,
                    'longitude' => $lng,
                    'location_map_url' => $mapUrl,
                    'stamped_at' => now(),
                    'scanned_at' => now(),
                ]);
                $serial->skipInventoryDeduction = true;
                $serial->save();

                if ($lockedProject->status === 'upcoming') {
                    $lockedProject->update([
                        'status' => 'undergoing',
                        'installation_started_at' => $lockedProject->installation_started_at ?? now(),
                    ]);
                }

                ProjectUpdate::create([
                    'project_id' => $lockedProject->id,
                    'user_id' => $user->id,
                    'update_text' => "Installer scanned {$type} serial '{$serialNormalized}'.",
                    'update_type' => 'equipment_serial_logged',
                ]);

                return $serial->fresh('inventoryItem:id,sku,item_name,category,panel_capacity_wp,make_model,unit');
            });
        } catch (QueryException $e) {
            $sqlState = (string) ($e->errorInfo[0] ?? $e->getCode());
            if (in_array($sqlState, ['23000', '23505'], true) || stripos($e->getMessage(), 'UNIQUE') !== false) {
                return $this->apiError("Serial number '{$serialNormalized}' is already logged.", 422, [
                    'errors' => ['serial_number' => ['Serial number already logged.']],
                ]);
            }
            throw $e;
        }

        $allSerials = ProjectEquipmentSerial::with('inventoryItem:id,sku,item_name,category,panel_capacity_wp,make_model,unit')
            ->where('project_id', $project->id)
            ->latest('scanned_at')
            ->get();

        return $this->apiSuccess([
            'equipment_serial' => $created,
            'equipment_serials' => $allSerials,
            'panel_serials' => $allSerials->where('equipment_type', 'solar_panel')->values(),
            'inverter_serials' => $allSerials->where('equipment_type', 'solar_inverter')->values(),
            'data_logger_serials' => $allSerials->where('equipment_type', 'data_logger')->values(),
        ], "Serial '{$serialNormalized}' saved cleanly.", 201);
    }

    private function resolveInventoryItemForSerializedType(int $projectId, string $equipmentType, ?int $explicitId = null): InventoryItem
    {
        if ($explicitId !== null) {
            return InventoryItem::findOrFail($explicitId);
        }

        $batchSummary = $this->buildInventoryQuantitiesSummary($projectId);
        foreach ($batchSummary['items'] as $takenRow) {
            if (($takenRow['category'] ?? '') === $equipmentType && !empty($takenRow['inventory_item_id'])) {
                $found = InventoryItem::find((int) $takenRow['inventory_item_id']);
                if ($found) {
                    return $found;
                }
            }
        }

        $fallback = InventoryItem::where('category', $equipmentType)->orderBy('id')->first();
        if ($fallback) {
            return $fallback;
        }

        throw ValidationException::withMessages([
            'equipment_type' => "No warehouse SKU configured for equipment type '{$equipmentType}'.",
        ]);
    }

    /**
     * POST /api/installer/projects/{id}/equipment-serials
     * Supports both:
     * 1) Split 3-item barcode batch (`serials: [...]` for solar_panel, solar_inverter, data_logger) without double-deducting inventory.
     * 2) Single-item serial logging (deducts stock unless already covered by Part 1 batch quantities or skip_inventory_deduction=true).
     */
    public function storeEquipmentSerials(Request $request, int $id)
    {
        $project = Project::with('lead')->findOrFail($id);
        $this->authorizeInstallerProject($request->user(), $project);

        if ($request->has('serials')) {
            return $this->storeBatchSerializedEquipment($request, $project);
        }

        if ($request->has('serial_number') && is_string($request->input('serial_number'))) {
            $request->merge(['serial_number' => strtoupper(trim($request->input('serial_number')))]);
        }

        $validated = $request->validate([
            'inventory_item_id' => 'required|exists:inventory_items,id',
            'equipment_type' => ['required', Rule::in(ProjectEquipmentSerial::EQUIPMENT_TYPES)],
            'panel_capacity_wp' => 'nullable|integer|min:1',
            'make_and_type' => 'nullable|string|max:150',
            'serial_number' => 'required|string|max:120|unique:project_equipment_serials,serial_number',
            'quantity_used' => 'nullable|integer|min:1|max:10000',
            'equipment_photo' => 'nullable|image|mimes:jpeg,jpg,png,webp|max:25600',
            'skip_inventory_deduction' => 'nullable|boolean',
            'latitude' => 'nullable|numeric|between:-90,90',
            'longitude' => 'nullable|numeric|between:-180,180',
            'captured_at' => 'nullable|date',
            'captured_at_formatted' => 'nullable|string|max:120',
        ]);

        $qty = (int) ($validated['quantity_used'] ?? 1);
        $itemId = (int) $validated['inventory_item_id'];
        $batchTaken = ProjectInventorySummary::netBatchTakenForItem($project->id, $itemId);
        $alreadySerialQty = (int) ProjectEquipmentSerial::where('project_id', $project->id)
            ->where('inventory_item_id', $itemId)
            ->sum('quantity_used');
        $skipDeduction = $request->boolean('skip_inventory_deduction')
            || ($batchTaken > 0 && ($alreadySerialQty + $qty) <= $batchTaken);

        if (!$skipDeduction) {
            $preCheckItem = InventoryItem::findOrFail($itemId);
            InventoryStockGuard::assertSufficient($preCheckItem, $qty);
        }

        $lat = isset($validated['latitude']) && $validated['latitude'] !== '' ? (float) $validated['latitude'] : 0.0;
        $lng = isset($validated['longitude']) && $validated['longitude'] !== '' ? (float) $validated['longitude'] : 0.0;
        $serialNormalized = strtoupper(trim($validated['serial_number']));

        $serialFilename = DocumentFilenameHelper::labeledDocument(
            'Equipment_Serial_' . DocumentFilenameHelper::sanitizeSegment($validated['equipment_type'] ?? 'Unit', 'Unit'),
            $project->project_code,
            'jpg'
        );

        $storedPhoto = $request->hasFile('equipment_photo')
            ? $this->r2->stampAndUpload(
                $request->file('equipment_photo'),
                "projects/{$project->id}/equipment",
                $lat,
                $lng,
                $validated['captured_at'] ?? null,
                null,
                $project->lead,
                $validated['captured_at_formatted'] ?? null,
                $serialFilename
            )
            : [
                'url' => '',
                'path' => null,
                'location_map_url' => ($lat || $lng) ? $this->r2->buildGoogleMapsUrl($lat, $lng) : null,
                'stamped_at' => now(),
                'stamp_text' => null,
            ];

        try {
            $serial = DB::transaction(function () use ($project, $validated, $serialNormalized, $storedPhoto, $lat, $lng, $request, $qty, $itemId, $skipDeduction) {
                $lockedProject = Project::where('id', $project->id)->lockForUpdate()->firstOrFail();
                $lockedItem = InventoryItem::where('id', $itemId)->lockForUpdate()->firstOrFail();
                if (!$skipDeduction) {
                    InventoryStockGuard::assertSufficient($lockedItem, $qty);
                }

                // ProjectEquipmentSerialObserver::created handles atomic lockForUpdate() stock deduction when skipInventoryDeduction is false
                $created = new ProjectEquipmentSerial([
                    'project_id' => $lockedProject->id,
                    'inventory_item_id' => $itemId,
                    'installer_id' => $request->user()->id,
                    'equipment_type' => $validated['equipment_type'],
                    'panel_capacity_wp' => $validated['panel_capacity_wp'] ?? null,
                    'make_and_type' => $validated['make_and_type'] ?? null,
                    'serial_number' => $serialNormalized,
                    'quantity_used' => $qty,
                    'equipment_photo_r2_url' => $storedPhoto['path'],
                    'latitude' => $lat,
                    'longitude' => $lng,
                    'location_map_url' => $storedPhoto['location_map_url'],
                    'stamped_at' => $storedPhoto['stamped_at'],
                    'scanned_at' => now(),
                ]);
                $created->skipInventoryDeduction = $skipDeduction;
                $created->save();

                if ($lockedProject->status === 'upcoming') {
                    $lockedProject->update([
                        'status' => 'undergoing',
                        'installation_started_at' => $lockedProject->installation_started_at ?? now(),
                    ]);
                }

                ProjectUpdate::create([
                    'project_id' => $lockedProject->id,
                    'user_id' => $request->user()->id,
                    'update_text' => "Installer logged {$validated['equipment_type']} serial '{$serialNormalized}' (Qty: {$created->quantity_used}).",
                    'update_type' => 'equipment_serial_logged',
                ]);

                return $created->fresh('inventoryItem');
            });
        } catch (QueryException $e) {
            if (!empty($storedPhoto['path'])) {
                $this->r2->delete($storedPhoto['path']);
            }
            $sqlState = (string) ($e->errorInfo[0] ?? $e->getCode());
            if (in_array($sqlState, ['23000', '23505'], true) || stripos($e->getMessage(), 'UNIQUE') !== false) {
                return $this->apiError("Serial number '{$serialNormalized}' is already logged.", 422, [
                    'errors' => ['serial_number' => ['Serial number already logged.']],
                ]);
            }
            throw $e;
        } catch (\Throwable $e) {
            if (!empty($storedPhoto['path'])) {
                $this->r2->delete($storedPhoto['path']);
            }
            throw $e;
        }

        InventoryStockGuard::flushAdminKpiCache();

        $signedPhotoUrl = $this->r2->getSignedUrl($storedPhoto['path']);
        $serialPayload = $serial->toArray();
        $serialPayload['equipment_photo_r2_url'] = $signedPhotoUrl;

        return $this->apiSuccess([
            'equipment_serial' => $serialPayload,
            'equipment_photo_r2_url' => $signedPhotoUrl,
            'location_map_url' => $storedPhoto['location_map_url'],
            'stamped_at' => $storedPhoto['stamped_at'],
            'stamp_text' => $storedPhoto['stamp_text'],
            'inventory_balance_after' => $serial->inventoryItem?->available_quantity,
        ], $skipDeduction
            ? "Equipment serial '{$serial->serial_number}' saved (inventory already accounted in quantities form)."
            : "Equipment serial '{$serial->serial_number}' logged and warehouse stock deducted.", 201);
    }

    private function storeBatchSerializedEquipment(Request $request, Project $project)
    {
        $rawSerials = $request->input('serials');
        if (is_array($rawSerials)) {
            $normalized = array_map(function ($entry) {
                if (is_array($entry) && isset($entry['serial_number']) && is_string($entry['serial_number'])) {
                    $entry['serial_number'] = strtoupper(trim($entry['serial_number']));
                }
                return $entry;
            }, $rawSerials);
            $request->merge(['serials' => $normalized]);
        }

        $validated = $request->validate([
            'serials' => 'required|array|min:1|max:500',
            'serials.*.equipment_type' => ['required', Rule::in(ProjectEquipmentSerial::SERIALIZED_EQUIPMENT_TYPES)],
            'serials.*.inventory_item_id' => 'nullable|integer|exists:inventory_items,id',
            'serials.*.serial_number' => 'required|string|max:120|distinct|unique:project_equipment_serials,serial_number',
            'serials.*.panel_capacity_wp' => 'nullable|integer|min:1',
            'serials.*.make_and_type' => 'nullable|string|max:150',
            'serials.*.quantity_used' => 'nullable|integer|min:1|max:10000',
            'latitude' => 'nullable|numeric|between:-90,90',
            'longitude' => 'nullable|numeric|between:-180,180',
        ], [], [
            'serials.*.serial_number' => 'serial number',
            'serials.*.equipment_type' => 'equipment type',
        ]);

        $lat = isset($validated['latitude']) && $validated['latitude'] !== '' ? (float) $validated['latitude'] : 0.0;
        $lng = isset($validated['longitude']) && $validated['longitude'] !== '' ? (float) $validated['longitude'] : 0.0;
        $mapUrl = ($lat || $lng) ? $this->r2->buildGoogleMapsUrl($lat, $lng) : null;
        $user = $request->user();

        try {
            $savedSerials = DB::transaction(function () use ($project, $validated, $lat, $lng, $mapUrl, $user) {
                $lockedProject = Project::where('id', $project->id)->lockForUpdate()->firstOrFail();

                $batchSummary = $this->buildInventoryQuantitiesSummary($lockedProject->id);
                $takenByCategory = [];
                foreach ($batchSummary['items'] as $takenRow) {
                    $cat = $takenRow['category'] ?? '';
                    if ($cat !== '' && !isset($takenByCategory[$cat])) {
                        $takenByCategory[$cat] = (int) $takenRow['inventory_item_id'];
                    }
                }

                $itemIdsToLoad = [];
                foreach ($validated['serials'] as $entry) {
                    if (!empty($entry['inventory_item_id'])) {
                        $itemIdsToLoad[] = (int) $entry['inventory_item_id'];
                    }
                }
                foreach ($takenByCategory as $idFromBatch) {
                    $itemIdsToLoad[] = $idFromBatch;
                }
                $itemsById = InventoryItem::whereIn('id', array_values(array_unique($itemIdsToLoad)))
                    ->get()
                    ->keyBy('id');

                $fallbackByCategory = InventoryItem::whereIn('category', ProjectEquipmentSerial::SERIALIZED_EQUIPMENT_TYPES)
                    ->orderBy('id')
                    ->get()
                    ->groupBy('category')
                    ->map(fn ($group) => $group->first());

                $createdList = [];
                $typeCounts = [];

                foreach ($validated['serials'] as $idx => $entry) {
                    $type = $entry['equipment_type'];
                    $resolvedId = !empty($entry['inventory_item_id'])
                        ? (int) $entry['inventory_item_id']
                        : ($takenByCategory[$type] ?? $fallbackByCategory->get($type)?->id);

                    $resolvedItem = $resolvedId ? ($itemsById->get($resolvedId) ?? InventoryItem::find($resolvedId)) : null;
                    if (!$resolvedItem) {
                        throw ValidationException::withMessages([
                            "serials.{$idx}.inventory_item_id" => "No warehouse SKU found for equipment type '{$type}'.",
                        ]);
                    }

                    $serialNormalized = strtoupper(trim($entry['serial_number']));
                    $qty = (int) ($entry['quantity_used'] ?? 1);

                    $serial = new ProjectEquipmentSerial([
                        'project_id' => $lockedProject->id,
                        'inventory_item_id' => $resolvedItem->id,
                        'installer_id' => $user->id,
                        'equipment_type' => $type,
                        'panel_capacity_wp' => $entry['panel_capacity_wp'] ?? $resolvedItem->panel_capacity_wp,
                        'make_and_type' => $entry['make_and_type'] ?? $resolvedItem->make_model,
                        'serial_number' => $serialNormalized,
                        'quantity_used' => $qty,
                        'equipment_photo_r2_url' => '',
                        'latitude' => $lat,
                        'longitude' => $lng,
                        'location_map_url' => $mapUrl,
                        'stamped_at' => now(),
                        'scanned_at' => now(),
                    ]);
                    $serial->skipInventoryDeduction = true;
                    $serial->save();

                    $createdList[] = $serial->fresh('inventoryItem');
                    $typeCounts[$type] = ($typeCounts[$type] ?? 0) + 1;
                }

                if ($lockedProject->status === 'upcoming') {
                    $lockedProject->update([
                        'status' => 'undergoing',
                        'installation_started_at' => $lockedProject->installation_started_at ?? now(),
                    ]);
                }

                $countSummary = collect($typeCounts)
                    ->map(fn ($count, $type) => "{$type}: {$count}")
                    ->implode(', ');

                ProjectUpdate::create([
                    'project_id' => $lockedProject->id,
                    'user_id' => $user->id,
                    'update_text' => "Installer scanned equipment barcodes ({$countSummary}).",
                    'update_type' => 'equipment_serial_logged',
                ]);

                return $createdList;
            });
        } catch (QueryException $e) {
            $sqlState = (string) ($e->errorInfo[0] ?? $e->getCode());
            if (in_array($sqlState, ['23000', '23505'], true) || stripos($e->getMessage(), 'UNIQUE') !== false) {
                return $this->apiError('One or more serial numbers are already logged.', 422, [
                    'errors' => ['serials' => ['Duplicate serial number detected in database.']],
                ]);
            }
            throw $e;
        }

        InventoryStockGuard::flushAdminKpiCache();

        return $this->apiSuccess([
            'equipment_serials' => $savedSerials,
            'count' => count($savedSerials),
        ], count($savedSerials) . ' equipment barcode serial(s) saved.', 201);
    }

    private function buildInventoryQuantitiesSummary(int $projectId): array
    {
        return ProjectInventorySummary::summarize($projectId);
    }

    /**
     * POST /api/installer/projects/{id}/proofs/{proofCode}
     * Upload any of the 21 geotagged GPS Map Camera photos (incl. state & central security cheques).
     * Unlocks explicit handover button ("Submit & Forward to Documentation Team") once 21/21 are uploaded.
     */
    public function uploadProof(Request $request, int $id, string $proofCode)
    {
        $project = Project::with('lead')->findOrFail($id);
        $this->authorizeInstallerProject($request->user(), $project);

        if (!in_array($proofCode, ProjectInstallerProof::PROOF_CODES, true)) {
            return $this->apiError("Invalid proof code '{$proofCode}'.", 422);
        }

        $validated = $request->validate([
            'photo' => 'required|image|mimes:jpeg,jpg,png,webp|max:25600',
            'latitude' => 'nullable|numeric|between:-90,90',
            'longitude' => 'nullable|numeric|between:-180,180',
            'captured_at' => 'nullable|date',
            'captured_at_formatted' => 'nullable|string|max:120',
            'remarks' => 'nullable|string|max:500',
        ]);

        $lat = isset($validated['latitude']) && $validated['latitude'] !== '' ? (float) $validated['latitude'] : 0.0;
        $lng = isset($validated['longitude']) && $validated['longitude'] !== '' ? (float) $validated['longitude'] : 0.0;

        $proofFilename = DocumentFilenameHelper::installerProof($proofCode, $project->project_code, 'jpg');

        $stored = $this->r2->stampAndUpload(
            $request->file('photo'),
            "projects/{$project->id}/proofs/{$proofCode}",
            $lat,
            $lng,
            $validated['captured_at'] ?? null,
            null,
            $project->lead,
            $validated['captured_at_formatted'] ?? null,
            $proofFilename
        );

        $proof = DB::transaction(function () use ($project, $proofCode, $stored, $lat, $lng, $validated, $request) {
            $lockedProject = Project::where('id', $project->id)->lockForUpdate()->firstOrFail();

            $proof = ProjectInstallerProof::updateOrCreate(
                ['project_id' => $lockedProject->id, 'proof_code' => $proofCode],
                [
                    'installer_id' => $request->user()->id,
                    'photo_r2_url' => $stored['path'],
                    'latitude' => $lat,
                    'longitude' => $lng,
                    'location_map_url' => $stored['location_map_url'],
                    'stamped_at' => $stored['stamped_at'],
                    'captured_at' => $stored['stamped_at'],
                    'remarks' => $validated['remarks'] ?? null,
                ]
            );

            if ($lockedProject->status === 'upcoming') {
                $lockedProject->update([
                    'status' => 'undergoing',
                    'installation_started_at' => $lockedProject->installation_started_at ?? now(),
                ]);
            }

            ProjectUpdate::create([
                'project_id' => $lockedProject->id,
                'user_id' => $request->user()->id,
                'update_text' => "Installer uploaded geotagged proof '{$proofCode}' ({$lockedProject->proofProgressPercent()}% proofs completed).",
                'update_type' => 'installer_proof_uploaded',
            ]);

            AuditLogService::record($request->user(), 'UPLOADED_INSTALLER_PROOF', 'project_installer_proofs', $proof->id, [
                'project_id' => $lockedProject->id,
                'proof_code' => $proofCode,
                'photo_r2_key' => $stored['path'],
            ]);

            return $proof;
        });

        $freshProject = $project->fresh('installerProofs');
        $uploadedCount = $freshProject->uploadedProofsCount();
        $totalRequired = $freshProject->totalRequiredProofsCount();
        $allUploaded = $freshProject->allMandatoryProofsUploaded();

        Cache::forget('ztrack:admin:overview:v1');

        $signedProofUrl = $this->r2->getSignedUrl($stored['path']);
        $proofPayload = $proof->toArray();
        $proofPayload['photo_r2_url'] = $signedPhoto = $signedProofUrl;

        return $this->apiSuccess([
            'proof' => $proofPayload,
            'photo_r2_url' => $signedPhoto,
            'location_map_url' => $stored['location_map_url'],
            'stamped_at' => $stored['stamped_at'],
            'stamp_text' => $stored['stamp_text'],
            'size_kb' => $stored['size_kb'],
            'uploaded_proofs_count' => $uploadedCount,
            'total_required_proofs_count' => $totalRequired,
            'proof_progress_percent' => $freshProject->proofProgressPercent(),
            'missing_proof_codes' => $freshProject->missingProofCodes(),
            'all_proofs_uploaded' => $allUploaded,
            'auto_advanced_to_documentation' => false,
            'project' => (new ProjectResource($freshProject))->toArray($request),
        ], $allUploaded
            ? "Proof '{$proofCode}' uploaded ({$uploadedCount}/{$totalRequired}). All mandatory photos complete — ready to Submit & Forward to Documentation Team!"
            : "Proof '{$proofCode}' uploaded with GPS timestamp bar ({$uploadedCount}/{$totalRequired}).");
    }

    /**
     * POST /api/installer/projects/{id}/wiring-video
     * Upload mandatory 60-second Wiring Connection Video (.mp4/.mov up to 35MB) to Cloudflare R2
     * along with device GPS coordinates and shutter capture timestamp.
     */
    public function uploadWiringVideo(Request $request, int $id)
    {
        $project = Project::with('lead')->findOrFail($id);
        $this->authorizeInstallerProject($request->user(), $project);

        if (!feature('wiring_video_upload')) {
            return $this->apiError('Wiring connection video uploads are temporarily disabled by the administrator.', 403);
        }

        if ($project->current_stage !== 'installers_onsite' && !$request->user()->isAdmin()) {
            return $this->apiError(
                "Wiring connection video can only be uploaded while project is in 'installers_onsite' stage.",
                422
            );
        }

        $validated = $request->validate([
            'video' => 'required|file|mimes:mp4,mov|max:35840',
            'latitude' => 'nullable|numeric|between:-90,90',
            'longitude' => 'nullable|numeric|between:-180,180',
            'captured_at' => 'nullable|date',
            'captured_at_formatted' => 'nullable|string|max:120',
            'remarks' => 'nullable|string|max:500',
        ], [
            'video.required' => 'Please capture the Wiring Connection Video before uploading.',
            'video.mimes' => 'Wiring connection video must be an .mp4 or .mov video file.',
            'video.max' => 'Wiring connection video exceeds the 35 MB upload limit.',
        ]);

        $videoFile = $request->file('video');
        $ext = strtolower($videoFile->getClientOriginalExtension() ?: $videoFile->guessExtension() ?: 'mp4');
        if (!in_array($ext, ['mp4', 'mov'], true)) {
            $ext = 'mp4';
        }
        $cleanFilename = DocumentFilenameHelper::labeledDocument('Wiring_Video', $project->project_code, $ext);
        $exactPath = "projects/{$project->id}/videos/" . Str::random(8) . "/{$cleanFilename}";

        $lat = isset($validated['latitude']) && $validated['latitude'] !== '' ? (float) $validated['latitude'] : null;
        $lng = isset($validated['longitude']) && $validated['longitude'] !== '' ? (float) $validated['longitude'] : null;
        $capturedAt = !empty($validated['captured_at'])
            ? \Carbon\Carbon::parse($validated['captured_at'])
            : now();

        $stored = $this->r2->watermarkAndUploadWiringVideo(
            $videoFile,
            "projects/{$project->id}/videos",
            $lat,
            $lng,
            $validated['captured_at'] ?? null,
            $validated['captured_at_formatted'] ?? null,
            $exactPath,
            $cleanFilename
        );

        $previousVideoUrl = $project->wiring_video_r2_url;

        $freshProject = DB::transaction(function () use ($project, $stored, $lat, $lng, $capturedAt, $request, $validated) {
            /** @var Project $lockedProject */
            $lockedProject = Project::where('id', $project->id)->lockForUpdate()->firstOrFail();

            $updatePayload = [
                'wiring_video_r2_url' => $stored['path'],
                'wiring_video_lat' => $lat,
                'wiring_video_lng' => $lng,
                'wiring_video_captured_at' => $capturedAt,
                'wiring_video_watermark_text' => $stored['watermark_text'] ?? null,
            ];

            if ($lockedProject->status === 'upcoming') {
                $updatePayload['status'] = 'undergoing';
                $updatePayload['installation_started_at'] = $lockedProject->installation_started_at ?? now();
            }

            $lockedProject->update($updatePayload);

            $remarksText = !empty($validated['remarks']) ? ' (' . trim((string) $validated['remarks']) . ')' : '';
            ProjectUpdate::create([
                'project_id' => $lockedProject->id,
                'user_id' => $request->user()->id,
                'update_text' => "Installer uploaded 60-second Wiring Connection Video ({$stored['size_kb']} KB).{$remarksText}",
                'update_type' => 'installer_wiring_video_uploaded',
            ]);

            AuditLogService::record($request->user(), 'UPLOADED_INSTALLER_WIRING_VIDEO', 'projects', $lockedProject->id, [
                'wiring_video_r2_url' => $stored['url'],
                'wiring_video_lat' => $lat,
                'wiring_video_lng' => $lng,
                'wiring_video_captured_at' => $capturedAt->toIso8601String(),
                'wiring_video_watermark_text' => $stored['watermark_text'] ?? null,
                'watermark_applied' => $stored['watermark_applied'] ?? false,
                'size_kb' => $stored['size_kb'],
            ]);

            return $lockedProject->fresh('installerProofs');
        });

        if (!empty($previousVideoUrl) && $previousVideoUrl !== $stored['path']) {
            $this->r2->delete($previousVideoUrl);
        }

        Cache::forget('ztrack:admin:overview:v1');

        $projectPayload = (new ProjectResource($freshProject))->toArray($request);

        return $this->apiSuccess([
            'wiring_video_r2_url' => $projectPayload['wiring_video_r2_url'],
            'wiring_video_download_url' => $projectPayload['wiring_video_download_url'],
            'wiring_video_lat' => $lat,
            'wiring_video_lng' => $lng,
            'wiring_video_location_map_url' => $projectPayload['wiring_video_location_map_url'],
            'wiring_video_captured_at' => $capturedAt->toIso8601String(),
            'wiring_video_watermark_text' => $stored['watermark_text'] ?? null,
            'wiring_video_watermark_applied' => $stored['watermark_applied'] ?? false,
            'size_kb' => $stored['size_kb'],
            'has_wiring_video' => true,
            'project' => $projectPayload,
        ], 'Wiring connection video uploaded to Cloudflare R2 successfully.');
    }

    /**
     * POST /api/installer/projects/{id}/forward-to-documentation
     * Strict 19-photo + mandatory Wiring Connection Video + 13-point final checklist gate:
     * transitions project from installers_onsite to documentation/documentator.
     */
    public function forwardToDocumentation(Request $request, int $id)
    {
        $project = Project::with('installerProofs')->findOrFail($id);
        $this->authorizeInstallerProject($request->user(), $project);

        if ($project->current_stage !== 'installers_onsite') {
            return $this->apiError(
                "Project {$project->project_code} is already in '{$project->current_stage}' stage.",
                422,
                [
                    'current_stage' => $project->current_stage,
                    'active_team' => $project->active_team,
                ]
            );
        }

        $preMissing = $project->missingProofCodes();
        if (!empty($preMissing)) {
            $uploadedCount = $project->uploadedProofsCount();
            $totalRequired = $project->totalRequiredProofsCount();

            return $this->apiError(
                "All {$totalRequired} mandatory installation photos must be submitted before forwarding ({$uploadedCount}/{$totalRequired} uploaded).",
                422,
                [
                    'uploaded_proofs_count' => $uploadedCount,
                    'total_required_proofs_count' => $totalRequired,
                    'missing_proof_codes' => $preMissing,
                    'missing_wiring_video' => !$project->hasWiringVideo(),
                ]
            );
        }

        if (feature('wiring_video_upload') && !$project->hasWiringVideo()) {
            return $this->apiError(
                'Mandatory 60-second Wiring Connection Video must be captured and uploaded before forwarding to Documentation Team.',
                422,
                [
                    'missing_wiring_video' => true,
                ]
            );
        }

        $verifiedChecklistItems = $this->validateAndNormalizeFinalChecklist($request);

        $gateResult = DB::transaction(function () use ($project, $request, $verifiedChecklistItems) {
            /** @var Project $locked */
            $locked = Project::with(['lead', 'installerProofs'])
                ->where('id', $project->id)
                ->lockForUpdate()
                ->firstOrFail();

            if ($locked->current_stage !== 'installers_onsite') {
                return [
                    'error' => true,
                    'message' => "Project {$locked->project_code} is already in '{$locked->current_stage}' stage.",
                    'data' => [
                        'current_stage' => $locked->current_stage,
                        'active_team' => $locked->active_team,
                    ],
                ];
            }

            $missingCodes = $locked->missingProofCodes();
            if (!empty($missingCodes)) {
                $uploadedCount = $locked->uploadedProofsCount();
                $totalRequired = $locked->totalRequiredProofsCount();

                return [
                    'error' => true,
                    'message' => "All {$totalRequired} mandatory installation photos must be submitted before forwarding ({$uploadedCount}/{$totalRequired} uploaded).",
                    'data' => [
                        'uploaded_proofs_count' => $uploadedCount,
                        'total_required_proofs_count' => $totalRequired,
                        'missing_proof_codes' => $missingCodes,
                        'missing_wiring_video' => !$locked->hasWiringVideo(),
                    ],
                ];
            }

            if (feature('wiring_video_upload') && !$locked->hasWiringVideo()) {
                return [
                    'error' => true,
                    'message' => 'Mandatory 60-second Wiring Connection Video must be captured and uploaded before forwarding to Documentation Team.',
                    'data' => [
                        'missing_wiring_video' => true,
                    ],
                ];
            }

            $updated = $this->workflow->transferToDocumentators($locked, $request->user(), $verifiedChecklistItems);

            return [
                'error' => false,
                'project' => $updated->load('installerChecklistVerifier:id,custom_id,name'),
            ];
        });

        if ($gateResult['error']) {
            return $this->apiError($gateResult['message'], 422, $gateResult['data']);
        }

        Cache::forget('ztrack:admin:overview:v1');

        /** @var Project $updated */
        $updated = $gateResult['project'];

        return $this->apiSuccess([
            'project' => (new ProjectResource($updated))->toArray($request),
            'current_stage' => $updated->current_stage,
            'active_team' => $updated->active_team,
            'installer_checklist' => $updated->installerChecklistSummary(),
        ], "Project {$updated->project_code} submitted and forwarded to Documentation Team.");
    }

    /**
     * Validate the mandatory 13-point final photo verification checklist gate.
     */
    private function validateAndNormalizeFinalChecklist(Request $request): array
    {
        $rules = [
            'checklist_verified' => 'required_without:checklist_items|accepted',
            'checklist_items' => 'required_without:checklist_verified|array|size:13',
        ];
        if ($request->has('checklist_verified')) {
            $rules['checklist_verified'] = 'accepted';
        }

        $messages = [
            'checklist_verified.required_without' => 'All 13 final photo verification checklist items must be ticked before submitting.',
            'checklist_verified.accepted' => 'All 13 final photo verification checklist items must be ticked before submitting.',
            'checklist_items.required_without' => 'All 13 final photo verification checklist items must be ticked before submitting.',
            'checklist_items.array' => 'Checklist items must contain all 13 verification checks.',
            'checklist_items.size' => 'All 13 final photo verification checklist items must be ticked before submitting.',
        ];

        $validated = $request->validate($rules, $messages);

        if (isset($validated['checklist_items']) && is_array($validated['checklist_items'])) {
            foreach ($validated['checklist_items'] as $entry) {
                $isChecked = false;
                if (is_array($entry)) {
                    $rawChecked = array_key_exists('checked', $entry) ? $entry['checked'] : true;
                    $isChecked = filter_var($rawChecked, FILTER_VALIDATE_BOOLEAN, FILTER_NULL_ON_FAILURE) === true;
                } elseif (is_bool($entry) || is_int($entry)) {
                    $isChecked = (bool) $entry;
                } elseif (is_string($entry)) {
                    $trimmed = strtolower(trim($entry));
                    $isChecked = $trimmed !== '' && !in_array($trimmed, ['false', '0', 'no', 'off'], true);
                }

                if (!$isChecked) {
                    throw \Illuminate\Validation\ValidationException::withMessages([
                        'checklist_items' => ['All 13 final photo verification checklist items must be ticked before submitting.'],
                    ]);
                }
            }
        }

        return array_map(
            fn (array $item) => $item + ['checked' => true],
            ProjectInstallerProof::FINAL_CHECKLIST_ITEMS
        );
    }

    private function authorizeInstallerProject($user, Project $project): void
    {
        if ($user->isAdmin()) {
            return;
        }

        if (!$project->installer_id || (int) $project->installer_id !== (int) $user->id) {
            abort(403, 'This installation project is not assigned to you.');
        }
    }
}
