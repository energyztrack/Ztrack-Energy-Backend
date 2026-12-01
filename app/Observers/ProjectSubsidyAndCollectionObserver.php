<?php

namespace App\Observers;

use App\Models\Project;
use App\Models\ProjectSubsidyAndCollection;
use App\Models\ProjectUpdate;
use App\Models\User;
use App\Services\FcmNotificationService;

class ProjectSubsidyAndCollectionObserver
{
    public function __construct(
        private FcmNotificationService $fcm
    ) {}

    /**
     * Whenever subsidy_team updates central_subsidy_status or state_subsidy_status,
     * automatically transition project to subsidy_collection/collection_team and alert Collection Team + Admins.
     */
    public function updated(ProjectSubsidyAndCollection $record): void
    {
        if (!$record->wasChanged(['central_subsidy_status', 'state_subsidy_status'])) {
            return;
        }

        // Skip automatic stage transition if this update already reconciled and closed the project
        if ($record->reconciled_at !== null) {
            return;
        }

        $project = Project::with('lead')->where('id', $record->project_id)->lockForUpdate()->first();
        if (!$project || $project->current_stage === 'closed') {
            return;
        }

        $collector = $project->collection_team_id
            ? User::find($project->collection_team_id)
            : (User::active()->bySubRole('collection_team')->byPincode((string) $project->lead?->pincode)->first()
                ?? User::active()->bySubRole('collection_team')->first());

        $fromStage = $project->current_stage;

        $project->update([
            'current_stage' => 'subsidy_collection',
            'active_team' => 'collection_team',
            'collection_team_id' => $collector?->id ?? $project->collection_team_id,
        ]);

        if ($project->lead) {
            $project->lead->update([
                'current_stage' => 'subsidy_collection',
                'active_team' => 'collection_team',
            ]);
        }

        ProjectUpdate::create([
            'project_id' => $project->id,
            'user_id' => $record->updated_by_user_id,
            'update_text' => sprintf(
                'Subsidy updated (Central: %s, State: %s). Moved to Collection Team.',
                $record->central_subsidy_status,
                $record->state_subsidy_status
            ),
            'update_type' => 'subsidy_collection_alert',
            'from_status' => $fromStage,
            'to_status' => 'subsidy_collection',
        ]);

        $title = 'Subsidy Collection Alert';
        $body = sprintf(
            'Project %s (%s) moved to Subsidy Collection. Central: %s (Pending Rs.%s), State: %s (Pending Rs.%s).',
            $project->project_code,
            $project->lead?->consumer_name ?? 'Consumer',
            $record->central_subsidy_status,
            number_format((float) $record->central_pending_amount, 2),
            $record->state_subsidy_status,
            number_format((float) $record->state_pending_amount, 2)
        );
        $payload = [
            'project_id' => $project->id,
            'project_code' => $project->project_code,
            'current_stage' => 'subsidy_collection',
            'active_team' => 'collection_team',
            'type' => 'subsidy_collection_alert',
        ];

        if ($collector) {
            $this->fcm->notifyUser($collector, $title, $body, $payload);
        } else {
            $this->fcm->notifySubRole('collection_team', $title, $body, $payload);
        }

        $this->fcm->notifyAdminsAndSuperAdmins($title, $body, $payload);
    }
}
