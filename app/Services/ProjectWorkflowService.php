<?php

namespace App\Services;

use App\Models\ConsumerDetailDiscrepancy;
use App\Models\DynamicFormDefinition;
use App\Models\Lead;
use App\Models\Project;
use App\Models\ProjectKycDocument;
use App\Models\ProjectSubsidyAndCollection;
use App\Models\ProjectUpdate;
use App\Models\SiteAssessmentForm;
use App\Models\SiteVisit;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class ProjectWorkflowService
{
    public function __construct(
        private FcmNotificationService $fcm,
        private PdfDocumentService $pdf,
        private R2MediaService $r2
    ) {}

    public function validateDynamicFields(string $formName, array $customFields): void
    {
        $definitions = DynamicFormDefinition::where('form_name', $formName)->active()->get();
        $errors = [];

        foreach ($definitions as $def) {
            if ($def->is_required) {
                $val = $customFields[$def->field_key] ?? null;
                if ($val === null || $val === '') {
                    $errors["custom_fields.{$def->field_key}"] = ["The {$def->field_label} field is required."];
                }
            }
        }

        if (!empty($errors)) {
            throw ValidationException::withMessages($errors);
        }
    }

    /**
     * Sales Executive Gate: validates arrival selfie, stores KYC + Site Assessment PDF on R2,
     * detects consumer detail discrepancies (preserving original Lead record), creates Project,
     * and notifies Installer — all inside DB::transaction() with lockForUpdate().
     */
    public function convertLeadToProject(
        Lead $lead,
        User $salesExec,
        array $assessmentInput,
        array $kycR2Urls,
        array $onsiteConsumerData,
        array $extra = []
    ): array {
        $requiredKycKeys = [
            'aadhaar_front_r2_url',
            'aadhaar_back_r2_url',
            'pan_front_r2_url',
            'cancelled_cheque_image_r2_url',
            'electricity_bill_pdf_r2_url',
            'vendor_customer_agreement_pdf_r2_url',
            'installation_site_image_r2_url',
            'consumer_signature_image_r2_url',
        ];

        foreach ($requiredKycKeys as $key) {
            if (empty($kycR2Urls[$key])) {
                throw ValidationException::withMessages([
                    'kyc' => "Missing mandatory KYC/site artifact: {$key}.",
                ]);
            }
        }

        return DB::transaction(function () use ($lead, $salesExec, $assessmentInput, $kycR2Urls, $onsiteConsumerData, $extra) {
            /** @var Lead $lockedLead */
            $lockedLead = Lead::where('id', $lead->id)->lockForUpdate()->firstOrFail();

            if (!$lockedLead->hasValidSiteSelfie()) {
                throw ValidationException::withMessages([
                    'site_selfie' => 'Mandatory GPS site selfie must be validated before submitting site assessment.',
                ]);
            }

            $existing = Project::where('lead_id', $lockedLead->id)->lockForUpdate()->first();
            if ($existing) {
                return [
                    'project' => $existing->load(['lead', 'siteAssessmentForm', 'kycDocuments', 'discrepancies', 'subsidyAndCollection']),
                    'discrepancy' => $existing->discrepancies()->latest()->first(),
                ];
            }

            $installerId = $extra['installer_id'] ?? $this->findAvailableEmployee('installer', $lockedLead->pincode)?->id;
            $latestQuote = $lockedLead->quotations()->latest()->first();

            $project = Project::create([
                'lead_id' => $lockedLead->id,
                'approved_quote_id' => $extra['approved_quote_id'] ?? $latestQuote?->id,
                'tele_sales_id' => $lockedLead->tele_sales_id,
                'sales_executive_id' => $salesExec->id,
                'installer_id' => $installerId,
                'current_stage' => 'installers_onsite',
                'active_team' => 'installer',
                'status' => 'upcoming',
                'total_value' => $extra['total_value'] ?? ($latestQuote ? ((float) $latestQuote->base_amount + (float) $latestQuote->gst_amount) : 0),
                'estimated_completion' => now()->addDays(21)->toDateString(),
                'custom_fields_json' => $extra['custom_fields_json'] ?? null,
            ]);

            $assessmentForm = SiteAssessmentForm::updateOrCreate(
                ['lead_id' => $lockedLead->id],
                array_merge($assessmentInput, [
                    'lead_id' => $lockedLead->id,
                    'project_id' => $project->id,
                    'filled_by_user_id' => $salesExec->id,
                    'client_signature_url' => $assessmentInput['client_signature_url'] ?? $kycR2Urls['consumer_signature_image_r2_url'],
                ])
            );

            $assessmentPdf = $this->pdf->generateSiteAssessmentPdf($assessmentForm, $lockedLead, $salesExec);
            $assessmentForm->update(['assessment_pdf_r2_url' => $assessmentPdf['url']]);

            ProjectKycDocument::updateOrCreate(
                ['lead_id' => $lockedLead->id],
                array_merge($kycR2Urls, [
                    'lead_id' => $lockedLead->id,
                    'project_id' => $project->id,
                    'uploaded_by_user_id' => $salesExec->id,
                    'verification_status' => 'pending',
                ])
            );

            ProjectSubsidyAndCollection::firstOrCreate(
                ['project_id' => $project->id],
                [
                    'central_subsidy_status' => 'not_processed',
                    'state_subsidy_status' => 'not_processed',
                    'central_expected_amount' => (float) ($latestQuote?->central_subsidy_est ?? 0),
                    'state_expected_amount' => (float) ($latestQuote?->state_subsidy_est ?? 0),
                    'updated_by_user_id' => $salesExec->id,
                ]
            );

            // Consumer Detail Discrepancy Detection (preserves original leads record untouched)
            $telesalesData = [
                'consumer_name' => (string) $lockedLead->consumer_name,
                'phone' => (string) $lockedLead->phone,
                'address' => (string) $lockedLead->address,
                'connection_type' => (string) $lockedLead->connection_type,
            ];

            $onsiteNormalized = [
                'consumer_name' => (string) ($onsiteConsumerData['site_consumer_name'] ?? $lockedLead->consumer_name),
                'phone' => (string) ($onsiteConsumerData['site_phone'] ?? $lockedLead->phone),
                'address' => (string) ($onsiteConsumerData['site_address'] ?? $lockedLead->address),
                'connection_type' => (string) ($onsiteConsumerData['site_connection_type'] ?? $lockedLead->connection_type),
            ];

            $mismatchedFields = [];
            foreach (['consumer_name', 'phone', 'address', 'connection_type'] as $field) {
                $left = mb_strtolower(trim(preg_replace('/\s+/', ' ', $telesalesData[$field])));
                $right = mb_strtolower(trim(preg_replace('/\s+/', ' ', $onsiteNormalized[$field])));
                if ($left !== $right) {
                    $mismatchedFields[] = $field;
                }
            }

            $discrepancy = null;
            if (!empty($mismatchedFields)) {
                $discrepancyPdf = $this->pdf->generateConsumerDiscrepancyPdf(
                    $lockedLead,
                    $telesalesData,
                    $onsiteNormalized,
                    $mismatchedFields,
                    $salesExec,
                    $project
                );

                $discrepancy = ConsumerDetailDiscrepancy::create([
                    'lead_id' => $lockedLead->id,
                    'project_id' => $project->id,
                    'reported_by_user_id' => $salesExec->id,
                    'telesales_data_json' => $telesalesData,
                    'onsite_data_json' => $onsiteNormalized,
                    'mismatched_fields' => $mismatchedFields,
                    'discrepancy_pdf_r2_url' => $discrepancyPdf['url'],
                ]);
            }

            // Update latest site visit outcome & sync Lead stage (keeping original consumer baseline untouched)
            SiteVisit::where('lead_id', $lockedLead->id)
                ->latest('visited_at')
                ->limit(1)
                ->update(['visit_outcome' => 'agreed_proceed']);

            $lockedLead->update([
                'current_stage' => 'installers_onsite',
                'active_team' => 'installer',
            ]);

            ProjectUpdate::create([
                'project_id' => $project->id,
                'user_id' => $salesExec->id,
                'update_text' => "Lead {$lockedLead->reference_no} converted to Project {$project->project_code}. Assigned to Installer team."
                    . ($discrepancy ? ' Consumer detail discrepancy PDF generated for Documentators.' : ''),
                'update_type' => 'lead_converted',
                'from_status' => 'visit_assigned',
                'to_status' => 'installers_onsite',
            ]);

            AuditLogService::record($salesExec, 'CONVERTED_LEAD_TO_PROJECT', 'projects', $project->id, [
                'lead_id' => $lockedLead->id,
                'project_code' => $project->project_code,
                'installer_id' => $installerId,
                'has_discrepancy' => (bool) $discrepancy,
                'mismatched_fields' => $mismatchedFields,
            ]);

            if ($installerId && ($installer = User::find($installerId))) {
                $this->fcm->notifyUser(
                    $installer,
                    'New Solar Installation Assigned',
                    "Project {$project->project_code} ({$lockedLead->capacity_kw} kW, Pincode {$lockedLead->pincode}) is ready for installation.",
                    ['project_id' => $project->id, 'project_code' => $project->project_code, 'type' => 'installers_onsite']
                );
            }

            return [
                'project' => $project->fresh(['lead', 'siteAssessmentForm', 'kycDocuments', 'discrepancies', 'subsidyAndCollection']),
                'discrepancy' => $discrepancy,
            ];
        });
    }

    /**
     * Auto-advance Project from Installer to Documentation once all 21 mandatory proofs are uploaded.
     */
    public function transferToDocumentators(Project $project, User $installer): Project
    {
        return DB::transaction(function () use ($project, $installer) {
            $locked = Project::with('lead')->where('id', $project->id)->lockForUpdate()->firstOrFail();

            if ($locked->current_stage !== 'installers_onsite') {
                return $locked;
            }

            $documentator = $locked->documentator_id
                ? User::find($locked->documentator_id)
                : $this->findAvailableEmployee('documentator', $locked->lead?->pincode);

            $locked->update([
                'current_stage' => 'documentation',
                'active_team' => 'documentator',
                'status' => 'undergoing',
                'documentator_id' => $documentator?->id ?? $locked->documentator_id,
                'installation_completed_at' => $locked->installation_completed_at ?? now(),
            ]);

            if ($locked->lead) {
                $locked->lead->update([
                    'current_stage' => 'documentation',
                    'active_team' => 'documentator',
                ]);
            }

            ProjectUpdate::create([
                'project_id' => $locked->id,
                'user_id' => $installer->id,
                'update_text' => 'All 21 mandatory installation proofs & security cheques uploaded. Auto-transferred to Documentation Team.',
                'update_type' => 'installer_handoff',
                'from_status' => 'installers_onsite',
                'to_status' => 'documentation',
            ]);

            AuditLogService::record($installer, 'COMPLETED_INSTALLATION_PROOFS', 'projects', $locked->id, [
                'current_stage' => 'documentation',
                'active_team' => 'documentator',
                'documentator_id' => $documentator?->id,
            ]);

            if ($documentator) {
                $this->fcm->notifyUser(
                    $documentator,
                    'New Project Packet for Documentation',
                    "Project {$locked->project_code} ({$locked->lead?->consumer_name}) is ready for compliance PDF compilation.",
                    ['project_id' => $locked->id, 'type' => 'documentation']
                );
            } else {
                $this->fcm->notifySubRole(
                    'documentator',
                    'New Project Packet for Documentation',
                    "Project {$locked->project_code} is ready for compliance PDF compilation.",
                    ['project_id' => $locked->id, 'type' => 'documentation']
                );
            }

            return $locked->fresh();
        });
    }

    /**
     * Forward compiled Documentator PDF package to Subsidy Processing Team.
     */
    public function forwardToSubsidyTeam(
        Project $project,
        User $documentator,
        string $compiledPdfUrl,
        ?string $notaryPdfUrl = null,
        ?int $subsidyUserId = null
    ): Project {
        return DB::transaction(function () use ($project, $documentator, $compiledPdfUrl, $notaryPdfUrl, $subsidyUserId) {
            $locked = Project::with('lead')->where('id', $project->id)->lockForUpdate()->firstOrFail();

            $kyc = ProjectKycDocument::firstOrCreate(
                ['lead_id' => $locked->lead_id],
                ['project_id' => $locked->id, 'uploaded_by_user_id' => $documentator->id]
            );

            $kycUpdate = ['documentator_compiled_pdf_r2_url' => $compiledPdfUrl];
            if ($notaryPdfUrl !== null) {
                $kycUpdate['notary_document_pdf_r2_url'] = $notaryPdfUrl;
            }
            $kyc->update($kycUpdate);

            $subsidyUser = $subsidyUserId
                ? User::find($subsidyUserId)
                : ($locked->subsidy_team_id
                    ? User::find($locked->subsidy_team_id)
                    : $this->findAvailableEmployee('subsidy_team', $locked->lead?->pincode));

            $fromStage = $locked->current_stage;

            $locked->update([
                'current_stage' => 'subsidy_processing',
                'active_team' => 'subsidy_team',
                'status' => 'undergoing',
                'documentator_id' => $locked->documentator_id ?? ($documentator->sub_role === 'documentator' ? $documentator->id : null),
                'subsidy_team_id' => $subsidyUser?->id ?? $locked->subsidy_team_id,
                'documentation_completed_at' => now(),
            ]);

            if ($locked->lead) {
                $locked->lead->update([
                    'current_stage' => 'subsidy_processing',
                    'active_team' => 'subsidy_team',
                ]);
            }

            ProjectSubsidyAndCollection::firstOrCreate(
                ['project_id' => $locked->id],
                [
                    'central_subsidy_status' => 'not_processed',
                    'state_subsidy_status' => 'not_processed',
                ]
            );

            ProjectUpdate::create([
                'project_id' => $locked->id,
                'user_id' => $documentator->id,
                'update_text' => 'Documentator compiled compliance PDF uploaded and forwarded to Subsidy Team.',
                'update_type' => 'documentation_handoff',
                'from_status' => $fromStage,
                'to_status' => 'subsidy_processing',
            ]);

            AuditLogService::record($documentator, 'SUBMITTED_DOCUMENTATOR_PDF', 'projects', $locked->id, [
                'compiled_pdf_r2_url' => $compiledPdfUrl,
                'notary_pdf_r2_url' => $notaryPdfUrl,
                'subsidy_team_id' => $subsidyUser?->id,
            ]);

            if ($subsidyUser) {
                $this->fcm->notifyUser(
                    $subsidyUser,
                    'Project Ready for Subsidy Processing',
                    "Project {$locked->project_code} forwarded for Central (PM Surya Ghar) & State subsidy filing.",
                    ['project_id' => $locked->id, 'type' => 'subsidy_processing']
                );
            } else {
                $this->fcm->notifySubRole(
                    'subsidy_team',
                    'Project Ready for Subsidy Processing',
                    "Project {$locked->project_code} forwarded for Central & State subsidy filing.",
                    ['project_id' => $locked->id, 'type' => 'subsidy_processing']
                );
            }

            return $locked->fresh(['kycDocuments', 'subsidyAndCollection']);
        });
    }

    /**
     * Collection Team reconciles received subsidy amounts and closes the project.
     */
    public function reconcileAndCloseProject(Project $project, User $collector, array $data): Project
    {
        return DB::transaction(function () use ($project, $collector, $data) {
            $locked = Project::with('lead')->where('id', $project->id)->lockForUpdate()->firstOrFail();

            $subsidy = ProjectSubsidyAndCollection::where('project_id', $locked->id)
                ->lockForUpdate()
                ->firstOrCreate(
                    ['project_id' => $locked->id],
                    ['central_subsidy_status' => 'pending', 'state_subsidy_status' => 'pending']
                );

            $centralExpected = isset($data['central_expected_amount'])
                ? (float) $data['central_expected_amount']
                : (float) $subsidy->central_expected_amount;
            $stateExpected = isset($data['state_expected_amount'])
                ? (float) $data['state_expected_amount']
                : (float) $subsidy->state_expected_amount;

            $centralReceived = isset($data['central_received_amount'])
                ? (float) $data['central_received_amount']
                : $centralExpected;
            $stateReceived = isset($data['state_received_amount'])
                ? (float) $data['state_received_amount']
                : $stateExpected;

            $subsidy->update([
                'central_expected_amount' => $centralExpected,
                'central_received_amount' => $centralReceived,
                'central_subsidy_status' => $data['central_subsidy_status'] ?? 'received',
                'state_expected_amount' => $stateExpected,
                'state_received_amount' => $stateReceived,
                'state_subsidy_status' => $data['state_subsidy_status'] ?? 'received',
                'collection_remarks' => $data['collection_remarks'] ?? $subsidy->collection_remarks,
                'reconciled_by_user_id' => $collector->id,
                'reconciled_at' => now(),
                'updated_by_user_id' => $collector->id,
            ]);

            $fromStage = $locked->current_stage;

            $locked->update([
                'current_stage' => 'closed',
                'active_team' => 'none',
                'status' => 'completed',
                'collection_team_id' => $locked->collection_team_id ?? ($collector->sub_role === 'collection_team' ? $collector->id : null),
                'subsidy_collected_at' => now(),
                'closed_at' => now(),
            ]);

            if ($locked->lead) {
                $locked->lead->update([
                    'current_stage' => 'closed',
                    'active_team' => 'none',
                ]);
            }

            ProjectUpdate::create([
                'project_id' => $locked->id,
                'user_id' => $collector->id,
                'update_text' => 'Subsidy amounts reconciled by Collection Team. Project closed and marked completed.',
                'update_type' => 'project_closed',
                'from_status' => $fromStage,
                'to_status' => 'closed',
            ]);

            AuditLogService::record($collector, 'RECONCILED_SUBSIDY_COLLECTION', 'project_subsidy_and_collections', $subsidy->id, [
                'project_id' => $locked->id,
                'central_received_amount' => $centralReceived,
                'state_received_amount' => $stateReceived,
                'current_stage' => 'closed',
                'status' => 'completed',
            ]);

            $this->fcm->notifyAdminsAndSuperAdmins(
                'Project Closed After Subsidy Collection',
                "Project {$locked->project_code} reconciled by {$collector->name} and closed.",
                ['project_id' => $locked->id, 'project_code' => $locked->project_code, 'type' => 'project_closed']
            );

            return $locked->fresh(['subsidyAndCollection', 'lead']);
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
