<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Models\DynamicFormDefinition;
use App\Models\User;
use App\Services\AuditLogService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;

class SuperAdminController extends Controller
{
    public function indexAdmins(Request $request)
    {
        $admins = User::whereIn('role', ['super_admin', 'admin'])
            ->orderByDesc('created_at')
            ->paginate($this->resolvePerPage($request))
            ->withQueryString();

        return $this->apiSuccess([
            'admins' => $admins,
        ], 'Admins fetched.');
    }

    public function storeAdmin(Request $request)
    {
        $validated = $request->validate([
            'name' => 'required|string|max:255',
            'email' => 'nullable|email|unique:users,email',
            'phone' => 'required|string|regex:/^[0-9]{10,15}$/|unique:users,phone',
            'password' => 'required|string|min:8',
            'preferred_language' => 'nullable|in:en,hi',
            'is_active' => 'nullable|boolean',
        ]);

        $admin = DB::transaction(function () use ($validated, $request) {
            $admin = User::create([
                'name' => $validated['name'],
                'email' => $validated['email'] ?? null,
                'phone' => $validated['phone'],
                'password' => Hash::make($validated['password']),
                'role' => 'admin',
                'sub_role' => null,
                'preferred_language' => $validated['preferred_language'] ?? 'en',
                'is_active' => $validated['is_active'] ?? true,
            ]);

            $admin->syncRoles(['admin']);

            AuditLogService::record($request->user(), 'CREATED_ADMIN', 'users', $admin->id, [
                'name' => $admin->name,
                'email' => $admin->email,
                'phone' => $admin->phone,
                'role' => 'admin',
            ]);

            return $admin;
        });

        Cache::forget('ztrack:admin:overview:v1');

        return $this->apiSuccess([
            'admin' => $admin,
        ], 'Admin account created successfully.', 201);
    }

    public function destroyAdmin(Request $request, int $id)
    {
        $target = User::whereIn('role', ['super_admin', 'admin'])->findOrFail($id);

        if ((int) $target->id === (int) $request->user()->id) {
            return $this->apiError('You cannot delete your own Super Admin account.', 422);
        }

        if ($target->role === 'super_admin') {
            return $this->apiError('Cannot delete another Super Admin account.', 422);
        }

        DB::transaction(function () use ($target, $request) {
            $target->update(['is_active' => false]);
            $target->delete();

            AuditLogService::record($request->user(), 'DELETED_ADMIN', 'users', $target->id, [
                'name' => $target->name,
                'email' => $target->email,
                'phone' => $target->phone,
            ]);
        });

        Cache::forget('ztrack:admin:overview:v1');

        return $this->apiSuccess([], 'Admin account deactivated and removed.');
    }

    public function indexFormDefinitions(Request $request)
    {
        $query = DynamicFormDefinition::orderBy('form_name')->orderBy('sort_order');

        if ($request->filled('form_name')) {
            $query->where('form_name', $request->form_name);
        }

        if ($request->filled('is_active')) {
            $query->where('is_active', filter_var($request->is_active, FILTER_VALIDATE_BOOLEAN));
        }

        return $this->apiSuccess([
            'form_definitions' => $query->get(),
        ], 'Form definitions fetched.');
    }

    public function activeFormDefinitions(Request $request)
    {
        $allActive = Cache::remember('ztrack:form_definitions:active:v1', 600, function () {
            return DynamicFormDefinition::active()
                ->orderBy('form_name')
                ->orderBy('sort_order')
                ->get();
        });

        $definitions = $request->filled('form_name')
            ? $allActive->where('form_name', $request->form_name)->values()
            : $allActive;

        return $this->apiSuccess([
            'form_definitions' => $definitions,
        ], 'Active form definitions fetched.');
    }

    public function storeFormDefinition(Request $request)
    {
        $validated = $request->validate([
            'form_name' => 'required|string|max:80',
            'field_key' => 'required|string|max:80|regex:/^[a-z0-9_]+$/',
            'field_label' => 'required|string|max:150',
            'field_type' => 'required|in:text,number,select,boolean,date,textarea',
            'options_json' => 'nullable|array',
            'is_required' => 'nullable|boolean',
            'is_active' => 'nullable|boolean',
            'sort_order' => 'nullable|integer|min:0',
        ]);

        $exists = DynamicFormDefinition::where('form_name', $validated['form_name'])
            ->where('field_key', $validated['field_key'])
            ->exists();

        if ($exists) {
            return $this->apiError('Field key already exists on this form.', 422);
        }

        $definition = DB::transaction(function () use ($validated, $request) {
            $def = DynamicFormDefinition::create([
                'form_name' => $validated['form_name'],
                'field_key' => $validated['field_key'],
                'field_label' => $validated['field_label'],
                'field_type' => $validated['field_type'],
                'options_json' => $validated['options_json'] ?? null,
                'is_required' => (bool) ($validated['is_required'] ?? false),
                'is_active' => (bool) ($validated['is_active'] ?? true),
                'sort_order' => (int) ($validated['sort_order'] ?? 0),
            ]);

            AuditLogService::record($request->user(), 'CREATED_FORM_DEFINITION', 'dynamic_form_definitions', $def->id, $def->toArray());

            return $def;
        });

        Cache::forget('ztrack:form_definitions:active:v1');

        return $this->apiSuccess([
            'form_definition' => $definition,
        ], 'Dynamic form field created.', 201);
    }

    public function updateFormDefinition(Request $request, int $id)
    {
        $definition = DynamicFormDefinition::findOrFail($id);

        $validated = $request->validate([
            'field_label' => 'sometimes|string|max:150',
            'field_type' => 'sometimes|in:text,number,select,boolean,date,textarea',
            'options_json' => 'nullable|array',
            'is_required' => 'nullable|boolean',
            'is_active' => 'nullable|boolean',
            'sort_order' => 'nullable|integer|min:0',
        ]);

        DB::transaction(function () use ($definition, $validated, $request) {
            $before = $definition->toArray();
            $definition->update($validated);

            AuditLogService::record($request->user(), 'UPDATED_FORM_DEFINITION', 'dynamic_form_definitions', $definition->id, [
                'before' => $before,
                'after' => $definition->fresh()->toArray(),
            ]);
        });

        Cache::forget('ztrack:form_definitions:active:v1');

        return $this->apiSuccess([
            'form_definition' => $definition->fresh(),
        ], 'Dynamic form field updated.');
    }

    public function auditLogs(Request $request)
    {
        $query = AuditLog::with('user:id,custom_id,name,email,role,sub_role')->latest('created_at');

        if ($request->filled('action')) {
            $query->where('action', $request->action);
        }
        if ($request->filled('target_table')) {
            $query->where('target_table', $request->target_table);
        }
        if ($request->filled('user_id')) {
            $query->where('user_id', $request->user_id);
        }
        if ($request->filled('role')) {
            $query->where('role', $request->role);
        }

        return $this->apiSuccess([
            'audit_logs' => $query->paginate($this->resolvePerPage($request))->withQueryString(),
        ], 'Audit logs fetched.');
    }
}
