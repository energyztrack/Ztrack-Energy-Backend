<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Project;
use App\Services\ProjectWorkflowService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;

class CollectionController extends Controller
{
    public function __construct(
        private ProjectWorkflowService $workflow
    ) {}

    /**
     * GET /api/collection/projects
     */
    public function indexProjects(Request $request)
    {
        $user = $request->user();
        $query = Project::with([
            'lead:id,reference_no,consumer_name,phone,address,pincode,capacity_kw,payment_mode',
            'subsidyAndCollection',
            'collectionTeam:id,custom_id,name',
        ])->whereIn('current_stage', [
            'subsidy_collection',
            'closed',
        ])->latest();

        if (!$user->isAdmin()) {
            $query->where(function ($q) use ($user) {
                $q->where('collection_team_id', $user->id)
                    ->orWhereNull('collection_team_id');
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
     * PATCH /api/collection/projects/{id}/reconcile
     * Confirms full subsidy collection received and closes the project (current_stage: closed, status: completed).
     */
    public function reconcile(Request $request, int $id)
    {
        $project = Project::findOrFail($id);

        if (!$request->user()->isAdmin() && $project->collection_team_id && (int) $project->collection_team_id !== (int) $request->user()->id) {
            return response()->json(['message' => 'This project is assigned to another Collection Team officer.'], 403);
        }

        $validated = $request->validate([
            'central_expected_amount' => 'nullable|numeric|min:0',
            'central_received_amount' => 'nullable|numeric|min:0',
            'central_subsidy_status' => 'nullable|in:received,pending,not_processed',
            'state_expected_amount' => 'nullable|numeric|min:0',
            'state_received_amount' => 'nullable|numeric|min:0',
            'state_subsidy_status' => 'nullable|in:received,pending,not_processed',
            'collection_remarks' => 'nullable|string|max:1000',
        ]);

        $closed = $this->workflow->reconcileAndCloseProject($project, $request->user(), $validated);
        Cache::forget('ztrack:admin:overview:v1');

        return response()->json([
            'success' => true,
            'message' => "Subsidy reconciled for {$closed->project_code}. Project closed and completed.",
            'project' => $closed,
        ]);
    }
}
