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
use App\Services\AuditLogService;
use App\Services\ProjectWorkflowService;
use App\Services\R2MediaService;
use App\Support\EditPermissions;
use App\Support\InventoryStockGuard;
use Illuminate\Database\QueryException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class InstallerController extends Controller
{
    public function __construct(
        private R2MediaService $r2,
        private ProjectWorkflowService $workflow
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
            'current_stage', 'active_team', 'status', 'created_at', 'updated_at',
        ])->with([
            'lead:id,reference_no,consumer_name,phone,address,city,state,pincode,whatsapp_location_link,capacity_kw,payment_mode',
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
            $query->where('status', $request->status);
        }

        $projects = $query->paginate($this->resolvePerPage($request))->withQueryString();
        $projects->getCollection()->transform(function (Project $project) use ($request) {
            $project->setAttribute('uploaded_proofs_count', $project->uploadedProofsCount());
            $project->setAttribute('total_required_proofs_count', $project->totalRequiredProofsCount());
            $project->setAttribute('proof_progress_percent', $project->proofProgressPercent());
            $project->setAttribute('missing_proof_codes', $project->missingProofCodes());
            $project->setAttribute('all_proofs_uploaded', $project->allMandatoryProofsUploaded());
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
                $record->photo_r2_url = $this->r2->resolveReachableUrl($record->photo_r2_url);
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
                    $serialRow['equipment_photo_r2_url'] = $this->r2->resolveReachableUrl((string) $serialRow['equipment_photo_r2_url']);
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
            'final_checklist_items' => ProjectInstallerProof::FINAL_CHECKLIST_ITEMS,
            'installer_checklist' => $project->installerChecklistSummary(),
            'available_inventory_skus' => InventoryItem::orderBy('item_name')->get(['id', 'sku', 'item_name', 'category', 'panel_capacity_wp', 'make_model', 'unit', 'available_quantity']),
            'inventory_quantities_taken' => $inventorySummary['items'],
            'solar_panel_quantity_taken' => $inventorySummary['solar_panel_quantity_taken'],
            'solar_inverter_quantity_taken' => $inventorySummary['solar_inverter_quantity_taken'],
            'data_logger_quantity_taken' => $inventorySummary['data_logger_quantity_taken'],
            'edit_permissions' => EditPermissions::forProject($request->user(), $project),
        ], 'Project work order fetched.');
    }

    /**
     * POST /api/installer/projects/{id}/inventory-quantities
     * Atomically validate and deduct a multi-item batch of warehouse inventory quantities for a project.
     */
    public function submitInventoryQuantities(Request $request, int $id)
    {
        $project = Project::findOrFail($id);
        $this->authorizeInstallerProject($request->user(), $project);

        $validated = $request->validate([
            'items' => 'required|array|min:1|max:100',
            'items.*.inventory_item_id' => 'required|integer|exists:inventory_items,id',
            'items.*.quantity_used' => 'required|integer|min:1|max:10000',
        ]);

        $user = $request->user();

        $loggedItems = DB::transaction(function () use ($project, $validated, $user) {
            $lockedProject = Project::where('id', $project->id)->lockForUpdate()->firstOrFail();

            $aggregated = [];
            foreach ($validated['items'] as $idx => $row) {
                $itemId = (int) $row['inventory_item_id'];
                $qty = (int) $row['quantity_used'];
                if (!isset($aggregated[$itemId])) {
                    $aggregated[$itemId] = [
                        'inventory_item_id' => $itemId,
                        'quantity_used' => 0,
                        'field' => "items.{$idx}.quantity_used",
                    ];
                }
                $aggregated[$itemId]['quantity_used'] += $qty;
            }

            $itemIds = array_keys($aggregated);
            sort($itemIds);

            $lockedItems = InventoryItem::whereIn('id', $itemIds)
                ->orderBy('id')
                ->lockForUpdate()
                ->get()
                ->keyBy('id');

            foreach ($aggregated as $entry) {
                $item = $lockedItems->get($entry['inventory_item_id']);
                if (!$item) {
                    throw ValidationException::withMessages([
                        $entry['field'] => 'Referenced inventory SKU does not exist.',
                    ]);
                }
                InventoryStockGuard::assertSufficient($item, $entry['quantity_used'], $entry['field']);
            }

            $results = [];
            $summaryParts = [];

            foreach ($aggregated as $entry) {
                /** @var InventoryItem $item */
                $item = $lockedItems->get($entry['inventory_item_id']);
                $qty = $entry['quantity_used'];
                $unit = InventoryStockGuard::unit($item);

                $item->decrement('available_quantity', $qty, ['updated_by' => $user->id]);
                $newBalance = (int) $item->fresh()->available_quantity;

                $tx = InventoryTransaction::create([
                    'inventory_item_id' => $item->id,
                    'user_id' => $user->id,
                    'project_id' => $lockedProject->id,
                    'transaction_type' => 'installer_out',
                    'quantity_change' => -$qty,
                    'balance_after' => $newBalance,
                    'supplier_invoice_no' => null,
                    'remarks' => "[INVENTORY_BATCH] Installer took {$qty} {$unit} of {$item->item_name} for project #{$lockedProject->id}",
                    'created_at' => now(),
                ]);

                AuditLogService::record($user, 'LOGGED_INVENTORY_QUANTITY', 'inventory_transactions', $tx->id, [
                    'project_id' => $lockedProject->id,
                    'inventory_item_id' => $item->id,
                    'sku' => $item->sku,
                    'quantity_used' => $qty,
                    'balance_after' => $newBalance,
                ]);

                $results[] = [
                    'inventory_item_id' => $item->id,
                    'sku' => $item->sku,
                    'item_name' => $item->item_name,
                    'category' => $item->category,
                    'unit' => $unit,
                    'quantity_used' => $qty,
                    'balance_after' => $newBalance,
                ];
                $summaryParts[] = "{$item->item_name} x{$qty} {$unit}";
            }

            if ($lockedProject->status === 'upcoming') {
                $lockedProject->update([
                    'status' => 'undergoing',
                    'installation_started_at' => $lockedProject->installation_started_at ?? now(),
                ]);
            }

            ProjectUpdate::create([
                'project_id' => $lockedProject->id,
                'user_id' => $user->id,
                'update_text' => 'Installer logged inventory quantities taken: ' . implode(', ', $summaryParts) . '.',
                'update_type' => 'inventory_quantities_logged',
            ]);

            return $results;
        });

        InventoryStockGuard::flushAdminKpiCache();
        $inventorySummary = $this->buildInventoryQuantitiesSummary($project->id);

        return $this->apiSuccess([
            'logged_items' => $loggedItems,
            'inventory_quantities_taken' => $inventorySummary['items'],
            'solar_panel_quantity_taken' => $inventorySummary['solar_panel_quantity_taken'],
            'solar_inverter_quantity_taken' => $inventorySummary['solar_inverter_quantity_taken'],
            'data_logger_quantity_taken' => $inventorySummary['data_logger_quantity_taken'],
            'available_inventory_skus' => InventoryItem::orderBy('item_name')->get(['id', 'sku', 'item_name', 'category', 'panel_capacity_wp', 'make_model', 'unit', 'available_quantity']),
        ], 'Inventory quantities logged and warehouse stock deducted.', 201);
    }

    /**
     * POST /api/installer/projects/{id}/serials
     * Dedicated 3-option on-site serial scanner endpoint (solar_panel / solar_inverter / data_logger).
     * Never double-deducts warehouse stock because inventory quantities are depleted via /inventory-quantities.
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
        $batchTaken = (int) abs((int) InventoryTransaction::where('project_id', $project->id)
            ->where('inventory_item_id', $itemId)
            ->where('transaction_type', 'installer_out')
            ->where('remarks', 'like', '[INVENTORY_BATCH]%')
            ->sum('quantity_change'));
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

        $storedPhoto = $request->hasFile('equipment_photo')
            ? $this->r2->stampAndUpload(
                $request->file('equipment_photo'),
                "projects/{$project->id}/equipment",
                $lat,
                $lng,
                $validated['captured_at'] ?? null,
                null,
                $project->lead,
                $validated['captured_at_formatted'] ?? null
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
                    'equipment_photo_r2_url' => $storedPhoto['url'],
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

        return $this->apiSuccess([
            'equipment_serial' => $serial,
            'equipment_photo_r2_url' => $storedPhoto['url'],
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
        $transactions = InventoryTransaction::with('inventoryItem:id,sku,item_name,category,panel_capacity_wp,make_model,unit,available_quantity')
            ->where('project_id', $projectId)
            ->where('transaction_type', 'installer_out')
            ->where('remarks', 'like', '[INVENTORY_BATCH]%')
            ->orderBy('id')
            ->get();

        $grouped = [];
        foreach ($transactions as $tx) {
            $item = $tx->inventoryItem;
            if (!$item) {
                continue;
            }
            $itemId = (int) $item->id;
            $qty = abs((int) $tx->quantity_change);
            if ($qty <= 0) {
                continue;
            }
            if (!isset($grouped[$itemId])) {
                $grouped[$itemId] = [
                    'inventory_item_id' => $itemId,
                    'sku' => $item->sku,
                    'item_name' => $item->item_name,
                    'category' => $item->category,
                    'panel_capacity_wp' => $item->panel_capacity_wp,
                    'make_model' => $item->make_model,
                    'unit' => InventoryStockGuard::unit($item),
                    'quantity_used' => 0,
                ];
            }
            $grouped[$itemId]['quantity_used'] += $qty;
        }

        $items = array_values($grouped);
        $sumByCategory = static function (string $category) use ($items): int {
            $sum = 0;
            foreach ($items as $row) {
                if (($row['category'] ?? '') === $category) {
                    $sum += (int) $row['quantity_used'];
                }
            }
            return $sum;
        };

        return [
            'items' => $items,
            'solar_panel_quantity_taken' => $sumByCategory('solar_panel'),
            'solar_inverter_quantity_taken' => $sumByCategory('solar_inverter'),
            'data_logger_quantity_taken' => $sumByCategory('data_logger'),
        ];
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

        $stored = $this->r2->stampAndUpload(
            $request->file('photo'),
            "projects/{$project->id}/proofs/{$proofCode}",
            $lat,
            $lng,
            $validated['captured_at'] ?? null,
            null,
            $project->lead,
            $validated['captured_at_formatted'] ?? null
        );

        $proof = DB::transaction(function () use ($project, $proofCode, $stored, $lat, $lng, $validated, $request) {
            $lockedProject = Project::where('id', $project->id)->lockForUpdate()->firstOrFail();

            $proof = ProjectInstallerProof::updateOrCreate(
                ['project_id' => $lockedProject->id, 'proof_code' => $proofCode],
                [
                    'installer_id' => $request->user()->id,
                    'photo_r2_url' => $stored['url'],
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
                'photo_r2_url' => $stored['url'],
            ]);

            return $proof;
        });

        $freshProject = $project->fresh('installerProofs');
        $uploadedCount = $freshProject->uploadedProofsCount();
        $totalRequired = $freshProject->totalRequiredProofsCount();
        $allUploaded = $freshProject->allMandatoryProofsUploaded();

        Cache::forget('ztrack:admin:overview:v1');

        return $this->apiSuccess([
            'proof' => $proof,
            'photo_r2_url' => $stored['url'],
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
     * POST /api/installer/projects/{id}/forward-to-documentation
     * Strict 21-photo + 13-point final checklist gate: transitions project from installers_onsite to documentation/documentator.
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
                "All {$totalRequired} mandatory installation & security cheque photos must be submitted before forwarding ({$uploadedCount}/{$totalRequired} uploaded).",
                422,
                [
                    'uploaded_proofs_count' => $uploadedCount,
                    'total_required_proofs_count' => $totalRequired,
                    'missing_proof_codes' => $preMissing,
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
                    'message' => "All {$totalRequired} mandatory installation & security cheque photos must be submitted before forwarding ({$uploadedCount}/{$totalRequired} uploaded).",
                    'data' => [
                        'uploaded_proofs_count' => $uploadedCount,
                        'total_required_proofs_count' => $totalRequired,
                        'missing_proof_codes' => $missingCodes,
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

        if ((int) $project->installer_id !== (int) $user->id) {
            abort(403, 'This installation project is not assigned to you.');
        }
    }
}
