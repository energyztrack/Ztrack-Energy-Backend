<?php

namespace App\Policies;

use App\Models\Lead;
use App\Models\User;

class LeadPolicy
{
    /**
     * Tele-Sales may edit leads while in pre-conversion stages; Admin & Super Admin can edit at any stage.
     */
    public function update(User $user, Lead $lead): bool
    {
        if ($user->isAdmin()) {
            return true;
        }

        if ($user->sub_role !== 'tele_sales') {
            return false;
        }

        $hasProject = $lead->relationLoaded('project') ? $lead->project !== null : $lead->project()->exists();
        if ($hasProject) {
            return false;
        }

        $allowedStages = [
            'lead',
            'follow_up',
            'tele_follow_up',
            'reverted_follow_up',
            'visit_assigned',
        ];

        if (!in_array($lead->current_stage, $allowedStages, true)) {
            return false;
        }

        if ($user->isSupervisor()) {
            return true;
        }

        if ((int) $lead->tele_sales_id === (int) $user->id) {
            return true;
        }

        return $lead->tele_sales_id === null && !Lead::hasActiveTeleSalesSupervisor();
    }
}
