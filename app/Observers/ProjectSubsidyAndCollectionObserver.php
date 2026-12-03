<?php

namespace App\Observers;

use App\Models\ProjectSubsidyAndCollection;
use App\Services\ProjectWorkflowService;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

class ProjectSubsidyAndCollectionObserver
{
    public function __construct(
        private ProjectWorkflowService $workflow
    ) {}

    /**
     * Transition to subsidy_collection and alert Collection Team ONLY when
     * central_subsidy_status or state_subsidy_status is marked disbursed / subsidy_disbursed.
     */
    public function updated(ProjectSubsidyAndCollection $record): void
    {
        if ($record->wasChanged([
            'central_subsidy_status',
            'state_subsidy_status',
            'central_expected_amount',
            'central_received_amount',
            'state_expected_amount',
            'state_received_amount',
        ])) {
            Cache::forget('ztrack:admin:overview:v1');
        }

        if ($record->skipObserverAlert) {
            return;
        }

        if (!$record->wasChanged(['central_subsidy_status', 'state_subsidy_status'])) {
            return;
        }

        if ($record->reconciled_at !== null || !$record->isDisbursed()) {
            return;
        }

        DB::transaction(fn () => $this->workflow->handleSubsidyDisbursedTransition($record));
        Cache::forget('ztrack:admin:overview:v1');
    }
}
