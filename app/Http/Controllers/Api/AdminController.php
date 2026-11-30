<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\EmployeeProfile;
use App\Models\InventoryItem;
use App\Models\KycDocument;
use App\Models\Lead;
use App\Models\Project;
use App\Models\ProjectUpdate;
use App\Models\Quotation;
use App\Models\SecurityCheque;
use App\Models\SubsidyTracking;
use App\Models\User;
use App\Services\MediaStorageService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\Rule;

class AdminController extends Controller
{
    public function __construct(
        private MediaStorageService $media
    ) {}

    /**
     * Stage 8.10 + Scale Rule: Admin KPIs cached for 60 seconds (Redis/Cache).
     */
    public function dashboardKpis(Request $request)
    {
        $refresh = $request->boolean('refresh', false);
        $cacheKey = 'ztrack:admin:kpis:v1';

        if ($refresh) {
            Cache::forget($cacheKey);
        }

        $kpis = Cache::remember($cacheKey, 60, function () {
            $today = now()->toDateString();

            return [
                'generated_at' => now()->toIso8601String(),
                'cache_ttl_seconds' => 60,
                'leads' => [
                    'total' => Lead::count(),
                    'new' => Lead::where('status', 'new')->count(),
                    'visit_assigned' => Lead::where('status', 'visit_assigned')->count(),
                    'reverted' => Lead::where('status', 'reverted')->count(),
                    'converted' => Lead::where('status', 'converted')->count(),
                    'post_connection_count' => Lead::where('payment_mode', 'post_connection')->count(),
                    'pre_payment_count' => Lead::where('payment_mode', 'pre_payment')->count(),
                    'today_inquiries' => Lead::whereDate('created_at', $today)->count(),
                ],
                'projects' => [
                    'total' => Project::count(),
                    'upcoming' => Project::upcoming()->count(),
                    'undergoing' => Project::undergoing()->count(),
                    'completed' => Project::completed()->count(),
                    'total_capacity_kw' => round((float) Project::sum('capacity_kw'), 2),
                    'total_pipeline_value' => round((float) Project::sum('total_value'), 2),
                ],
                'inventory' => [
                    'total_items' => InventoryItem::count(),
                    'in_stock' => InventoryItem::where('status', 'in_stock')->count(),
                    'dispatched' => InventoryItem::where('status', 'dispatched')->count(),
                    'installed' => InventoryItem::where('status', 'installed')->count(),
                ],
                'subsidies' => [
                    'central_disbursed' => SubsidyTracking::where('portal_type', 'central')->where('current_status', 'disbursed')->count(),
                    'state_disbursed' => SubsidyTracking::where('portal_type', 'state')->where('current_status', 'disbursed')->count(),
                    'pending_projects' => Project::where('status', 'subsidy_in_progress')->count(),
                ],
                'employees' => [
                    'total_active' => User::active()->where('role', 'employee')->count(),
                    'by_sub_role' => User::active()
                        ->where('role', 'employee')
                        ->select('sub_role', DB::raw('COUNT(*) as count'))
                        ->groupBy('sub_role')
                        ->pluck('count', 'sub_role'),
                ],
                'quotations_total' => Quotation::count(),
                'security_cheques_captured' => SecurityCheque::count(),
            ];
        });

        return response()->json(['success' => true, 'kpis' => $kpis]);
    }

    /**
     * Stage 8.1: Employee CRUD.
     */
    public function indexEmployees(Request $request)
    {
        $query = User::with('employeeProfile')->orderByDesc('created_at');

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

        return response()->json([
            'success' => true,
            'employees' => $query->paginate($request->integer('per_page', 30)),
        ]);
    }

    public function storeEmployee(Request $request)
    {
        $validated = $request->validate([
            'name' => 'required|string|max:255',
            'email' => 'required|email|unique:users,email',
            'phone' => 'required|string|regex:/^[0-9]{10,15}$/|unique:users,phone',
            'password' => 'required|string|min:8',
            'role' => 'required|in:admin,employee',
            'sub_role' => 'nullable|required_if:role,employee|in:tele_sales,sales_executive,installer,documentator,subsidy_team',
            'assigned_pincodes' => 'nullable|array',
            'assigned_pincodes.*' => 'string|max:10',
            'max_daily_visits' => 'nullable|integer|min:1|max:50',
            'pin_code' => 'nullable|string|regex:/^[0-9]{4}$/',
            'preferred_language' => 'nullable|in:en,hi',
            'designation' => 'nullable|string|max:100',
            'department' => 'nullable|string|max:100',
            'is_active' => 'nullable|boolean',
        ]);

        $user = DB::transaction(function () use ($validated) {
            $subRole = $validated['role'] === 'admin' ? null : $validated['sub_role'];

            $user = User::create([
                'name' => $validated['name'],
                'email' => $validated['email'],
                'phone' => $validated['phone'],
                'password' => Hash::make($validated['password']),
                'role' => $validated['role'],
                'sub_role' => $subRole,
                'assigned_pincodes' => $validated['assigned_pincodes'] ?? [],
                'max_daily_visits' => $validated['max_daily_visits'] ?? 5,
                'pin_code' => !empty($validated['pin_code']) ? Hash::make($validated['pin_code']) : null,
                'preferred_language' => $validated['preferred_language'] ?? ($subRole === 'installer' ? 'hi' : 'en'),
                'is_active' => $validated['is_active'] ?? true,
            ]);

            $user->syncRoles([$user->effectiveRole()]);

            if ($subRole) {
                EmployeeProfile::create([
                    'user_id' => $user->id,
                    'sub_role' => $subRole,
                    'designation' => $validated['designation'] ?? ucwords(str_replace('_', ' ', $subRole)),
                    'department' => $validated['department'] ?? 'Ztrack Operations',
                    'assigned_pincodes' => $validated['assigned_pincodes'] ?? [],
                    'max_daily_visits' => $validated['max_daily_visits'] ?? 5,
                    'preferred_language' => $user->preferred_language,
                    'joining_date' => now()->toDateString(),
                ]);
            }

            return $user;
        });

        Cache::forget('ztrack:admin:kpis:v1');

        return response()->json([
            'success' => true,
            'message' => 'Employee created successfully.',
            'employee' => $user->load('employeeProfile'),
        ], 201);
    }

    public function updateEmployee(Request $request, User $user)
    {
        $validated = $request->validate([
            'name' => 'sometimes|string|max:255',
            'email' => ['sometimes', 'email', Rule::unique('users', 'email')->ignore($user->id)],
            'phone' => ['sometimes', 'string', 'regex:/^[0-9]{10,15}$/', Rule::unique('users', 'phone')->ignore($user->id)],
            'password' => 'nullable|string|min:8',
            'role' => 'sometimes|in:admin,employee',
            'sub_role' => 'nullable|in:tele_sales,sales_executive,installer,documentator,subsidy_team',
            'assigned_pincodes' => 'nullable|array',
            'assigned_pincodes.*' => 'string|max:10',
            'max_daily_visits' => 'nullable|integer|min:1|max:50',
            'pin_code' => 'nullable|string|regex:/^[0-9]{4}$/',
            'preferred_language' => 'nullable|in:en,hi',
            'is_active' => 'nullable|boolean',
            'designation' => 'nullable|string|max:100',
            'department' => 'nullable|string|max:100',
        ]);

        DB::transaction(function () use ($user, $validated) {
            $role = $validated['role'] ?? $user->role;
            $subRole = $role === 'admin' ? null : ($validated['sub_role'] ?? $user->sub_role);

            $updateData = array_filter([
                'name' => $validated['name'] ?? null,
                'email' => $validated['email'] ?? null,
                'phone' => $validated['phone'] ?? null,
                'role' => $role,
                'sub_role' => $subRole,
                'assigned_pincodes' => $validated['assigned_pincodes'] ?? null,
                'max_daily_visits' => $validated['max_daily_visits'] ?? null,
                'preferred_language' => $validated['preferred_language'] ?? null,
            ], fn ($v) => $v !== null);

            if (array_key_exists('is_active', $validated)) {
                $updateData['is_active'] = (bool) $validated['is_active'];
            }
            if (!empty($validated['password'])) {
                $updateData['password'] = Hash::make($validated['password']);
            }
            if (!empty($validated['pin_code'])) {
                $updateData['pin_code'] = Hash::make($validated['pin_code']);
            }

            $user->update($updateData);
            $user->syncRoles([$user->fresh()->effectiveRole()]);

            if ($subRole) {
                EmployeeProfile::updateOrCreate(
                    ['user_id' => $user->id],
                    [
                        'sub_role' => $subRole,
                        'designation' => $validated['designation'] ?? ($user->employeeProfile?->designation ?? ucwords(str_replace('_', ' ', $subRole))),
                        'department' => $validated['department'] ?? ($user->employeeProfile?->department ?? 'Ztrack Operations'),
                        'assigned_pincodes' => $user->assigned_pincodes ?? [],
                        'max_daily_visits' => $user->max_daily_visits,
                        'preferred_language' => $user->preferred_language,
                    ]
                );
            }
        });

        Cache::forget('ztrack:admin:kpis:v1');

        return response()->json([
            'success' => true,
            'message' => 'Employee updated successfully.',
            'employee' => $user->fresh('employeeProfile'),
        ]);
    }

    public function destroyEmployee(Request $request, User $user)
    {
        if ((int) $request->user()->id === (int) $user->id) {
            return response()->json(['message' => 'You cannot delete your own account.'], 422);
        }

        $user->update(['is_active' => false]);
        $user->delete();
        Cache::forget('ztrack:admin:kpis:v1');

        return response()->json(['success' => true, 'message' => 'Employee deactivated and removed.']);
    }

    /**
     * Stage 8.2: Inventory & Barcode Serial Management.
     */
    public function indexInventory(Request $request)
    {
        $query = InventoryItem::with(['assignedProject:id,custom_id,name', 'assignedUser:id,custom_id,name'])
            ->latest();

        if ($request->filled('equipment_type')) {
            $query->where('equipment_type', $request->equipment_type);
        }
        if ($request->filled('status')) {
            $query->where('status', $request->status);
        }
        if ($request->filled('search')) {
            $term = '%' . trim($request->search) . '%';
            $query->where(function ($q) use ($term) {
                $q->where('barcode_serial', 'like', $term)
                    ->orWhere('brand', 'like', $term)
                    ->orWhere('model_number', 'like', $term);
            });
        }

        return response()->json([
            'success' => true,
            'inventory' => $query->paginate($request->integer('per_page', 30)),
        ]);
    }

    public function storeInventory(Request $request)
    {
        $validated = $request->validate([
            'barcode_serial' => 'required|string|max:100|unique:inventory_items,barcode_serial',
            'equipment_type' => 'required|in:solar_panel,solar_inverter,acdb_box,dcdb_box,earthing_kit,la_arrester,cable,structure,other',
            'brand' => 'nullable|string|max:100',
            'model_number' => 'nullable|string|max:100',
            'capacity_spec' => 'nullable|string|max:100',
            'notes' => 'nullable|string|max:500',
        ]);

        $item = InventoryItem::create(array_merge($validated, [
            'barcode_serial' => strtoupper(trim($validated['barcode_serial'])),
            'status' => 'in_stock',
            'added_by' => $request->user()->id,
        ]));

        Cache::forget('ztrack:admin:kpis:v1');

        return response()->json([
            'success' => true,
            'message' => 'Inventory item registered.',
            'item' => $item,
        ], 201);
    }

    public function updateInventory(Request $request, InventoryItem $inventoryItem)
    {
        $validated = $request->validate([
            'status' => 'sometimes|in:in_stock,reserved,dispatched,installed,defective',
            'brand' => 'nullable|string|max:100',
            'model_number' => 'nullable|string|max:100',
            'capacity_spec' => 'nullable|string|max:100',
            'notes' => 'nullable|string|max:500',
        ]);

        $inventoryItem->update($validated);
        Cache::forget('ztrack:admin:kpis:v1');

        return response()->json([
            'success' => true,
            'item' => $inventoryItem->fresh(),
        ]);
    }

    public function destroyInventory(InventoryItem $inventoryItem)
    {
        if (in_array($inventoryItem->status, ['dispatched', 'installed'], true)) {
            return response()->json([
                'message' => 'Cannot delete inventory item already dispatched or installed on a project.',
            ], 422);
        }

        $inventoryItem->delete();
        Cache::forget('ztrack:admin:kpis:v1');

        return response()->json(['success' => true, 'message' => 'Inventory item removed.']);
    }

    /**
     * Stage 8.3: Daily Occupancy View (employees x visits x capacity_kw).
     */
    public function dailyOccupancy(Request $request)
    {
        $date = $request->input('date', now()->toDateString());

        $salesExecs = User::active()->bySubRole('sales_executive')->get()->map(function (User $exec) use ($date) {
            $visits = $exec->salesExecutiveLeads()
                ->whereDate('visit_scheduled_date', $date)
                ->whereNotIn('status', ['lost', 'reverted'])
                ->get(['id', 'custom_id', 'consumer_name', 'pincode', 'capacity_kw', 'status', 'visit_slot']);

            return [
                'employee_id' => $exec->id,
                'custom_id' => $exec->custom_id,
                'name' => $exec->name,
                'sub_role' => $exec->sub_role,
                'assigned_pincodes' => $exec->assigned_pincodes ?? [],
                'booked_visits' => $visits->count(),
                'max_daily_visits' => $exec->max_daily_visits,
                'remaining_slots' => max(0, $exec->max_daily_visits - $visits->count()),
                'total_capacity_kw' => round((float) $visits->sum('capacity_kw'), 2),
                'visits' => $visits,
            ];
        });

        $installers = User::active()->bySubRole('installer')->get()->map(function (User $inst) {
            $activeProjects = $inst->installerProjects()
                ->whereIn('status', ['installation_assigned', 'installation_in_progress'])
                ->get(['id', 'custom_id', 'consumer_name', 'pincode', 'capacity_kw', 'status', 'progress']);

            return [
                'employee_id' => $inst->id,
                'custom_id' => $inst->custom_id,
                'name' => $inst->name,
                'sub_role' => $inst->sub_role,
                'assigned_pincodes' => $inst->assigned_pincodes ?? [],
                'active_installations' => $activeProjects->count(),
                'total_capacity_kw' => round((float) $activeProjects->sum('capacity_kw'), 2),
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

    /**
     * Stage 8.4: Admin Project views (Upcoming / Undergoing / Completed) with filters.
     */
    public function projects(Request $request)
    {
        $query = Project::with([
            'salesExecutive:id,custom_id,name',
            'installer:id,custom_id,name',
            'documentator:id,custom_id,name',
            'subsidyUser:id,custom_id,name',
            'subsidyTrackings',
            'securityCheque',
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
        if ($request->filled('pincode')) {
            $query->where('pincode', $request->pincode);
        }
        if ($request->filled('payment_mode')) {
            $query->where('payment_mode', $request->payment_mode);
        }
        if ($request->filled('search')) {
            $term = '%' . trim($request->search) . '%';
            $query->where(function ($q) use ($term) {
                $q->where('custom_id', 'like', $term)
                    ->orWhere('name', 'like', $term)
                    ->orWhere('consumer_name', 'like', $term)
                    ->orWhere('consumer_phone', 'like', $term);
            });
        }

        return response()->json([
            'success' => true,
            'projects' => $query->paginate($request->integer('per_page', 20)),
        ]);
    }

    public function assignProjectTeam(Request $request, Project $project)
    {
        $validated = $request->validate([
            'assigned_installer_id' => 'nullable|exists:users,id',
            'assigned_documentator_id' => 'nullable|exists:users,id',
            'assigned_subsidy_user_id' => 'nullable|exists:users,id',
            'status' => 'nullable|in:upcoming,site_survey_done,awaiting_payment,installation_assigned,installation_in_progress,installation_completed,documentation_pending,documentation_completed,subsidy_in_progress,completed,on_hold,cancelled',
            'advance_payment' => 'nullable|numeric|min:0',
            'main_payment' => 'nullable|numeric|min:0',
            'final_payment' => 'nullable|numeric|min:0',
        ]);

        $project->update(array_filter($validated, fn ($v) => $v !== null));

        ProjectUpdate::create([
            'project_id' => $project->id,
            'user_id' => $request->user()->id,
            'update_text' => 'Admin updated project assignment / payment status.',
            'update_type' => 'admin_update',
            'to_status' => $project->status,
        ]);

        Cache::forget('ztrack:admin:kpis:v1');

        return response()->json([
            'success' => true,
            'project' => $project->fresh(['installer', 'documentator', 'subsidyUser']),
        ]);
    }

    /**
     * Stage 8.5: Admin Lead views (Past / Current / Converted) with analytics.
     */
    public function leads(Request $request)
    {
        $query = Lead::with([
            'teleSales:id,custom_id,name',
            'salesExecutive:id,custom_id,name',
            'latestFollowUp',
            'project:id,lead_id,custom_id,status',
        ])->latest();

        $bucket = $request->input('bucket');
        if ($bucket === 'past') {
            $query->past();
        } elseif ($bucket === 'current') {
            $query->current();
        } elseif ($bucket === 'converted') {
            $query->converted();
        }

        if ($request->filled('status')) {
            $query->where('status', $request->status);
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
                'lost' => Lead::where('status', 'lost')->count(),
            ],
            'leads' => $query->paginate($request->integer('per_page', 20)),
        ]);
    }

    /**
     * Stage 8.6: All quotations browser (tele-sales + on-site).
     */
    public function quotations(Request $request)
    {
        return app(QuotationController::class)->index($request);
    }

    /**
     * Stage 8.7: KYC Document Vault Browser & Verification.
     */
    public function kycVault(Request $request)
    {
        $query = KycDocument::with(['project:id,custom_id,consumer_name,consumer_phone,pincode', 'uploader:id,custom_id,name'])
            ->latest();

        if ($request->filled('project_id')) {
            $query->where('project_id', $request->project_id);
        }
        if ($request->filled('doc_type')) {
            $query->where('doc_type', $request->doc_type);
        }
        if ($request->filled('verification_status')) {
            $query->where('verification_status', $request->verification_status);
        }

        $docs = $query->paginate($request->integer('per_page', 30));
        $docs->getCollection()->transform(function (KycDocument $doc) {
            $doc->setAttribute('file_url', $this->media->url($doc->file_path));
            return $doc;
        });

        return response()->json(['success' => true, 'kyc_documents' => $docs]);
    }

    public function verifyKycDocument(Request $request, KycDocument $kycDocument)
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

        return response()->json([
            'success' => true,
            'kyc_document' => $kycDocument->fresh(),
        ]);
    }

    /**
     * Stage 8.8: Security Cheque Register.
     */
    public function securityCheques(Request $request)
    {
        $query = SecurityCheque::with([
            'project:id,custom_id,consumer_name,consumer_phone,capacity_kw,payment_mode',
            'capturedBy:id,custom_id,name',
        ])->latest();

        if ($request->filled('status')) {
            $query->where('status', $request->status);
        }

        $cheques = $query->paginate($request->integer('per_page', 30));
        $cheques->getCollection()->transform(function (SecurityCheque $c) {
            $c->setAttribute('photo_url', $this->media->url($c->photo_path));
            return $c;
        });

        return response()->json(['success' => true, 'security_cheques' => $cheques]);
    }

    public function verifySecurityCheque(Request $request, SecurityCheque $securityCheque)
    {
        $validated = $request->validate([
            'status' => 'required|in:verified,bounced,returned',
            'remarks' => 'nullable|string|max:500',
        ]);

        $securityCheque->update([
            'status' => $validated['status'],
            'remarks' => $validated['remarks'] ?? $securityCheque->remarks,
            'verified_by' => $request->user()->id,
            'verified_at' => now(),
        ]);

        return response()->json(['success' => true, 'security_cheque' => $securityCheque->fresh()]);
    }

    /**
     * Stage 8.9: Dual Subsidy Status Overview.
     */
    public function subsidyOverview(Request $request)
    {
        $query = Project::with('subsidyTrackings')
            ->whereIn('status', ['documentation_completed', 'subsidy_in_progress', 'completed'])
            ->latest();

        if ($request->filled('central_status')) {
            $query->where('central_subsidy_status', $request->central_status);
        }
        if ($request->filled('state_status')) {
            $query->where('state_subsidy_status', $request->state_status);
        }

        return response()->json([
            'success' => true,
            'projects' => $query->paginate($request->integer('per_page', 20)),
        ]);
    }

    /**
     * Stage 8.10: Comprehensive Operations Reports.
     */
    public function reports(Request $request)
    {
        $byPincode = Project::select('pincode', DB::raw('COUNT(*) as projects_count'), DB::raw('SUM(capacity_kw) as total_kw'), DB::raw('SUM(total_value) as total_value'))
            ->groupBy('pincode')
            ->orderByDesc('total_kw')
            ->limit(20)
            ->get();

        $byPaymentMode = Project::select('payment_mode', DB::raw('COUNT(*) as count'), DB::raw('SUM(capacity_kw) as total_kw'))
            ->groupBy('payment_mode')
            ->get();

        $conversionRate = Lead::count() > 0
            ? round((Lead::converted()->count() / Lead::count()) * 100, 2)
            : 0;

        return response()->json([
            'success' => true,
            'lead_conversion_rate_percent' => $conversionRate,
            'by_pincode' => $byPincode,
            'by_payment_mode' => $byPaymentMode,
        ]);
    }
}
