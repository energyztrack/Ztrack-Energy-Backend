<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\InventoryItem;
use App\Models\Project;
use App\Models\ProjectEquipmentSerial;
use App\Models\ProjectInstallerProof;
use App\Models\ProjectUpdate;
use App\Services\AuditLogService;
use App\Services\ProjectWorkflowService;
use App\Services\R2MediaService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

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
        $query = Project::with([
            'lead:id,reference_no,consumer_name,phone,address,pincode,capacity_kw,payment_mode',
            'installerProofs',
            'equipmentSerials',
        ])->latest();

        if (!$user->isAdmin()) {
            $query->where('installer_id', $user->id);
        }

        if ($request->filled('current_stage')) {
            $query->where('current_stage', $request->current_stage);
        }
        if ($request->filled('status')) {
            $query->where('status', $request->status);
        }

        $projects = $query->paginate($request->integer('per_page', 20));
        $projects->getCollection()->transform(function (Project $project) {
            $project->setAttribute('proof_progress_percent', $project->proofProgressPercent());
            $project->setAttribute('missing_proof_codes', $project->missingProofCodes());
            return $project;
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
        ])->findOrFail($id);

        $this->authorizeInstallerProject($request->user(), $project);

        $uploadedByCode = $project->installerProofs->keyBy('proof_code');
        $proofChecklist = collect(ProjectInstallerProof::PROOF_DEFINITIONS)->map(function ($labels, $code) use ($uploadedByCode) {
            $record = $uploadedByCode->get($code);
            return [
                'proof_code' => $code,
                'label_en' => $labels['en'],
                'label_hi' => $labels['hi'],
                'uploaded' => $record !== null,
                'proof' => $record,
            ];
        })->values();

        return $this->apiSuccess([
            'project' => $project,
            'proof_checklist' => $proofChecklist,
            'proof_progress_percent' => $project->proofProgressPercent(),
            'missing_proof_codes' => $project->missingProofCodes(),
            'all_proofs_uploaded' => $project->allMandatoryProofsUploaded(),
            'available_inventory_skus' => InventoryItem::orderBy('item_name')->get(['id', 'sku', 'item_name', 'category', 'panel_capacity_wp', 'make_model', 'unit', 'available_quantity']),
        ], 'Project work order fetched.');
    }

    /**
     * POST /api/installer/projects/{id}/equipment-serials
     * Submit equipment photo + barcode scan or manual serial number + auto-decrement inventory_items via Observer.
     */
    public function storeEquipmentSerials(Request $request, int $id)
    {
        $project = Project::findOrFail($id);
        $this->authorizeInstallerProject($request->user(), $project);

        $validated = $request->validate([
            'inventory_item_id' => 'required|exists:inventory_items,id',
            'equipment_type' => ['required', Rule::in(ProjectEquipmentSerial::EQUIPMENT_TYPES)],
            'panel_capacity_wp' => 'nullable|integer|min:1',
            'make_and_type' => 'nullable|string|max:150',
            'serial_number' => 'required|string|max:120|unique:project_equipment_serials,serial_number',
            'quantity_used' => 'nullable|integer|min:1|max:10000',
            'equipment_photo' => 'required|image|mimes:jpeg,jpg,png,webp|max:10240',
            'latitude' => 'required|numeric|between:-90,90',
            'longitude' => 'required|numeric|between:-180,180',
        ]);

        $lat = (float) $validated['latitude'];
        $lng = (float) $validated['longitude'];
        $serialNormalized = strtoupper(trim($validated['serial_number']));

        $storedPhoto = $this->r2->uploadGeoTaggedPhoto(
            $request->file('equipment_photo'),
            "projects/{$project->id}/equipment",
            $lat,
            $lng
        );

        try {
            $serial = DB::transaction(function () use ($project, $validated, $serialNormalized, $storedPhoto, $request) {
                $lockedProject = Project::where('id', $project->id)->lockForUpdate()->firstOrFail();

                // ProjectEquipmentSerialObserver::created handles atomic lockForUpdate() stock deduction + inventory_transactions + audit_logs
                $created = ProjectEquipmentSerial::create([
                    'project_id' => $lockedProject->id,
                    'inventory_item_id' => $validated['inventory_item_id'],
                    'installer_id' => $request->user()->id,
                    'equipment_type' => $validated['equipment_type'],
                    'panel_capacity_wp' => $validated['panel_capacity_wp'] ?? null,
                    'make_and_type' => $validated['make_and_type'] ?? null,
                    'serial_number' => $serialNormalized,
                    'quantity_used' => (int) ($validated['quantity_used'] ?? 1),
                    'equipment_photo_r2_url' => $storedPhoto['url'],
                    'scanned_at' => now(),
                ]);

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
        } catch (\Throwable $e) {
            $this->r2->delete($storedPhoto['path']);
            throw $e;
        }

        return $this->apiSuccess([
            'equipment_serial' => $serial,
            'equipment_photo_r2_url' => $storedPhoto['url'],
            'inventory_balance_after' => $serial->inventoryItem?->available_quantity,
        ], "Equipment serial '{$serial->serial_number}' logged and warehouse stock deducted.", 201);
    }

    /**
     * POST /api/installer/projects/{id}/proofs/{proofCode}
     * Upload any of the 21 geotagged thin-bar photos (incl. state & central security cheques).
     * Auto-advances to documentation when all 21 mandatory proofs are uploaded.
     */
    public function uploadProof(Request $request, int $id, string $proofCode)
    {
        $project = Project::findOrFail($id);
        $this->authorizeInstallerProject($request->user(), $project);

        if (!in_array($proofCode, ProjectInstallerProof::PROOF_CODES, true)) {
            return $this->apiError("Invalid proof code '{$proofCode}'.", 422);
        }

        $validated = $request->validate([
            'photo' => 'required|image|mimes:jpeg,jpg,png,webp|max:10240',
            'latitude' => 'required|numeric|between:-90,90',
            'longitude' => 'required|numeric|between:-180,180',
            'remarks' => 'nullable|string|max:500',
        ]);

        $lat = (float) $validated['latitude'];
        $lng = (float) $validated['longitude'];

        $stored = $this->r2->uploadGeoTaggedPhoto(
            $request->file('photo'),
            "projects/{$project->id}/proofs/{$proofCode}",
            $lat,
            $lng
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
                    'captured_at' => now(),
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

        $freshProject = $project->fresh();
        $autoAdvanced = false;
        if ($freshProject->allMandatoryProofsUploaded() && $freshProject->current_stage === 'installers_onsite') {
            $freshProject = $this->workflow->transferToDocumentators($freshProject, $request->user());
            $autoAdvanced = true;
        }

        return $this->apiSuccess([
            'proof' => $proof,
            'photo_r2_url' => $stored['url'],
            'size_kb' => $stored['size_kb'],
            'proof_progress_percent' => $freshProject->proofProgressPercent(),
            'missing_proof_codes' => $freshProject->missingProofCodes(),
            'auto_advanced_to_documentation' => $autoAdvanced,
            'project' => $freshProject,
        ], $autoAdvanced
            ? "Proof '{$proofCode}' uploaded. All 21 proofs complete — auto-forwarded to Documentation Team!"
            : "Proof '{$proofCode}' uploaded with GPS timestamp bar.");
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
