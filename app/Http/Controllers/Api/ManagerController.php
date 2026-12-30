<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Resources\ProjectResource;
use App\Models\InventoryItem;
use App\Models\InventoryTransaction;
use App\Models\Project;
use App\Models\ProjectEquipmentSerial;
use App\Models\ProjectUpdate;
use App\Models\User;
use App\Policies\ProjectPolicy;
use App\Services\AuditLogService;
use App\Services\FcmNotificationService;
use App\Services\R2MediaService;
use App\Support\DocumentFilenameHelper;
use App\Support\EditPermissions;
use App\Support\InventoryStockGuard;
use App\Support\ProjectInventorySummary;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class ManagerController extends Controller
{
    public function __construct(
        private R2MediaService $r2,
        private FcmNotificationService $fcm
    ) {}

    /**
     * GET /api/manager/projects
     * List projects for Manager review (tab=pending|dispatched|all).
     */
    public function indexProjects(Request $request)
    {
        $user = $request->user();
        $tab = $request->input('tab', 'pending');

        $baseQuery = Project::query();
        if (!$user->isAdmin()) {
            $baseQuery->where(function ($q) use ($user) {
                $q->where('manager_id', $user->id)
                    ->orWhere(function ($stageQ) use ($user) {
                        $stageQ->whereIn('current_stage', ['manager_review', 'installers_onsite']);
                        if (!$user->isSupervisor()) {
                            $stageQ->whereNull('manager_id');
                        }
                    });
            });
        }

        if ($request->filled('pincode')) {
            $pincode = $request->input('pincode');
            $baseQuery->whereHas('lead', fn ($q) => $q->where('pincode', $pincode));
        }

        if ($request->filled('search')) {
            $term = '%' . trim((string) $request->input('search')) . '%';
            $baseQuery->where(function ($q) use ($term) {
                $q->where('project_code', 'like', $term)
                    ->orWhereHas('lead', function ($lq) use ($term) {
                        $lq->where('consumer_name', 'like', $term)
                            ->orWhere('phone', 'like', $term)
                            ->orWhere('ca_number', 'like', $term)
                            ->orWhere('reference_no', 'like', $term)
                            ->orWhere('pincode', 'like', $term);
                    });
            });
        }

        $countsRow = (clone $baseQuery)->selectRaw("
            SUM(CASE WHEN current_stage = 'manager_review' THEN 1 ELSE 0 END) as pending_count,
            SUM(CASE WHEN current_stage = 'installers_onsite' THEN 1 ELSE 0 END) as ongoing_count,
            SUM(CASE WHEN current_stage != 'manager_review' THEN 1 ELSE 0 END) as dispatched_count,
            COUNT(*) as all_count
        ")->first();

        $query = (clone $baseQuery)->with([
            'lead',
            'siteAssessmentForm',
            'approvedQuote:id,quote_number,capacity_kw,base_amount,gst_amount,net_payable,pdf_r2_url',
            'salesExecutive:id,custom_id,name,phone',
            'manager:id,custom_id,name,phone',
            'installer:id,custom_id,name,phone',
            'discrepancies:id,project_id,mismatched_fields,discrepancy_pdf_r2_url',
            'updates' => fn ($q) => $q
                ->whereIn('update_type', ['installer_unavailable', 'installer_assigned'])
                ->with('user:id,name')
                ->latest('id'),
        ])->latest();

        if ($tab === 'pending') {
            $query->where('current_stage', 'manager_review');
        } elseif (in_array($tab, ['ongoing', 'installers_onsite'], true)) {
            $query->where('current_stage', 'installers_onsite');
        } elseif ($tab === 'dispatched') {
            $query->where('current_stage', '!=', 'manager_review');
        }

        $projects = $query->paginate($this->resolvePerPage($request))->withQueryString();
        $invSummaries = ProjectInventorySummary::summarizeMany(
            $projects->getCollection()->pluck('id')->all()
        );
        $projects->getCollection()->transform(function (Project $project) use ($request, $invSummaries) {
            $invSummary = $invSummaries[(int) $project->id] ?? [
                'items' => [],
                'entries' => [],
                'solar_panel_quantity_taken' => 0,
                'solar_inverter_quantity_taken' => 0,
                'data_logger_quantity_taken' => 0,
            ];
            $returnInfo = $this->resolveInstallerReturnInfo($project);
            $payload = (new ProjectResource($project))->toArray($request);
            unset($payload['updates']);
            $discrepancy = $project->discrepancies->first();
            $payload['has_discrepancy'] = $discrepancy !== null;
            $payload['mismatched_fields'] = $discrepancy?->mismatched_fields ?? [];
            $payload['materials_count'] = count($invSummary['items']);
            $payload['solar_panel_quantity_taken'] = $invSummary['solar_panel_quantity_taken'];
            $payload['inventory_quantities_taken'] = $invSummary['items'];
            $payload['returned_by_installer'] = $returnInfo['returned_by_installer'];
            $payload['installer_unavailable_reason'] = $returnInfo['installer_unavailable_reason'];
            $payload['returned_by_installer_name'] = $returnInfo['returned_by_installer_name'];
            $payload['returned_at'] = $returnInfo['returned_at'];
            return $payload;
        });

        return $this->apiSuccess([
            'counts' => [
                'pending' => (int) ($countsRow->pending_count ?? 0),
                'ongoing' => (int) ($countsRow->ongoing_count ?? 0),
                'dispatched' => (int) ($countsRow->dispatched_count ?? 0),
                'all' => (int) ($countsRow->all_count ?? 0),
            ],
            'projects' => $projects,
        ], 'Manager projects fetched.');
    }

    /**
     * GET /api/manager/projects/{id}
     * Full project packet review + inventory SKU catalog + issued materials.
     */
    public function showProject(Request $request, int $id)
    {
        $project = Project::with([
            'lead.siteVisits',
            'lead.quotations' => fn ($q) => $q->latest(),
            'approvedQuote',
            'teleSales:id,custom_id,name,phone',
            'salesExecutive:id,custom_id,name,phone',
            'manager:id,custom_id,name,phone',
            'installer:id,custom_id,name,phone',
            'siteAssessmentForm',
            'kycDocuments',
            'discrepancies' => fn ($q) => $q->latest(),
            'equipmentSerials.inventoryItem:id,sku,item_name,category,panel_capacity_wp,make_model,unit',
            'updates.user:id,custom_id,name,role,sub_role',
        ])->findOrFail($id);

        $this->authorizeManagerProject($request->user(), $project);

        $lead = $project->lead;
        $assessment = $project->siteAssessmentForm;
        $kyc = $project->kycDocuments;
        $discrepancy = $project->discrepancies->first();
        $invSummary = ProjectInventorySummary::summarize($project->id);

        $quotations = ($lead?->quotations ?? collect())->map(fn ($q) => [
            'id' => $q->id,
            'quote_number' => $q->quote_number,
            'capacity_kw' => $q->capacity_kw,
            'panel_capacity_wp' => $q->panel_capacity_wp,
            'no_of_modules' => $q->no_of_modules,
            'inverter_capacity' => $q->inverter_capacity,
            'system_type' => $q->system_type,
            'base_amount' => $q->base_amount,
            'gst_amount' => $q->gst_amount,
            'net_payable' => $q->net_payable,
            'central_subsidy_est' => $q->central_subsidy_est,
            'state_subsidy_est' => $q->state_subsidy_est,
            'pdf_r2_url' => $q->pdf_r2_url ? $this->r2->getSignedUrl($q->pdf_r2_url) : null,
            'download_url' => $q->pdf_r2_url ? $this->r2->signedDownloadUrl('quotation', $q->id) : null,
            'download_filename' => DocumentFilenameHelper::quotation(
                $lead?->reference_no ?: $q->quote_number,
                $lead?->consumer_name
            ),
            'created_at' => optional($q->created_at)->toIso8601String(),
        ])->values();

        $salesExecFiles = ($kyc || $assessment || $lead?->latestSiteVisit) ? [
            'executive_selfie_r2_url' => $lead?->latestSiteVisit?->executive_selfie_r2_url
                ? $this->r2->getSignedUrl($lead->latestSiteVisit->executive_selfie_r2_url) : null,
            'executive_selfie_download_url' => $lead?->latestSiteVisit ? $this->r2->signedDownloadUrl('visit_selfie', $lead->latestSiteVisit->id) : null,
            'executive_selfie_filename' => $lead?->latestSiteVisit ? DocumentFilenameHelper::forMediaType('visit_selfie', $lead, $lead->latestSiteVisit->executive_selfie_r2_url) : null,
            'aadhaar_front_r2_url' => $kyc?->aadhaar_front_r2_url ? $this->r2->getSignedUrl($kyc->aadhaar_front_r2_url) : null,
            'aadhaar_front_download_url' => $kyc?->aadhaar_front_r2_url ? $this->r2->signedDownloadUrl('kyc_aadhaar_front', $kyc->id) : null,
            'aadhaar_front_filename' => $kyc?->aadhaar_front_r2_url ? DocumentFilenameHelper::forMediaType('kyc_aadhaar_front', $kyc, $kyc->aadhaar_front_r2_url) : null,
            'aadhaar_back_r2_url' => $kyc?->aadhaar_back_r2_url ? $this->r2->getSignedUrl($kyc->aadhaar_back_r2_url) : null,
            'aadhaar_back_download_url' => $kyc?->aadhaar_back_r2_url ? $this->r2->signedDownloadUrl('kyc_aadhaar_back', $kyc->id) : null,
            'aadhaar_back_filename' => $kyc?->aadhaar_back_r2_url ? DocumentFilenameHelper::forMediaType('kyc_aadhaar_back', $kyc, $kyc->aadhaar_back_r2_url) : null,
            'pan_front_r2_url' => $kyc?->pan_front_r2_url ? $this->r2->getSignedUrl($kyc->pan_front_r2_url) : null,
            'pan_front_download_url' => $kyc?->pan_front_r2_url ? $this->r2->signedDownloadUrl('kyc_pan_front', $kyc->id) : null,
            'pan_front_filename' => $kyc?->pan_front_r2_url ? DocumentFilenameHelper::forMediaType('kyc_pan_front', $kyc, $kyc->pan_front_r2_url) : null,
            'cancelled_cheque_image_r2_url' => $kyc?->cancelled_cheque_image_r2_url ? $this->r2->getSignedUrl($kyc->cancelled_cheque_image_r2_url) : null,
            'cancelled_cheque_download_url' => $kyc?->cancelled_cheque_image_r2_url ? $this->r2->signedDownloadUrl('kyc_cancelled_cheque', $kyc->id) : null,
            'cancelled_cheque_filename' => $kyc?->cancelled_cheque_image_r2_url ? DocumentFilenameHelper::forMediaType('kyc_cancelled_cheque', $kyc, $kyc->cancelled_cheque_image_r2_url) : null,
            'electricity_bill_pdf_r2_url' => $kyc?->electricity_bill_pdf_r2_url ? $this->r2->getSignedUrl($kyc->electricity_bill_pdf_r2_url) : null,
            'electricity_bill_download_url' => $kyc?->electricity_bill_pdf_r2_url ? $this->r2->signedDownloadUrl('kyc_electricity_bill', $kyc->id) : null,
            'electricity_bill_filename' => $kyc?->electricity_bill_pdf_r2_url ? DocumentFilenameHelper::forMediaType('kyc_electricity_bill', $kyc, $kyc->electricity_bill_pdf_r2_url) : null,
            'vendor_customer_agreement_pdf_r2_url' => $kyc?->vendor_customer_agreement_pdf_r2_url ? $this->r2->getSignedUrl($kyc->vendor_customer_agreement_pdf_r2_url) : null,
            'agreement_download_url' => $kyc?->vendor_customer_agreement_pdf_r2_url ? $this->r2->signedDownloadUrl('kyc_agreement', $kyc->id) : null,
            'agreement_filename' => $kyc?->vendor_customer_agreement_pdf_r2_url ? DocumentFilenameHelper::forMediaType('kyc_agreement', $kyc, $kyc->vendor_customer_agreement_pdf_r2_url) : null,
            'installation_site_image_r2_url' => $kyc?->installation_site_image_r2_url ? $this->r2->getSignedUrl($kyc->installation_site_image_r2_url) : null,
            'installation_site_download_url' => $kyc?->installation_site_image_r2_url ? $this->r2->signedDownloadUrl('kyc_site_image', $kyc->id) : null,
            'installation_site_filename' => $kyc?->installation_site_image_r2_url ? DocumentFilenameHelper::forMediaType('kyc_site_image', $kyc, $kyc->installation_site_image_r2_url) : null,
            'consumer_signature_image_r2_url' => $kyc?->consumer_signature_image_r2_url ? $this->r2->getSignedUrl($kyc->consumer_signature_image_r2_url) : null,
            'consumer_signature_download_url' => $kyc?->consumer_signature_image_r2_url ? $this->r2->signedDownloadUrl('kyc_signature', $kyc->id) : null,
            'consumer_signature_filename' => $kyc?->consumer_signature_image_r2_url ? DocumentFilenameHelper::forMediaType('kyc_signature', $kyc, $kyc->consumer_signature_image_r2_url) : null,
            'state_subsidy_security_cheque_r2_url' => $kyc?->state_subsidy_security_cheque_r2_url ? $this->r2->getSignedUrl($kyc->state_subsidy_security_cheque_r2_url) : null,
            'state_subsidy_security_cheque_download_url' => $kyc?->state_subsidy_security_cheque_r2_url ? $this->r2->signedDownloadUrl('kyc_state_security_cheque', $kyc->id) : null,
            'state_subsidy_security_cheque_filename' => $kyc?->state_subsidy_security_cheque_r2_url ? DocumentFilenameHelper::forMediaType('kyc_state_security_cheque', $kyc, $kyc->state_subsidy_security_cheque_r2_url) : null,
            'central_subsidy_security_cheque_r2_url' => $kyc?->central_subsidy_security_cheque_r2_url ? $this->r2->getSignedUrl($kyc->central_subsidy_security_cheque_r2_url) : null,
            'central_subsidy_security_cheque_download_url' => $kyc?->central_subsidy_security_cheque_r2_url ? $this->r2->signedDownloadUrl('kyc_central_security_cheque', $kyc->id) : null,
            'central_subsidy_security_cheque_filename' => $kyc?->central_subsidy_security_cheque_r2_url ? DocumentFilenameHelper::forMediaType('kyc_central_security_cheque', $kyc, $kyc->central_subsidy_security_cheque_r2_url) : null,
            'dev_done_by_sign_r2_url' => $assessment?->dev_done_by_sign_url ? $this->r2->getSignedUrl($assessment->dev_done_by_sign_url) : null,
            'dev_done_by_sign_download_url' => ($assessment && $assessment->dev_done_by_sign_url) ? $this->r2->signedDownloadUrl('assessment_dev_sign', $assessment->id) : null,
            'dev_done_by_sign_filename' => ($assessment && $assessment->dev_done_by_sign_url) ? DocumentFilenameHelper::forMediaType('assessment_dev_sign', $assessment, $assessment->dev_done_by_sign_url) : null,
            'site_assessment_pdf_r2_url' => $assessment?->assessment_pdf_r2_url ? $this->r2->getSignedUrl($assessment->assessment_pdf_r2_url) : null,
            'site_assessment_download_url' => $assessment ? $this->r2->signedDownloadUrl('site_assessment', $assessment->id) : null,
            'site_assessment_filename' => $assessment ? DocumentFilenameHelper::siteAssessment($lead?->reference_no, $lead?->consumer_name) : null,
        ] : null;

        $caNumber = $assessment?->ca_number ?: $lead?->ca_number;
        $returnInfo = $this->resolveInstallerReturnInfo($project);
        $projectPayload = (new ProjectResource($project))->toArray($request);
        $projectPayload['returned_by_installer'] = $returnInfo['returned_by_installer'];
        $projectPayload['installer_unavailable_reason'] = $returnInfo['installer_unavailable_reason'];
        $projectPayload['returned_by_installer_name'] = $returnInfo['returned_by_installer_name'];
        $projectPayload['returned_at'] = $returnInfo['returned_at'];

        return $this->apiSuccess([
            'project' => $projectPayload,
            'returned_by_installer' => $returnInfo['returned_by_installer'],
            'installer_unavailable_reason' => $returnInfo['installer_unavailable_reason'],
            'returned_by_installer_name' => $returnInfo['returned_by_installer_name'],
            'returned_at' => $returnInfo['returned_at'],
            'consumer_details' => $lead ? [
                'lead_id' => $lead->id,
                'reference_no' => $lead->reference_no,
                'consumer_name' => $lead->consumer_name,
                'phone' => $lead->phone,
                'ca_number' => $caNumber,
                'email' => $lead->email,
                'address' => $lead->address,
                'city' => $lead->city,
                'pincode' => $lead->pincode,
                'state' => $lead->state,
                'capacity_kw' => $lead->capacity_kw,
                'panel_capacity_wp' => $lead->panel_capacity_wp,
                'connection_type' => $lead->connection_type,
                'system_type' => $lead->system_type,
                'property_type' => $lead->property_type,
                'payment_mode' => $lead->payment_mode,
            ] : null,
            'site_assessment_form' => $assessment,
            'quotations' => $quotations,
            'sales_executive_files' => $salesExecFiles,
            'kyc_documents' => $kyc,
            'discrepancy' => [
                'has_mismatch' => $discrepancy !== null,
                'mismatched_fields' => $discrepancy?->mismatched_fields ?? [],
                'telesales_data' => $discrepancy?->telesales_data_json,
                'onsite_data' => $discrepancy?->onsite_data_json,
                'discrepancy_pdf_r2_url' => $discrepancy?->discrepancy_pdf_r2_url
                    ? $this->r2->getSignedUrl($discrepancy->discrepancy_pdf_r2_url) : null,
                'download_url' => $discrepancy ? $this->r2->signedDownloadUrl('discrepancy', $discrepancy->id) : null,
                'download_filename' => $discrepancy ? DocumentFilenameHelper::consumerDiscrepancy($lead?->reference_no, $lead?->consumer_name) : null,
            ],
            'available_inventory_skus' => InventoryStockGuard::cachedDropdownItems(),
            'inventory_quantities_taken' => $invSummary['items'],
            'inventory_issue_entries' => $invSummary['entries'],
            'solar_panel_quantity_taken' => $invSummary['solar_panel_quantity_taken'],
            'solar_inverter_quantity_taken' => $invSummary['solar_inverter_quantity_taken'],
            'data_logger_quantity_taken' => $invSummary['data_logger_quantity_taken'],
            'edit_permissions' => EditPermissions::forProject($request->user(), $project),
        ], 'Manager project packet fetched.');
    }

    /**
     * POST /api/manager/projects/{id}/inventory-quantities
     * Atomically validate and deduct a multi-item batch of warehouse inventory quantities.
     */
    public function storeInventoryQuantities(Request $request, int $id)
    {
        $project = Project::findOrFail($id);
        $user = $request->user();
        $this->authorizeManagerProject($user, $project);

        if (!$user->isAdmin() && !in_array($project->current_stage, ['manager_review', 'installers_onsite'], true)) {
            return $this->apiError('Materials can only be issued during Manager Review or active Installation stages.', 422);
        }

        $validated = $request->validate([
            'items' => 'required|array|min:1|max:100',
            'items.*.inventory_item_id' => 'required|integer|exists:inventory_items,id',
            'items.*.quantity_used' => 'required|integer|min:1|max:10000',
        ]);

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
                    'transaction_type' => 'manager_material_issue',
                    'quantity_change' => -$qty,
                    'balance_after' => $newBalance,
                    'supplier_invoice_no' => null,
                    'remarks' => "[INVENTORY_BATCH] Manager issued {$qty} {$unit} of {$item->item_name} for project #{$lockedProject->id}",
                    'created_at' => now(),
                ]);

                AuditLogService::record($user, 'MANAGER_ISSUED_INVENTORY', 'inventory_transactions', $tx->id, [
                    'project_id' => $lockedProject->id,
                    'inventory_item_id' => $item->id,
                    'sku' => $item->sku,
                    'quantity_used' => $qty,
                    'balance_after' => $newBalance,
                ]);

                $results[] = [
                    'transaction_id' => $tx->id,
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

            if ($user->sub_role === 'manager' && empty($lockedProject->manager_id)) {
                $lockedProject->update(['manager_id' => $user->id]);
            }

            ProjectUpdate::create([
                'project_id' => $lockedProject->id,
                'user_id' => $user->id,
                'update_text' => 'Manager issued warehouse materials: ' . implode(', ', $summaryParts) . '.',
                'update_type' => 'inventory_quantities_logged',
            ]);

            return $results;
        }, 5);

        InventoryStockGuard::flushAdminKpiCache();
        $invSummary = ProjectInventorySummary::summarize($project->id);

        return $this->apiSuccess([
            'logged_items' => $loggedItems,
            'inventory_quantities_taken' => $invSummary['items'],
            'inventory_issue_entries' => $invSummary['entries'],
            'solar_panel_quantity_taken' => $invSummary['solar_panel_quantity_taken'],
            'solar_inverter_quantity_taken' => $invSummary['solar_inverter_quantity_taken'],
            'data_logger_quantity_taken' => $invSummary['data_logger_quantity_taken'],
            'available_inventory_skus' => InventoryStockGuard::cachedDropdownItems(),
        ], 'Materials issued and warehouse stock deducted.', 201);
    }

    /**
     * PUT /api/manager/projects/{id}/inventory-quantities/{transactionId}
     * Atomically adjust an active issued material entry (restocks or deducts delta cleanly).
     */
    public function updateInventoryQuantity(Request $request, int $id, int $transactionId)
    {
        $project = Project::findOrFail($id);
        $user = $request->user();
        $this->authorizeManagerProject($user, $project);

        if (!$user->isAdmin() && !in_array($project->current_stage, ['manager_review', 'installers_onsite'], true)) {
            return $this->apiError('Issued materials can only be edited during Manager Review or Installation.', 422);
        }

        $validated = $request->validate([
            'quantity_used' => 'required|integer|min:1|max:10000',
        ]);
        $newQty = (int) $validated['quantity_used'];

        $updatedTx = DB::transaction(function () use ($project, $transactionId, $newQty, $user) {
            $lockedProject = Project::where('id', $project->id)->lockForUpdate()->firstOrFail();

            /** @var InventoryTransaction $tx */
            $tx = InventoryTransaction::where('id', $transactionId)
                ->where('project_id', $lockedProject->id)
                ->where('transaction_type', 'manager_material_issue')
                ->lockForUpdate()
                ->firstOrFail();

            if ($this->isTransactionReversed($lockedProject->id, $tx->id)) {
                throw ValidationException::withMessages([
                    'transaction_id' => 'This material entry was already modified or removed.',
                ]);
            }

            /** @var InventoryItem $item */
            $item = InventoryItem::where('id', $tx->inventory_item_id)->lockForUpdate()->firstOrFail();
            $oldQty = abs((int) $tx->quantity_change);
            $delta = $newQty - $oldQty;

            if ($delta === 0) {
                return $tx;
            }

            if ($delta > 0) {
                InventoryStockGuard::assertSufficient($item, $delta, 'quantity_used');
            } else {
                $this->guardAgainstScannedSerialUnderflow($lockedProject->id, $item, abs($delta));
            }

            $unit = InventoryStockGuard::unit($item);

            // Append reversal return + fresh issue to keep ledger strictly append-only
            $item->increment('available_quantity', $oldQty, ['updated_by' => $user->id]);
            $midBalance = (int) $item->fresh()->available_quantity;

            InventoryTransaction::create([
                'inventory_item_id' => $item->id,
                'user_id' => $user->id,
                'project_id' => $lockedProject->id,
                'transaction_type' => 'manager_material_return',
                'quantity_change' => $oldQty,
                'balance_after' => $midBalance,
                'remarks' => "[INVENTORY_BATCH_RETURN] [ref_tx:#{$tx->id}] Adjusted {$item->item_name} ({$oldQty} -> {$newQty}) on project #{$lockedProject->id}",
                'created_at' => now(),
            ]);

            $item->decrement('available_quantity', $newQty, ['updated_by' => $user->id]);
            $finalBalance = (int) $item->fresh()->available_quantity;

            $replacement = InventoryTransaction::create([
                'inventory_item_id' => $item->id,
                'user_id' => $user->id,
                'project_id' => $lockedProject->id,
                'transaction_type' => 'manager_material_issue',
                'quantity_change' => -$newQty,
                'balance_after' => $finalBalance,
                'remarks' => "[INVENTORY_BATCH] Manager issued {$newQty} {$unit} of {$item->item_name} for project #{$lockedProject->id}",
                'created_at' => now(),
            ]);

            AuditLogService::record($user, 'MANAGER_UPDATED_INVENTORY', 'inventory_transactions', $replacement->id, [
                'project_id' => $lockedProject->id,
                'replaced_transaction_id' => $tx->id,
                'inventory_item_id' => $item->id,
                'old_quantity' => $oldQty,
                'new_quantity' => $newQty,
                'balance_after' => $finalBalance,
            ]);

            ProjectUpdate::create([
                'project_id' => $lockedProject->id,
                'user_id' => $user->id,
                'update_text' => "Manager updated {$item->item_name} quantity from {$oldQty} to {$newQty} {$unit}.",
                'update_type' => 'inventory_quantities_logged',
            ]);

            return $replacement;
        }, 5);

        InventoryStockGuard::flushAdminKpiCache();
        $invSummary = ProjectInventorySummary::summarize($project->id);

        return $this->apiSuccess([
            'transaction_id' => $updatedTx->id,
            'inventory_quantities_taken' => $invSummary['items'],
            'inventory_issue_entries' => $invSummary['entries'],
            'solar_panel_quantity_taken' => $invSummary['solar_panel_quantity_taken'],
            'solar_inverter_quantity_taken' => $invSummary['solar_inverter_quantity_taken'],
            'data_logger_quantity_taken' => $invSummary['data_logger_quantity_taken'],
            'available_inventory_skus' => InventoryStockGuard::cachedDropdownItems(),
        ], 'Material allocation updated.');
    }

    /**
     * DELETE /api/manager/projects/{id}/inventory-quantities/{transactionId}
     * Atomically restock an issued material entry back to warehouse stock.
     */
    public function destroyInventoryQuantity(Request $request, int $id, int $transactionId)
    {
        $project = Project::findOrFail($id);
        $user = $request->user();
        $this->authorizeManagerProject($user, $project);

        if (!$user->isAdmin() && !in_array($project->current_stage, ['manager_review', 'installers_onsite'], true)) {
            return $this->apiError('Issued materials can only be removed during Manager Review or Installation.', 422);
        }

        DB::transaction(function () use ($project, $transactionId, $user) {
            $lockedProject = Project::where('id', $project->id)->lockForUpdate()->firstOrFail();

            /** @var InventoryTransaction $tx */
            $tx = InventoryTransaction::where('id', $transactionId)
                ->where('project_id', $lockedProject->id)
                ->where('transaction_type', 'manager_material_issue')
                ->lockForUpdate()
                ->firstOrFail();

            if ($this->isTransactionReversed($lockedProject->id, $tx->id)) {
                throw ValidationException::withMessages([
                    'transaction_id' => 'This material entry has already been restocked.',
                ]);
            }

            /** @var InventoryItem $item */
            $item = InventoryItem::where('id', $tx->inventory_item_id)->lockForUpdate()->firstOrFail();
            $oldQty = abs((int) $tx->quantity_change);

            $this->guardAgainstScannedSerialUnderflow($lockedProject->id, $item, $oldQty);

            $unit = InventoryStockGuard::unit($item);
            $item->increment('available_quantity', $oldQty, ['updated_by' => $user->id]);
            $newBalance = (int) $item->fresh()->available_quantity;

            $returnTx = InventoryTransaction::create([
                'inventory_item_id' => $item->id,
                'user_id' => $user->id,
                'project_id' => $lockedProject->id,
                'transaction_type' => 'manager_material_return',
                'quantity_change' => $oldQty,
                'balance_after' => $newBalance,
                'remarks' => "[INVENTORY_BATCH_RETURN] [ref_tx:#{$tx->id}] Removed {$oldQty} {$unit} of {$item->item_name} from project #{$lockedProject->id}",
                'created_at' => now(),
            ]);

            AuditLogService::record($user, 'MANAGER_REMOVED_INVENTORY', 'inventory_transactions', $returnTx->id, [
                'project_id' => $lockedProject->id,
                'reversed_transaction_id' => $tx->id,
                'inventory_item_id' => $item->id,
                'restocked_quantity' => $oldQty,
                'balance_after' => $newBalance,
            ]);

            ProjectUpdate::create([
                'project_id' => $lockedProject->id,
                'user_id' => $user->id,
                'update_text' => "Manager removed {$item->item_name} x{$oldQty} {$unit} and restocked warehouse inventory.",
                'update_type' => 'inventory_quantities_logged',
            ]);
        }, 5);

        InventoryStockGuard::flushAdminKpiCache();
        $invSummary = ProjectInventorySummary::summarize($project->id);

        return $this->apiSuccess([
            'inventory_quantities_taken' => $invSummary['items'],
            'inventory_issue_entries' => $invSummary['entries'],
            'solar_panel_quantity_taken' => $invSummary['solar_panel_quantity_taken'],
            'solar_inverter_quantity_taken' => $invSummary['solar_inverter_quantity_taken'],
            'data_logger_quantity_taken' => $invSummary['data_logger_quantity_taken'],
            'available_inventory_skus' => InventoryStockGuard::cachedDropdownItems(),
        ], 'Material allocation removed and stock restored.');
    }

    /**
     * GET /api/manager/installers/available
     * List active Installers sorted by lowest active workload first, with workload breakdown for hover/tap boxes.
     */
    public function availableInstallers(Request $request)
    {
        $targetPincode = $request->input('pincode');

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
                'assignedComplaints as active_repair_tickets_count' => fn ($q) => $q
                    ->where('status', 'installer_assigned'),
            ])
            ->with([
                'installerProjects' => fn ($q) => $q
                    ->with('lead:id,consumer_name,pincode,capacity_kw')
                    ->where('current_stage', 'installers_onsite')
                    ->whereIn('status', ['upcoming', 'undergoing'])
                    ->orderBy('created_at'),
            ])
            ->get()
            ->map(function (User $u) use ($targetPincode) {
                $upcoming = (int) ($u->upcoming_count ?? 0);
                $undergoing = (int) ($u->undergoing_count ?? 0);
                $activeTotal = $upcoming + $undergoing;
                $activeRepairs = (int) ($u->active_repair_tickets_count ?? 0);
                $pincodes = is_array($u->assigned_pincodes) ? $u->assigned_pincodes : [];

                $activeProjects = $u->installerProjects->map(fn (Project $p) => [
                    'id' => $p->id,
                    'project_code' => $p->project_code,
                    'status' => $p->status,
                    'consumer_name' => $p->lead?->consumer_name,
                    'pincode' => $p->lead?->pincode,
                    'capacity_kw' => $p->lead?->capacity_kw,
                ])->values();

                return [
                    'id' => $u->id,
                    'custom_id' => $u->custom_id,
                    'name' => $u->name,
                    'employee_code' => $u->employeeProfile?->employee_code,
                    'phone' => $u->phone,
                    'assigned_pincodes' => $pincodes,
                    'matches_pincode' => $targetPincode ? in_array((string) $targetPincode, $pincodes, true) : false,
                    'active_projects_count' => $activeTotal,
                    'active_installations_count' => $activeTotal,
                    'active_repair_tickets_count' => $activeRepairs,
                    'active_work_count' => $activeTotal + $activeRepairs,
                    'upcoming_count' => $upcoming,
                    'undergoing_count' => $undergoing,
                    'availability_status' => ($activeTotal + $activeRepairs) === 0 ? 'available' : 'busy',
                    'active_projects' => $activeProjects,
                ];
            })
            ->sortBy([
                ['active_work_count', 'asc'],
                ['active_projects_count', 'asc'],
                ['name', 'asc'],
            ])
            ->values();

        return $this->apiSuccess([
            'installers' => $installers,
        ], 'Available installation teams fetched (lowest workload first).');
    }

    /**
     * POST /api/manager/projects/{id}/assign-installer
     * Assign Installer team and transition project to installers_onsite.
     */
    public function assignInstaller(Request $request, int $id)
    {
        $project = Project::with('lead')->findOrFail($id);
        $actor = $request->user();
        $this->authorizeManagerProject($actor, $project);

        $validated = $request->validate([
            'installer_id' => [
                'required',
                'integer',
                Rule::exists('users', 'id')->where(
                    fn ($q) => $q
                        ->where('role', 'employee')
                        ->where('sub_role', 'installer')
                        ->where('is_active', true)
                ),
            ],
            'remarks' => 'nullable|string|max:500',
        ], [
            'installer_id.required' => 'Select an Installer team before dispatching.',
            'installer_id.exists' => 'Selected user is not an active Installer team.',
        ]);

        if (!in_array($project->current_stage, ['manager_review', 'installers_onsite'], true)) {
            return $this->apiError("Project in '{$project->current_stage}' cannot be assigned to Installers.", 422);
        }

        $installer = User::findOrFail((int) $validated['installer_id']);

        $result = DB::transaction(function () use ($project, $installer, $actor, $validated) {
            $locked = Project::with('lead')->where('id', $project->id)->lockForUpdate()->firstOrFail();
            if (!in_array($locked->current_stage, ['manager_review', 'installers_onsite'], true)) {
                abort(422, "Project in '{$locked->current_stage}' cannot be assigned to Installers.");
            }
            $previousStage = $locked->current_stage;
            $previousInstallerId = $locked->installer_id;

            $locked->update([
                'manager_id' => $locked->manager_id ?? ($actor->sub_role === 'manager' ? $actor->id : null),
                'installer_id' => $installer->id,
                'current_stage' => 'installers_onsite',
                'active_team' => 'installer',
                'status' => $locked->status === 'completed' ? 'upcoming' : $locked->status,
            ]);

            if ($locked->lead) {
                $locked->lead->update([
                    'current_stage' => 'installers_onsite',
                    'active_team' => 'installer',
                ]);
            }

            $remarksSuffix = !empty($validated['remarks']) ? ' Note: ' . trim($validated['remarks']) : '';
            $isReassign = $previousStage === 'installers_onsite' && $previousInstallerId !== null;
            $updateText = $isReassign
                ? "Manager {$actor->name} reassigned Installer {$installer->name} on ongoing installation." . $remarksSuffix
                : "Manager {$actor->name} assigned Installer {$installer->name} and dispatched project to Installers." . $remarksSuffix;

            ProjectUpdate::create([
                'project_id' => $locked->id,
                'user_id' => $actor->id,
                'update_text' => $updateText,
                'update_type' => 'installer_assigned',
                'from_status' => $previousStage,
                'to_status' => 'installers_onsite',
            ]);

            AuditLogService::record($actor, 'MANAGER_ASSIGNED_INSTALLER', 'projects', $locked->id, [
                'project_code' => $locked->project_code,
                'from_stage' => $previousStage,
                'to_stage' => 'installers_onsite',
                'previous_installer_id' => $previousInstallerId,
                'installer_id' => $installer->id,
            ]);

            return [
                'project' => $locked->fresh([
                    'lead',
                    'salesExecutive:id,custom_id,name',
                    'manager:id,custom_id,name',
                    'installer:id,custom_id,name,phone',
                ]),
                'is_reassign' => $isReassign,
            ];
        });

        $updated = $result['project'];
        $this->fcm->notifyInstallerAssigned($installer, $updated);

        InventoryStockGuard::flushAdminKpiCache();

        return $this->apiSuccess([
            'project' => (new ProjectResource($updated))->toArray($request),
        ], $result['is_reassign']
            ? "Installer {$installer->name} reassigned on Project {$updated->project_code}."
            : "Installer {$installer->name} assigned and Project {$updated->project_code} forwarded to Installers.");
    }

    private function isTransactionReversed(int $projectId, int $transactionId): bool
    {
        return InventoryTransaction::where('project_id', $projectId)
            ->where('transaction_type', 'manager_material_return')
            ->where('remarks', 'like', "%[ref_tx:#{$transactionId}]%")
            ->exists();
    }

    private function guardAgainstScannedSerialUnderflow(int $projectId, InventoryItem $item, int $reduction): void
    {
        $alreadySerialQty = (int) ProjectEquipmentSerial::where('project_id', $projectId)
            ->where('inventory_item_id', $item->id)
            ->sum('quantity_used');

        if ($alreadySerialQty <= 0) {
            return;
        }

        $currentTaken = ProjectInventorySummary::netBatchTakenForItem($projectId, $item->id);
        if (($currentTaken - $reduction) < $alreadySerialQty) {
            throw ValidationException::withMessages([
                'quantity_used' => "Cannot reduce {$item->item_name} below {$alreadySerialQty} already-scanned equipment serial(s).",
            ]);
        }
    }

    private function authorizeManagerProject(User $user, Project $project): void
    {
        if ($user->isAdmin()) {
            return;
        }

        if ($user->sub_role !== 'manager') {
            abort(403, 'Manager role required.');
        }

        if (!(new ProjectPolicy())->manage($user, $project)) {
            abort(403, 'This project is not in Manager Review / Installation or assigned to you.');
        }
    }

    /**
     * Resolve whether a project currently awaiting manager review was returned by an installer,
     * including the recorded unavailability reason if provided.
     */
    private function resolveInstallerReturnInfo(Project $project): array
    {
        $updates = $project->relationLoaded('updates')
            ? $project->updates
            : $project->updates()
                ->whereIn('update_type', ['installer_unavailable', 'installer_assigned'])
                ->with('user:id,name')
                ->latest('id')
                ->get();

        $sorted = $updates->sortByDesc('id');
        $latestUnavailable = $sorted->firstWhere('update_type', 'installer_unavailable');
        $latestAssigned = $sorted->firstWhere('update_type', 'installer_assigned');

        $isReturned = $project->current_stage === 'manager_review'
            && $latestUnavailable !== null
            && ($latestAssigned === null || $latestUnavailable->id > $latestAssigned->id);

        if (!$isReturned) {
            return [
                'returned_by_installer' => false,
                'installer_unavailable_reason' => null,
                'returned_by_installer_name' => null,
                'returned_at' => null,
            ];
        }

        $metadata = is_array($latestUnavailable->metadata) ? $latestUnavailable->metadata : [];
        $reason = trim((string) ($metadata['reason'] ?? ''));
        if ($reason === '' && preg_match('/Reason:\s*(.+)$/u', (string) $latestUnavailable->update_text, $matches)) {
            $reason = trim($matches[1]);
        }

        $installerName = trim((string) ($metadata['installer_name'] ?? $latestUnavailable->user?->name ?? ''));

        return [
            'returned_by_installer' => true,
            'installer_unavailable_reason' => $reason !== '' ? $reason : null,
            'returned_by_installer_name' => $installerName !== '' ? $installerName : null,
            'returned_at' => optional($latestUnavailable->created_at)->toIso8601String(),
        ];
    }
}
