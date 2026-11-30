<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Project;
use App\Models\ProjectUpdate;
use App\Services\MediaStorageService;
use Illuminate\Http\Request;

class ProjectController extends Controller
{
    public function __construct(
        private MediaStorageService $media
    ) {}

    public function index(Request $request)
    {
        $user = $request->user();

        $query = Project::with([
            'stages',
            'installer:id,custom_id,name',
            'salesExecutive:id,custom_id,name',
            'documentator:id,custom_id,name',
            'subsidyUser:id,custom_id,name',
        ])->latest();

        if ($user->role !== 'admin') {
            $query->where(function ($q) use ($user) {
                $q->where('assigned_to', $user->id)
                    ->orWhere('assigned_sales_exec_id', $user->id)
                    ->orWhere('assigned_installer_id', $user->id)
                    ->orWhere('assigned_documentator_id', $user->id)
                    ->orWhere('assigned_subsidy_user_id', $user->id);
            });
        }

        if ($request->filled('status')) {
            $query->where('status', $request->status);
        }

        return response()->json([
            'success' => true,
            'projects' => $query->paginate($request->integer('per_page', 20)),
        ]);
    }

    public function show(Request $request, Project $project)
    {
        $user = $request->user();

        if ($user->role !== 'admin') {
            $isAssigned = in_array((int) $user->id, array_filter([
                (int) $project->assigned_to,
                (int) $project->assigned_sales_exec_id,
                (int) $project->assigned_installer_id,
                (int) $project->assigned_documentator_id,
                (int) $project->assigned_subsidy_user_id,
            ]), true);

            $rolePoolMatch = ($user->sub_role === 'documentator' && in_array($project->status, ['documentation_pending', 'documentation_completed'], true))
                || ($user->sub_role === 'subsidy_team' && in_array($project->status, ['subsidy_in_progress', 'completed'], true));

            if (!$isAssigned && !$rolePoolMatch) {
                return response()->json(['message' => 'Unauthorized access to this project.'], 403);
            }
        }

        $project->load([
            'lead',
            'quotation',
            'salesExecutive:id,custom_id,name,phone',
            'installer:id,custom_id,name,phone',
            'documentator:id,custom_id,name,phone',
            'subsidyUser:id,custom_id,name,phone',
            'stages.photos',
            'updates.user:id,custom_id,name,sub_role',
            'siteAssessment',
            'kycDocuments',
            'installationPhotos',
            'workOrderChecklists.inventoryItem',
            'subsidyTrackings',
            'documents',
            'securityCheque',
        ]);

        return response()->json([
            'success' => true,
            'project' => $project,
            'media_urls' => [
                'building_photo' => $this->media->url($project->building_photo_path),
                'roof_photo' => $this->media->url($project->roof_photo_path),
                'consumer_signature' => $this->media->url($project->consumer_signature_path),
                'installer_voice_note' => $this->media->url($project->installer_voice_note_path),
                'security_cheque_photo' => $this->media->url($project->security_cheque_photo_path),
            ],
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
