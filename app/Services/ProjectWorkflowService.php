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
use Illuminate\Support\Facades\Cache;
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
     * Step 1 (Sales Executive Gate): Validates arrival selfie, saves Ztrack Site Assessment Form
     * and generates Assessment PDF on R2 without creating the Project until Step 2 Agreement/KYC is submitted.
     */
    public function saveSiteAssessment(
        Lead $lead,
        User $salesExec,
        array $assessmentInput,
        array $onsiteConsumerData = [],
        array $extra = []
    ): SiteAssessmentForm {
        return DB::transaction(function () use ($lead, $salesExec, $assessmentInput, $onsiteConsumerData, $extra) {
            /** @var Lead $lockedLead */
            $lockedLead = Lead::where('id', $lead->id)->lockForUpdate()->firstOrFail();

            if (!$lockedLead->hasValidSiteSelfie()) {
                throw ValidationException::withMessages([
                    'site_selfie' => 'Mandatory GPS site selfie must be validated before submitting site assessment.',
                ]);
            }

            $existingProject = Project::where('lead_id', $lockedLead->id)->lockForUpdate()->first();

            $normalizedOnsite = [
                'site_consumer_name' => $onsiteConsumerData['site_consumer_name'] ?? $lockedLead->consumer_name,
                'site_phone' => $onsiteConsumerData['site_phone'] ?? $lockedLead->phone,
                'site_address' => $onsiteConsumerData['site_address'] ?? $lockedLead->address,
                'site_connection_type' => $onsiteConsumerData['site_connection_type'] ?? $lockedLead->connection_type,
            ];

            $assessmentForm = SiteAssessmentForm::updateOrCreate(
                ['lead_id' => $lockedLead->id],
                array_merge($assessmentInput, [
                    'lead_id' => $lockedLead->id,
                    'project_id' => $existingProject?->id,
                    'filled_by_user_id' => $salesExec->id,
                    'onsite_consumer_json' => $normalizedOnsite,
                ])
            );

            $assessmentPdf = $this->pdf->generateSiteAssessmentPdf($assessmentForm, $lockedLead, $salesExec);
            $assessmentForm->update(['assessment_pdf_r2_url' => $assessmentPdf['url']]);

            $leadUpdates = [];
            if (!empty($extra['custom_fields_json'])) {
                $leadUpdates['custom_fields_json'] = $extra['custom_fields_json'];
            }
            if (!empty($assessmentInput['ca_number'])) {
                $leadUpdates['ca_number'] = $assessmentInput['ca_number'];
            }
            if (!empty($leadUpdates)) {
                $lockedLead->update($leadUpdates);
            }

            AuditLogService::record($salesExec, 'SUBMITTED_SITE_ASSESSMENT', 'site_assessment_forms', $assessmentForm->id, [
                'lead_id' => $lockedLead->id,
                'assessment_pdf_r2_url' => $assessmentPdf['url'],
            ]);

            return $assessmentForm->fresh();
        });
    }

    /**
     * Step 2 (Sales Executive Gate): Validates Step 1 SiteAssessmentForm exists, stores KYC & Vendor-Customer
     * Agreement on R2, detects consumer detail discrepancies, creates Project (installers_onsite),
     * and notifies Installer — all inside DB::transaction() with lockForUpdate().
     */
    public function finalizeAgreementToProject(
        Lead $lead,
        User $salesExec,
        array $kycR2Urls,
        array $onsiteConsumerData = [],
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

        $result = DB::transaction(function () use ($lead, $salesExec, $kycR2Urls, $onsiteConsumerData, $extra) {
            /** @var Lead $lockedLead */
            $lockedLead = Lead::where('id', $lead->id)->lockForUpdate()->firstOrFail();

            if (!$lockedLead->hasValidSiteSelfie()) {
                throw ValidationException::withMessages([
                    'site_selfie' => 'Mandatory GPS site selfie must be validated before submitting vendor agreement.',
                ]);
            }

            $assessmentForm = SiteAssessmentForm::where('lead_id', $lockedLead->id)->lockForUpdate()->first();
            if (!$assessmentForm) {
                throw ValidationException::withMessages([
                    'site_assessment' => 'Step 1 (Site Analysis / Assessment Form) must be submitted before uploading the Vendor-Customer Agreement.',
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
                'custom_fields_json' => $extra['custom_fields_json'] ?? $assessmentForm->custom_fields_json ?? null,
            ]);

            $assessmentForm->update([
                'project_id' => $project->id,
                'client_signature_url' => $assessmentForm->client_signature_url ?? $kycR2Urls['consumer_signature_image_r2_url'],
            ]);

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

            $storedOnsite = is_array($assessmentForm->onsite_consumer_json) ? $assessmentForm->onsite_consumer_json : [];

            // Consumer Detail Discrepancy Detection (preserves original leads record untouched)
            $telesalesData = [
                'consumer_name' => (string) $lockedLead->consumer_name,
                'phone' => (string) $lockedLead->phone,
                'address' => (string) $lockedLead->address,
                'connection_type' => (string) $lockedLead->connection_type,
            ];

            $onsiteNormalized = [
                'consumer_name' => (string) ($onsiteConsumerData['site_consumer_name'] ?? $storedOnsite['site_consumer_name'] ?? $lockedLead->consumer_name),
                'phone' => (string) ($onsiteConsumerData['site_phone'] ?? $storedOnsite['site_phone'] ?? $lockedLead->phone),
                'address' => (string) ($onsiteConsumerData['site_address'] ?? $storedOnsite['site_address'] ?? $lockedLead->address),
                'connection_type' => (string) ($onsiteConsumerData['site_connection_type'] ?? $storedOnsite['site_connection_type'] ?? $lockedLead->connection_type),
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

        Cache::forget('ztrack:admin:overview:v1');

        return $result;
    }

    /**
     * Re-run consumer detail discrepancy check after a Site Assessment Form is edited.
     * Creates a new ConsumerDetailDiscrepancy row + PDF only when mismatches exist and a Project exists.
     */
    public function recheckConsumerDiscrepancy(Lead $lead, SiteAssessmentForm $form, User $actor): ?ConsumerDetailDiscrepancy
    {
        $project = $lead->relationLoaded('project') ? $lead->project : $lead->project()->first();
        if (!$project) {
            return null;
        }

        $storedOnsite = is_array($form->onsite_consumer_json) ? $form->onsite_consumer_json : [];

        $telesalesData = [
            'consumer_name' => (string) $lead->consumer_name,
            'phone' => (string) $lead->phone,
            'address' => (string) $lead->address,
            'connection_type' => (string) $lead->connection_type,
        ];

        $onsiteNormalized = [
            'consumer_name' => (string) ($storedOnsite['site_consumer_name'] ?? $lead->consumer_name),
            'phone' => (string) ($storedOnsite['site_phone'] ?? $lead->phone),
            'address' => (string) ($storedOnsite['site_address'] ?? $lead->address),
            'connection_type' => (string) ($storedOnsite['site_connection_type'] ?? $lead->connection_type),
        ];

        $mismatchedFields = [];
        foreach (['consumer_name', 'phone', 'address', 'connection_type'] as $field) {
            $left = mb_strtolower(trim(preg_replace('/\s+/', ' ', $telesalesData[$field])));
            $right = mb_strtolower(trim(preg_replace('/\s+/', ' ', $onsiteNormalized[$field])));
            if ($left !== $right) {
                $mismatchedFields[] = $field;
            }
        }

        if (empty($mismatchedFields)) {
            return null;
        }

        $discrepancyPdf = $this->pdf->generateConsumerDiscrepancyPdf(
            $lead,
            $telesalesData,
            $onsiteNormalized,
            $mismatchedFields,
            $actor,
            $project
        );

        return ConsumerDetailDiscrepancy::create([
            'lead_id' => $lead->id,
            'project_id' => $project->id,
            'reported_by_user_id' => $actor->id,
            'telesales_data_json' => $telesalesData,
            'onsite_data_json' => $onsiteNormalized,
            'mismatched_fields' => $mismatchedFields,
            'discrepancy_pdf_r2_url' => $discrepancyPdf['url'],
        ]);
    }

    /**
     * Legacy combined wrapper: runs Step 1 + Step 2 atomically inside DB::transaction().
     */
    public function convertLeadToProject(
        Lead $lead,
        User $salesExec,
        array $assessmentInput,
        array $kycR2Urls,
        array $onsiteConsumerData,
        array $extra = []
    ): array {
        return DB::transaction(function () use ($lead, $salesExec, $assessmentInput, $kycR2Urls, $onsiteConsumerData, $extra) {
            $this->saveSiteAssessment($lead, $salesExec, $assessmentInput, $onsiteConsumerData, $extra);

            return $this->finalizeAgreementToProject($lead, $salesExec, $kycR2Urls, $onsiteConsumerData, $extra);
        });
    }

    /**
     * Hand over Project from Installer to Documentation once all 21 mandatory proofs
     * and the 13-point final verification checklist are verified.
     */
    public function transferToDocumentators(Project $project, User $installer, array $verifiedChecklistItems = []): Project
    {
        $updated = DB::transaction(function () use ($project, $installer, $verifiedChecklistItems) {
            $locked = Project::with('lead')->where('id', $project->id)->lockForUpdate()->firstOrFail();

            if ($locked->current_stage !== 'installers_onsite') {
                return $locked;
            }

            $documentator = $locked->documentator_id
                ? User::find($locked->documentator_id)
                : $this->findAvailableEmployee('documentator', $locked->lead?->pincode);

            $checklistVerifiedAt = $locked->installer_checklist_verified_at ?? now();
            $normalizedItems = !empty($verifiedChecklistItems)
                ? array_values($verifiedChecklistItems)
                : array_map(
                    fn (array $item) => $item + ['checked' => true],
                    \App\Models\ProjectInstallerProof::FINAL_CHECKLIST_ITEMS
                );

            $locked->update([
                'current_stage' => 'documentation',
                'active_team' => 'documentator',
                'status' => 'undergoing',
                'documentator_id' => $documentator?->id ?? $locked->documentator_id,
                'installation_completed_at' => $locked->installation_completed_at ?? now(),
                'installer_checklist_verified_at' => $checklistVerifiedAt,
                'installer_checklist_verified_by' => $installer->id,
                'installer_checklist_items_json' => $normalizedItems,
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
                'update_text' => 'All 21 mandatory installation proofs, security cheques & 13-point final verification checklist verified. Submitted & forwarded to Documentation Team.',
                'update_type' => 'installer_handoff',
                'from_status' => 'installers_onsite',
                'to_status' => 'documentation',
            ]);

            AuditLogService::record($installer, 'COMPLETED_INSTALLATION_PROOFS', 'projects', $locked->id, [
                'current_stage' => 'documentation',
                'active_team' => 'documentator',
                'documentator_id' => $documentator?->id,
                'installer_checklist_verified_at' => $checklistVerifiedAt->toIso8601String(),
                'installer_checklist_count' => count($normalizedItems),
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

        Cache::forget('ztrack:admin:overview:v1');

        return $updated;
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
        $updated = DB::transaction(function () use ($project, $documentator, $compiledPdfUrl, $notaryPdfUrl, $subsidyUserId) {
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

            $consumerName = $locked->lead?->consumer_name ?? 'Consumer';
            if ($subsidyUser) {
                $this->fcm->notifyUser(
                    $subsidyUser,
                    'Project Ready for Subsidy Processing',
                    "Project {$locked->project_code} ({$consumerName}) forwarded for Central (PM Surya Ghar) & State subsidy filing.",
                    [
                        'project_id' => $locked->id,
                        'project_code' => $locked->project_code,
                        'consumer_name' => $consumerName,
                        'type' => 'subsidy_processing',
                    ]
                );
            } else {
                $this->fcm->notifySubRole(
                    'subsidy_team',
                    'Project Ready for Subsidy Processing',
                    "Project {$locked->project_code} ({$consumerName}) forwarded for Central & State subsidy filing.",
                    [
                        'project_id' => $locked->id,
                        'project_code' => $locked->project_code,
                        'consumer_name' => $consumerName,
                        'type' => 'subsidy_processing',
                    ]
                );
            }

            return $locked->fresh(['kycDocuments', 'subsidyAndCollection']);
        });

        Cache::forget('ztrack:admin:overview:v1');

        return $updated;
    }

    /**
     * Collection Team reconciles received subsidy amounts and closes the project.
     */
    public function reconcileAndCloseProject(Project $project, User $collector, array $data): Project
    {
        $closed = DB::transaction(function () use ($project, $collector, $data) {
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

        Cache::forget('ztrack:admin:overview:v1');

        return $closed;
    }

    /**
     * Triggered ONLY when central_subsidy_status or state_subsidy_status becomes 'disbursed' / 'subsidy_disbursed' / 'subsidy_reimbursed'.
     * Moves project to subsidy_collection/collection_team and notifies assigned Collection Team member (or all active collection_team members if unassigned) & Admins with full consumer + reimbursed amount details.
     */
    public function handleSubsidyDisbursedTransition(ProjectSubsidyAndCollection $record, ?int $actorUserId = null): bool
    {
        if ($record->reconciled_at !== null || !$record->isDisbursed()) {
            return false;
        }

        $project = Project::with(['lead', 'siteAssessmentForm:id,lead_id,project_id,ca_number'])
            ->where('id', $record->project_id)
            ->lockForUpdate()
            ->first();
        if (!$project || $project->current_stage === 'closed') {
            return false;
        }

        $assignedCollector = $project->collection_team_id
            ? User::where('id', $project->collection_team_id)->where('is_active', true)->first()
            : null;

        $fromStage = $project->current_stage;

        $project->update([
            'current_stage' => 'subsidy_collection',
            'active_team' => 'collection_team',
            'collection_team_id' => $assignedCollector?->id ?? $project->collection_team_id,
        ]);

        if ($project->lead) {
            $project->lead->update([
                'current_stage' => 'subsidy_collection',
                'active_team' => 'collection_team',
            ]);
        }

        $consumerName = $project->lead?->consumer_name ?? 'Consumer';
        $consumerPhone = $project->lead?->phone ?? '-';
        $caNumber = $project->siteAssessmentForm?->ca_number ?: $project->lead?->ca_number;
        $addressParts = array_filter([
            $project->lead?->address,
            $project->lead?->city,
            $project->lead?->state,
            $project->lead?->pincode ? 'PIN ' . $project->lead->pincode : null,
        ]);
        $fullAddress = implode(', ', $addressParts) ?: '-';
        $projectName = "{$project->project_code} — {$consumerName}";

        $centralDisbursed = $record->resolvedCentralDisbursedAmount();
        $stateDisbursed = $record->resolvedStateDisbursedAmount();
        $totalDisbursed = $record->totalDisbursedAmount();

        ProjectUpdate::create([
            'project_id' => $project->id,
            'user_id' => $actorUserId ?? $record->updated_by_user_id,
            'update_text' => sprintf(
                'Subsidy Reimbursed/Disbursed (Central: %s, State: %s, Total: Rs.%s). Moved to Collection Team.',
                $record->central_subsidy_status,
                $record->state_subsidy_status,
                number_format($totalDisbursed, 2)
            ),
            'update_type' => 'subsidy_collection_alert',
            'from_status' => $fromStage,
            'to_status' => 'subsidy_collection',
        ]);

        $title = 'Subsidy Reimbursed — Ready for Collection';
        $body = sprintf(
            'Project %s (%s) subsidy reimbursed! Consumer: %s | Phone: %s | Address: %s | Reimbursed Amount: Rs.%s (Central: Rs.%s, State: Rs.%s).',
            $project->project_code,
            $projectName,
            $consumerName,
            $consumerPhone,
            $fullAddress,
            number_format($totalDisbursed, 2),
            number_format($centralDisbursed, 2),
            number_format($stateDisbursed, 2)
        );
        $payload = [
            'project_id' => $project->id,
            'project_code' => $project->project_code,
            'project_name' => $projectName,
            'ca_number' => $caNumber,
            'consumer_name' => $consumerName,
            'consumer_phone' => $consumerPhone,
            'consumer_address' => $fullAddress,
            'pincode' => $project->lead?->pincode,
            'whatsapp_location_link' => $project->lead?->whatsapp_location_link,
            'central_subsidy_status' => $record->central_subsidy_status,
            'state_subsidy_status' => $record->state_subsidy_status,
            'central_disbursed_amount' => $centralDisbursed,
            'state_disbursed_amount' => $stateDisbursed,
            'disbursed_amount' => $totalDisbursed,
            'central_reimbursed_amount' => $centralDisbursed,
            'state_reimbursed_amount' => $stateDisbursed,
            'reimbursed_amount' => $totalDisbursed,
            'current_stage' => 'subsidy_collection',
            'active_team' => 'collection_team',
            'type' => 'subsidy_reimbursed_collection_alert',
        ];

        if ($assignedCollector) {
            $this->fcm->notifyUser($assignedCollector, $title, $body, $payload);
        } else {
            $this->fcm->notifySubRole('collection_team', $title, $body, $payload);
        }

        $this->fcm->notifyAdminsAndSuperAdmins($title, $body, $payload);
        Cache::forget('ztrack:admin:overview:v1');

        return true;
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
