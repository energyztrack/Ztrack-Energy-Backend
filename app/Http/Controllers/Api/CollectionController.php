<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Resources\CollectionProjectResource;
use App\Models\Project;
use App\Models\ProjectKycDocument;
use App\Models\SiteAssessmentForm;
use App\Services\ProjectWorkflowService;
use App\Support\EditPermissions;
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
            'current_stage', 'active_team', 'status',
            'wiring_video_lat', 'wiring_video_lng', 'created_at', 'updated_at',
        ])->with($this->collectionRelations())->whereIn('current_stage', [
            'subsidy_collection',
            'closed',
        ])->latest();

        if (!$user->isAdmin()) {
            if ($user->isSupervisor() && $user->sub_role === 'collection_team') {
                $query->where(function ($q) use ($user) {
                    $q->where('collection_team_id', $user->id)
                        ->orWhereIn('current_stage', [
                            'subsidy_collection',
                            'closed',
                        ]);
                });
            } else {
                $query->where('collection_team_id', $user->id);
            }
        }

        if ($request->filled('current_stage')) {
            $query->where('current_stage', $request->current_stage);
        }

        if ($request->filled('status')) {
            $statusVal = trim((string) $request->input('status'));
            if (in_array($statusVal, ['pending', 'subsidy_collection'], true)) {
                $query->where('current_stage', 'subsidy_collection');
            } elseif (in_array($statusVal, ['closed', 'completed'], true)) {
                $query->where('current_stage', 'closed');
            } elseif (in_array($statusVal, Project::STAGES, true)) {
                $query->where('current_stage', $statusVal);
            }
        }

        $query->filterByQueueParams($request);

        $projects = $query->paginate($this->resolvePerPage($request))->withQueryString();
        $projects->getCollection()->transform(
            fn (Project $project) => (new CollectionProjectResource($project))->toArray($request)
        );

        return $this->apiSuccess([
            'projects' => $projects,
        ], 'Collection queue fetched.');
    }

    /**
     * GET /api/collection/projects/{id}
     */
    public function showProject(Request $request, int $id)
    {
        $project = Project::with($this->collectionRelations())->findOrFail($id);
        if (!$this->isAuthorizedForCollection($request->user(), $project)) {
            return $this->apiError('This project is not assigned to you.', 403);
        }

        if (!$project->kycDocuments && $project->lead_id) {
            $kyc = ProjectKycDocument::where('lead_id', $project->lead_id)->first();
            if ($kyc) {
                $project->setRelation('kycDocuments', $kyc);
            }
        }
        if (!$project->siteAssessmentForm && $project->lead_id) {
            $assessment = SiteAssessmentForm::where('lead_id', $project->lead_id)->first();
            if ($assessment) {
                $project->setRelation('siteAssessmentForm', $assessment);
            }
        }

        return $this->apiSuccess([
            'project' => (new CollectionProjectResource($project))->toArray($request),
            'edit_permissions' => EditPermissions::forProject($request->user(), $project),
        ], 'Collection project details fetched.');
    }

    public function show(Request $request, int $id)
    {
        return $this->showProject($request, $id);
    }

    /**
     * PATCH /api/collection/projects/{id}/reconcile
     * Confirms full subsidy collection received and closes the project (current_stage: closed, status: completed).
     */
    public function reconcile(Request $request, int $id)
    {
        $project = Project::findOrFail($id);
        if (!$this->isAuthorizedForCollection($request->user(), $project)) {
            return $this->apiError('This project is not assigned to you.', 403);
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
        $closed->loadMissing($this->collectionRelations());
        Cache::forget('ztrack:admin:overview:v1');

        return $this->apiSuccess([
            'project' => (new CollectionProjectResource($closed))->toArray($request),
        ], "Subsidy reconciled for {$closed->project_code}. Project closed and completed.");
    }

    private function collectionRelations(): array
    {
        return [
            'lead:id,reference_no,consumer_name,phone,ca_number,address,city,state,pincode,whatsapp_location_link,capacity_kw,payment_mode',
            'lead.latestSiteVisit:site_visits.id,site_visits.lead_id,site_visits.location_map_url,site_visits.stamped_at,site_visits.visited_at',
            'siteAssessmentForm:id,lead_id,project_id,ca_number,location_map_url',
            'subsidyAndCollection',
            'kycDocuments:id,project_id,lead_id,documentator_compiled_pdf_r2_url,location_map_url',
            'collectionTeam:id,custom_id,name',
        ];
    }

    private function isAuthorizedForCollection($user, Project $project): bool
    {
        if ($user->isAdmin()) {
            return true;
        }

        return ($user->isSupervisor() && $user->sub_role === 'collection_team'
            && (in_array($project->current_stage, ['subsidy_collection', 'closed'], true)
                || (int) $project->collection_team_id === (int) $user->id))
            || ($project->collection_team_id !== null && (int) $project->collection_team_id === (int) $user->id);
    }
}
