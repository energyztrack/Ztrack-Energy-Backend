<?php

namespace App\Policies;

use App\Models\SiteAssessmentForm;
use App\Models\User;

class SiteAssessmentFormPolicy
{
    /**
     * Assigned Sales Executive may edit while in visit_assigned or installers_onsite (before documentation lock);
     * Admin & Super Admin may edit at any stage.
     */
    public function update(User $user, SiteAssessmentForm $form): bool
    {
        if ($user->isAdmin()) {
            return true;
        }

        if ($user->sub_role !== 'sales_executive') {
            return false;
        }

        $lead = $form->lead;
        $project = $form->project ?? $lead?->project;
        $stage = $project?->current_stage ?? $lead?->current_stage;

        if (!in_array($stage, ['visit_assigned', 'installers_onsite'], true)) {
            return false;
        }

        if ($lead && $lead->sales_executive_id) {
            return (int) $lead->sales_executive_id === (int) $user->id;
        }

        return (int) $form->filled_by_user_id === (int) $user->id;
    }
}
