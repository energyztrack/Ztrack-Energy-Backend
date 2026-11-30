<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\InstallationPhoto;
use App\Models\InventoryItem;
use App\Models\Project;
use App\Models\ProjectStage;
use App\Models\ProjectUpdate;
use App\Models\SecurityCheque;
use App\Models\WorkOrderChecklist;
use App\Services\MediaStorageService;
use App\Services\ProjectWorkflowService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class InstallerController extends Controller
{
    public function __construct(
        private MediaStorageService $media,
        private ProjectWorkflowService $workflow
    ) {}

    /**
     * Stage 6.1: View assigned installation projects.
     */
    public function assignedProjects(Request $request)
    {
        $user = $request->user();
        $query = Project::with([
            'stages',
            'workOrderChecklists',
            'securityCheque',
        ])->latest();

        if ($user->role !== 'admin') {
            $query->where('assigned_installer_id', $user->id);
        }

        if ($request->filled('status')) {
            $query->where('status', $request->status);
        }

        $projects = $query->paginate($request->integer('per_page', 20));

        return response()->json([
            'success' => true,
            'projects' => $projects,
        ]);
    }

    /**
     * Stage 6.2: Bilingual Work Order & Stage Details.
     */
    public function showWorkOrder(Request $request, Project $project)
    {
        $this->authorizeInstallerProject($request->user(), $project);

        $project->load([
            'stages.photos',
            'workOrderChecklists.inventoryItem',
            'installationPhotos',
            'securityCheque',
            'siteAssessment',
        ]);

        $canCaptureCheque = $project->allStagesCompleted() && $project->allBarcodesScanned();

        return response()->json([
            'success' => true,
            'project' => $project,
            'barcode_items' => $project->workOrderChecklists->where('requires_barcode', true)->values(),
            'supply_items' => $project->workOrderChecklists->where('requires_barcode', false)->values(),
            'stages' => $project->stages,
            'all_barcodes_scanned' => $project->allBarcodesScanned(),
            'all_stages_completed' => $project->allStagesCompleted(),
            'can_capture_security_cheque' => $canCaptureCheque,
            'security_cheque' => $project->securityCheque,
        ]);
    }

    /**
     * Stage 6.2 & 6.3: Pre-dispatch barcode scan with global uniqueness validation across all projects & inventory.
     */
    public function scanBarcode(Request $request, Project $project)
    {
        $this->authorizeInstallerProject($request->user(), $project);

        $validated = $request->validate([
            'item_number' => 'required|integer|in:1,2,3,4',
            'barcode_serial' => 'required|string|max:100',
            'scanned_serials' => 'nullable|array',
            'scanned_serials.*' => 'string|max:100',
            'brand' => 'nullable|string|max:100',
            'model_number' => 'nullable|string|max:100',
            'remarks' => 'nullable|string|max:500',
        ]);

        $serial = strtoupper(trim($validated['barcode_serial']));
        $additionalSerials = collect($validated['scanned_serials'] ?? [$serial])
            ->map(fn ($s) => strtoupper(trim((string) $s)))
            ->filter()
            ->unique()
            ->values()
            ->all();

        // Check global uniqueness for primary + additional serials
        foreach ($additionalSerials as $checkSerial) {
            if (!InventoryItem::isBarcodeAvailableForProject($checkSerial, $project->id)) {
                return response()->json([
                    'message' => "Barcode serial '{$checkSerial}' is already assigned to another project!",
                    'errors' => ['barcode_serial' => ["Duplicate barcode serial '{$checkSerial}' found in another project."]],
                ], 422);
            }
        }

        $equipmentMap = [
            1 => 'solar_panel',
            2 => 'solar_inverter',
            3 => 'acdb_box',
            4 => 'dcdb_box',
        ];
        $equipmentType = $equipmentMap[(int) $validated['item_number']];

        $checklistItem = DB::transaction(function () use ($project, $validated, $serial, $additionalSerials, $equipmentType, $request) {
            $item = WorkOrderChecklist::where('project_id', $project->id)
                ->where('item_number', $validated['item_number'])
                ->firstOrFail();

            $inventoryItem = InventoryItem::where('barcode_serial', $serial)->first();
            if ($inventoryItem) {
                $inventoryItem->update([
                    'status' => 'dispatched',
                    'assigned_project_id' => $project->id,
                    'assigned_to_user_id' => $request->user()->id,
                    'dispatched_at' => $inventoryItem->dispatched_at ?? now(),
                ]);
            } else {
                $inventoryItem = InventoryItem::create([
                    'barcode_serial' => $serial,
                    'equipment_type' => $equipmentType,
                    'brand' => $validated['brand'] ?? null,
                    'model_number' => $validated['model_number'] ?? null,
                    'status' => 'dispatched',
                    'assigned_project_id' => $project->id,
                    'assigned_to_user_id' => $request->user()->id,
                    'dispatched_at' => now(),
                    'added_by' => $request->user()->id,
                ]);
            }

            $item->update([
                'barcode_serial' => $serial,
                'scanned_serials' => $additionalSerials,
                'inventory_item_id' => $inventoryItem->id,
                'is_verified' => true,
                'quantity_actual' => count($additionalSerials),
                'verified_by' => $request->user()->id,
                'verified_at' => now(),
                'remarks' => $validated['remarks'] ?? $item->remarks,
            ]);

            $barcodeSnapshot = $project->barcode_data ?? [];
            $barcodeSnapshot[$item->item_code] = [
                'primary_serial' => $serial,
                'all_serials' => $additionalSerials,
                'scanned_at' => now()->toIso8601String(),
                'scanned_by' => $request->user()->id,
            ];
            $project->update(['barcode_data' => $barcodeSnapshot]);

            return $item->fresh('inventoryItem');
        });

        return response()->json([
            'success' => true,
            'message' => "Barcode '{$serial}' verified for {$checklistItem->item_name}.",
            'item' => $checklistItem,
            'all_barcodes_scanned' => $project->fresh()->allBarcodesScanned(),
        ]);
    }

    /**
     * Stage 6.2: Verify the 16 supply items in the 20-item Ztrack Work Order checklist.
     */
    public function verifySupplyChecklist(Request $request, Project $project)
    {
        $this->authorizeInstallerProject($request->user(), $project);

        $validated = $request->validate([
            'items' => 'required|array|min:1',
            'items.*.item_number' => 'required|integer|min:5|max:20',
            'items.*.is_verified' => 'required|boolean',
            'items.*.quantity_actual' => 'nullable|numeric|min:0',
            'items.*.remarks' => 'nullable|string|max:500',
        ]);

        DB::transaction(function () use ($project, $validated, $request) {
            foreach ($validated['items'] as $entry) {
                WorkOrderChecklist::where('project_id', $project->id)
                    ->where('item_number', $entry['item_number'])
                    ->update([
                        'is_verified' => (bool) $entry['is_verified'],
                        'quantity_actual' => $entry['quantity_actual'] ?? null,
                        'remarks' => $entry['remarks'] ?? null,
                        'verified_by' => $entry['is_verified'] ? $request->user()->id : null,
                        'verified_at' => $entry['is_verified'] ? now() : null,
                    ]);
            }
        });

        return response()->json([
            'success' => true,
            'message' => 'Work order supply checklist updated.',
            'work_order_checklists' => $project->workOrderChecklists()->get(),
        ]);
    }

    /**
     * Stage 6.4: Stage-by-stage geo-tagged photo uploads (6 solar stages).
     */
    public function uploadStagePhoto(Request $request, Project $project, string $stageKey)
    {
        $this->authorizeInstallerProject($request->user(), $project);

        $validKeys = collect(ProjectStage::SOLAR_STAGES)->pluck('stage_key')->toArray();
        if (!in_array($stageKey, $validKeys, true)) {
            return response()->json(['message' => "Invalid stage key '{$stageKey}'."], 422);
        }

        // Enforce pre-dispatch barcode gate before progressing beyond before_site
        if ($stageKey !== 'before_site' && !$project->allBarcodesScanned()) {
            return response()->json([
                'message' => 'Complete all 4 pre-dispatch barcode scans (Panel, Inverter, ACDB, DCDB) before uploading installation stages.',
            ], 422);
        }

        $validated = $request->validate([
            'photo' => 'required|image|mimes:jpeg,jpg,png,webp|max:10240',
            'latitude' => 'required|numeric|between:-90,90',
            'longitude' => 'required|numeric|between:-180,180',
            'device_timestamp' => 'nullable|date',
            'notes' => 'nullable|string|max:1000',
            'mark_completed' => 'nullable|boolean',
        ]);

        $stage = ProjectStage::where('project_id', $project->id)
            ->where('stage_key', $stageKey)
            ->firstOrFail();

        $lat = (float) $validated['latitude'];
        $lng = (float) $validated['longitude'];
        $markCompleted = $request->boolean('mark_completed', true);

        $stored = $this->media->storeCompressedImage(
            $request->file('photo'),
            "projects/{$project->id}/stages/{$stageKey}",
            $lat,
            $lng,
            "{$project->custom_id} - {$stage->name}"
        );

        $photo = DB::transaction(function () use ($project, $stage, $stageKey, $stored, $lat, $lng, $validated, $markCompleted, $request) {
            $serverTs = now();

            $photo = InstallationPhoto::create([
                'project_id' => $project->id,
                'project_stage_id' => $stage->id,
                'stage' => $stageKey,
                'photo_path' => $stored['path'],
                'file_size_kb' => $stored['size_kb'],
                'latitude' => $lat,
                'longitude' => $lng,
                'server_timestamp' => $serverTs,
                'device_timestamp' => $validated['device_timestamp'] ?? null,
                'uploaded_by' => $request->user()->id,
                'notes' => $validated['notes'] ?? null,
            ]);

            $stage->update([
                'photo_path' => $stored['path'],
                'latitude' => $lat,
                'longitude' => $lng,
                'captured_at' => $serverTs,
                'notes' => $validated['notes'] ?? $stage->notes,
                'is_completed' => $markCompleted ? true : $stage->is_completed,
                'completed_at' => $markCompleted ? $serverTs : $stage->completed_at,
                'completed_by' => $markCompleted ? $request->user()->id : $stage->completed_by,
            ]);

            $progress = $project->updateProgress();
            $nextStatus = $project->allStagesCompleted() ? 'installation_completed' : 'installation_in_progress';

            $project->update([
                'status' => $nextStatus,
                'installation_started_at' => $project->installation_started_at ?? $serverTs,
                'installation_completed_at' => $nextStatus === 'installation_completed' ? $serverTs : null,
            ]);

            ProjectUpdate::create([
                'project_id' => $project->id,
                'user_id' => $request->user()->id,
                'update_text' => "Installer uploaded geo-tagged photo for stage '{$stage->name}' ({$progress}% complete).",
                'update_type' => 'stage_photo_uploaded',
                'to_status' => $nextStatus,
            ]);

            return $photo;
        });

        return response()->json([
            'success' => true,
            'message' => "Stage '{$stage->name}' updated with geo-stamped photo.",
            'photo' => $photo,
            'photo_url' => $stored['url'],
            'size_kb' => $stored['size_kb'],
            'stage' => $stage->fresh(),
            'project_progress' => $project->fresh()->progress,
            'can_capture_security_cheque' => $project->fresh()->allStagesCompleted() && $project->fresh()->allBarcodesScanned(),
        ]);
    }

    /**
     * Stage 6.5: Upload installer voice note (10 seconds max).
     */
    public function uploadVoiceNote(Request $request, Project $project)
    {
        $this->authorizeInstallerProject($request->user(), $project);

        $validated = $request->validate([
            'voice_note' => 'required|file|mimes:m4a,aac,mp3,wav,ogg,webm,mp4|max:2048',
            'duration_seconds' => 'nullable|numeric|min:0.5|max:10',
            'stage_key' => 'nullable|string',
        ]);

        $stored = $this->media->storeRawFile($request->file('voice_note'), "projects/{$project->id}/voice-notes");

        $project->update(['installer_voice_note_path' => $stored['path']]);

        if (!empty($validated['stage_key'])) {
            ProjectStage::where('project_id', $project->id)
                ->where('stage_key', $validated['stage_key'])
                ->update(['voice_note_path' => $stored['path']]);
        }

        return response()->json([
            'success' => true,
            'message' => 'Voice note uploaded successfully.',
            'voice_note_url' => $stored['url'],
            'path' => $stored['path'],
        ]);
    }

    /**
     * Stage 6.6 & 6.7: Capture final Security Cheque (unlocks after final stage + barcodes) & auto-transfer to Documentators.
     */
    public function captureSecurityCheque(Request $request, Project $project)
    {
        $this->authorizeInstallerProject($request->user(), $project);

        if (!$project->allBarcodesScanned()) {
            return response()->json([
                'message' => 'All 4 mandatory pre-dispatch barcodes must be scanned before capturing the security cheque.',
            ], 422);
        }

        if (!$project->allStagesCompleted()) {
            return response()->json([
                'message' => 'All 6 installation stages must be completed before capturing the final security cheque.',
            ], 422);
        }

        $validated = $request->validate([
            'cheque_number' => 'required|string|max:50',
            'bank_name' => 'nullable|string|max:120',
            'account_holder_name' => 'nullable|string|max:120',
            'cheque_amount' => 'nullable|numeric|min:0',
            'photo' => 'required|image|mimes:jpeg,jpg,png,webp|max:10240',
            'latitude' => 'nullable|numeric|between:-90,90',
            'longitude' => 'nullable|numeric|between:-180,180',
            'remarks' => 'nullable|string|max:500',
        ]);

        $lat = isset($validated['latitude']) ? (float) $validated['latitude'] : null;
        $lng = isset($validated['longitude']) ? (float) $validated['longitude'] : null;

        $stored = $this->media->storeCompressedImage(
            $request->file('photo'),
            "projects/{$project->id}/security-cheque",
            $lat,
            $lng,
            "SECURITY CHEQUE - {$project->custom_id}"
        );

        DB::transaction(function () use ($project, $validated, $stored, $lat, $lng, $request) {
            SecurityCheque::updateOrCreate(
                ['project_id' => $project->id],
                [
                    'cheque_number' => $validated['cheque_number'],
                    'bank_name' => $validated['bank_name'] ?? null,
                    'account_holder_name' => $validated['account_holder_name'] ?? $project->consumer_name,
                    'cheque_amount' => $validated['cheque_amount'] ?? $project->total_value,
                    'photo_path' => $stored['path'],
                    'latitude' => $lat,
                    'longitude' => $lng,
                    'captured_by' => $request->user()->id,
                    'captured_at' => now(),
                    'status' => 'captured',
                    'remarks' => $validated['remarks'] ?? null,
                ]
            );

            $project->update([
                'security_cheque_number' => $validated['cheque_number'],
                'security_cheque_photo_path' => $stored['path'],
            ]);

            InventoryItem::where('assigned_project_id', $project->id)
                ->update([
                    'status' => 'installed',
                    'installed_at' => now(),
                ]);
        });

        $transferred = $this->workflow->transferToDocumentators($project->fresh(), $request->user());

        return response()->json([
            'success' => true,
            'message' => "Security cheque captured. Project {$transferred->custom_id} auto-transferred to Documentators.",
            'cheque_photo_url' => $stored['url'],
            'project' => $transferred->load(['securityCheque', 'documentator:id,custom_id,name']),
        ]);
    }

    private function authorizeInstallerProject($user, Project $project): void
    {
        if ($user->role === 'admin') {
            return;
        }

        if ((int) $project->assigned_installer_id !== (int) $user->id) {
            abort(403, 'This installation project is not assigned to you.');
        }
    }
}
