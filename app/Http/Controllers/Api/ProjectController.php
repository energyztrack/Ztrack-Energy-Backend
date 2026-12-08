<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Resources\ProjectResource;
use App\Models\Project;
use App\Models\ProjectUpdate;
use App\Policies\ProjectPolicy;
use App\Services\AuditLogService;
use App\Support\EditPermissions;
use Illuminate\Http\Request;

class ProjectController extends Controller
{
    public function index(Request $request)
    {
        $user = $request->user();

        $query = Project::select([
            'id', 'project_code', 'lead_id', 'tele_sales_id', 'sales_executive_id',
            'manager_id', 'installer_id', 'documentator_id', 'subsidy_team_id', 'collection_team_id',
            'current_stage', 'active_team', 'status', 'total_value',
            'estimated_completion', 'created_at', 'updated_at',
        ])->with([
            'lead:id,reference_no,consumer_name,phone,ca_number,pincode,whatsapp_location_link,capacity_kw,payment_mode',
            'siteAssessmentForm:id,lead_id,project_id,ca_number',
            'teleSales:id,custom_id,name',
            'salesExecutive:id,custom_id,name',
            'manager:id,custom_id,name',
            'installer:id,custom_id,name',
            'documentator:id,custom_id,name',
            'subsidyTeam:id,custom_id,name',
            'collectionTeam:id,custom_id,name',
            'subsidyAndCollection:id,project_id,central_subsidy_status,state_subsidy_status,central_expected_amount,central_disbursed_amount,central_received_amount,central_pending_amount,state_expected_amount,state_disbursed_amount,state_received_amount,state_pending_amount',
        ])->latest();

        if (!$user->isAdmin()) {
            $query->where(function ($q) use ($user) {
                $q->where('tele_sales_id', $user->id)
                    ->orWhere('sales_executive_id', $user->id)
                    ->orWhere('manager_id', $user->id)
                    ->orWhere('installer_id', $user->id)
                    ->orWhere('documentator_id', $user->id)
                    ->orWhere('subsidy_team_id', $user->id)
                    ->orWhere('collection_team_id', $user->id);

                if ($user->sub_role === 'manager') {
                    $q->orWhere(function ($stageQ) use ($user) {
                        $stageQ->whereIn('current_stage', ProjectPolicy::MANAGER_STAGES);
                        if (!$user->isSupervisor()) {
                            $stageQ->whereNull('manager_id');
                        }
                    });
                } elseif ($user->isSupervisor()) {
                    $stages = match ($user->sub_role) {
                        'tele_sales' => ['lead', 'new', 'follow_up', 'tele_follow_up', 'reverted_follow_up', 'visit_assigned'],
                        'sales_executive' => ['visit_assigned', 'follow_up', 'tele_follow_up', 'reverted_follow_up'],
                        'documentator' => ['documentation', 'subsidy_processing', 'subsidy_collection', 'closed'],
                        'subsidy_team' => ['subsidy_processing', 'subsidy_collection', 'closed'],
                        'collection_team' => ['subsidy_collection', 'closed'],
                        default => [],
                    };
                    if (!empty($stages)) {
                        $q->orWhereIn('current_stage', $stages);
                    }
                }
            });
        }

        if ($request->filled('status')) {
            $query->where('status', $request->status);
        }
        if ($request->filled('current_stage')) {
            $query->where('current_stage', $request->current_stage);
        }

        $projects = $query->paginate($this->resolvePerPage($request))->withQueryString();
        $projects->getCollection()->transform(fn (Project $project) => (new ProjectResource($project))->toArray($request));

        return $this->apiSuccess([
            'projects' => $projects,
        ], 'Projects fetched.');
    }

    public function show(Request $request, Project $project)
    {
        $user = $request->user();

        if (!$this->canAccessProject($user, $project)) {
            return $this->apiError('Unauthorized access to this project.', 403);
        }

        $project->load([
            'lead.siteVisits',
            'approvedQuote',
            'teleSales:id,custom_id,name,phone',
            'salesExecutive:id,custom_id,name,phone',
            'manager:id,custom_id,name,phone',
            'installer:id,custom_id,name,phone',
            'documentator:id,custom_id,name,phone',
            'subsidyTeam:id,custom_id,name,phone',
            'collectionTeam:id,custom_id,name,phone',
            'siteAssessmentForm',
            'kycDocuments',
            'discrepancies',
            'equipmentSerials.inventoryItem',
            'installerProofs',
            'subsidyAndCollection',
            'updates.user:id,custom_id,name,role,sub_role',
        ]);

        if ($project->kycDocuments) {
            AuditLogService::recordKycAccess(
                $user,
                $project->id,
                $project->kycDocuments->id,
                'projects.show',
                ['project_code' => $project->project_code]
            );
        }

        return $this->apiSuccess([
            'project' => (new ProjectResource($project))->toArray($request),
            'edit_permissions' => EditPermissions::forProject($user, $project),
        ], 'Project fetched.');
    }

    public function updates(Request $request, Project $project)
    {
        if (!$this->canAccessProject($request->user(), $project)) {
            return $this->apiError('Unauthorized access to this project.', 403);
        }

        $updates = ProjectUpdate::with('user:id,custom_id,name,role,sub_role')
            ->where('project_id', $project->id)
            ->orderByDesc('created_at')
            ->paginate($this->resolvePerPage($request))
            ->withQueryString();

        return $this->apiSuccess(['updates' => $updates], 'Project updates fetched.');
    }

    private function canAccessProject($user, Project $project): bool
    {
        if ($user->isAdmin()) {
            return true;
        }

        $isAssigned = in_array((int) $user->id, array_filter([
            (int) $project->tele_sales_id,
            (int) $project->sales_executive_id,
            (int) $project->manager_id,
            (int) $project->installer_id,
            (int) $project->documentator_id,
            (int) $project->subsidy_team_id,
            (int) $project->collection_team_id,
        ]), true);

        if ($isAssigned) {
            return true;
        }

        if ($user->sub_role === 'manager') {
            return (new ProjectPolicy())->manage($user, $project);
        }

        if (!$user->isSupervisor()) {
            return false;
        }

        return match ($user->sub_role) {
            'tele_sales' => in_array($project->current_stage, ['lead', 'new', 'follow_up', 'tele_follow_up', 'reverted_follow_up', 'visit_assigned'], true),
            'sales_executive' => in_array($project->current_stage, ['visit_assigned', 'follow_up', 'tele_follow_up', 'reverted_follow_up'], true),
            'documentator' => in_array($project->current_stage, ['documentation', 'subsidy_processing', 'subsidy_collection', 'closed'], true),
            'subsidy_team' => in_array($project->current_stage, ['subsidy_processing', 'subsidy_collection', 'closed'], true),
            'collection_team' => in_array($project->current_stage, ['subsidy_collection', 'closed'], true),
            default => false,
        };
    }
}
