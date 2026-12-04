<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Resources\ProjectResource;
use App\Models\Project;
use App\Models\ProjectUpdate;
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

                if ($user->isSupervisor()) {
                    $stage = match ($user->sub_role) {
                        'sales_executive' => 'visit_assigned',
                        'manager' => 'manager_review',
                        'installer' => 'installers_onsite',
                        'documentator' => 'documentation',
                        'subsidy_team' => 'subsidy_processing',
                        'collection_team' => 'subsidy_collection',
                        default => null,
                    };
                    if ($stage !== null) {
                        $q->orWhere('current_stage', $stage);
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

        if (!$user->isAdmin()) {
            $isAssigned = in_array((int) $user->id, array_filter([
                (int) $project->tele_sales_id,
                (int) $project->sales_executive_id,
                (int) $project->manager_id,
                (int) $project->installer_id,
                (int) $project->documentator_id,
                (int) $project->subsidy_team_id,
                (int) $project->collection_team_id,
            ]), true);

            $rolePoolMatch = $user->isSupervisor() && (
                ($user->sub_role === 'sales_executive' && $project->current_stage === 'visit_assigned')
                || ($user->sub_role === 'manager' && $project->current_stage === 'manager_review')
                || ($user->sub_role === 'installer' && $project->current_stage === 'installers_onsite')
                || ($user->sub_role === 'documentator' && $project->current_stage === 'documentation')
                || ($user->sub_role === 'subsidy_team' && $project->current_stage === 'subsidy_processing')
                || ($user->sub_role === 'collection_team' && $project->current_stage === 'subsidy_collection')
            );

            if (!$isAssigned && !$rolePoolMatch) {
                return $this->apiError('Unauthorized access to this project.', 403);
            }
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

        return $this->apiSuccess([
            'project' => (new ProjectResource($project))->toArray($request),
            'edit_permissions' => EditPermissions::forProject($user, $project),
        ], 'Project fetched.');
    }

    public function updates(Request $request, Project $project)
    {
        $updates = ProjectUpdate::with('user:id,custom_id,name,role,sub_role')
            ->where('project_id', $project->id)
            ->orderByDesc('created_at')
            ->paginate($this->resolvePerPage($request))
            ->withQueryString();

        return $this->apiSuccess(['updates' => $updates], 'Project updates fetched.');
    }
}
