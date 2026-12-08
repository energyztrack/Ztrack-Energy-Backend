<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Resources\SubsidyProjectResource;
use App\Models\Project;
use App\Models\ProjectKycDocument;
use App\Models\ProjectSubsidyAndCollection;
use App\Models\SiteAssessmentForm;
use App\Services\AuditLogService;
use App\Services\ProjectWorkflowService;
use App\Services\R2MediaService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

class SubsidyController extends Controller
{
    public function __construct(
        private ProjectWorkflowService $workflow,
        private R2MediaService $r2
    ) {}

    /**
     * GET /api/subsidy/projects
     */
    public function indexProjects(Request $request)
    {
        $user = $request->user();
        $query = Project::select([
            'id', 'project_code', 'lead_id', 'subsidy_team_id', 'collection_team_id',
            'current_stage', 'active_team', 'status', 'created_at', 'updated_at',
        ])->with($this->subsidyRelations())->whereIn('current_stage', [
            'subsidy_processing',
            'subsidy_collection',
            'closed',
        ])->latest();

        if (!$user->isAdmin()) {
            if ($user->isSupervisor() && $user->sub_role === 'subsidy_team') {
                $query->where(function ($q) use ($user) {
                    $q->where('subsidy_team_id', $user->id)
                        ->orWhereIn('current_stage', [
                            'subsidy_processing',
                            'subsidy_collection',
                            'closed',
                        ]);
                });
            } else {
                $query->where('subsidy_team_id', $user->id);
            }
        }

        if ($request->filled('current_stage')) {
            $query->where('current_stage', $request->current_stage);
        }

        $applySubsidyPortalStatus = static function ($q, string $column, string $rawStatus): void {
            $norm = ProjectSubsidyAndCollection::normalizeStatus(trim($rawStatus)) ?? trim($rawStatus);
            $statuses = $norm === 'disbursed' ? ['disbursed', 'subsidy_disbursed'] : [$norm];
            if ($norm === 'not_processed') {
                $q->where(function ($subQ) use ($column) {
                    $subQ->whereDoesntHave('subsidyAndCollection')
                        ->orWhereHas('subsidyAndCollection', fn ($sq) => $sq->whereIn($column, ['not_processed', ''])->orWhereNull($column));
                });
            } else {
                $q->whereHas('subsidyAndCollection', fn ($sq) => $sq->whereIn($column, $statuses));
            }
        };

        if ($request->filled('central_status') || $request->filled('central_subsidy_status')) {
            $val = (string) ($request->input('central_status') ?? $request->input('central_subsidy_status'));
            $applySubsidyPortalStatus($query, 'central_subsidy_status', $val);
        }

        if ($request->filled('state_status') || $request->filled('state_subsidy_status')) {
            $val = (string) ($request->input('state_status') ?? $request->input('state_subsidy_status'));
            $applySubsidyPortalStatus($query, 'state_subsidy_status', $val);
        }

        if ($request->filled('status')) {
            $statusVal = trim((string) $request->input('status'));
            $portalType = strtolower(trim((string) $request->input('portal_type', '')));

            if (str_starts_with($statusVal, 'central:')) {
                $applySubsidyPortalStatus($query, 'central_subsidy_status', substr($statusVal, 8));
            } elseif (str_starts_with($statusVal, 'state:')) {
                $applySubsidyPortalStatus($query, 'state_subsidy_status', substr($statusVal, 6));
            } elseif ($portalType === 'central') {
                $applySubsidyPortalStatus($query, 'central_subsidy_status', $statusVal);
            } elseif ($portalType === 'state') {
                $applySubsidyPortalStatus($query, 'state_subsidy_status', $statusVal);
            } elseif (in_array($statusVal, Project::STAGES, true)) {
                $query->where('current_stage', $statusVal);
            } elseif (in_array($statusVal, ProjectSubsidyAndCollection::SUBSIDY_STATUSES, true)) {
                $norm = ProjectSubsidyAndCollection::normalizeStatus($statusVal) ?? $statusVal;
                $statuses = $norm === 'disbursed' ? ['disbursed', 'subsidy_disbursed'] : [$norm];
                if ($norm === 'not_processed') {
                    $query->where(function ($subQ) {
                        $subQ->whereDoesntHave('subsidyAndCollection')
                            ->orWhereHas('subsidyAndCollection', fn ($sq) => $sq
                                ->where('central_subsidy_status', 'not_processed')
                                ->orWhere('state_subsidy_status', 'not_processed'));
                    });
                } else {
                    $query->whereHas('subsidyAndCollection', fn ($sq) => $sq
                        ->whereIn('central_subsidy_status', $statuses)
                        ->orWhereIn('state_subsidy_status', $statuses));
                }
            }
        }

        $query->filterByQueueParams($request);

        $projects = $query->paginate($this->resolvePerPage($request))->withQueryString();
        $projects->getCollection()->transform(fn (Project $project) => (new SubsidyProjectResource($project))->toArray($request));

        return $this->apiSuccess([
            'projects' => $projects,
        ], 'Subsidy queue fetched.');
    }

    /**
     * GET /api/subsidy/projects/{id}
     */
    public function showProject(Request $request, int $id)
    {
        $project = Project::with($this->subsidyRelations())->findOrFail($id);
        if (!$this->isAuthorizedForSubsidy($request->user(), $project)) {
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
            'project' => (new SubsidyProjectResource($project))->toArray($request),
        ], 'Subsidy project details fetched.');
    }

    public function show(Request $request, int $id)
    {
        return $this->showProject($request, $id);
    }

    /**
     * PATCH /api/subsidy/projects/{id}/update-status
     * Updates Central &/or State subsidy statuses/amounts inside DB::transaction() with lockForUpdate().
     * Transitions to subsidy_collection/collection_team and alerts Collection Team ONLY when marked disbursed / subsidy_disbursed.
     */
    public function updateStatus(Request $request, int $id)
    {
        $project = Project::findOrFail($id);
        if (!$this->isAuthorizedForSubsidy($request->user(), $project)) {
            return $this->apiError('This project is not assigned to you.', 403);
        }

        $validated = $request->validate([
            'central_app_no' => 'nullable|string|max:100',
            'central_subsidy_status' => 'nullable|in:not_processed,pending,in_progress,disbursed,subsidy_disbursed,subsidy_reimbursed,received',
            'central_portal_stage' => 'nullable|string|max:60',
            'central_expected_amount' => 'nullable|numeric|min:0',
            'central_disbursed_amount' => 'nullable|numeric|min:0',
            'central_received_amount' => 'nullable|numeric|min:0',

            'state_app_no' => 'nullable|string|max:100',
            'state_subsidy_status' => 'nullable|in:not_processed,pending,in_progress,disbursed,subsidy_disbursed,subsidy_reimbursed,received',
            'state_portal_stage' => 'nullable|string|max:60',
            'state_expected_amount' => 'nullable|numeric|min:0',
            'state_disbursed_amount' => 'nullable|numeric|min:0',
            'state_received_amount' => 'nullable|numeric|min:0',

            'subsidy_status' => 'nullable|in:not_processed,pending,in_progress,disbursed,subsidy_disbursed,subsidy_reimbursed,received',
            'portal_type' => 'nullable|in:central,state,both,overall',
            'disbursed_amount' => 'nullable|numeric|min:0',
            'collection_remarks' => 'nullable|string|max:1000',
        ]);

        $centralStatus = ProjectSubsidyAndCollection::normalizeStatus($validated['central_subsidy_status'] ?? null);
        $stateStatus = ProjectSubsidyAndCollection::normalizeStatus($validated['state_subsidy_status'] ?? null);
        $genericStatus = ProjectSubsidyAndCollection::normalizeStatus($validated['subsidy_status'] ?? null);

        if ($genericStatus !== null && $centralStatus === null && $stateStatus === null) {
            $portal = $validated['portal_type'] ?? 'central';
            if ($portal === 'state') {
                $stateStatus = $genericStatus;
            } elseif (in_array($portal, ['both', 'overall'], true)) {
                $centralStatus = $genericStatus;
                $stateStatus = $genericStatus;
            } else {
                $centralStatus = $genericStatus;
            }
        }

        if ($centralStatus === null && $stateStatus === null) {
            return $this->apiError('Provide central_subsidy_status and/or state_subsidy_status.', 422);
        }

        $result = DB::transaction(function () use ($project, $validated, $centralStatus, $stateStatus, $request) {
            $lockedProject = Project::where('id', $project->id)->lockForUpdate()->firstOrFail();

            if (!$lockedProject->subsidy_team_id && $request->user()->sub_role === 'subsidy_team' && !$request->user()->isSupervisor()) {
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

            $centralDisbursed = $validated['central_disbursed_amount'] ?? null;
            if (in_array($centralStatus, ProjectSubsidyAndCollection::DISBURSED_STATUSES, true) && $centralDisbursed === null) {
                $centralDisbursed = $validated['disbursed_amount']
                    ?? $validated['central_received_amount']
                    ?? $validated['central_expected_amount']
                    ?? ((float) $record->central_disbursed_amount > 0 ? (float) $record->central_disbursed_amount : (float) $record->central_expected_amount);
            }

            $stateDisbursed = $validated['state_disbursed_amount'] ?? null;
            if (in_array($stateStatus, ProjectSubsidyAndCollection::DISBURSED_STATUSES, true) && $stateDisbursed === null) {
                $stateDisbursed = $validated['disbursed_amount']
                    ?? $validated['state_received_amount']
                    ?? $validated['state_expected_amount']
                    ?? ((float) $record->state_disbursed_amount > 0 ? (float) $record->state_disbursed_amount : (float) $record->state_expected_amount);
            }

            $updatePayload = array_filter([
                'central_app_no' => $validated['central_app_no'] ?? null,
                'central_subsidy_status' => $centralStatus,
                'central_portal_stage' => $validated['central_portal_stage'] ?? null,
                'central_expected_amount' => $validated['central_expected_amount'] ?? null,
                'central_disbursed_amount' => $centralDisbursed,
                'central_received_amount' => $validated['central_received_amount'] ?? null,
                'state_app_no' => $validated['state_app_no'] ?? null,
                'state_subsidy_status' => $stateStatus,
                'state_portal_stage' => $validated['state_portal_stage'] ?? null,
                'state_expected_amount' => $validated['state_expected_amount'] ?? null,
                'state_disbursed_amount' => $stateDisbursed,
                'state_received_amount' => $validated['state_received_amount'] ?? null,
                'collection_remarks' => $validated['collection_remarks'] ?? null,
                'updated_by_user_id' => $request->user()->id,
            ], fn ($v) => $v !== null);

            $record->skipObserverAlert = true;
            $record->update($updatePayload);
            $freshRecord = $record->fresh();

            $centralJustDisbursed = in_array($freshRecord->central_subsidy_status, ProjectSubsidyAndCollection::DISBURSED_STATUSES, true)
                && !in_array($before['central_subsidy_status'] ?? null, ProjectSubsidyAndCollection::DISBURSED_STATUSES, true);
            $stateJustDisbursed = in_array($freshRecord->state_subsidy_status, ProjectSubsidyAndCollection::DISBURSED_STATUSES, true)
                && !in_array($before['state_subsidy_status'] ?? null, ProjectSubsidyAndCollection::DISBURSED_STATUSES, true);
            $needsCollectionStageMove = $freshRecord->isDisbursed()
                && !in_array($lockedProject->current_stage, ['subsidy_collection', 'closed'], true);

            $alertTriggered = false;
            if ($freshRecord->isDisbursed() && ($centralJustDisbursed || $stateJustDisbursed || $needsCollectionStageMove)) {
                $alertTriggered = $this->workflow->handleSubsidyDisbursedTransition($freshRecord, $request->user()->id);
            }

            AuditLogService::record($request->user(), 'UPDATED_SUBSIDY_STATUS', 'project_subsidy_and_collections', $freshRecord->id, [
                'project_id' => $lockedProject->id,
                'before' => $before,
                'after' => $freshRecord->toArray(),
                'collection_alert_triggered' => $alertTriggered,
            ]);

            return [
                'subsidy' => $freshRecord,
                'alert_triggered' => $alertTriggered,
            ];
        });

        Cache::forget('ztrack:admin:overview:v1');

        return $this->apiSuccess([
            'subsidy' => $result['subsidy'],
            'collection_alert_triggered' => $result['alert_triggered'],
            'project' => (new SubsidyProjectResource($project->fresh($this->subsidyRelations())))->toArray($request),
        ], $result['alert_triggered']
            ? 'Subsidy marked Reimbursed / Disbursed. Project forwarded and Collection Team alerted with consumer details.'
            : 'Subsidy status updated in tracker.');
    }

    private function subsidyRelations(): array
    {
        return [
            'lead:id,reference_no,consumer_name,phone,ca_number,address,city,pincode,state,capacity_kw,payment_mode',
            'siteAssessmentForm:id,lead_id,project_id,ca_number',
            'kycDocuments:id,project_id,lead_id,documentator_compiled_pdf_r2_url,notary_document_pdf_r2_url',
            'subsidyAndCollection',
            'subsidyTeam:id,custom_id,name',
            'collectionTeam:id,custom_id,name',
            'installerProofs' => fn ($q) => $q->select(['id', 'project_id', 'proof_code', 'photo_r2_url', 'latitude', 'longitude', 'stamped_at', 'captured_at'])
                ->whereIn('proof_code', [
                    'state_subsidy_security_cheque',
                    'central_subsidy_security_cheque',
                ]),
        ];
    }

    private function isAuthorizedForSubsidy($user, Project $project): bool
    {
        if ($user->isAdmin()) {
            return true;
        }

        return ($user->isSupervisor() && $user->sub_role === 'subsidy_team'
            && (in_array($project->current_stage, ['subsidy_processing', 'subsidy_collection', 'closed'], true)
                || (int) $project->subsidy_team_id === (int) $user->id))
            || ($project->subsidy_team_id !== null && (int) $project->subsidy_team_id === (int) $user->id);
    }
}
