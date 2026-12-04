<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Resources\CollectionProjectResource;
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
        $query = Project::select([
            'id', 'project_code', 'lead_id', 'collection_team_id',
            'current_stage', 'active_team', 'status', 'created_at', 'updated_at',
        ])->with([
            'lead:id,reference_no,consumer_name,phone,ca_number,address,city,state,pincode,whatsapp_location_link,capacity_kw,payment_mode',
            'siteAssessmentForm:id,lead_id,project_id,ca_number',
            'subsidyAndCollection',
            'kycDocuments:id,project_id,documentator_compiled_pdf_r2_url',
            'collectionTeam:id,custom_id,name',
        ])->whereIn('current_stage', [
            'subsidy_collection',
            'closed',
        ])->latest();

        if (!$user->isAdmin()) {
            if ($user->isSupervisor() && $user->sub_role === 'collection_team') {
                $query->where(function ($q) use ($user) {
                    $q->where('collection_team_id', $user->id)
                        ->orWhereNull('collection_team_id')
                        ->orWhere('current_stage', 'subsidy_collection');
                });
            } else {
                $query->where('collection_team_id', $user->id);
            }
        }

        if ($request->filled('current_stage')) {
            $query->where('current_stage', $request->current_stage);
        }

        $projects = $query->paginate($this->resolvePerPage($request))->withQueryString();
        $projects->getCollection()->transform(
            fn (Project $project) => (new CollectionProjectResource($project))->toArray($request)
        );

        return $this->apiSuccess([
            'projects' => $projects,
        ], 'Collection queue fetched.');
    }

    /**
     * PATCH /api/collection/projects/{id}/reconcile
     * Confirms full subsidy collection received and closes the project (current_stage: closed, status: completed).
     */
    public function reconcile(Request $request, int $id)
    {
        $project = Project::findOrFail($id);
        $user = $request->user();

        if (!$user->isAdmin()) {
            $authorized = ($user->isSupervisor() && $user->sub_role === 'collection_team'
                && (!$project->collection_team_id || $project->current_stage === 'subsidy_collection' || (int) $project->collection_team_id === (int) $user->id))
                || ($project->collection_team_id !== null && (int) $project->collection_team_id === (int) $user->id);

            if (!$authorized) {
                return $this->apiError('This project is not assigned to you.', 403);
            }
        }

        $validated = $request->validate([
            'central_expected_amount' => 'nullable|numeric|min:0',
            'central_received_amount' => 'nullable|numeric|min:0',
            'central_subsidy_status' => 'nullable|in:received,pending,in_progress,disbursed,subsidy_disbursed,subsidy_reimbursed,not_processed',
            'state_expected_amount' => 'nullable|numeric|min:0',
            'state_received_amount' => 'nullable|numeric|min:0',
            'state_subsidy_status' => 'nullable|in:received,pending,in_progress,disbursed,subsidy_disbursed,subsidy_reimbursed,not_processed',
            'collection_remarks' => 'nullable|string|max:1000',
        ]);

        $closed = $this->workflow->reconcileAndCloseProject($project, $request->user(), $validated);
        $closed->loadMissing([
            'lead:id,reference_no,consumer_name,phone,ca_number,address,city,state,pincode,whatsapp_location_link,capacity_kw,payment_mode',
            'siteAssessmentForm:id,lead_id,project_id,ca_number',
            'subsidyAndCollection',
            'kycDocuments:id,project_id,documentator_compiled_pdf_r2_url',
            'collectionTeam:id,custom_id,name',
        ]);
        Cache::forget('ztrack:admin:overview:v1');

        return $this->apiSuccess([
            'project' => (new CollectionProjectResource($closed))->toArray($request),
        ], "Subsidy reconciled for {$closed->project_code}. Project closed and completed.");
    }
}
