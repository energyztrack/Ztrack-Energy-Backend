<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Project;
use App\Models\ProjectUpdate;
use Illuminate\Http\Request;

class ProjectController extends Controller
{
    public function index(Request $request)
    {
        $user = $request->user();

        $query = Project::with([
            'lead:id,reference_no,consumer_name,phone,pincode,capacity_kw,payment_mode',
            'teleSales:id,custom_id,name',
            'salesExecutive:id,custom_id,name',
            'installer:id,custom_id,name',
            'documentator:id,custom_id,name',
            'subsidyTeam:id,custom_id,name',
            'collectionTeam:id,custom_id,name',
            'subsidyAndCollection',
        ])->latest();

        if (!$user->isAdmin()) {
            $query->where(function ($q) use ($user) {
                $q->where('tele_sales_id', $user->id)
                    ->orWhere('sales_executive_id', $user->id)
                    ->orWhere('installer_id', $user->id)
                    ->orWhere('documentator_id', $user->id)
                    ->orWhere('subsidy_team_id', $user->id)
                    ->orWhere('collection_team_id', $user->id);
            });
        }

        if ($request->filled('status')) {
            $query->where('status', $request->status);
        }
        if ($request->filled('current_stage')) {
            $query->where('current_stage', $request->current_stage);
        }

        return response()->json([
            'success' => true,
            'projects' => $query->paginate($request->integer('per_page', 20)),
        ]);
    }

    public function show(Request $request, Project $project)
    {
        $user = $request->user();

        if (!$user->isAdmin()) {
            $isAssigned = in_array((int) $user->id, array_filter([
                (int) $project->tele_sales_id,
                (int) $project->sales_executive_id,
                (int) $project->installer_id,
                (int) $project->documentator_id,
                (int) $project->subsidy_team_id,
                (int) $project->collection_team_id,
            ]), true);

            $rolePoolMatch = ($user->sub_role === 'documentator' && $project->current_stage === 'documentation')
                || ($user->sub_role === 'subsidy_team' && $project->current_stage === 'subsidy_processing')
                || ($user->sub_role === 'collection_team' && $project->current_stage === 'subsidy_collection');

            if (!$isAssigned && !$rolePoolMatch) {
                return response()->json(['message' => 'Unauthorized access to this project.'], 403);
            }
        }

        $project->load([
            'lead.siteVisits',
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
            'equipmentSerials.inventoryItem',
            'installerProofs',
            'subsidyAndCollection',
            'updates.user:id,custom_id,name,role,sub_role',
        ]);

        return response()->json([
            'success' => true,
            'project' => $project,
        ]);
    }

    public function updates(Project $project)
    {
        $updates = ProjectUpdate::with('user:id,custom_id,name,role,sub_role')
            ->where('project_id', $project->id)
            ->orderByDesc('created_at')
            ->paginate(30);

        return response()->json(['success' => true, 'updates' => $updates]);
    }
}
