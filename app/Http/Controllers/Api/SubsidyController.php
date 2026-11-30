<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Project;
use App\Models\ProjectUpdate;
use App\Models\SubsidyTracking;
use App\Services\ProjectWorkflowService;
use Illuminate\Http\Request;

class SubsidyController extends Controller
{
    public function __construct(
        private ProjectWorkflowService $workflow
    ) {}

    /**
     * Stage 7.4: View projects pending or undergoing dual subsidy processing.
     */
    public function pendingProjects(Request $request)
    {
        $user = $request->user();
        $query = Project::with([
            'subsidyTrackings',
            'documents',
            'kycDocuments',
        ])->whereIn('status', [
            'documentation_completed',
            'subsidy_in_progress',
            'completed',
        ])->latest();

        if ($user->role !== 'admin') {
            $query->where(function ($q) use ($user) {
                $q->where('assigned_subsidy_user_id', $user->id)
                    ->orWhereNull('assigned_subsidy_user_id');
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

    /**
     * Stage 7.5 & 7.6: Independently update Central (PM Surya Ghar) or State (UPNEDA/Delhi) portal milestones.
     */
    public function updatePortalStatus(Request $request, Project $project, string $portalType)
    {
        if (!in_array($portalType, ['central', 'state'], true)) {
            return response()->json(['message' => 'Portal type must be central or state.'], 422);
        }

        $validated = $request->validate([
            'current_status' => 'required|in:not_started,application_submitted,feasibility_approved,installation_uploaded,inspection_scheduled,inspection_approved,redeemed_claimed,disbursed,rejected',
            'portal_name' => 'nullable|string|max:100',
            'portal_reference_id' => 'nullable|string|max:100',
            'subsidy_amount' => 'nullable|numeric|min:0',
            'disbursement_utr' => 'nullable|string|max:100',
            'remarks' => 'nullable|string|max:500',
        ]);

        $tracking = SubsidyTracking::firstOrCreate(
            ['project_id' => $project->id, 'portal_type' => $portalType],
            [
                'portal_name' => $validated['portal_name'] ?? ($portalType === 'central' ? 'PM Surya Ghar Portal' : 'State Solar Portal'),
                'current_status' => 'not_started',
                'milestones' => [],
            ]
        );

        $milestones = $tracking->milestones ?? [];
        $milestones[] = [
            'status' => $validated['current_status'],
            'portal_reference_id' => $validated['portal_reference_id'] ?? $tracking->portal_reference_id,
            'remarks' => $validated['remarks'] ?? null,
            'updated_by' => $request->user()->id,
            'updated_by_name' => $request->user()->name,
            'timestamp' => now()->toIso8601String(),
        ];

        $updates = [
            'portal_name' => $validated['portal_name'] ?? $tracking->portal_name,
            'portal_reference_id' => $validated['portal_reference_id'] ?? $tracking->portal_reference_id,
            'subsidy_amount' => $validated['subsidy_amount'] ?? $tracking->subsidy_amount,
            'current_status' => $validated['current_status'],
            'milestones' => $milestones,
            'disbursement_utr' => $validated['disbursement_utr'] ?? $tracking->disbursement_utr,
            'remarks' => $validated['remarks'] ?? $tracking->remarks,
            'updated_by' => $request->user()->id,
        ];

        if ($validated['current_status'] === 'application_submitted' && !$tracking->applied_at) {
            $updates['applied_at'] = now();
        }
        if (in_array($validated['current_status'], ['inspection_approved', 'redeemed_claimed'], true) && !$tracking->approved_at) {
            $updates['approved_at'] = now();
        }
        if ($validated['current_status'] === 'disbursed' && !$tracking->disbursed_at) {
            $updates['disbursed_at'] = now();
        }

        $tracking->update($updates);

        $project->update([
            $portalType === 'central' ? 'central_subsidy_status' : 'state_subsidy_status' => $validated['current_status'],
            'assigned_subsidy_user_id' => $project->assigned_subsidy_user_id ?? $request->user()->id,
        ]);

        ProjectUpdate::create([
            'project_id' => $project->id,
            'user_id' => $request->user()->id,
            'update_text' => strtoupper($portalType) . " subsidy status updated to '{$validated['current_status']}'.",
            'update_type' => 'subsidy_update',
        ]);

        return response()->json([
            'success' => true,
            'message' => ucfirst($portalType) . ' subsidy status updated.',
            'subsidy_tracking' => $tracking->fresh(),
            'project' => $project->fresh('subsidyTrackings'),
        ]);
    }

    /**
     * Stage 7.7: Close project once both Central & State subsidies are disbursed (Admin can force-close if state N/A).
     */
    public function closeProject(Request $request, Project $project)
    {
        $forceClose = $request->boolean('force_close', false) && $request->user()->role === 'admin';
        $closed = $this->workflow->closeProjectAfterSubsidies($project, $request->user(), $forceClose);

        return response()->json([
            'success' => true,
            'message' => "Project {$closed->custom_id} closed successfully.",
            'project' => $closed,
        ]);
    }
}
