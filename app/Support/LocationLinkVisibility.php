<?php

namespace App\Support;

use App\Models\Lead;
use App\Models\Project;
use App\Models\User;

class LocationLinkVisibility
{
    public const ALLOWED_DOWNSTREAM_ROLES = [
        'super_admin',
        'admin',
        'sales_executive',
        'installer',
        'collection_team',
    ];

    public const BLOCKED_ROLES = [
        'documentator',
        'subsidy_team',
    ];

    /**
     * Determine whether $user may receive/view leads.whatsapp_location_link.
     *
     * Allowed:
     * 1. super_admin
     * 2. admin
     * 3. sales_executive (assigned to visit the site)
     * 4. installer (assigned to install at the site)
     * 5. collection_team (assigned to visit/collect from the consumer)
     *
     * Note: tele_sales sees/edits it only during initial lead creation/editing;
     * documentator and subsidy_team are strictly blocked.
     */
    public static function canView(
        ?User $user,
        ?Lead $lead = null,
        ?Project $project = null,
        bool $allowTeleSalesInitial = false
    ): bool {
        if (!$user) {
            return false;
        }

        if ($user->isAdmin()) {
            return true;
        }

        $role = $user->effectiveRole();
        if (in_array($role, self::BLOCKED_ROLES, true)) {
            return false;
        }

        $targetProject = $project ?? $lead?->project;
        $targetLead = $lead ?? $targetProject?->lead;

        if ($role === 'sales_executive') {
            $execId = $targetLead?->sales_executive_id ?? $targetProject?->sales_executive_id;
            return $execId !== null && (int) $execId === (int) $user->id;
        }

        if ($role === 'installer') {
            $installerId = $targetProject?->installer_id;
            return $installerId !== null && (int) $installerId === (int) $user->id;
        }

        if ($role === 'collection_team') {
            if (
                $user->isSupervisor()
                && $targetProject !== null
                && in_array($targetProject->current_stage, ['subsidy_collection', 'closed'], true)
            ) {
                return true;
            }

            $collectionId = $targetProject?->collection_team_id;
            if ($collectionId !== null) {
                return (int) $collectionId === (int) $user->id;
            }

            return $targetProject !== null && $targetProject->current_stage === 'subsidy_collection';
        }

        if ($role === 'tele_sales' && $allowTeleSalesInitial) {
            if ($targetLead === null) {
                return false;
            }

            $isPreConversionStage = in_array($targetLead->current_stage, Lead::ASSIGNABLE_STAGES, true);
            $hasProject = $targetProject !== null
                || ($targetLead->relationLoaded('project') ? $targetLead->project !== null : $targetLead->project()->exists());

            return $isPreConversionStage && !$hasProject;
        }

        return false;
    }

    public static function isAllowedUiRole(?string $effectiveRole): bool
    {
        return $effectiveRole !== null && in_array($effectiveRole, self::ALLOWED_DOWNSTREAM_ROLES, true);
    }

    public static function redactLead(
        ?Lead $lead,
        ?User $user,
        ?Project $project = null,
        bool $allowTeleSalesInitial = false
    ): ?Lead {
        if (!$lead) {
            return null;
        }

        if (!self::canView($user, $lead, $project, $allowTeleSalesInitial)) {
            $lead->makeHidden('whatsapp_location_link');
        }

        return $lead;
    }
}
