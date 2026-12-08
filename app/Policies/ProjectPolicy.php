<?php

namespace App\Policies;

use App\Models\Project;
use App\Models\User;

class ProjectPolicy
{
    public const SALES_EXEC_DOCUMENT_SLOTS = [
        'aadhaar_front',
        'aadhaar_back',
        'pan_front',
        'cancelled_cheque_image',
        'electricity_bill_pdf',
        'vendor_customer_agreement_pdf',
        'installation_site_image',
        'consumer_signature_image',
    ];

    public const DOCUMENTATOR_SLOTS = [
        'notary_document_pdf',
        'documentator_compiled_pdf',
    ];

    public const ADMIN_EXTRA_SLOTS = [
        'dev_done_by_sign',
    ];

    public const MANAGER_STAGES = ['manager_review', 'installers_onsite'];

    /**
     * Operations Manager row-level access (IDOR guard): a project in a manager stage is visible to
     * any manager only while unclaimed (`manager_id` null); once claimed, only the owning manager,
     * a manager supervisor, or Admin/Super Admin may read or mutate it.
     */
    public function manage(User $user, Project $project): bool
    {
        if ($user->isAdmin()) {
            return true;
        }

        if ($user->sub_role !== 'manager') {
            return false;
        }

        if ((int) $project->manager_id === (int) $user->id) {
            return true;
        }

        return in_array($project->current_stage, self::MANAGER_STAGES, true)
            && ($project->manager_id === null || $user->isSupervisor());
    }

    /**
     * Assigned sales_executive (KYC/Agreement before documentation), assigned documentator
     * (Notary & Compiled PDF during documentation), or Admin/Super Admin at any stage.
     */
    public function updateDocuments(User $user, Project $project): bool
    {
        if ($user->isAdmin()) {
            return true;
        }

        if ($user->sub_role === 'sales_executive') {
            return (int) $project->sales_executive_id === (int) $user->id
                && in_array($project->current_stage, ['visit_assigned', 'manager_review', 'installers_onsite'], true);
        }

        if ($user->sub_role === 'documentator') {
            $canAccess = (int) $project->documentator_id === (int) $user->id
                || ($user->isSupervisor() && $project->current_stage === 'documentation');

            return $canAccess && $project->current_stage === 'documentation';
        }

        return false;
    }

    /**
     * Allowed document slots for the acting user.
     *
     * @return array<int, string>
     */
    public function allowedDocumentSlots(User $user): array
    {
        if ($user->isAdmin()) {
            return array_merge(
                self::SALES_EXEC_DOCUMENT_SLOTS,
                self::DOCUMENTATOR_SLOTS,
                self::ADMIN_EXTRA_SLOTS
            );
        }

        return match ($user->sub_role) {
            'sales_executive' => self::SALES_EXEC_DOCUMENT_SLOTS,
            'documentator' => self::DOCUMENTATOR_SLOTS,
            default => [],
        };
    }

    /**
     * Assigned Installer before forwarding to documentation, or Admin/Super Admin at any stage.
     */
    public function updateEquipmentSerial(User $user, Project $project): bool
    {
        if ($user->isAdmin()) {
            return true;
        }

        if ($user->sub_role !== 'installer') {
            return false;
        }

        return (int) $project->installer_id === (int) $user->id
            && $project->current_stage === 'installers_onsite';
    }

    /**
     * Assigned subsidy_team, assigned collection_team, or Admin/Super Admin.
     */
    public function updateSubsidyDetails(User $user, Project $project): bool
    {
        if ($user->isAdmin()) {
            return true;
        }

        if ($user->sub_role === 'subsidy_team') {
            $canAccess = (int) $project->subsidy_team_id === (int) $user->id
                || ($user->isSupervisor() && in_array($project->current_stage, ['subsidy_processing', 'subsidy_collection'], true));

            return $canAccess && in_array($project->current_stage, ['subsidy_processing', 'subsidy_collection'], true);
        }

        if ($user->sub_role === 'collection_team') {
            $canAccess = (int) $project->collection_team_id === (int) $user->id
                || ($user->isSupervisor() && $project->current_stage === 'subsidy_collection');

            return $canAccess && $project->current_stage === 'subsidy_collection';
        }

        return false;
    }
}
