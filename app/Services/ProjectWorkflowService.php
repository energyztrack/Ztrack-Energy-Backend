<?php

namespace App\Services;

use App\Models\KycDocument;
use App\Models\Lead;
use App\Models\Project;
use App\Models\ProjectStage;
use App\Models\ProjectUpdate;
use App\Models\SiteAssessment;
use App\Models\SubsidyTracking;
use App\Models\User;
use App\Models\WorkOrderChecklist;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class ProjectWorkflowService
{
    public function __construct(
        private FcmNotificationService $fcm
    ) {}

    /**
     * Sales Executive Gate: converts a visited Lead into a full Project inside a transaction.
     * Enforces mandatory GPS selfie, Site Assessment, Building/Roof photos, and all 6 KYC artifacts.
     */
    public function convertLeadToProject(
        Lead $lead,
        User $salesExec,
        array $assessmentData,
        array $kycFiles,
        array $sitePhotoPaths,
        array $extra = []
    ): Project {
        if (!$lead->hasValidSiteSelfie()) {
            throw ValidationException::withMessages([
                'site_selfie' => 'Mandatory GPS site selfie must be uploaded before converting lead to installation.',
            ]);
        }

        foreach (KycDocument::REQUIRED_TYPES as $requiredDoc) {
            if (empty($kycFiles[$requiredDoc])) {
                throw ValidationException::withMessages([
                    'kyc' => "Missing mandatory KYC document: {$requiredDoc}.",
                ]);
            }
        }

        if (empty($sitePhotoPaths['building']) || empty($sitePhotoPaths['roof'])) {
            throw ValidationException::withMessages([
                'site_photos' => 'Both building and roof site photos are mandatory.',
            ]);
        }

        return DB::transaction(function () use ($lead, $salesExec, $assessmentData, $kycFiles, $sitePhotoPaths, $extra) {
            $existing = Project::where('lead_id', $lead->id)->first();
            if ($existing) {
                return $existing;
            }

            $installerId = $extra['assigned_installer_id'] ?? $this->findAvailableEmployee('installer', $lead->pincode)?->id;
            $paymentMode = Lead::determinePaymentMode((float) $lead->capacity_kw);
            $initialStatus = $installerId
                ? 'installation_assigned'
                : ($paymentMode === Lead::PAYMENT_PRE_PAYMENT ? 'awaiting_payment' : 'upcoming');

            $latestQuote = $lead->quotations()->latest()->first();

            $project = Project::create([
                'lead_id' => $lead->id,
                'quotation_id' => $latestQuote?->id,
                'name' => sprintf('%s kW %s Solar - %s', $lead->capacity_kw, $lead->system_type, $lead->consumer_name),
                'description' => $extra['notes'] ?? $assessmentData['remarks'] ?? 'Converted from site visit by ' . $salesExec->name,
                'consumer_name' => $lead->consumer_name,
                'consumer_phone' => $lead->consumer_phone,
                'consumer_email' => $lead->consumer_email,
                'consumer_address' => $lead->consumer_address,
                'pincode' => $lead->pincode,
                'state' => $lead->state,
                'whatsapp_location_url' => $lead->whatsapp_location_url,
                'latitude' => $assessmentData['latitude'] ?? $lead->site_selfie_latitude ?? $lead->latitude,
                'longitude' => $assessmentData['longitude'] ?? $lead->site_selfie_longitude ?? $lead->longitude,
                'capacity_kw' => $lead->capacity_kw,
                'system_type' => $lead->system_type,
                'property_type' => $lead->property_type,
                'payment_mode' => $paymentMode,
                'utility_provider' => $assessmentData['discom_name'] ?? null,
                'total_value' => $extra['total_value'] ?? $latestQuote?->total_amount ?? 0,
                'assigned_sales_exec_id' => $salesExec->id,
                'assigned_installer_id' => $installerId,
                'assigned_to' => $installerId ?? $salesExec->id,
                'status' => $initialStatus,
                'progress' => 0,
                'estimated_completion' => now()->addDays(21)->toDateString(),
                'building_photo_path' => $sitePhotoPaths['building'],
                'roof_photo_path' => $sitePhotoPaths['roof'],
                'consumer_signature_path' => $kycFiles['consumer_signature']['path'],
                'kyc_paths' => collect($kycFiles)->mapWithKeys(fn ($v, $k) => [$k => $v['path']])->toArray(),
                'site_assessment_snapshot' => $assessmentData,
                'central_subsidy_status' => 'not_started',
                'state_subsidy_status' => 'not_started',
            ]);

            SiteAssessment::create(array_merge($assessmentData, [
                'lead_id' => $lead->id,
                'project_id' => $project->id,
                'assessed_by' => $salesExec->id,
                'building_photo_path' => $sitePhotoPaths['building'],
                'roof_photo_path' => $sitePhotoPaths['roof'],
                'meter_photo_path' => $sitePhotoPaths['meter'] ?? null,
                'assessed_at' => now(),
            ]));

            foreach ($kycFiles as $docType => $meta) {
                KycDocument::create([
                    'project_id' => $project->id,
                    'doc_type' => $docType,
                    'document_number' => $meta['document_number'] ?? null,
                    'file_path' => $meta['path'],
                    'mime_type' => $meta['mime_type'] ?? null,
                    'file_size_kb' => $meta['size_kb'] ?? null,
                    'uploaded_by' => $salesExec->id,
                    'verification_status' => 'pending',
                ]);
            }

            $this->initializeSolarStages($project);
            $this->initializeWorkOrderChecklist($project);
            $this->initializeDualSubsidyTracking($project);

            $lead->update([
                'status' => 'converted',
                'visit_completed_at' => $lead->visit_completed_at ?? now(),
                'converted_at' => now(),
            ]);

            ProjectUpdate::create([
                'project_id' => $project->id,
                'user_id' => $salesExec->id,
                'update_text' => "Lead {$lead->custom_id} converted to project {$project->custom_id} with complete KYC & Site Assessment.",
                'update_type' => 'lead_converted',
                'from_status' => null,
                'to_status' => $project->status,
            ]);

            if ($installerId && ($installer = User::find($installerId))) {
                $this->fcm->notifyUser(
                    $installer,
                    'New Solar Installation Assigned',
                    "Project {$project->custom_id} ({$project->capacity_kw} kW, Pincode {$project->pincode}) is ready for dispatch & installation.",
                    ['project_id' => $project->id, 'custom_id' => $project->custom_id, 'type' => 'installation_assigned']
                );
            }

            return $project->fresh(['stages', 'workOrderChecklists', 'kycDocuments', 'siteAssessment', 'subsidyTrackings']);
        });
    }

    public function initializeSolarStages(Project $project): void
    {
        foreach (ProjectStage::SOLAR_STAGES as $order => $config) {
            ProjectStage::firstOrCreate(
                ['project_id' => $project->id, 'stage_key' => $config['stage_key']],
                [
                    'order' => $order,
                    'name' => $config['name'],
                    'name_hi' => $config['name_hi'],
                    'is_completed' => false,
                ]
            );
        }
    }

    public function initializeWorkOrderChecklist(Project $project): void
    {
        foreach (WorkOrderChecklist::DEFAULT_WORK_ORDER_ITEMS as $item) {
            WorkOrderChecklist::firstOrCreate(
                ['project_id' => $project->id, 'item_number' => $item['item_number']],
                $item
            );
        }
    }

    public function initializeDualSubsidyTracking(Project $project): void
    {
        $statePortalName = match (strtoupper((string) $project->state)) {
            'DELHI', 'DL' => 'Delhi Solar Portal (IPGCL/DISCOM)',
            default => 'UPNEDA State Portal',
        };

        SubsidyTracking::firstOrCreate(
            ['project_id' => $project->id, 'portal_type' => 'central'],
            ['portal_name' => 'PM Surya Ghar Portal', 'current_status' => 'not_started', 'milestones' => []]
        );

        SubsidyTracking::firstOrCreate(
            ['project_id' => $project->id, 'portal_type' => 'state'],
            ['portal_name' => $statePortalName, 'current_status' => 'not_started', 'milestones' => []]
        );
    }

    /**
     * Auto-transfer completed installation packet from Installer to Documentators.
     */
    public function transferToDocumentators(Project $project, User $installer): Project
    {
        return DB::transaction(function () use ($project, $installer) {
            $documentator = $project->assigned_documentator_id
                ? User::find($project->assigned_documentator_id)
                : $this->findAvailableEmployee('documentator', $project->pincode);

            $fromStatus = $project->status;

            $project->update([
                'status' => 'documentation_pending',
                'assigned_documentator_id' => $documentator?->id,
                'assigned_to' => $documentator?->id ?? $project->assigned_to,
                'installation_completed_at' => $project->installation_completed_at ?? now(),
                'progress' => 100,
            ]);

            ProjectUpdate::create([
                'project_id' => $project->id,
                'user_id' => $installer->id,
                'update_text' => 'Installation, 20-item work order & security cheque completed. Auto-transferred to Documentators.',
                'update_type' => 'installer_handoff',
                'from_status' => $fromStatus,
                'to_status' => 'documentation_pending',
            ]);

            if ($documentator) {
                $this->fcm->notifyUser(
                    $documentator,
                    'New Project Packet for Documentation',
                    "Project {$project->custom_id} ({$project->consumer_name}) is ready for agreement & notary upload.",
                    ['project_id' => $project->id, 'type' => 'documentation_pending']
                );
            } else {
                $this->fcm->notifySubRole(
                    'documentator',
                    'New Project Packet for Documentation',
                    "Project {$project->custom_id} is ready for agreement & notary upload.",
                    ['project_id' => $project->id, 'type' => 'documentation_pending']
                );
            }

            return $project->fresh();
        });
    }

    /**
     * Forward verified Agreement + Notary packet from Documentators to Subsidy Team.
     */
    public function forwardToSubsidyTeam(Project $project, User $documentator, ?int $subsidyUserId = null): Project
    {
        $hasAgreement = $project->documents()->where('doc_type', 'agreement')->exists();
        $hasNotary = $project->documents()->where('doc_type', 'notary')->exists();

        if (!$hasAgreement || !$hasNotary) {
            throw ValidationException::withMessages([
                'documents' => 'Both Agreement PDF and Notary PDF must be uploaded before forwarding to Subsidy Team.',
            ]);
        }

        return DB::transaction(function () use ($project, $documentator, $subsidyUserId) {
            $subsidyUser = $subsidyUserId
                ? User::find($subsidyUserId)
                : ($project->assigned_subsidy_user_id
                    ? User::find($project->assigned_subsidy_user_id)
                    : $this->findAvailableEmployee('subsidy_team', $project->pincode));

            $fromStatus = $project->status;

            $project->update([
                'status' => 'subsidy_in_progress',
                'assigned_subsidy_user_id' => $subsidyUser?->id,
                'assigned_to' => $subsidyUser?->id ?? $project->assigned_to,
                'documentation_completed_at' => now(),
            ]);

            $this->initializeDualSubsidyTracking($project);

            ProjectUpdate::create([
                'project_id' => $project->id,
                'user_id' => $documentator->id,
                'update_text' => 'Agreement & Notary documents verified and forwarded to Subsidy Team.',
                'update_type' => 'documentation_handoff',
                'from_status' => $fromStatus,
                'to_status' => 'subsidy_in_progress',
            ]);

            if ($subsidyUser) {
                $this->fcm->notifyUser(
                    $subsidyUser,
                    'Project Ready for Dual Subsidy Filing',
                    "Project {$project->custom_id} forwarded for Central (PM Surya Ghar) & State subsidy tracking.",
                    ['project_id' => $project->id, 'type' => 'subsidy_in_progress']
                );
            } else {
                $this->fcm->notifySubRole(
                    'subsidy_team',
                    'Project Ready for Dual Subsidy Filing',
                    "Project {$project->custom_id} forwarded for Central & State subsidy tracking.",
                    ['project_id' => $project->id, 'type' => 'subsidy_in_progress']
                );
            }

            return $project->fresh(['subsidyTrackings']);
        });
    }

    public function closeProjectAfterSubsidies(Project $project, User $actor, bool $forceClose = false): Project
    {
        $central = $project->centralSubsidy()->first();
        $state = $project->stateSubsidy()->first();

        if (!$forceClose) {
            if (!$central || $central->current_status !== 'disbursed') {
                throw ValidationException::withMessages([
                    'central_subsidy' => 'Central Subsidy (PM Surya Ghar) must be marked disbursed before closing project.',
                ]);
            }
            if (!$state || $state->current_status !== 'disbursed') {
                throw ValidationException::withMessages([
                    'state_subsidy' => 'State Subsidy must be marked disbursed before closing project.',
                ]);
            }
        }

        return DB::transaction(function () use ($project, $actor, $central, $state) {
            $fromStatus = $project->status;
            $project->update([
                'status' => 'completed',
                'progress' => 100,
                'central_subsidy_status' => $central?->current_status ?? 'disbursed',
                'state_subsidy_status' => $state?->current_status ?? 'disbursed',
                'subsidy_closed_at' => now(),
            ]);

            ProjectUpdate::create([
                'project_id' => $project->id,
                'user_id' => $actor->id,
                'update_text' => 'Both Central & State subsidies completed. Project closed.',
                'update_type' => 'project_closed',
                'from_status' => $fromStatus,
                'to_status' => 'completed',
            ]);

            return $project->fresh(['subsidyTrackings']);
        });
    }

    public function findAvailableEmployee(string $subRole, ?string $pincode = null): ?User
    {
        if ($pincode) {
            $byPin = User::active()->bySubRole($subRole)->byPincode($pincode)->first();
            if ($byPin) {
                return $byPin;
            }
        }

        return User::active()->bySubRole($subRole)->first();
    }
}
