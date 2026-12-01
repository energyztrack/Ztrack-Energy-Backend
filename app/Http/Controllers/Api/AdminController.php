<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\EmployeeProfile;
use App\Models\InventoryItem;
use App\Models\InventoryTransaction;
use App\Models\Lead;
use App\Models\Project;
use App\Models\ProjectInstallerProof;
use App\Models\ProjectKycDocument;
use App\Models\ProjectSubsidyAndCollection;
use App\Models\ProjectUpdate;
use App\Models\Quotation;
use App\Models\User;
use App\Services\AuditLogService;
use App\Services\FcmNotificationService;
use App\Services\R2MediaService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\Rule;

class AdminController extends Controller
{
    public function __construct(
        private R2MediaService $r2,
        private FcmNotificationService $fcm
    ) {}

    /**
     * Redis-cached Master Overview KPIs (60s TTL).
     */
    public function overview(Request $request)
    {
        $refresh = $request->boolean('refresh', false);
        $cacheKey = 'ztrack:admin:overview:v1';

        if ($refresh) {
            Cache::forget($cacheKey);
        }

        $kpis = Cache::remember($cacheKey, 60, function () {
            $today = now()->toDateString();

            $byStage = Project::select('current_stage', DB::raw('COUNT(*) as count'))
                ->groupBy('current_stage')
                ->pluck('count', 'current_stage');

            $leadByStage = Lead::select('current_stage', DB::raw('COUNT(*) as count'))
                ->groupBy('current_stage')
                ->pluck('count', 'current_stage');

            $centralTotals = [
                'received_count' => ProjectSubsidyAndCollection::where('central_subsidy_status', 'received')->count(),
                'pending_count' => ProjectSubsidyAndCollection::where('central_subsidy_status', 'pending')->count(),
                'not_processed_count' => ProjectSubsidyAndCollection::where('central_subsidy_status', 'not_processed')->count(),
                'expected_amount' => round((float) ProjectSubsidyAndCollection::sum('central_expected_amount'), 2),
                'received_amount' => round((float) ProjectSubsidyAndCollection::sum('central_received_amount'), 2),
                'pending_amount' => round((float) ProjectSubsidyAndCollection::sum('central_pending_amount'), 2),
            ];

            $stateTotals = [
                'received_count' => ProjectSubsidyAndCollection::where('state_subsidy_status', 'received')->count(),
                'pending_count' => ProjectSubsidyAndCollection::where('state_subsidy_status', 'pending')->count(),
                'not_processed_count' => ProjectSubsidyAndCollection::where('state_subsidy_status', 'not_processed')->count(),
                'expected_amount' => round((float) ProjectSubsidyAndCollection::sum('state_expected_amount'), 2),
                'received_amount' => round((float) ProjectSubsidyAndCollection::sum('state_received_amount'), 2),
                'pending_amount' => round((float) ProjectSubsidyAndCollection::sum('state_pending_amount'), 2),
            ];

            return [
                'generated_at' => now()->toIso8601String(),
                'cache_ttl_seconds' => 60,
                'inventory' => [
                    'total_skus' => InventoryItem::count(),
                    'total_units_available' => (int) InventoryItem::sum('available_quantity'),
                    'low_stock_count' => InventoryItem::lowStock()->count(),
                    'low_stock_items' => InventoryItem::lowStock()->get(['id', 'sku', 'item_name', 'available_quantity', 'low_stock_threshold']),
                ],
                'employees' => [
                    'total_active' => User::active()->where('role', 'employee')->count(),
                    'by_sub_role' => User::active()
                        ->where('role', 'employee')
                        ->select('sub_role', DB::raw('COUNT(*) as count'))
                        ->groupBy('sub_role')
                        ->pluck('count', 'sub_role'),
                    'total_visits_assigned' => Lead::whereNotNull('sales_executive_id')->count(),
                ],
                'projects' => [
                    'total' => Project::count(),
                    'upcoming' => Project::upcoming()->count(),
                    'undergoing' => Project::undergoing()->count(),
                    'completed' => Project::completed()->count(),
                    'by_stage' => $byStage,
                    'total_capacity_kw' => round((float) Lead::whereHas('project')->sum('capacity_kw'), 2),
                    'total_pipeline_value' => round((float) Project::sum('total_value'), 2),
                ],
                'leads' => [
                    'total' => Lead::count(),
                    'by_stage' => $leadByStage,
                    'post_connection_count' => Lead::where('payment_mode', 'post_connection')->count(),
                    'pre_payment_count' => Lead::where('payment_mode', 'pre_payment')->count(),
                    'today_inquiries' => Lead::whereDate('created_at', $today)->count(),
                ],
                'subsidies' => [
                    'received' => $centralTotals['received_count'] + $stateTotals['received_count'],
                    'pending' => $centralTotals['pending_count'] + $stateTotals['pending_count'],
                    'not_processed' => $centralTotals['not_processed_count'] + $stateTotals['not_processed_count'],
                    'total_received_amount' => round($centralTotals['received_amount'] + $stateTotals['received_amount'], 2),
                    'total_pending_amount' => round($centralTotals['pending_amount'] + $stateTotals['pending_amount'], 2),
                    'central' => $centralTotals,
                    'state' => $stateTotals,
                ],
                'quotations_total' => Quotation::count(),
            ];
        });

        return response()->json([
            'success' => true,
            'overview' => $kpis,
            'kpis' => $kpis,
        ]);
    }

    /**
     * List projects across all stages with filters.
     */
    public function projects(Request $request)
    {
        $query = Project::with([
            'lead',
            'approvedQuote',
            'teleSales:id,custom_id,name',
            'salesExecutive:id,custom_id,name',
            'installer:id,custom_id,name',
            'documentator:id,custom_id,name',
            'subsidyTeam:id,custom_id,name',
            'collectionTeam:id,custom_id,name',
            'subsidyAndCollection',
        ])->latest();

        $bucket = $request->input('bucket');
        if ($bucket === 'upcoming') {
            $query->upcoming();
        } elseif ($bucket === 'undergoing') {
            $query->undergoing();
        } elseif ($bucket === 'completed') {
            $query->completed();
        }

        if ($request->filled('status')) {
            $query->where('status', $request->status);
        }
        if ($request->filled('current_stage')) {
            $query->where('current_stage', $request->current_stage);
        }
        if ($request->filled('active_team')) {
            $query->where('active_team', $request->active_team);
        }
        if ($request->filled('pincode')) {
            $query->whereHas('lead', fn ($q) => $q->where('pincode', $request->pincode));
        }
        if ($request->filled('payment_mode')) {
            $query->whereHas('lead', fn ($q) => $q->where('payment_mode', $request->payment_mode));
        }
        if ($request->filled('search')) {
            $term = '%' . trim($request->search) . '%';
            $query->where(function ($q) use ($term) {
                $q->where('project_code', 'like', $term)
                    ->orWhereHas('lead', function ($lq) use ($term) {
                        $lq->where('consumer_name', 'like', $term)
                            ->orWhere('phone', 'like', $term)
                            ->orWhere('reference_no', 'like', $term);
                    });
            });
        }

        return response()->json([
            'success' => true,
            'projects' => $query->paginate($request->integer('per_page', 20)),
        ]);
    }

    /**
     * Full project details: active stage/team badge, all R2 images, all PDFs, barcode serials, and subsidy ledger.
     */
    public function showProject(int $id)
    {
        $project = Project::with([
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
        ])->findOrFail($id);

        return response()->json([
            'success' => true,
            'project' => $project,
            'stage_badge' => [
                'current_stage' => $project->current_stage,
                'active_team' => $project->active_team,
                'status' => $project->status,
                'proof_progress_percent' => $project->proofProgressPercent(),
                'missing_proofs_count' => count($project->missingProofCodes()),
            ],
            'media_summary' => [
                'site_assessment_pdf_r2_url' => $project->siteAssessmentForm?->assessment_pdf_r2_url,
                'discrepancy_pdfs' => $project->discrepancies->pluck('discrepancy_pdf_r2_url')->filter()->values(),
                'kyc_documents' => $project->kycDocuments,
                'installer_proofs' => $project->installerProofs,
                'equipment_serials' => $project->equipmentSerials,
            ],
        ]);
    }

    /**
     * Edit any project detail, stage, or subsidy financial figures.
     */
    public function updateProject(Request $request, int $id)
    {
        $project = Project::with(['lead', 'subsidyAndCollection'])->findOrFail($id);

        $validated = $request->validate([
            'current_stage' => 'sometimes|in:lead,follow_up,visit_assigned,installers_onsite,documentation,subsidy_processing,subsidy_collection,closed',
            'active_team' => 'sometimes|in:tele_sales,sales_executive,installer,documentator,subsidy_team,collection_team,none',
            'status' => 'sometimes|in:upcoming,undergoing,completed',
            'total_value' => 'sometimes|numeric|min:0',
            'estimated_completion' => 'nullable|date',
            'custom_fields_json' => 'nullable|array',
            // Lead baseline fields editable by Admin/Super Admin
            'consumer_name' => 'sometimes|string|max:255',
            'phone' => 'sometimes|string|regex:/^[0-9]{10,15}$/',
            'address' => 'sometimes|string|max:1000',
            'pincode' => 'sometimes|string|regex:/^[0-9]{6}$/',
            'capacity_kw' => 'sometimes|numeric|min:0.5|max:1000',
            // Subsidy financials
            'central_app_no' => 'nullable|string|max:100',
            'central_subsidy_status' => 'sometimes|in:not_processed,pending,received',
            'central_portal_stage' => 'nullable|string|max:60',
            'central_expected_amount' => 'sometimes|numeric|min:0',
            'central_received_amount' => 'sometimes|numeric|min:0',
            'state_app_no' => 'nullable|string|max:100',
            'state_subsidy_status' => 'sometimes|in:not_processed,pending,received',
            'state_portal_stage' => 'nullable|string|max:60',
            'state_expected_amount' => 'sometimes|numeric|min:0',
            'state_received_amount' => 'sometimes|numeric|min:0',
            'collection_remarks' => 'nullable|string|max:1000',
        ]);

        $updated = DB::transaction(function () use ($project, $validated, $request) {
            $locked = Project::with(['lead', 'subsidyAndCollection'])->where('id', $project->id)->lockForUpdate()->firstOrFail();
            $before = $locked->toArray();

            $projectFields = array_intersect_key($validated, array_flip([
                'current_stage',
                'active_team',
                'status',
                'total_value',
                'estimated_completion',
                'custom_fields_json',
            ]));

            if (!empty($projectFields)) {
                $locked->update($projectFields);
            }

            $leadFields = array_intersect_key($validated, array_flip([
                'consumer_name',
                'phone',
                'address',
                'pincode',
                'capacity_kw',
                'current_stage',
                'active_team',
            ]));

            if (!empty($leadFields) && $locked->lead) {
                $locked->lead->update($leadFields);
            }

            $subsidyFields = array_intersect_key($validated, array_flip([
                'central_app_no',
                'central_subsidy_status',
                'central_portal_stage',
                'central_expected_amount',
                'central_received_amount',
                'state_app_no',
                'state_subsidy_status',
                'state_portal_stage',
                'state_expected_amount',
                'state_received_amount',
                'collection_remarks',
            ]));

            if (!empty($subsidyFields)) {
                $subsidy = ProjectSubsidyAndCollection::firstOrCreate(['project_id' => $locked->id]);
                $subsidy->fill($subsidyFields);
                $subsidy->updated_by_user_id = $request->user()->id;
                $subsidy->saveQuietly(); // Admin direct edit shouldn't unexpectedly hijack stage if Admin specified stage
                // Still recompute pending amounts cleanly
                $subsidy->saveQuietly();
            }

            ProjectUpdate::create([
                'project_id' => $locked->id,
                'user_id' => $request->user()->id,
                'update_text' => 'Admin updated project record / subsidy financials.',
                'update_type' => 'admin_update',
                'from_status' => $before['current_stage'],
                'to_status' => $locked->current_stage,
            ]);

            AuditLogService::record($request->user(), 'EDITED_PROJECT', 'projects', $locked->id, [
                'before' => $before,
                'changes' => $validated,
            ]);

            return $locked->fresh(['lead', 'subsidyAndCollection']);
        });

        Cache::forget('ztrack:admin:overview:v1');

        return response()->json([
            'success' => true,
            'message' => 'Project updated successfully.',
            'project' => $updated,
        ]);
    }

    /**
     * Assign, unassign (null), or change employee assignments on any project.
     */
    public function updateProjectAssignments(Request $request, int $id)
    {
        $project = Project::with('lead')->findOrFail($id);

        $validated = $request->validate([
            'tele_sales_id' => 'nullable|exists:users,id',
            'sales_executive_id' => 'nullable|exists:users,id',
            'installer_id' => 'nullable|exists:users,id',
            'documentator_id' => 'nullable|exists:users,id',
            'subsidy_team_id' => 'nullable|exists:users,id',
            'collection_team_id' => 'nullable|exists:users,id',
        ]);

        $assignmentFields = [
            'tele_sales_id',
            'sales_executive_id',
            'installer_id',
            'documentator_id',
            'subsidy_team_id',
            'collection_team_id',
        ];

        $updated = DB::transaction(function () use ($project, $request, $validated, $assignmentFields) {
            $locked = Project::with('lead')->where('id', $project->id)->lockForUpdate()->firstOrFail();
            $before = [];
            $changes = [];

            foreach ($assignmentFields as $field) {
                if ($request->exists($field)) {
                    $before[$field] = $locked->{$field};
                    $changes[$field] = $validated[$field] ?? null;
                }
            }

            if (!empty($changes)) {
                $locked->update($changes);

                if ($locked->lead) {
                    $leadSync = array_intersect_key($changes, array_flip(['tele_sales_id', 'sales_executive_id']));
                    if (!empty($leadSync)) {
                        $locked->lead->update($leadSync);
                    }
                }
            }

            ProjectUpdate::create([
                'project_id' => $locked->id,
                'user_id' => $request->user()->id,
                'update_text' => 'Admin updated project team assignments.',
                'update_type' => 'team_reassignment',
                'metadata' => ['before' => $before, 'after' => $changes],
            ]);

            AuditLogService::record($request->user(), 'REASSIGNED_PROJECT_EMPLOYEE', 'projects', $locked->id, [
                'before' => $before,
                'after' => $changes,
            ]);

            foreach ($changes as $field => $newUserId) {
                if ($newUserId && ($newUserId !== ($before[$field] ?? null)) && ($assignee = User::find($newUserId))) {
                    $this->fcm->notifyUser(
                        $assignee,
                        'Project Assigned to You',
                        "You have been assigned to Project {$locked->project_code} as " . str_replace('_id', '', $field) . '.',
                        ['project_id' => $locked->id, 'project_code' => $locked->project_code, 'type' => 'project_assignment']
                    );
                }
            }

            return $locked->fresh([
                'teleSales:id,custom_id,name',
                'salesExecutive:id,custom_id,name',
                'installer:id,custom_id,name',
                'documentator:id,custom_id,name',
                'subsidyTeam:id,custom_id,name',
                'collectionTeam:id,custom_id,name',
            ]);
        });

        Cache::forget('ztrack:admin:overview:v1');

        return response()->json([
            'success' => true,
            'message' => 'Project employee assignments updated.',
            'project' => $updated,
        ]);
    }

    /**
     * Inventory Management + Resupply.
     */
    public function indexInventory(Request $request)
    {
        $query = InventoryItem::with('updatedBy:id,custom_id,name')->orderBy('item_name');

        if ($request->filled('category')) {
            $query->where('category', $request->category);
        }
        if ($request->boolean('low_stock_only')) {
            $query->lowStock();
        }
        if ($request->filled('search')) {
            $term = '%' . trim($request->search) . '%';
            $query->where(function ($q) use ($term) {
                $q->where('sku', 'like', $term)
                    ->orWhere('item_name', 'like', $term)
                    ->orWhere('make_model', 'like', $term);
            });
        }

        return response()->json([
            'success' => true,
            'low_stock_alerts' => InventoryItem::lowStock()->get(['id', 'sku', 'item_name', 'category', 'available_quantity', 'low_stock_threshold']),
            'inventory' => $query->paginate($request->integer('per_page', 30)),
        ]);
    }

    public function storeInventory(Request $request)
    {
        $validated = $request->validate([
            'sku' => 'required|string|max:80|unique:inventory_items,sku',
            'item_name' => 'required|string|max:255',
            'category' => 'required|string|max:80',
            'panel_capacity_wp' => 'nullable|integer|min:1',
            'make_model' => 'nullable|string|max:150',
            'unit' => 'nullable|string|max:30',
            'available_quantity' => 'nullable|integer|min:0',
            'low_stock_threshold' => 'nullable|integer|min:0',
            'supplier_invoice_no' => 'nullable|string|max:100',
        ]);

        $item = DB::transaction(function () use ($validated, $request) {
            $qty = (int) ($validated['available_quantity'] ?? 0);

            $item = InventoryItem::create([
                'sku' => strtoupper(trim($validated['sku'])),
                'item_name' => $validated['item_name'],
                'category' => $validated['category'],
                'panel_capacity_wp' => $validated['panel_capacity_wp'] ?? null,
                'make_model' => $validated['make_model'] ?? null,
                'unit' => $validated['unit'] ?? 'nos',
                'available_quantity' => $qty,
                'low_stock_threshold' => (int) ($validated['low_stock_threshold'] ?? 10),
                'updated_by' => $request->user()->id,
            ]);

            if ($qty > 0) {
                InventoryTransaction::create([
                    'inventory_item_id' => $item->id,
                    'user_id' => $request->user()->id,
                    'project_id' => null,
                    'transaction_type' => 'resupply_in',
                    'quantity_change' => $qty,
                    'balance_after' => $qty,
                    'supplier_invoice_no' => $validated['supplier_invoice_no'] ?? 'INITIAL-SKU',
                    'remarks' => 'Initial SKU registration stock',
                    'created_at' => now(),
                ]);
            }

            AuditLogService::record($request->user(), 'CREATED_INVENTORY_SKU', 'inventory_items', $item->id, $item->toArray());

            return $item;
        });

        Cache::forget('ztrack:admin:overview:v1');

        return response()->json([
            'success' => true,
            'message' => 'Inventory SKU created.',
            'item' => $item,
        ], 201);
    }

    public function updateInventory(Request $request, int $id)
    {
        $item = InventoryItem::findOrFail($id);

        $validated = $request->validate([
            'item_name' => 'sometimes|string|max:255',
            'category' => 'sometimes|string|max:80',
            'panel_capacity_wp' => 'nullable|integer|min:1',
            'make_model' => 'nullable|string|max:150',
            'unit' => 'sometimes|string|max:30',
            'available_quantity' => 'sometimes|integer|min:0',
            'low_stock_threshold' => 'sometimes|integer|min:0',
            'remarks' => 'nullable|string|max:500',
        ]);

        $updated = DB::transaction(function () use ($item, $validated, $request) {
            $locked = InventoryItem::where('id', $item->id)->lockForUpdate()->firstOrFail();
            $before = $locked->toArray();
            $oldQty = (int) $locked->available_quantity;

            $fields = array_intersect_key($validated, array_flip([
                'item_name',
                'category',
                'panel_capacity_wp',
                'make_model',
                'unit',
                'available_quantity',
                'low_stock_threshold',
            ]));
            $fields['updated_by'] = $request->user()->id;

            $locked->update($fields);

            if (array_key_exists('available_quantity', $validated) && (int) $validated['available_quantity'] !== $oldQty) {
                $diff = (int) $validated['available_quantity'] - $oldQty;
                InventoryTransaction::create([
                    'inventory_item_id' => $locked->id,
                    'user_id' => $request->user()->id,
                    'project_id' => null,
                    'transaction_type' => 'admin_adjustment',
                    'quantity_change' => $diff,
                    'balance_after' => (int) $validated['available_quantity'],
                    'remarks' => $validated['remarks'] ?? 'Manual admin inventory adjustment',
                    'created_at' => now(),
                ]);
            }

            AuditLogService::record($request->user(), 'EDITED_INVENTORY', 'inventory_items', $locked->id, [
                'before' => $before,
                'after' => $locked->fresh()->toArray(),
            ]);

            return $locked->fresh();
        });

        Cache::forget('ztrack:admin:overview:v1');

        return response()->json([
            'success' => true,
            'message' => 'Inventory item updated.',
            'item' => $updated,
        ]);
    }

    public function resupplyInventory(Request $request, int $id)
    {
        $validated = $request->validate([
            'resupply_quantity' => 'required|integer|min:1',
            'supplier_invoice_no' => 'nullable|string|max:100',
            'remarks' => 'nullable|string|max:500',
        ]);

        $result = DB::transaction(function () use ($id, $validated, $request) {
            $item = InventoryItem::where('id', $id)->lockForUpdate()->firstOrFail();
            $qty = (int) $validated['resupply_quantity'];
            $newBalance = (int) $item->available_quantity + $qty;

            $item->update([
                'available_quantity' => $newBalance,
                'updated_by' => $request->user()->id,
            ]);

            $tx = InventoryTransaction::create([
                'inventory_item_id' => $item->id,
                'user_id' => $request->user()->id,
                'project_id' => null,
                'transaction_type' => 'resupply_in',
                'quantity_change' => $qty,
                'balance_after' => $newBalance,
                'supplier_invoice_no' => $validated['supplier_invoice_no'] ?? null,
                'remarks' => $validated['remarks'] ?? 'Warehouse stock resupply',
                'created_at' => now(),
            ]);

            AuditLogService::record($request->user(), 'RESUPPLIED_INVENTORY', 'inventory_items', $item->id, [
                'sku' => $item->sku,
                'resupply_quantity' => $qty,
                'balance_after' => $newBalance,
                'supplier_invoice_no' => $validated['supplier_invoice_no'] ?? null,
            ]);

            return ['item' => $item->fresh(), 'transaction' => $tx];
        });

        Cache::forget('ztrack:admin:overview:v1');

        return response()->json([
            'success' => true,
            'message' => "Resupplied {$validated['resupply_quantity']} units to {$result['item']->sku}.",
            'item' => $result['item'],
            'transaction' => $result['transaction'],
        ]);
    }

    public function inventoryTransactions(Request $request)
    {
        $query = InventoryTransaction::with([
            'inventoryItem:id,sku,item_name,category,unit',
            'user:id,custom_id,name,role,sub_role',
            'project:id,project_code',
        ])->latest('created_at');

        if ($request->filled('inventory_item_id')) {
            $query->where('inventory_item_id', $request->inventory_item_id);
        }
        if ($request->filled('transaction_type')) {
            $query->where('transaction_type', $request->transaction_type);
        }
        if ($request->filled('project_id')) {
            $query->where('project_id', $request->project_id);
        }

        return response()->json([
            'success' => true,
            'transactions' => $query->paginate($request->integer('per_page', 30)),
        ]);
    }

    /**
     * Employee Directory & ID Management (with total_visits_assigned count).
     */
    public function indexEmployees(Request $request)
    {
        $query = User::with('employeeProfile')
            ->withCount([
                'salesExecutiveLeads as total_visits_assigned',
                'installerProjects as active_installations_count' => fn ($q) => $q->where('current_stage', 'installers_onsite'),
            ])
            ->orderByDesc('created_at');

        if ($request->filled('role')) {
            $query->where('role', $request->role);
        }
        if ($request->filled('sub_role')) {
            $query->where('sub_role', $request->sub_role);
        }
        if ($request->filled('is_active')) {
            $query->where('is_active', filter_var($request->is_active, FILTER_VALIDATE_BOOLEAN));
        }
        if ($request->filled('pincode')) {
            $query->byPincode($request->pincode);
        }

        $employees = $query->paginate($request->integer('per_page', 30));
        $employees->getCollection()->transform(function (User $u) {
            $u->setAttribute('assigned_pincodes', $u->assigned_pincodes);
            $u->setAttribute('max_daily_visits', $u->max_daily_visits);
            $u->setAttribute('today_visits_assigned', $u->dailyVisitCount());
            return $u;
        });

        return response()->json([
            'success' => true,
            'employees' => $employees,
        ]);
    }

    public function storeEmployee(Request $request)
    {
        $actor = $request->user();
        $allowedRoles = $actor->isSuperAdmin() ? 'admin,employee' : 'employee';
        $pin = $request->input('pin_code', $request->input('pin'));
        if ($pin !== null) {
            $request->merge(['pin_code' => $pin]);
        }

        $validated = $request->validate([
            'name' => 'required|string|max:255',
            'email' => 'nullable|email|unique:users,email',
            'phone' => 'required|string|regex:/^[0-9]{10,15}$/|unique:users,phone',
            'password' => 'required|string|min:8',
            'role' => "nullable|in:{$allowedRoles}",
            'sub_role' => 'nullable|required_if:role,employee|in:tele_sales,sales_executive,installer,documentator,subsidy_team,collection_team',
            'employee_code' => 'nullable|string|max:30|unique:employee_profiles,employee_code',
            'assigned_pincodes' => 'nullable|array',
            'assigned_pincodes.*' => 'string|max:10',
            'max_daily_visits' => 'nullable|integer|min:1|max:50',
            'pin_code' => 'nullable|string|regex:/^[0-9]{4}$/',
            'preferred_language' => 'nullable|in:en,hi',
            'designation' => 'nullable|string|max:100',
            'department' => 'nullable|string|max:100',
            'is_active' => 'nullable|boolean',
        ]);

        $role = $validated['role'] ?? 'employee';
        if ($role === 'employee' && empty($validated['sub_role'])) {
            return response()->json(['message' => 'sub_role is required when creating an employee.'], 422);
        }

        $user = DB::transaction(function () use ($validated, $role, $actor) {
            $subRole = $role === 'employee' ? $validated['sub_role'] : null;

            $user = User::create([
                'name' => $validated['name'],
                'email' => $validated['email'] ?? null,
                'phone' => $validated['phone'],
                'password' => Hash::make($validated['password']),
                'pin_hash' => !empty($validated['pin_code']) ? Hash::make($validated['pin_code']) : null,
                'role' => $role,
                'sub_role' => $subRole,
                'preferred_language' => $validated['preferred_language'] ?? ($subRole === 'installer' ? 'hi' : 'en'),
                'is_active' => $validated['is_active'] ?? true,
            ]);

            $user->syncRoles([$user->effectiveRole()]);

            if ($subRole) {
                EmployeeProfile::create([
                    'user_id' => $user->id,
                    'employee_code' => $validated['employee_code'] ?? null,
                    'assigned_pincodes' => $validated['assigned_pincodes'] ?? [],
                    'max_daily_visits' => $validated['max_daily_visits'] ?? 5,
                    'designation' => $validated['designation'] ?? ucwords(str_replace('_', ' ', $subRole)),
                    'department' => $validated['department'] ?? 'Ztrack Operations',
                    'joining_date' => now()->toDateString(),
                ]);
            }

            AuditLogService::record($actor, 'CREATED_EMPLOYEE', 'users', $user->id, [
                'name' => $user->name,
                'role' => $role,
                'sub_role' => $subRole,
                'phone' => $user->phone,
            ]);

            return $user;
        });

        Cache::forget('ztrack:admin:overview:v1');

        return response()->json([
            'success' => true,
            'message' => 'Employee created successfully.',
            'employee' => $user->load('employeeProfile'),
        ], 201);
    }

    public function updateEmployee(Request $request, int $id)
    {
        $user = User::with('employeeProfile')->findOrFail($id);
        $actor = $request->user();

        if (!$actor->isSuperAdmin() && in_array($user->role, ['super_admin', 'admin'], true)) {
            return response()->json(['message' => 'Only Super Admin can modify Admin or Super Admin accounts.'], 403);
        }

        $pin = $request->input('pin_code', $request->input('pin'));
        if ($pin !== null) {
            $request->merge(['pin_code' => $pin]);
        }

        $allowedRoles = $actor->isSuperAdmin() ? 'super_admin,admin,employee' : 'employee';

        $validated = $request->validate([
            'name' => 'sometimes|string|max:255',
            'email' => ['nullable', 'email', Rule::unique('users', 'email')->ignore($user->id)],
            'phone' => ['sometimes', 'string', 'regex:/^[0-9]{10,15}$/', Rule::unique('users', 'phone')->ignore($user->id)],
            'password' => 'nullable|string|min:8',
            'role' => "sometimes|in:{$allowedRoles}",
            'sub_role' => 'nullable|in:tele_sales,sales_executive,installer,documentator,subsidy_team,collection_team',
            'assigned_pincodes' => 'nullable|array',
            'assigned_pincodes.*' => 'string|max:10',
            'max_daily_visits' => 'nullable|integer|min:1|max:50',
            'pin_code' => 'nullable|string|regex:/^[0-9]{4}$/',
            'preferred_language' => 'nullable|in:en,hi',
            'is_active' => 'nullable|boolean',
            'designation' => 'nullable|string|max:100',
            'department' => 'nullable|string|max:100',
        ]);

        DB::transaction(function () use ($user, $validated, $actor) {
            $before = $user->toArray();
            $role = $validated['role'] ?? $user->role;
            $subRole = $role === 'employee' ? ($validated['sub_role'] ?? $user->sub_role) : null;

            $updateData = array_filter([
                'name' => $validated['name'] ?? null,
                'email' => array_key_exists('email', $validated) ? $validated['email'] : null,
                'phone' => $validated['phone'] ?? null,
                'role' => $role,
                'sub_role' => $subRole,
                'preferred_language' => $validated['preferred_language'] ?? null,
            ], fn ($v) => $v !== null);

            if (array_key_exists('is_active', $validated)) {
                $updateData['is_active'] = (bool) $validated['is_active'];
            }
            if (!empty($validated['password'])) {
                $updateData['password'] = Hash::make($validated['password']);
            }
            if (!empty($validated['pin_code'])) {
                $updateData['pin_hash'] = Hash::make($validated['pin_code']);
            }

            $user->update($updateData);
            $user->syncRoles([$user->fresh()->effectiveRole()]);

            if ($subRole) {
                EmployeeProfile::updateOrCreate(
                    ['user_id' => $user->id],
                    [
                        'assigned_pincodes' => $validated['assigned_pincodes'] ?? ($user->employeeProfile?->assigned_pincodes ?? []),
                        'max_daily_visits' => $validated['max_daily_visits'] ?? ($user->employeeProfile?->max_daily_visits ?? 5),
                        'designation' => $validated['designation'] ?? ($user->employeeProfile?->designation ?? ucwords(str_replace('_', ' ', $subRole))),
                        'department' => $validated['department'] ?? ($user->employeeProfile?->department ?? 'Ztrack Operations'),
                    ]
                );
            }

            AuditLogService::record($actor, 'UPDATED_EMPLOYEE', 'users', $user->id, [
                'before' => $before,
                'after' => $user->fresh('employeeProfile')->toArray(),
            ]);
        });

        Cache::forget('ztrack:admin:overview:v1');

        return response()->json([
            'success' => true,
            'message' => 'Employee updated successfully.',
            'employee' => $user->fresh('employeeProfile'),
        ]);
    }

    public function destroyEmployee(Request $request, int $id)
    {
        $user = User::findOrFail($id);
        $actor = $request->user();

        if ((int) $actor->id === (int) $user->id) {
            return response()->json(['message' => 'You cannot delete your own account.'], 422);
        }

        if (!$actor->isSuperAdmin() && in_array($user->role, ['super_admin', 'admin'], true)) {
            return response()->json(['message' => 'Only Super Admin can delete Admin accounts.'], 403);
        }

        DB::transaction(function () use ($user, $actor) {
            $user->update(['is_active' => false]);
            $user->delete();

            AuditLogService::record($actor, 'DELETED_EMPLOYEE', 'users', $user->id, [
                'name' => $user->name,
                'role' => $user->role,
                'sub_role' => $user->sub_role,
            ]);
        });

        Cache::forget('ztrack:admin:overview:v1');

        return response()->json(['success' => true, 'message' => 'Employee deactivated and removed.']);
    }

    public function dailyOccupancy(Request $request)
    {
        $date = $request->input('date', now()->toDateString());

        $salesExecs = User::with('employeeProfile')->active()->bySubRole('sales_executive')->get()->map(function (User $exec) use ($date) {
            $visits = $exec->salesExecutiveLeads()
                ->whereDate('scheduled_visit_date', $date)
                ->whereNotIn('current_stage', ['lost', 'follow_up'])
                ->get(['id', 'reference_no', 'consumer_name', 'pincode', 'capacity_kw', 'current_stage', 'visit_slot']);

            return [
                'employee_id' => $exec->id,
                'custom_id' => $exec->custom_id,
                'employee_code' => $exec->employeeProfile?->employee_code,
                'name' => $exec->name,
                'sub_role' => $exec->sub_role,
                'assigned_pincodes' => $exec->assigned_pincodes,
                'booked_visits' => $visits->count(),
                'total_visits_assigned' => $exec->totalVisitsAssignedCount(),
                'max_daily_visits' => $exec->max_daily_visits,
                'remaining_slots' => max(0, $exec->max_daily_visits - $visits->count()),
                'total_capacity_kw' => round((float) $visits->sum('capacity_kw'), 2),
                'visits' => $visits,
            ];
        });

        $installers = User::with('employeeProfile')->active()->bySubRole('installer')->get()->map(function (User $inst) {
            $activeProjects = $inst->installerProjects()
                ->with('lead:id,consumer_name,pincode,capacity_kw')
                ->where('current_stage', 'installers_onsite')
                ->get(['id', 'project_code', 'lead_id', 'current_stage', 'status']);

            return [
                'employee_id' => $inst->id,
                'custom_id' => $inst->custom_id,
                'employee_code' => $inst->employeeProfile?->employee_code,
                'name' => $inst->name,
                'sub_role' => $inst->sub_role,
                'assigned_pincodes' => $inst->assigned_pincodes,
                'active_installations' => $activeProjects->count(),
                'total_capacity_kw' => round((float) $activeProjects->sum(fn ($p) => $p->lead?->capacity_kw ?? 0), 2),
                'projects' => $activeProjects,
            ];
        });

        return response()->json([
            'success' => true,
            'date' => $date,
            'sales_executives' => $salesExecs,
            'installers' => $installers,
        ]);
    }

    public function leads(Request $request)
    {
        $query = Lead::with([
            'teleSales:id,custom_id,name',
            'salesExecutive:id,custom_id,name',
            'latestFollowUp',
            'project:id,lead_id,project_code,current_stage,active_team,status',
        ])->latest();

        $bucket = $request->input('bucket');
        if ($bucket === 'past') {
            $query->past();
        } elseif ($bucket === 'current') {
            $query->current();
        } elseif ($bucket === 'converted') {
            $query->converted();
        }

        if ($request->filled('current_stage')) {
            $query->where('current_stage', $request->current_stage);
        }
        if ($request->filled('pincode')) {
            $query->where('pincode', $request->pincode);
        }

        return response()->json([
            'success' => true,
            'analytics' => [
                'total' => Lead::count(),
                'current' => Lead::current()->count(),
                'converted' => Lead::converted()->count(),
                'lost' => Lead::where('current_stage', 'lost')->count(),
            ],
            'leads' => $query->paginate($request->integer('per_page', 20)),
        ]);
    }

    public function quotations(Request $request)
    {
        return app(QuotationController::class)->index($request);
    }

    public function kycVault(Request $request)
    {
        $query = ProjectKycDocument::with([
            'lead:id,reference_no,consumer_name,phone,pincode',
            'project:id,project_code,current_stage,status',
            'uploadedBy:id,custom_id,name',
        ])->latest();

        if ($request->filled('project_id')) {
            $query->where('project_id', $request->project_id);
        }
        if ($request->filled('verification_status')) {
            $query->where('verification_status', $request->verification_status);
        }

        return response()->json([
            'success' => true,
            'kyc_documents' => $query->paginate($request->integer('per_page', 30)),
        ]);
    }

    public function verifyKycDocument(Request $request, ProjectKycDocument $kycDocument)
    {
        $validated = $request->validate([
            'verification_status' => 'required|in:verified,rejected',
            'rejection_reason' => 'nullable|string|max:500',
        ]);

        $kycDocument->update([
            'verification_status' => $validated['verification_status'],
            'rejection_reason' => $validated['rejection_reason'] ?? null,
            'verified_by' => $request->user()->id,
            'verified_at' => now(),
        ]);

        AuditLogService::record($request->user(), 'VERIFIED_KYC_DOCUMENT', 'project_kyc_documents', $kycDocument->id, $validated);

        return response()->json([
            'success' => true,
            'kyc_document' => $kycDocument->fresh(),
        ]);
    }

    public function subsidyOverview(Request $request)
    {
        $query = Project::with(['lead:id,reference_no,consumer_name,phone,pincode,capacity_kw', 'subsidyAndCollection'])
            ->whereIn('current_stage', ['subsidy_processing', 'subsidy_collection', 'closed'])
            ->latest();

        if ($request->filled('central_subsidy_status')) {
            $query->whereHas('subsidyAndCollection', fn ($q) => $q->where('central_subsidy_status', $request->central_subsidy_status));
        }
        if ($request->filled('state_subsidy_status')) {
            $query->whereHas('subsidyAndCollection', fn ($q) => $q->where('state_subsidy_status', $request->state_subsidy_status));
        }

        return response()->json([
            'success' => true,
            'projects' => $query->paginate($request->integer('per_page', 20)),
        ]);
    }

    public function reports(Request $request)
    {
        $byPincode = Lead::whereHas('project')
            ->select('pincode', DB::raw('COUNT(*) as projects_count'), DB::raw('SUM(capacity_kw) as total_kw'))
            ->groupBy('pincode')
            ->orderByDesc('total_kw')
            ->limit(20)
            ->get();

        $byPaymentMode = Lead::whereHas('project')
            ->select('payment_mode', DB::raw('COUNT(*) as count'), DB::raw('SUM(capacity_kw) as total_kw'))
            ->groupBy('payment_mode')
            ->get();

        $totalLeads = Lead::count();
        $conversionRate = $totalLeads > 0 ? round((Lead::converted()->count() / $totalLeads) * 100, 2) : 0;

        return response()->json([
            'success' => true,
            'lead_conversion_rate_percent' => $conversionRate,
            'by_pincode' => $byPincode,
            'by_payment_mode' => $byPaymentMode,
        ]);
    }
}
