<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Resources\LeadResource;
use App\Http\Resources\ProjectResource;
use App\Models\Lead;
use App\Models\Project;
use App\Models\ProjectUpdate;
use App\Models\User;
use App\Policies\ProjectPolicy;
use App\Services\AuditLogService;
use App\Services\FcmNotificationService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

class SupervisorController extends Controller
{
    public const SUPERVISOR_SUB_ROLES = [
        'tele_sales',
        'sales_executive',
        'documentator',
        'subsidy_team',
        'collection_team',
    ];

    public const DEPARTMENT_CONFIG = [
        'tele_sales' => [
            'column' => 'tele_sales_id',
            'stages' => ['lead', 'follow_up', 'tele_follow_up', 'reverted_follow_up', 'visit_assigned'],
            'label' => 'Tele-Sales',
        ],
        'sales_executive' => [
            'column' => 'sales_executive_id',
            'stages' => ['visit_assigned', 'manager_review'],
            'label' => 'Sales Executive',
        ],
        'manager' => [
            'column' => 'manager_id',
            'stages' => ['manager_review'],
            'label' => 'Operations Manager',
        ],
        'installer' => [
            'column' => 'installer_id',
            'stages' => ['installers_onsite'],
            'label' => 'Installer',
        ],
        'documentator' => [
            'column' => 'documentator_id',
            'stages' => ['documentation'],
            'label' => 'Documentator',
        ],
        'subsidy_team' => [
            'column' => 'subsidy_team_id',
            'stages' => ['subsidy_processing'],
            'label' => 'Subsidy Team',
        ],
        'collection_team' => [
            'column' => 'collection_team_id',
            'stages' => ['subsidy_collection'],
            'label' => 'Collection Team',
        ],
    ];

    public function __construct(
        private FcmNotificationService $fcm
    ) {}

    /**
     * GET /api/supervisor/members
     * List active members of the supervisor's department (or requested ?sub_role= for Admins)
     * along with each member's live active project/workload count.
     */
    public function availableMembers(Request $request)
    {
        $actor = $request->user();
        $subRole = $this->authorizeAndResolveSubRole($actor, $request->input('sub_role'));

        if (!$subRole) {
            return $this->apiError('Only Department Supervisors or Admins can view team member workloads.', 403);
        }

        $targetPincode = trim((string) $request->input('pincode', ''));

        $query = User::with('employeeProfile')
            ->active()
            ->bySubRole($subRole);

        match ($subRole) {
            'tele_sales' => $query->withCount([
                'teleSalesLeads as active_projects_count' => fn ($q) => $q->whereIn('current_stage', ['lead', 'follow_up', 'tele_follow_up', 'reverted_follow_up', 'visit_assigned']),
            ]),
            'sales_executive' => $query->withCount([
                'salesExecutiveLeads as active_projects_count' => fn ($q) => $q->where('current_stage', 'visit_assigned'),
            ]),
            'manager' => $query->withCount([
                'managerProjects as active_projects_count' => fn ($q) => $q->where('current_stage', 'manager_review'),
            ]),
            'installer' => $query->withCount([
                'installerProjects as active_projects_count' => fn ($q) => $q->where('current_stage', 'installers_onsite'),
            ]),
            'documentator' => $query->withCount([
                'documentatorProjects as active_projects_count' => fn ($q) => $q->where('current_stage', 'documentation'),
            ]),
            'subsidy_team' => $query->withCount([
                'subsidyProjects as active_projects_count' => fn ($q) => $q->where('current_stage', 'subsidy_processing'),
            ]),
            'collection_team' => $query->withCount([
                'collectionProjects as active_projects_count' => fn ($q) => $q->where('current_stage', 'subsidy_collection'),
            ]),
            default => null,
        };

        $members = $query->get()
            ->map(function (User $member) use ($targetPincode) {
                $pincodes = is_array($member->assigned_pincodes) ? $member->assigned_pincodes : [];
                $activeCount = (int) ($member->active_projects_count ?? 0);

                return [
                    'id' => $member->id,
                    'custom_id' => $member->custom_id,
                    'name' => $member->name,
                    'email' => $member->email,
                    'phone' => $member->phone,
                    'sub_role' => $member->sub_role,
                    'is_supervisor' => $member->isSupervisor(),
                    'employee_code' => $member->employeeProfile?->employee_code,
                    'assigned_pincodes' => $pincodes,
                    'matches_pincode' => $targetPincode !== '' ? in_array($targetPincode, $pincodes, true) : false,
                    'active_projects_count' => $activeCount,
                    'availability_status' => $activeCount === 0 ? 'available' : 'active',
                ];
            })
            ->sortBy([
                ['active_projects_count', 'asc'],
                ['name', 'asc'],
            ])
            ->values();

        return $this->apiSuccess([
            'sub_role' => $subRole,
            'department_label' => self::DEPARTMENT_CONFIG[$subRole]['label'] ?? $subRole,
            'members' => $members,
        ], 'Department members fetched.');
    }

    /**
     * POST /api/supervisor/projects/{id}/assign-member
     * Department Supervisor (for their department's stage) or Admin assigns / reassigns a project
     * to a specific active team member of that sub_role.
     */
    public function assignMember(Request $request, int $id)
    {
        $actor = $request->user();
        $project = Project::with('lead')->findOrFail($id);

        $requestedSubRole = $request->input('sub_role');
        if ($actor->isAdmin() && empty($requestedSubRole)) {
            $requestedSubRole = $this->inferSubRoleFromProject($project);
        }

        $subRole = $this->authorizeAndResolveSubRole($actor, $requestedSubRole);
        if (!$subRole || !isset(self::DEPARTMENT_CONFIG[$subRole])) {
            return $this->apiError('Only Department Supervisors or Admins can assign team members.', 403);
        }

        $config = self::DEPARTMENT_CONFIG[$subRole];
        $column = $config['column'];
        $allowedStages = ($actor->sub_role === 'manager' && $subRole === 'installer')
            ? ['manager_review', 'installers_onsite']
            : $config['stages'];

        if (!$actor->isAdmin() && !in_array($project->current_stage, $allowedStages, true)) {
            return $this->apiError(
                "Supervisors for {$config['label']} can only assign projects currently in " . implode(', ', $allowedStages) . " (currently '{$project->current_stage}').",
                422
            );
        }

        if ($actor->sub_role === 'manager' && !(new ProjectPolicy())->manage($actor, $project)) {
            return $this->apiError('This project has been claimed by another Manager.', 403);
        }

        if ($request->filled('user_id') && !$request->filled('member_id')) {
            $request->merge(['member_id' => $request->input('user_id')]);
        }

        $validated = $request->validate([
            'member_id' => [
                'required',
                'integer',
                Rule::exists('users', 'id')->where(
                    fn ($q) => $q
                        ->where('role', 'employee')
                        ->where('sub_role', $subRole)
                        ->where('is_active', true)
                ),
            ],
            'remarks' => 'nullable|string|max:500',
        ], [
            'member_id.required' => "Select an active {$config['label']} member.",
            'member_id.exists' => "Selected employee is not an active {$config['label']} member.",
        ]);

        $member = User::findOrFail((int) $validated['member_id']);

        $updated = DB::transaction(function () use ($project, $member, $actor, $column, $config, $subRole, $allowedStages, $validated) {
            /** @var Project $locked */
            $locked = Project::with('lead')->where('id', $project->id)->lockForUpdate()->firstOrFail();

            if (!$actor->isAdmin() && !in_array($locked->current_stage, $allowedStages, true)) {
                abort(422, "Project {$locked->project_code} moved out of {$config['label']} stage.");
            }

            $previousAssigneeId = $locked->{$column};
            $updates = [$column => $member->id];
            if ($actor->sub_role === 'manager' && $subRole === 'installer' && $locked->current_stage === 'manager_review') {
                $updates['manager_id'] = $locked->manager_id ?? $actor->id;
                $updates['current_stage'] = 'installers_onsite';
                $updates['active_team'] = 'installer';
                $updates['status'] = $locked->status === 'completed' ? 'upcoming' : $locked->status;
            }
            $locked->update($updates);

            if ($locked->lead && in_array($column, ['tele_sales_id', 'sales_executive_id'], true)) {
                $locked->lead->update([$column => $member->id]);
            } elseif ($locked->lead && isset($updates['current_stage'])) {
                $locked->lead->update([
                    'current_stage' => $updates['current_stage'],
                    'active_team' => $updates['active_team'],
                ]);
            }

            $actionLabel = $previousAssigneeId ? 'reassigned' : 'assigned';
            $remarksSuffix = !empty($validated['remarks']) ? ' Remarks: ' . trim((string) $validated['remarks']) : '';

            ProjectUpdate::create([
                'project_id' => $locked->id,
                'user_id' => $actor->id,
                'update_text' => "{$config['label']} project {$actionLabel} to {$member->name} by {$actor->name}.{$remarksSuffix}",
                'update_type' => 'supervisor_member_assigned',
                'from_status' => $locked->current_stage,
                'to_status' => $locked->current_stage,
            ]);

            AuditLogService::record($actor, 'SUPERVISOR_ASSIGNED_PROJECT_MEMBER', 'projects', $locked->id, [
                'sub_role' => $subRole,
                'column' => $column,
                'previous_member_id' => $previousAssigneeId,
                'assigned_member_id' => $member->id,
                'assigned_member_name' => $member->name,
                'remarks' => $validated['remarks'] ?? null,
            ]);

            if ($subRole === 'sales_executive' && $locked->lead) {
                $this->fcm->notifySalesExecutiveAssigned($member, $locked->lead);
            } elseif ($subRole === 'installer') {
                $this->fcm->notifyInstallerAssigned($member, $locked);
            } elseif ($subRole === 'documentator') {
                $this->fcm->notifyDocumentatorAssigned($member, $locked);
            } else {
                $this->fcm->notifyUser(
                    $member,
                    "Project Assigned ({$config['label']})",
                    "Project {$locked->project_code} ({$locked->lead?->consumer_name}) has been {$actionLabel} to you.",
                    [
                        'project_id' => $locked->id,
                        'project_code' => $locked->project_code,
                        'sub_role' => $subRole,
                        'type' => 'supervisor_project_assignment',
                    ]
                );
            }

            return $locked->fresh([
                'lead',
                'siteAssessmentForm',
                'teleSales:id,custom_id,name,phone',
                'salesExecutive:id,custom_id,name,phone',
                'manager:id,custom_id,name,phone',
                'installer:id,custom_id,name,phone',
                'documentator:id,custom_id,name,phone',
                'subsidyTeam:id,custom_id,name,phone',
                'collectionTeam:id,custom_id,name,phone',
            ]);
        });

        Cache::forget('ztrack:admin:overview:v1');

        return $this->apiSuccess([
            'project' => (new ProjectResource($updated))->toArray($request),
            'assigned_member' => [
                'id' => $member->id,
                'custom_id' => $member->custom_id,
                'name' => $member->name,
                'sub_role' => $member->sub_role,
                'is_supervisor' => $member->isSupervisor(),
            ],
        ], "Project {$updated->project_code} assigned to {$member->name}.");
    }

    /**
     * POST /api/supervisor/leads/{id}/assign-member
     * Tele-Sales / Sales Executive Supervisor (or Admin) assigns or reassigns a lead/visit.
     */
    public function assignLeadMember(Request $request, int $id)
    {
        $actor = $request->user();
        $lead = Lead::with('project')->findOrFail($id);

        $requestedSubRole = $request->input('sub_role');
        if ($actor->isAdmin() && empty($requestedSubRole)) {
            $requestedSubRole = $lead->current_stage === 'visit_assigned' ? 'sales_executive' : 'tele_sales';
        }

        $subRole = $this->authorizeAndResolveSubRole($actor, $requestedSubRole);
        if (!in_array($subRole, ['tele_sales', 'sales_executive'], true)) {
            return $this->apiError('Only Tele-Sales, Sales Executive Supervisors, or Admins can assign leads.', 403);
        }

        $column = $subRole === 'tele_sales' ? 'tele_sales_id' : 'sales_executive_id';

        if (!$actor->isAdmin() && $subRole === 'tele_sales' && !in_array($lead->current_stage, ['lead', 'follow_up', 'tele_follow_up', 'reverted_follow_up', 'visit_assigned'], true)) {
            return $this->apiError("Tele-Sales Supervisors can only assign active pre-conversion leads (currently '{$lead->current_stage}').", 422);
        }

        if (!$actor->isAdmin() && $subRole === 'sales_executive' && !in_array($lead->current_stage, array_merge(['visit_assigned'], Lead::FOLLOW_UP_STAGES), true)) {
            return $this->apiError("Sales Executive Supervisors can only assign active visit leads (currently '{$lead->current_stage}').", 422);
        }

        if ($request->filled('user_id') && !$request->filled('member_id')) {
            $request->merge(['member_id' => $request->input('user_id')]);
        }

        $validated = $request->validate([
            'member_id' => [
                'required',
                'integer',
                Rule::exists('users', 'id')->where(
                    fn ($q) => $q
                        ->where('role', 'employee')
                        ->where('sub_role', $subRole)
                        ->where('is_active', true)
                ),
            ],
            'scheduled_visit_date' => 'nullable|date',
            'visit_scheduled_date' => 'nullable|date',
            'scheduled_visit_time' => 'nullable|string|max:30',
            'visit_slot' => 'nullable|string|max:50',
            'remarks' => 'nullable|string|max:500',
        ]);

        $member = User::findOrFail((int) $validated['member_id']);
        $requestedVisitDate = $validated['scheduled_visit_date'] ?? $validated['visit_scheduled_date'] ?? null;
        $requestedVisitTime = isset($validated['scheduled_visit_time']) && trim((string) $validated['scheduled_visit_time']) !== ''
            ? trim((string) $validated['scheduled_visit_time'])
            : null;

        $updated = DB::transaction(function () use ($lead, $member, $actor, $column, $subRole, $validated, $requestedVisitDate, $requestedVisitTime) {
            $lockedLead = Lead::with('project')->where('id', $lead->id)->lockForUpdate()->firstOrFail();
            $previousAssigneeId = $lockedLead->{$column};

            $leadUpdates = [$column => $member->id];
            if ($subRole === 'sales_executive') {
                $visitDate = $requestedVisitDate
                    ?? $lockedLead->scheduled_visit_date?->toDateString()
                    ?? now()->toDateString();
                $leadUpdates['scheduled_visit_date'] = $visitDate;
                if ($requestedVisitTime !== null) {
                    $leadUpdates['scheduled_visit_time'] = $requestedVisitTime;
                }
                if (!empty($validated['visit_slot'])) {
                    $leadUpdates['visit_slot'] = $validated['visit_slot'];
                } elseif (empty($lockedLead->visit_slot)) {
                    $leadUpdates['visit_slot'] = '10:00 AM - 01:00 PM';
                }
            }

            $lockedLead->update($leadUpdates);
            if ($lockedLead->project) {
                $lockedLead->project->update([$column => $member->id]);
            }

            AuditLogService::record($actor, 'SUPERVISOR_ASSIGNED_LEAD_MEMBER', 'leads', $lockedLead->id, [
                'sub_role' => $subRole,
                'column' => $column,
                'previous_member_id' => $previousAssigneeId,
                'assigned_member_id' => $member->id,
                'assigned_member_name' => $member->name,
                'scheduled_visit_date' => $lockedLead->scheduled_visit_date?->toDateString(),
                'scheduled_visit_time' => $lockedLead->scheduled_visit_time,
                'remarks' => $validated['remarks'] ?? null,
            ]);

            if ($subRole === 'sales_executive') {
                $this->fcm->notifySalesExecutiveAssigned($member, $lockedLead);
            } else {
                $this->fcm->notifyUser(
                    $member,
                    'Lead / Site Visit Assigned',
                    "Lead {$lockedLead->reference_no} ({$lockedLead->consumer_name}) has been assigned to you.",
                    [
                        'lead_id' => $lockedLead->id,
                        'reference_no' => $lockedLead->reference_no,
                        'sub_role' => $subRole,
                        'visit_date' => $lockedLead->scheduled_visit_date?->toDateString(),
                        'type' => 'supervisor_lead_assignment',
                    ]
                );
            }

            return $lockedLead->fresh(['teleSales:id,custom_id,name,phone', 'salesExecutive:id,custom_id,name,phone', 'project']);
        });

        Cache::forget('ztrack:admin:overview:v1');

        return $this->apiSuccess([
            'lead' => (new LeadResource($updated))->withTeleSalesInitial(true)->toArray($request),
            'assigned_member' => [
                'id' => $member->id,
                'custom_id' => $member->custom_id,
                'name' => $member->name,
                'sub_role' => $member->sub_role,
                'is_supervisor' => $member->isSupervisor(),
            ],
        ], "Lead {$updated->reference_no} assigned to {$member->name}.");
    }

    /**
     * POST /api/telesales/supervisor/bulk-assign
     * Tele-Sales Supervisor (or Admin / Super Admin) atomically bulk-assigns selected website leads
     * to an active Tele-Sales team member, logs an audit entry, and sends one consolidated notification.
     */
    public function bulkAssignWebsiteLeads(Request $request)
    {
        $actor = $request->user();
        if (!$actor->isAdmin() && !($actor->sub_role === 'tele_sales' && $actor->isSupervisor())) {
            return $this->apiError('Only Tele-Sales Supervisors or Admins can bulk assign leads.', 403);
        }

        $validated = $request->validate([
            'lead_ids' => 'required|array|min:1|max:100',
            'lead_ids.*' => 'integer|exists:leads,id',
            'tele_sales_id' => [
                'required',
                'integer',
                Rule::exists('users', 'id')->where(
                    fn ($q) => $q
                        ->where('sub_role', 'tele_sales')
                        ->where('is_active', true)
                ),
            ],
        ], [
            'lead_ids.required' => 'Select at least one lead to assign.',
            'lead_ids.min' => 'Select at least one lead to assign.',
            'lead_ids.max' => 'You can bulk assign at most 100 leads at once.',
            'tele_sales_id.required' => 'Select an active Tele-Sales team member.',
            'tele_sales_id.exists' => 'Selected employee must be an active Tele-Sales team member.',
        ]);

        $leadIds = array_values(array_unique(array_map('intval', $validated['lead_ids'])));
        $member = User::findOrFail((int) $validated['tele_sales_id']);

        $result = DB::transaction(function () use ($leadIds, $member, $actor) {
            $lockedLeads = Lead::whereIn('id', $leadIds)
                ->lockForUpdate()
                ->get(['id', 'reference_no']);

            $lockedIds = $lockedLeads->pluck('id')->all();
            if (empty($lockedIds)) {
                abort(422, 'No valid leads found for bulk assignment.');
            }

            $now = now();
            Lead::whereIn('id', $lockedIds)->update([
                'tele_sales_id' => $member->id,
                'claimed_at' => $now,
                'current_stage' => 'lead',
                'active_team' => 'tele_sales',
                'updated_at' => $now,
            ]);

            $updatedCount = count($lockedIds);

            AuditLogService::record($actor, 'SUPERVISOR_BULK_ASSIGNED_WEBSITE_LEADS', 'leads', $lockedIds[0], [
                'lead_ids' => $lockedIds,
                'reference_nos' => $lockedLeads->pluck('reference_no')->values()->all(),
                'updated_count' => $updatedCount,
                'tele_sales_id' => $member->id,
                'assigned_member_name' => $member->name,
            ]);

            $this->fcm->notifyUser(
                $member,
                'New Website Leads Assigned',
                "{$updatedCount} new website leads have been assigned to you by your Supervisor",
                [
                    'type' => 'supervisor_bulk_lead_assignment',
                    'count' => $updatedCount,
                    'lead_ids' => $lockedIds,
                    'tele_sales_id' => $member->id,
                ]
            );

            return [
                'updated_count' => $updatedCount,
                'lead_ids' => $lockedIds,
            ];
        });

        Cache::forget('ztrack:admin:overview:v1');

        return $this->apiSuccess([
            'updated_count' => $result['updated_count'],
            'lead_ids' => $result['lead_ids'],
            'tele_sales_id' => $member->id,
            'assigned_member' => [
                'id' => $member->id,
                'custom_id' => $member->custom_id,
                'name' => $member->name,
                'sub_role' => $member->sub_role,
                'is_supervisor' => $member->isSupervisor(),
            ],
        ], "{$result['updated_count']} new website leads assigned to {$member->name}.");
    }

    private function authorizeAndResolveSubRole(User $actor, ?string $requestedSubRole): ?string
    {
        if ($actor->isAdmin()) {
            $candidate = $requestedSubRole ?: 'installer';

            return isset(self::DEPARTMENT_CONFIG[$candidate]) ? $candidate : null;
        }

        if ($actor->sub_role === 'manager') {
            if ($requestedSubRole !== null && $requestedSubRole !== '' && $requestedSubRole !== 'installer') {
                return null;
            }

            return 'installer';
        }

        if ($actor->isSupervisor() && in_array((string) $actor->sub_role, self::SUPERVISOR_SUB_ROLES, true)) {
            return $actor->sub_role;
        }

        return null;
    }

    private function inferSubRoleFromProject(Project $project): string
    {
        return match ($project->current_stage) {
            'lead', 'follow_up', 'tele_follow_up', 'reverted_follow_up' => 'tele_sales',
            'visit_assigned' => 'sales_executive',
            'manager_review' => 'manager',
            'installers_onsite' => 'installer',
            'documentation' => 'documentator',
            'subsidy_processing' => 'subsidy_team',
            'subsidy_collection' => 'collection_team',
            default => in_array($project->active_team, array_keys(self::DEPARTMENT_CONFIG), true)
                ? (string) $project->active_team
                : 'installer',
        };
    }
}
