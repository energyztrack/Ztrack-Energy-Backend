<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Project;
use App\Models\ProjectSubsidyAndCollection;
use App\Services\AuditLogService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

class SubsidyController extends Controller
{
    /**
     * GET /api/subsidy/projects
     */
    public function indexProjects(Request $request)
    {
        $user = $request->user();
        $query = Project::with([
            'lead:id,reference_no,consumer_name,phone,address,pincode,state,capacity_kw,payment_mode',
            'kycDocuments',
            'subsidyAndCollection',
            'installerProofs' => fn ($q) => $q->whereIn('proof_code', [
                'state_subsidy_security_cheque',
                'central_subsidy_security_cheque',
            ]),
        ])->whereIn('current_stage', [
            'subsidy_processing',
            'subsidy_collection',
            'closed',
        ])->latest();

        if (!$user->isAdmin()) {
            $query->where(function ($q) use ($user) {
                $q->where('subsidy_team_id', $user->id)
                    ->orWhereNull('subsidy_team_id');
            });
        }

        if ($request->filled('current_stage')) {
            $query->where('current_stage', $request->current_stage);
        }

        return response()->json([
            'success' => true,
            'projects' => $query->paginate($request->integer('per_page', 20)),
        ]);
    }

    /**
     * PATCH /api/subsidy/projects/{id}/update-status
     * Updates Central &/or State subsidy statuses/amounts inside DB::transaction() with lockForUpdate().
     * ProjectSubsidyAndCollectionObserver automatically transitions project to subsidy_collection/collection_team
     * and dispatches in-app + FCM Push alert to Collection Team & Admins.
     */
    public function updateStatus(Request $request, int $id)
    {
        $project = Project::findOrFail($id);

        $validated = $request->validate([
            'central_app_no' => 'nullable|string|max:100',
            'central_subsidy_status' => 'nullable|in:not_processed,pending,received',
            'central_portal_stage' => 'nullable|string|max:60',
            'central_expected_amount' => 'nullable|numeric|min:0',
            'central_received_amount' => 'nullable|numeric|min:0',

            'state_app_no' => 'nullable|string|max:100',
            'state_subsidy_status' => 'nullable|in:not_processed,pending,received',
            'state_portal_stage' => 'nullable|string|max:60',
            'state_expected_amount' => 'nullable|numeric|min:0',
            'state_received_amount' => 'nullable|numeric|min:0',

            'collection_remarks' => 'nullable|string|max:1000',
        ]);

        if (!isset($validated['central_subsidy_status']) && !isset($validated['state_subsidy_status'])) {
            return response()->json([
                'message' => 'Provide central_subsidy_status and/or state_subsidy_status.',
            ], 422);
        }

        $subsidy = DB::transaction(function () use ($project, $validated, $request) {
            $lockedProject = Project::where('id', $project->id)->lockForUpdate()->firstOrFail();

            if (!$lockedProject->subsidy_team_id && $request->user()->sub_role === 'subsidy_team') {
                $lockedProject->update(['subsidy_team_id' => $request->user()->id]);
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

            $updatePayload = array_filter([
                'central_app_no' => $validated['central_app_no'] ?? null,
                'central_subsidy_status' => $validated['central_subsidy_status'] ?? null,
                'central_portal_stage' => $validated['central_portal_stage'] ?? null,
                'central_expected_amount' => $validated['central_expected_amount'] ?? null,
                'central_received_amount' => $validated['central_received_amount'] ?? null,
                'state_app_no' => $validated['state_app_no'] ?? null,
                'state_subsidy_status' => $validated['state_subsidy_status'] ?? null,
                'state_portal_stage' => $validated['state_portal_stage'] ?? null,
                'state_expected_amount' => $validated['state_expected_amount'] ?? null,
                'state_received_amount' => $validated['state_received_amount'] ?? null,
                'collection_remarks' => $validated['collection_remarks'] ?? null,
                'updated_by_user_id' => $request->user()->id,
            ], fn ($v) => $v !== null);

            // Force status change detection even if same status or changed; observer runs on updated()
            $record->update($updatePayload);

            AuditLogService::record($request->user(), 'UPDATED_SUBSIDY_STATUS', 'project_subsidy_and_collections', $record->id, [
                'project_id' => $lockedProject->id,
                'before' => $before,
                'after' => $record->fresh()->toArray(),
            ]);

            return $record->fresh();
        });

        Cache::forget('ztrack:admin:overview:v1');

        return response()->json([
            'success' => true,
            'message' => 'Subsidy status updated. Collection Team & Admins notified.',
            'subsidy' => $subsidy,
            'project' => $project->fresh(['subsidyAndCollection', 'collectionTeam:id,custom_id,name']),
        ]);
    }
}
