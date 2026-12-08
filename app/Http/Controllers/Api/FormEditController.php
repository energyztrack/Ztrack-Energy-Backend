<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Resources\ProjectResource;
use App\Http\Resources\SubsidyProjectResource;
use App\Models\InventoryItem;
use App\Models\InventoryTransaction;
use App\Models\Lead;
use App\Models\Project;
use App\Models\ProjectEquipmentSerial;
use App\Models\ProjectKycDocument;
use App\Models\ProjectSubsidyAndCollection;
use App\Models\ProjectUpdate;
use App\Models\SiteAssessmentForm;
use App\Services\AuditLogService;
use App\Services\PdfDocumentService;
use App\Services\ProjectWorkflowService;
use App\Services\R2MediaService;
use App\Support\DocumentFilenameHelper;
use App\Support\EditPermissions;
use App\Support\InventoryStockGuard;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class FormEditController extends Controller
{
    public function __construct(
        private R2MediaService $r2,
        private PdfDocumentService $pdf,
        private ProjectWorkflowService $workflow
    ) {}

    /**
     * PUT /api/site-assessments/{id}
     * Edit saved Site Assessment Form fields, re-run consumer detail discrepancy check if consumer info changed,
     * and regenerate assessment_pdf_r2_url on Cloudflare R2.
     */
    public function updateSiteAssessment(Request $request, int $id)
    {
        $form = SiteAssessmentForm::with(['lead.project', 'filledBy'])->findOrFail($id);
        $user = $request->user();

        abort_unless(
            EditPermissions::canEditSiteAssessment($user, $form->lead, $form->lead?->project),
            403,
            'You are not permitted to edit this site assessment form at the current stage.'
        );

        if (is_string($request->input('custom_fields_json')) && $request->input('custom_fields_json') !== '') {
            $decoded = json_decode($request->input('custom_fields_json'), true);
            if (is_array($decoded)) {
                $request->merge(['custom_fields_json' => $decoded]);
            }
        }

        $validated = $request->validate([
            'site_consumer_name' => 'sometimes|nullable|string|max:255',
            'site_phone' => 'sometimes|nullable|string|regex:/^[0-9]{10,15}$/',
            'site_address' => 'sometimes|nullable|string|max:1000',
            'site_connection_type' => 'sometimes|nullable|in:residential,commercial,rwa_society',

            'date_of_dev_done' => 'sometimes|nullable|date',
            'client_name' => 'sometimes|nullable|string|max:255',
            'ca_number' => 'sometimes|nullable|string|max:60',
            'state_name' => 'sometimes|nullable|string|max:80',
            'location' => 'sometimes|nullable|string|max:255',
            'no_of_floors' => 'sometimes|nullable|integer|min:1|max:50',
            'project_capacity' => 'sometimes|nullable|numeric|min:0.5|max:2000',
            'no_of_modules' => 'sometimes|nullable|integer|min:1',
            'module_wp' => 'sometimes|nullable|integer|min:100|max:2000',
            'inverter_capacity' => 'sometimes|nullable|string|max:60',
            'inverter_make' => 'sometimes|nullable|string|max:120',
            'module_make' => 'sometimes|nullable|string|max:120',
            'rcc_slab_thickness' => 'sometimes|nullable|string|max:60',
            'ac_cable_length' => 'sometimes|nullable|string|max:60',
            'dc_cable_length' => 'sometimes|nullable|string|max:60',
            'conduit_length' => 'sometimes|nullable|string|max:60',
            'earthing_cable_length' => 'sometimes|nullable|string|max:60',
            'existing_battery_dg' => 'sometimes|nullable|string|max:120',
            'la_cable_length' => 'sometimes|nullable|string|max:60',
            'metallic_shed_tilt' => 'sometimes|nullable|string|max:60',
            'shed_structure_type' => 'sometimes|nullable|string|max:100',
            'roof_type' => 'sometimes|string|max:100',
            'shed_tilt_direction' => 'sometimes|nullable|string|max:60',
            'structure_type_rcc' => 'sometimes|nullable|string|max:100',
            'overhang_possibility' => 'sometimes|nullable|string|max:100',
            'structure_height' => 'sometimes|nullable|string|max:60',
            'remark_details' => 'sometimes|nullable|string|max:2000',
            'solar_consultant' => 'sometimes|nullable|string|max:150',
            'project_coordinator' => 'sometimes|nullable|string|max:150',
            'custom_fields_json' => 'sometimes|nullable|array',
        ]);

        if (array_key_exists('custom_fields_json', $validated)) {
            $this->workflow->validateDynamicFields('site_assessment_form', $validated['custom_fields_json'] ?? []);
        }

        $pdfResult = null;
        $oldPdfUrl = null;

        try {
            [$freshForm, $freshLead, $pdfResult, $discrepancy, $oldPdfUrl] = DB::transaction(function () use ($form, $validated, $user, &$pdfResult) {
                /** @var SiteAssessmentForm $lockedForm */
                $lockedForm = SiteAssessmentForm::where('id', $form->id)->lockForUpdate()->firstOrFail();
                /** @var Lead $lockedLead */
                $lockedLead = Lead::with('project')->where('id', $lockedForm->lead_id)->lockForUpdate()->firstOrFail();

                $before = $lockedForm->toArray();
                $oldPdfUrl = $lockedForm->assessment_pdf_r2_url;

                $onsiteKeys = ['site_consumer_name', 'site_phone', 'site_address', 'site_connection_type'];
                $onsiteSent = false;
                $mergedOnsite = is_array($lockedForm->onsite_consumer_json) ? $lockedForm->onsite_consumer_json : [];

                foreach ($onsiteKeys as $k) {
                    if (array_key_exists($k, $validated)) {
                        $onsiteSent = true;
                        if ($validated[$k] !== null && $validated[$k] !== '') {
                            $mergedOnsite[$k] = $validated[$k];
                        } else {
                            unset($mergedOnsite[$k]);
                        }
                    }
                }

                $assessmentFields = array_diff_key($validated, array_flip($onsiteKeys));
                if (array_key_exists('ca_number', $assessmentFields)) {
                    $trimmedCa = trim((string) ($assessmentFields['ca_number'] ?? ''));
                    $assessmentFields['ca_number'] = $trimmedCa !== '' ? $trimmedCa : null;
                }
                foreach (['date_of_dev_done', 'client_name', 'project_capacity'] as $nonNullCol) {
                    if (array_key_exists($nonNullCol, $assessmentFields) && ($assessmentFields[$nonNullCol] === null || $assessmentFields[$nonNullCol] === '')) {
                        unset($assessmentFields[$nonNullCol]);
                    }
                }
                if ($onsiteSent) {
                    $assessmentFields['onsite_consumer_json'] = $mergedOnsite;
                }

                if (!empty($assessmentFields)) {
                    $lockedForm->update($assessmentFields);
                }

                $leadUpdates = [];
                if (array_key_exists('custom_fields_json', $validated)) {
                    $leadUpdates['custom_fields_json'] = $validated['custom_fields_json'] ?: null;
                }
                if (array_key_exists('ca_number', $assessmentFields)) {
                    $leadUpdates['ca_number'] = $assessmentFields['ca_number'];
                }
                if (!empty($leadUpdates)) {
                    $lockedLead->update($leadUpdates);
                }

                $discrepancy = null;
                if ($onsiteSent && ($user->isAdmin() || $user->sub_role === 'sales_executive')) {
                    $discrepancy = $this->workflow->recheckConsumerDiscrepancy($lockedLead, $lockedForm->fresh(), $user);
                }

                $pdfResult = $this->pdf->generateSiteAssessmentPdf(
                    $lockedForm->fresh(),
                    $lockedLead->fresh(),
                    $lockedForm->filledBy ?? $user
                );
                $lockedForm->update(['assessment_pdf_r2_url' => $pdfResult['path']]);

                AuditLogService::record($user, 'EDITED_SITE_ASSESSMENT', 'site_assessment_forms', $lockedForm->id, [
                    'lead_id' => $lockedLead->id,
                    'before' => $before,
                    'changes' => $validated,
                    'assessment_pdf_r2_key' => $pdfResult['path'],
                    'discrepancy_detected' => $discrepancy !== null,
                ]);

                return [
                    $lockedForm->fresh(),
                    $lockedLead->fresh(['project', 'quotations', 'siteAssessmentForm']),
                    $pdfResult,
                    $discrepancy,
                    $oldPdfUrl,
                ];
            });
        } catch (\Throwable $e) {
            if (!empty($pdfResult['path'])) {
                $this->r2->delete($pdfResult['path']);
            }
            throw $e;
        }

        if ($oldPdfUrl && $oldPdfUrl !== $pdfResult['path']) {
            $this->r2->delete($oldPdfUrl);
        }

        Cache::forget('ztrack:admin:overview:v1');

        return $this->apiSuccess([
            'site_assessment_form' => $this->r2->signPayloadColumns($freshForm->toArray(), [
                'assessment_pdf_r2_url',
                'dev_done_by_sign_url',
                'client_signature_url',
            ]),
            'assessment_pdf_r2_url' => $this->r2->getSignedUrl($freshForm->assessment_pdf_r2_url),
            'discrepancy_detected' => $discrepancy !== null,
            'discrepancy_pdf_r2_url' => $this->r2->getSignedUrl($discrepancy?->discrepancy_pdf_r2_url),
            'edit_permissions' => EditPermissions::forLead($user, $freshLead),
        ], 'Site Assessment Form updated and PDF regenerated.');
    }

    /**
     * POST /api/projects/{id}/documents/update
     * Multipart replacement of individual KYC, Agreement, Notary, or Documentator Compiled PDF slots on R2.
     */
    public function updateDocuments(Request $request, int $id)
    {
        $project = Project::with(['lead.latestSiteVisit', 'kycDocuments', 'siteAssessmentForm'])->findOrFail($id);
        $user = $request->user();

        $allowed = EditPermissions::editableKycSlots($user, $project);
        $allSlots = array_merge(EditPermissions::KYC_SLOTS, EditPermissions::DOCUMENTATOR_SLOTS);
        $requested = array_values(array_filter(array_keys($allSlots), fn (string $slot) => $request->hasFile($slot)));

        if (empty($requested)) {
            return $this->apiError('Attach at least one document file.', 422);
        }

        $disallowed = array_values(array_diff($requested, $allowed));
        if (!empty($disallowed)) {
            abort(403, 'You are not permitted to replace: ' . implode(', ', $disallowed) . '.');
        }

        $rules = [
            'latitude' => 'nullable|numeric|between:-90,90',
            'longitude' => 'nullable|numeric|between:-180,180',
            'captured_at' => 'nullable|date',
            'captured_at_formatted' => 'nullable|string|max:120',
            'remarks' => 'nullable|string|max:1000',
        ];
        foreach ($requested as $slot) {
            $rules[$slot] = match ($allSlots[$slot]['kind']) {
                'image' => 'required|image|mimes:jpeg,jpg,png,webp|max:10240',
                'image_or_pdf' => 'required|file|mimes:pdf,jpeg,jpg,png|max:15360',
                'pdf' => 'required|file|mimes:pdf|max:20480',
            };
        }

        $validated = $request->validate($rules);

        $existingKyc = $project->kycDocuments;
        $lead = $project->lead;
        $lat = isset($validated['latitude'])
            ? (float) $validated['latitude']
            : ($existingKyc?->latitude !== null
                ? (float) $existingKyc->latitude
                : ($lead?->latitude !== null
                    ? (float) $lead->latitude
                    : ($lead?->latestSiteVisit?->visit_lat !== null ? (float) $lead->latestSiteVisit->visit_lat : null)));
        $lng = isset($validated['longitude'])
            ? (float) $validated['longitude']
            : ($existingKyc?->longitude !== null
                ? (float) $existingKyc->longitude
                : ($lead?->longitude !== null
                    ? (float) $lead->longitude
                    : ($lead?->latestSiteVisit?->visit_lng !== null ? (float) $lead->latestSiteVisit->visit_lng : null)));
        $capturedAt = $validated['captured_at'] ?? null;
        $capturedAtFormatted = $validated['captured_at_formatted'] ?? null;

        $leadId = $project->lead_id;
        $dirMap = [
            'aadhaar_front' => "leads/{$leadId}/kyc/aadhaar_front",
            'aadhaar_back' => "leads/{$leadId}/kyc/aadhaar_back",
            'pan_front' => "leads/{$leadId}/kyc/pan_front",
            'cancelled_cheque_image' => "leads/{$leadId}/kyc/cancelled_cheque",
            'installation_site_image' => "leads/{$leadId}/site",
            'consumer_signature_image' => "leads/{$leadId}/kyc/signature",
            'state_subsidy_security_cheque' => "leads/{$leadId}/kyc/state_security_cheque",
            'central_subsidy_security_cheque' => "leads/{$leadId}/kyc/central_security_cheque",
            'electricity_bill_pdf' => "leads/{$leadId}/kyc/electricity_bill",
            'vendor_customer_agreement_pdf' => "leads/{$leadId}/kyc/agreement",
            'documentator_compiled_pdf' => "projects/{$project->id}/documents/compiled",
            'notary_document_pdf' => "projects/{$project->id}/documents/notary",
        ];

        $storedFiles = [];
        $uploadedPaths = [];

        try {
            foreach ($requested as $slot) {
                $file = $request->file($slot);
                $dir = $dirMap[$slot] ?? "projects/{$project->id}/documents/{$slot}";
                $kind = $allSlots[$slot]['kind'];
                $cleanFilename = DocumentFilenameHelper::forKycSlot($slot, $lead, $project, $file->getClientOriginalExtension());

                $isCleanDoc = R2MediaService::isCleanDocumentSlot($slot);

                if ($kind === 'image') {
                    $stored = $isCleanDoc
                        ? $this->r2->uploadCleanDocument($file, $dir, null, $cleanFilename)
                        : $this->r2->stampAndUpload($file, $dir, $lat, $lng, $capturedAt, null, $lead ?? $project, $capturedAtFormatted, $cleanFilename);
                } elseif ($kind === 'image_or_pdf') {
                    $stored = $this->r2->uploadPhotoOrPdf($file, $dir, $lat, $lng, $capturedAt, $lead ?? $project, $capturedAtFormatted, $cleanFilename);
                } else {
                    $stored = $this->r2->uploadRawFile($file, $dir, null, $cleanFilename);
                }

                $storedFiles[$slot] = $stored;
                if (!empty($stored['path'])) {
                    $uploadedPaths[] = $stored['path'];
                }
            }

            $kyc = DB::transaction(function () use ($project, $user, $requested, $storedFiles, $allSlots, $lat, $lng, $validated) {
                /** @var Project $lockedProject */
                $lockedProject = Project::with('siteAssessmentForm')->where('id', $project->id)->lockForUpdate()->firstOrFail();

                $kyc = ProjectKycDocument::where('lead_id', $lockedProject->lead_id)->lockForUpdate()->first();
                if (!$kyc) {
                    $kyc = ProjectKycDocument::create([
                        'lead_id' => $lockedProject->lead_id,
                        'project_id' => $lockedProject->id,
                        'uploaded_by_user_id' => $user->id,
                        'verification_status' => 'pending',
                    ]);
                }

                $locations = is_array($kyc->artifact_locations_json) ? $kyc->artifact_locations_json : [];
                $updateData = ['project_id' => $kyc->project_id ?? $lockedProject->id];
                $auditDiff = [];

                foreach ($storedFiles as $slot => $stored) {
                    $col = $allSlots[$slot]['column'];
                    $auditDiff[$slot] = [
                        'old' => $kyc->{$col},
                        'new' => $stored['path'],
                    ];
                    $updateData[$col] = $stored['path'];

                    if ($allSlots[$slot]['kind'] === 'image') {
                        $isCleanDoc = R2MediaService::isCleanDocumentSlot($slot);
                        $locations[$slot] = $isCleanDoc
                            ? [
                                'url' => $stored['path'],
                                'latitude' => null,
                                'longitude' => null,
                                'location_map_url' => null,
                                'stamped_at' => null,
                                'geotagged' => false,
                            ]
                            : [
                                'url' => $stored['path'],
                                'latitude' => $lat,
                                'longitude' => $lng,
                                'location_map_url' => $stored['location_map_url'] ?? $this->r2->buildGoogleMapsUrl($lat, $lng),
                                'stamped_at' => $stored['stamped_at'] ?? now('Asia/Kolkata')->toIso8601String(),
                                'geotagged' => true,
                            ];
                    }
                }
                $updateData['artifact_locations_json'] = $locations;

                $kycSlotKeys = array_keys(EditPermissions::KYC_SLOTS);
                if (!empty(array_intersect($requested, $kycSlotKeys))) {
                    $updateData['verification_status'] = 'pending';
                    $updateData['verified_by'] = null;
                    $updateData['verified_at'] = null;
                }

                $kyc->update($updateData);

                if (in_array('consumer_signature_image', $requested, true) && $lockedProject->siteAssessmentForm) {
                    $lockedProject->siteAssessmentForm->update([
                        'client_signature_url' => $updateData['consumer_signature_image_r2_url'],
                    ]);
                }

                if (
                    !$lockedProject->documentator_id
                    && $user->sub_role === 'documentator'
                    && !empty(array_intersect($requested, array_keys(EditPermissions::DOCUMENTATOR_SLOTS)))
                ) {
                    $lockedProject->update(['documentator_id' => $user->id]);
                }

                ProjectUpdate::create([
                    'project_id' => $lockedProject->id,
                    'user_id' => $user->id,
                    'update_text' => 'Updated project documents (' . implode(', ', $requested) . ')'
                        . (!empty($validated['remarks']) ? (': ' . $validated['remarks']) : '.'),
                    'update_type' => 'documents_updated',
                ]);

                AuditLogService::record($user, 'REPLACED_PROJECT_DOCUMENTS', 'project_kyc_documents', $kyc->id, [
                    'project_id' => $lockedProject->id,
                    'slots' => $auditDiff,
                ]);

                return $kyc->fresh();
            });
        } catch (\Throwable $e) {
            foreach ($uploadedPaths as $path) {
                $this->r2->delete($path);
            }
            throw $e;
        }

        Cache::forget('ztrack:admin:overview:v1');

        $freshProject = Project::with([
            'lead.siteVisits',
            'lead.quotations',
            'approvedQuote',
            'teleSales:id,custom_id,name,phone',
            'salesExecutive:id,custom_id,name,phone',
            'installer:id,custom_id,name,phone',
            'documentator:id,custom_id,name,phone',
            'subsidyTeam:id,custom_id,name,phone',
            'collectionTeam:id,custom_id,name,phone',
            'siteAssessmentForm',
            'kycDocuments',
            'discrepancies',
            'equipmentSerials.inventoryItem:id,sku,item_name,category',
            'installerProofs',
            'subsidyAndCollection',
            'updates.user:id,custom_id,name,role,sub_role',
        ])->findOrFail($project->id);

        return $this->apiSuccess([
            'kyc_documents' => $this->r2->signPayloadColumns($kyc->toArray(), R2MediaService::KYC_URL_COLUMNS),
            'replaced_slots' => $requested,
            'project' => (new ProjectResource($freshProject))->toArray($request),
            'edit_permissions' => EditPermissions::forProject($user, $freshProject),
        ], 'Documents updated successfully.');
    }

    /**
     * PUT /api/projects/{id}/equipment-serials/{serialId}
     * Edit an equipment serial/quantity and atomically adjust inventory_items stock + inventory_transactions.
     */
    public function updateEquipmentSerial(Request $request, int $id, int $serialId)
    {
        $project = Project::findOrFail($id);
        $serial = ProjectEquipmentSerial::where('project_id', $project->id)->findOrFail($serialId);
        $user = $request->user();

        abort_unless(
            EditPermissions::canEditEquipmentSerials($user, $project),
            403,
            'You are not permitted to edit equipment serials at the current project stage.'
        );

        if ($request->has('serial_number') && is_string($request->input('serial_number'))) {
            $request->merge(['serial_number' => strtoupper(trim($request->input('serial_number')))]);
        }

        $validated = $request->validate([
            'serial_number' => [
                'sometimes',
                'string',
                'max:120',
                Rule::unique('project_equipment_serials', 'serial_number')->ignore($serial->id),
            ],
            'quantity_used' => 'sometimes|integer|min:1|max:10000',
            'inventory_item_id' => 'sometimes|exists:inventory_items,id',
            'equipment_type' => ['sometimes', Rule::in(ProjectEquipmentSerial::EQUIPMENT_TYPES)],
            'make_and_type' => 'nullable|string|max:150',
            'panel_capacity_wp' => 'nullable|integer|min:1',
        ]);

        [$updatedSerial, $balanceAfter] = DB::transaction(function () use ($project, $serial, $validated, $user) {
            /** @var ProjectEquipmentSerial $lockedSerial */
            $lockedSerial = ProjectEquipmentSerial::where('project_id', $project->id)
                ->where('id', $serial->id)
                ->lockForUpdate()
                ->firstOrFail();

            $before = $lockedSerial->toArray();
            $oldItemId = (int) $lockedSerial->inventory_item_id;
            $newItemId = (int) ($validated['inventory_item_id'] ?? $oldItemId);
            $oldQty = max(1, (int) $lockedSerial->quantity_used);
            $newQty = max(1, (int) ($validated['quantity_used'] ?? $oldQty));

            $itemIds = array_values(array_unique([$oldItemId, $newItemId]));
            sort($itemIds);
            $items = InventoryItem::whereIn('id', $itemIds)
                ->orderBy('id')
                ->lockForUpdate()
                ->get()
                ->keyBy('id');

            $stockDeltas = [];
            $finalBalance = null;
            $targetSerialNumber = $validated['serial_number'] ?? $lockedSerial->serial_number;

            if ($oldItemId === $newItemId) {
                $item = $items->get($oldItemId);
                if (!$item) {
                    throw ValidationException::withMessages(['inventory_item_id' => 'Inventory SKU not found.']);
                }
                $delta = $newQty - $oldQty;
                if ($delta > 0) {
                    InventoryStockGuard::assertSufficient($item, $delta);
                    $item->decrement('available_quantity', $delta, ['updated_by' => $user->id]);
                    $newBalance = (int) $item->fresh()->available_quantity;
                    InventoryTransaction::create([
                        'inventory_item_id' => $item->id,
                        'user_id' => $user->id,
                        'project_id' => $project->id,
                        'transaction_type' => 'installer_out',
                        'quantity_change' => -$delta,
                        'balance_after' => $newBalance,
                        'remarks' => "Serial {$targetSerialNumber} quantity increased ({$oldQty} -> {$newQty}) on project #{$project->id}",
                        'created_at' => now(),
                    ]);
                    $stockDeltas[] = ['inventory_item_id' => $item->id, 'change' => -$delta, 'balance_after' => $newBalance];
                    $finalBalance = $newBalance;
                } elseif ($delta < 0) {
                    $restock = abs($delta);
                    $item->increment('available_quantity', $restock, ['updated_by' => $user->id]);
                    $newBalance = (int) $item->fresh()->available_quantity;
                    InventoryTransaction::create([
                        'inventory_item_id' => $item->id,
                        'user_id' => $user->id,
                        'project_id' => $project->id,
                        'transaction_type' => 'installer_return',
                        'quantity_change' => $restock,
                        'balance_after' => $newBalance,
                        'remarks' => "Serial {$targetSerialNumber} quantity reduced ({$oldQty} -> {$newQty}) on project #{$project->id}",
                        'created_at' => now(),
                    ]);
                    $stockDeltas[] = ['inventory_item_id' => $item->id, 'change' => $restock, 'balance_after' => $newBalance];
                    $finalBalance = $newBalance;
                } else {
                    $finalBalance = (int) $item->available_quantity;
                }
            } else {
                $oldItem = $items->get($oldItemId);
                $newItem = $items->get($newItemId);
                if (!$oldItem || !$newItem) {
                    throw ValidationException::withMessages(['inventory_item_id' => 'Referenced inventory SKU does not exist.']);
                }

                InventoryStockGuard::assertSufficient($newItem, $newQty);

                $oldItem->increment('available_quantity', $oldQty, ['updated_by' => $user->id]);
                $oldNewBal = (int) $oldItem->fresh()->available_quantity;
                InventoryTransaction::create([
                    'inventory_item_id' => $oldItem->id,
                    'user_id' => $user->id,
                    'project_id' => $project->id,
                    'transaction_type' => 'installer_return',
                    'quantity_change' => $oldQty,
                    'balance_after' => $oldNewBal,
                    'remarks' => "Serial {$lockedSerial->serial_number} switched away from SKU {$oldItem->sku} on project #{$project->id}",
                    'created_at' => now(),
                ]);
                $stockDeltas[] = ['inventory_item_id' => $oldItem->id, 'change' => $oldQty, 'balance_after' => $oldNewBal];

                $newItem->decrement('available_quantity', $newQty, ['updated_by' => $user->id]);
                $newNewBal = (int) $newItem->fresh()->available_quantity;
                InventoryTransaction::create([
                    'inventory_item_id' => $newItem->id,
                    'user_id' => $user->id,
                    'project_id' => $project->id,
                    'transaction_type' => 'installer_out',
                    'quantity_change' => -$newQty,
                    'balance_after' => $newNewBal,
                    'remarks' => "Serial {$targetSerialNumber} assigned to SKU {$newItem->sku} on project #{$project->id}",
                    'created_at' => now(),
                ]);
                $stockDeltas[] = ['inventory_item_id' => $newItem->id, 'change' => -$newQty, 'balance_after' => $newNewBal];
                $finalBalance = $newNewBal;
            }

            $lockedSerial->update($validated);
            $fresh = $lockedSerial->fresh('inventoryItem');

            ProjectUpdate::create([
                'project_id' => $project->id,
                'user_id' => $user->id,
                'update_text' => "Updated equipment serial '{$fresh->serial_number}' (Qty: {$fresh->quantity_used}).",
                'update_type' => 'equipment_serial_edited',
            ]);

            AuditLogService::record($user, 'EDITED_EQUIPMENT_SERIAL', 'project_equipment_serials', $lockedSerial->id, [
                'project_id' => $project->id,
                'before' => $before,
                'after' => $fresh->toArray(),
                'stock_deltas' => $stockDeltas,
            ]);

            return [$fresh, $finalBalance];
        });

        InventoryStockGuard::flushAdminKpiCache();

        return $this->apiSuccess([
            'equipment_serial' => $updatedSerial,
            'inventory_balance_after' => $balanceAfter,
        ], 'Equipment serial updated and inventory adjusted.');
    }

    /**
     * DELETE /api/projects/{id}/equipment-serials/{serialId}
     * Delete an equipment serial and atomically restock inventory_items + log inventory_transactions.
     */
    public function destroyEquipmentSerial(Request $request, int $id, int $serialId)
    {
        $project = Project::findOrFail($id);
        $serial = ProjectEquipmentSerial::where('project_id', $project->id)->findOrFail($serialId);
        $user = $request->user();

        abort_unless(
            EditPermissions::canEditEquipmentSerials($user, $project),
            403,
            'You are not permitted to delete equipment serials at the current project stage.'
        );

        [$qty, $newBalance] = DB::transaction(function () use ($project, $serial, $user) {
            /** @var ProjectEquipmentSerial $lockedSerial */
            $lockedSerial = ProjectEquipmentSerial::where('project_id', $project->id)
                ->where('id', $serial->id)
                ->lockForUpdate()
                ->firstOrFail();

            $item = InventoryItem::where('id', $lockedSerial->inventory_item_id)
                ->lockForUpdate()
                ->firstOrFail();

            $qty = max(1, (int) $lockedSerial->quantity_used);
            $item->increment('available_quantity', $qty, ['updated_by' => $user->id]);
            $newBalance = (int) $item->fresh()->available_quantity;

            InventoryTransaction::create([
                'inventory_item_id' => $item->id,
                'user_id' => $user->id,
                'project_id' => $project->id,
                'transaction_type' => 'installer_return',
                'quantity_change' => $qty,
                'balance_after' => $newBalance,
                'remarks' => "Serial {$lockedSerial->serial_number} removed from project #{$project->id} (restock)",
                'created_at' => now(),
            ]);

            $before = $lockedSerial->toArray();
            $serialNumber = $lockedSerial->serial_number;
            $removedId = $lockedSerial->id;
            $lockedSerial->delete();

            ProjectUpdate::create([
                'project_id' => $project->id,
                'user_id' => $user->id,
                'update_text' => "Removed equipment serial '{$serialNumber}' and restocked {$qty} unit(s).",
                'update_type' => 'equipment_serial_deleted',
            ]);

            AuditLogService::record($user, 'DELETED_EQUIPMENT_SERIAL', 'project_equipment_serials', $removedId, [
                'project_id' => $project->id,
                'before' => $before,
                'restocked_quantity' => $qty,
                'balance_after' => $newBalance,
            ]);

            return [$qty, $newBalance];
        });

        InventoryStockGuard::flushAdminKpiCache();

        return $this->apiSuccess([
            'deleted_id' => $serialId,
            'restocked_quantity' => $qty,
            'inventory_balance_after' => $newBalance,
        ], 'Equipment serial deleted and inventory restocked.');
    }

    /**
     * PUT /api/projects/{id}/subsidy-details
     * Role-scoped field-level edit for subsidy_team, collection_team, admin, and super_admin.
     */
    public function updateSubsidyDetails(Request $request, int $id)
    {
        $project = Project::findOrFail($id);
        $user = $request->user();
        $allowed = EditPermissions::editableSubsidyFields($user, $project);

        abort_if(
            empty($allowed),
            403,
            'You are not permitted to edit subsidy or collection details for this project.'
        );

        $validated = $request->validate([
            'central_app_no' => 'nullable|string|max:100',
            'central_subsidy_status' => 'nullable|in:not_processed,pending,in_progress,disbursed,subsidy_disbursed,subsidy_reimbursed,received',
            'central_portal_stage' => 'nullable|string|max:60',
            'central_expected_amount' => 'nullable|numeric|min:0',
            'central_disbursed_amount' => 'nullable|numeric|min:0',
            'central_received_amount' => 'nullable|numeric|min:0',

            'state_app_no' => 'nullable|string|max:100',
            'state_subsidy_status' => 'nullable|in:not_processed,pending,in_progress,disbursed,subsidy_disbursed,subsidy_reimbursed,received',
            'state_portal_stage' => 'nullable|string|max:60',
            'state_expected_amount' => 'nullable|numeric|min:0',
            'state_disbursed_amount' => 'nullable|numeric|min:0',
            'state_received_amount' => 'nullable|numeric|min:0',

            'collection_remarks' => 'nullable|string|max:1000',
        ]);

        $allKnownFields = array_merge(EditPermissions::SUBSIDY_FIELDS, EditPermissions::COLLECTION_FIELDS);
        $input = [];
        foreach ($allKnownFields as $field) {
            if ($request->has($field)) {
                $input[$field] = $validated[$field] ?? null;
            }
        }

        $disallowed = array_values(array_diff(array_keys($input), $allowed));
        if (!empty($disallowed)) {
            abort(403, 'You cannot edit: ' . implode(', ', $disallowed) . '.');
        }

        if (empty($input)) {
            return $this->apiError('Provide at least one field to update.', 422);
        }

        if (array_key_exists('central_subsidy_status', $input)) {
            if ($input['central_subsidy_status'] === null) {
                unset($input['central_subsidy_status']);
            } else {
                $input['central_subsidy_status'] = ProjectSubsidyAndCollection::normalizeStatus($input['central_subsidy_status']);
            }
        }
        if (array_key_exists('state_subsidy_status', $input)) {
            if ($input['state_subsidy_status'] === null) {
                unset($input['state_subsidy_status']);
            } else {
                $input['state_subsidy_status'] = ProjectSubsidyAndCollection::normalizeStatus($input['state_subsidy_status']);
            }
        }

        foreach (['central_expected_amount', 'central_received_amount', 'state_expected_amount', 'state_received_amount'] as $nonNullMoneyCol) {
            if (array_key_exists($nonNullMoneyCol, $input) && $input[$nonNullMoneyCol] === null) {
                $input[$nonNullMoneyCol] = 0;
            }
        }

        $result = DB::transaction(function () use ($project, $input, $user) {
            /** @var Project $lockedProject */
            $lockedProject = Project::where('id', $project->id)->lockForUpdate()->firstOrFail();

            if ($user->role === 'employee' && $user->sub_role === 'subsidy_team' && !$lockedProject->subsidy_team_id) {
                $lockedProject->update(['subsidy_team_id' => $user->id]);
            }
            if ($user->role === 'employee' && $user->sub_role === 'collection_team' && !$lockedProject->collection_team_id) {
                $lockedProject->update(['collection_team_id' => $user->id]);
            }

            $record = ProjectSubsidyAndCollection::where('project_id', $lockedProject->id)
                ->lockForUpdate()
                ->first();

            if (!$record) {
                $record = ProjectSubsidyAndCollection::create([
                    'project_id' => $lockedProject->id,
                    'central_subsidy_status' => 'not_processed',
                    'state_subsidy_status' => 'not_processed',
                ]);
            }

            $before = $record->toArray();

            $record->fill($input);
            $record->updated_by_user_id = $user->id;
            $record->skipObserverAlert = true;
            $record->save();

            $freshRecord = $record->fresh();

            $centralJustDisbursed = in_array($freshRecord->central_subsidy_status, ProjectSubsidyAndCollection::DISBURSED_STATUSES, true)
                && !in_array($before['central_subsidy_status'] ?? null, ProjectSubsidyAndCollection::DISBURSED_STATUSES, true);
            $stateJustDisbursed = in_array($freshRecord->state_subsidy_status, ProjectSubsidyAndCollection::DISBURSED_STATUSES, true)
                && !in_array($before['state_subsidy_status'] ?? null, ProjectSubsidyAndCollection::DISBURSED_STATUSES, true);
            $needsCollectionStageMove = $freshRecord->isDisbursed()
                && !in_array($lockedProject->current_stage, ['subsidy_collection', 'closed'], true);

            $alertTriggered = false;
            if ($freshRecord->isDisbursed() && ($centralJustDisbursed || $stateJustDisbursed || $needsCollectionStageMove)) {
                $alertTriggered = $this->workflow->handleSubsidyDisbursedTransition($freshRecord, $user->id);
            }

            AuditLogService::record($user, 'EDITED_SUBSIDY_DETAILS', 'project_subsidy_and_collections', $freshRecord->id, [
                'project_id' => $lockedProject->id,
                'before' => $before,
                'after' => $freshRecord->toArray(),
                'collection_alert_triggered' => $alertTriggered,
            ]);

            return [
                'subsidy' => $freshRecord,
                'alert_triggered' => $alertTriggered,
            ];
        });

        Cache::forget('ztrack:admin:overview:v1');

        $freshProject = $project->fresh(['lead', 'kycDocuments', 'subsidyAndCollection', 'collectionTeam:id,custom_id,name']);

        return $this->apiSuccess([
            'subsidy' => $result['subsidy'],
            'collection_alert_triggered' => $result['alert_triggered'],
            'project' => (new SubsidyProjectResource($freshProject))->toArray($request),
            'edit_permissions' => [
                'subsidy_fields' => EditPermissions::editableSubsidyFields($user, $freshProject),
            ],
        ], 'Subsidy & collection details updated successfully.');
    }
}
