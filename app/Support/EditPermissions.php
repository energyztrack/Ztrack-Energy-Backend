<?php

namespace App\Support;

use App\Models\Lead;
use App\Models\Project;
use App\Models\Quotation;
use App\Models\User;

final class EditPermissions
{
    public const TELESALES_LEAD_STAGES = [
        'lead',
        'follow_up',
        'tele_follow_up',
        'reverted_follow_up',
        'visit_assigned',
    ];

    public const KYC_SLOTS = [
        'aadhaar_front' => ['column' => 'aadhaar_front_r2_url', 'kind' => 'image'],
        'aadhaar_back' => ['column' => 'aadhaar_back_r2_url', 'kind' => 'image'],
        'pan_front' => ['column' => 'pan_front_r2_url', 'kind' => 'image'],
        'cancelled_cheque_image' => ['column' => 'cancelled_cheque_image_r2_url', 'kind' => 'image'],
        'installation_site_image' => ['column' => 'installation_site_image_r2_url', 'kind' => 'image'],
        'consumer_signature_image' => ['column' => 'consumer_signature_image_r2_url', 'kind' => 'image'],
        'state_subsidy_security_cheque' => ['column' => 'state_subsidy_security_cheque_r2_url', 'kind' => 'image'],
        'central_subsidy_security_cheque' => ['column' => 'central_subsidy_security_cheque_r2_url', 'kind' => 'image'],
        'electricity_bill_pdf' => ['column' => 'electricity_bill_pdf_r2_url', 'kind' => 'image_or_pdf'],
        'vendor_customer_agreement_pdf' => ['column' => 'vendor_customer_agreement_pdf_r2_url', 'kind' => 'image_or_pdf'],
    ];

    public const DOCUMENTATOR_SLOTS = [
        'documentator_compiled_pdf' => ['column' => 'documentator_compiled_pdf_r2_url', 'kind' => 'pdf'],
        'notary_document_pdf' => ['column' => 'notary_document_pdf_r2_url', 'kind' => 'image_or_pdf'],
    ];

    public const SUBSIDY_FIELDS = [
        'central_app_no',
        'central_subsidy_status',
        'central_portal_stage',
        'central_expected_amount',
        'central_disbursed_amount',
        'state_app_no',
        'state_subsidy_status',
        'state_portal_stage',
        'state_expected_amount',
        'state_disbursed_amount',
    ];

    public const COLLECTION_FIELDS = [
        'central_received_amount',
        'state_received_amount',
        'collection_remarks',
    ];

    private static function sub(User $user, string $subRole): bool
    {
        return $user->role === 'employee' && $user->sub_role === $subRole;
    }

    public static function canEditLead(User $user, Lead $lead): bool
    {
        if ($user->isAdmin()) {
            return true;
        }

        if (!self::sub($user, 'tele_sales')) {
            return false;
        }

        return in_array((string) $lead->current_stage, self::TELESALES_LEAD_STAGES, true)
            && ($user->isSupervisor() || (int) $lead->tele_sales_id === (int) $user->id);
    }

    public static function canEditQuotation(User $user, Quotation $quotation): bool
    {
        if ($user->isAdmin()) {
            return true;
        }

        return (int) $quotation->created_by_user_id === (int) $user->id;
    }

    public static function canEditSiteAssessment(User $user, Lead $lead, ?Project $project = null): bool
    {
        if ($user->isAdmin()) {
            return true;
        }

        if (!self::sub($user, 'sales_executive')) {
            return false;
        }

        if ((int) $lead->sales_executive_id !== (int) $user->id) {
            return false;
        }

        if (!in_array((string) $lead->current_stage, ['visit_assigned', 'manager_review', 'installers_onsite'], true)) {
            return false;
        }

        $project ??= $lead->relationLoaded('project') ? $lead->project : $lead->project()->first();

        return $project === null || in_array((string) $project->current_stage, ['manager_review', 'installers_onsite'], true);
    }

    /**
     * @return list<string>
     */
    public static function editableKycSlots(User $user, Project $project): array
    {
        if ($user->isAdmin()) {
            return array_merge(array_keys(self::KYC_SLOTS), array_keys(self::DOCUMENTATOR_SLOTS));
        }

        if (
            self::sub($user, 'sales_executive')
            && (int) $project->sales_executive_id === (int) $user->id
            && in_array((string) $project->current_stage, ['manager_review', 'installers_onsite'], true)
        ) {
            return array_keys(self::KYC_SLOTS);
        }

        if (
            self::sub($user, 'documentator')
            && ((int) $project->documentator_id === (int) $user->id || $user->isSupervisor())
            && $project->current_stage === 'documentation'
        ) {
            return array_keys(self::DOCUMENTATOR_SLOTS);
        }

        return [];
    }

    public static function canEditEquipmentSerials(User $user, Project $project): bool
    {
        if ($user->isAdmin()) {
            return true;
        }

        return self::sub($user, 'installer')
            && (int) $project->installer_id === (int) $user->id
            && $project->current_stage === 'installers_onsite';
    }

    /**
     * @return list<string>
     */
    public static function editableSubsidyFields(User $user, Project $project): array
    {
        if ($user->isAdmin()) {
            return array_merge(self::SUBSIDY_FIELDS, self::COLLECTION_FIELDS);
        }

        if ($project->current_stage === 'closed') {
            return [];
        }

        if (
            self::sub($user, 'subsidy_team')
            && ((int) $project->subsidy_team_id === (int) $user->id
                || ($user->isSupervisor() && in_array((string) $project->current_stage, ['subsidy_processing', 'subsidy_collection'], true)))
        ) {
            return self::SUBSIDY_FIELDS;
        }

        if (
            self::sub($user, 'collection_team')
            && ((int) $project->collection_team_id === (int) $user->id
                || ($user->isSupervisor() && $project->current_stage === 'subsidy_collection'))
        ) {
            return self::COLLECTION_FIELDS;
        }

        return [];
    }

    public static function forLead(User $user, Lead $lead): array
    {
        $project = $lead->relationLoaded('project') ? $lead->project : $lead->project()->first();
        $assessment = $lead->relationLoaded('siteAssessmentForm') ? $lead->siteAssessmentForm : null;
        $quotationIds = $lead->relationLoaded('quotations')
            ? $lead->quotations->filter(fn (Quotation $q) => self::canEditQuotation($user, $q))->pluck('id')->values()->all()
            : [];

        return [
            'lead' => self::canEditLead($user, $lead),
            'quotation_ids' => $quotationIds,
            'site_assessment' => $assessment !== null && self::canEditSiteAssessment($user, $lead, $project),
            'site_assessment_form_id' => $assessment?->id,
            'kyc_slots' => $project ? self::editableKycSlots($user, $project) : [],
            'project_id' => $project?->id,
        ];
    }

    public static function forProject(User $user, Project $project): array
    {
        $lead = $project->relationLoaded('lead') ? $project->lead : $project->lead()->first();
        $assessment = $project->relationLoaded('siteAssessmentForm')
            ? $project->siteAssessmentForm
            : $project->siteAssessmentForm()->first();

        $quotes = collect();
        if ($lead && $lead->relationLoaded('quotations')) {
            $quotes = $quotes->merge($lead->quotations);
        }
        if ($project->relationLoaded('approvedQuote') && $project->approvedQuote) {
            $quotes->push($project->approvedQuote);
        }
        $quotationIds = $quotes->unique('id')
            ->filter(fn (Quotation $q) => self::canEditQuotation($user, $q))
            ->pluck('id')
            ->values()
            ->all();

        return [
            'lead' => $lead ? self::canEditLead($user, $lead) : false,
            'lead_id' => $lead?->id,
            'site_assessment' => $assessment !== null && $lead !== null && self::canEditSiteAssessment($user, $lead, $project),
            'site_assessment_form_id' => $assessment?->id,
            'quotation_ids' => $quotationIds,
            'kyc_slots' => self::editableKycSlots($user, $project),
            'equipment_serials' => self::canEditEquipmentSerials($user, $project),
            'subsidy_fields' => self::editableSubsidyFields($user, $project),
        ];
    }
}
