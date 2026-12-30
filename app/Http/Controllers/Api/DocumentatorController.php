<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Resources\DocumentatorProjectResource;
use App\Http\Resources\ProjectResource;
use App\Models\ConsumerDetailDiscrepancy;
use App\Models\Project;
use App\Models\ProjectKycDocument;
use App\Models\ProjectUpdate;
use App\Models\Quotation;
use App\Models\SiteAssessmentForm;
use App\Services\AuditLogService;
use App\Services\PdfDocumentService;
use App\Services\ProjectWorkflowService;
use App\Services\R2MediaService;
use App\Support\DocumentFilenameHelper;
use App\Support\EditPermissions;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class DocumentatorController extends Controller
{
    public function __construct(
        private R2MediaService $r2,
        private PdfDocumentService $pdf,
        private ProjectWorkflowService $workflow
    ) {}

    /**
     * GET /api/documentator/projects
     * Active Documentator queue strictly queries current_stage = 'documentation' unless filtered otherwise.
     */
    public function indexProjects(Request $request)
    {
        $user = $request->user();
        $tab = $request->input('tab', 'active');

        $query = Project::select([
            'id', 'project_code', 'lead_id', 'documentator_id', 'installer_id',
            'current_stage', 'active_team', 'status', 'installation_completed_at',
            'installer_checklist_verified_at', 'installer_checklist_verified_by',
            'installer_checklist_items_json', 'wiring_video_r2_url', 'wiring_video_lat',
            'wiring_video_lng', 'wiring_video_captured_at', 'wiring_video_watermark_text', 'created_at', 'updated_at',
        ])->with([
            'lead:id,reference_no,consumer_name,phone,ca_number,email,address,pincode,state,capacity_kw,panel_capacity_wp,connection_type,payment_mode',
            'lead.latestSiteVisit:site_visits.id,site_visits.lead_id,site_visits.executive_selfie_r2_url,site_visits.location_map_url,site_visits.stamped_at,site_visits.visited_at',
            'quotations:id,lead_id,project_id,quote_number,capacity_kw,net_payable,pdf_r2_url',
            'siteAssessmentForm:id,lead_id,project_id,ca_number,dev_done_by_sign_url,assessment_pdf_r2_url,location_map_url,stamped_at',
            'kycDocuments:id,lead_id,project_id,aadhaar_front_r2_url,aadhaar_back_r2_url,pan_front_r2_url,cancelled_cheque_image_r2_url,electricity_bill_pdf_r2_url,vendor_customer_agreement_pdf_r2_url,installation_site_image_r2_url,consumer_signature_image_r2_url,state_subsidy_security_cheque_r2_url,central_subsidy_security_cheque_r2_url,documentator_compiled_pdf_r2_url,notary_document_pdf_r2_url,latitude,longitude,location_map_url,stamped_at,artifact_locations_json',
            'discrepancies:id,lead_id,project_id,mismatched_fields,telesales_data_json,onsite_data_json,discrepancy_pdf_r2_url',
            'equipmentSerials:id,project_id,equipment_type,serial_number,panel_capacity_wp,make_and_type,quantity_used,equipment_photo_r2_url,latitude,longitude,location_map_url,stamped_at,scanned_at',
            'installerProofs:id,project_id,proof_code,photo_r2_url,latitude,longitude,location_map_url,stamped_at,captured_at',
            'installer:id,custom_id,name',
            'documentator:id,custom_id,name',
        ])->latest();

        if (!$user->isAdmin()) {
            if ($user->isSupervisor() && $user->sub_role === 'documentator') {
                $query->where(function ($q) use ($user) {
                    $q->where('documentator_id', $user->id)
                        ->orWhereIn('current_stage', [
                            'documentation',
                            'subsidy_processing',
                            'subsidy_collection',
                            'closed',
                        ]);
                });
            } else {
                $query->where('documentator_id', $user->id);
            }
        }

        if ($request->filled('current_stage')) {
            $query->where('current_stage', $request->current_stage);
        } elseif ($tab === 'all') {
            $query->whereIn('current_stage', [
                'documentation',
                'subsidy_processing',
                'subsidy_collection',
            ]);
        } else {
            $query->where('current_stage', 'documentation');
        }

        if ($request->filled('status')) {
            $statusVal = trim((string) $request->input('status'));
            if ($statusVal === 'pdf_ready') {
                $query->whereHas('kycDocuments', fn ($kq) => $kq
                    ->whereNotNull('documentator_compiled_pdf_r2_url')
                    ->where('documentator_compiled_pdf_r2_url', '!=', ''));
            } elseif ($statusVal === 'pdf_pending') {
                $query->whereDoesntHave('kycDocuments', fn ($kq) => $kq
                    ->whereNotNull('documentator_compiled_pdf_r2_url')
                    ->where('documentator_compiled_pdf_r2_url', '!=', ''));
            } elseif (in_array($statusVal, Project::STAGES, true)) {
                $query->where('current_stage', $statusVal);
            } elseif (in_array($statusVal, Project::STATUSES, true)) {
                $query->where('status', $statusVal);
            }
        }

        $query->filterByQueueParams($request);

        $projects = $query->paginate($this->resolvePerPage($request))->withQueryString();
        $projects->getCollection()->transform(fn (Project $p) => (new DocumentatorProjectResource($p))->toArray($request));

        return $this->apiSuccess([
            'projects' => $projects,
        ], 'Documentator projects fetched.');
    }

    /**
     * GET /api/documentator/projects/{id}
     * Returns DocumentatorProjectResource with downloadable URLs for Panel Serials, Inverter Serial,
     * Earthing Pit Connection Photos, Both Security Cheque Images, Discrepancy PDF, and Sales Executive files.
     */
    public function showProject(Request $request, int $id)
    {
        $project = Project::with([
            'lead.latestSiteVisit',
            'quotations',
            'siteAssessmentForm',
            'kycDocuments',
            'discrepancies',
            'equipmentSerials',
            'installerProofs',
            'installer:id,custom_id,name',
            'documentator:id,custom_id,name',
            'installerChecklistVerifier:id,custom_id,name',
        ])->findOrFail($id);

        $this->authorizeDocumentator($request->user(), $project);
        $this->hydrateLeadFallbackRelations($project);

        AuditLogService::recordKycAccess(
            $request->user(),
            $project->id,
            $project->kycDocuments?->id,
            'documentator.projects.show',
            ['project_code' => $project->project_code]
        );

        return $this->apiSuccess([
            'project' => (new DocumentatorProjectResource($project))->toArray($request),
            'edit_permissions' => EditPermissions::forProject($request->user(), $project),
        ], 'Documentator project details fetched.');
    }

    public function show(Request $request, int $id)
    {
        return $this->showProject($request, $id);
    }

    /**
     * POST /api/documentator/projects/{id}/upload-pdf
     * Dedicated compliance PDF upload & save step (unlocks "Submit & Forward to Subsidy Team" button).
     */
    public function uploadPdf(Request $request, int $id)
    {
        $project = Project::with('lead')->findOrFail($id);
        $this->authorizeDocumentator($request->user(), $project);

        $validated = $request->validate([
            'documentator_compiled_pdf' => 'required_without:compiled_pdf|file|mimes:pdf|max:25600',
            'compiled_pdf' => 'required_without:documentator_compiled_pdf|file|mimes:pdf|max:25600',
            'notary_pdf' => 'nullable|file|mimes:pdf,jpeg,jpg,png|max:25600',
            'notary_document_pdf' => 'nullable|file|mimes:pdf,jpeg,jpg,png|max:25600',
            'remarks' => 'nullable|string|max:1000',
        ]);

        $compiledFile = $request->file('documentator_compiled_pdf') ?? $request->file('compiled_pdf');
        $cleanFilename = DocumentFilenameHelper::compliancePacket($project->project_code, $project->lead?->consumer_name);
        $exactPath = "projects/{$project->id}/documents/compiled/" . Str::random(8) . "/{$cleanFilename}";

        $compiledStored = $this->r2->uploadRawFile($compiledFile, "projects/{$project->id}/documents/compiled", $exactPath, $cleanFilename);

        $notaryFile = $request->file('notary_document_pdf') ?? $request->file('notary_pdf');
        $notaryStored = null;
        if ($notaryFile) {
            $notaryFilename = DocumentFilenameHelper::notaryDocument(
                $project->project_code,
                $project->lead?->consumer_name,
                $notaryFile->getClientOriginalExtension() ?: 'pdf'
            );
            $notaryStored = $this->r2->uploadPhotoOrPdf($notaryFile, "projects/{$project->id}/documents/notary", null, null, null, $project->lead, null, $notaryFilename);
        }
        $notaryPath = $notaryStored['path'] ?? null;

        try {
            $kyc = DB::transaction(function () use ($project, $compiledStored, $notaryPath, $validated, $request) {
                $locked = Project::where('id', $project->id)->lockForUpdate()->firstOrFail();

                $kyc = ProjectKycDocument::firstOrCreate(
                    ['lead_id' => $locked->lead_id],
                    ['project_id' => $locked->id, 'uploaded_by_user_id' => $request->user()->id]
                );

                $kycUpdate = [
                    'project_id' => $kyc->project_id ?? $locked->id,
                    'documentator_compiled_pdf_r2_url' => $compiledStored['path'],
                ];
                if ($notaryPath !== null) {
                    $kycUpdate['notary_document_pdf_r2_url'] = $notaryPath;
                }
                $kyc->update($kycUpdate);

                if (!$locked->documentator_id && $request->user()->sub_role === 'documentator' && !$request->user()->isSupervisor()) {
                    $locked->update(['documentator_id' => $request->user()->id]);
                }

                ProjectUpdate::create([
                    'project_id' => $locked->id,
                    'user_id' => $request->user()->id,
                    'update_text' => 'Documentator uploaded compliance PDF' . (!empty($validated['remarks']) ? (': ' . $validated['remarks']) : '.'),
                    'update_type' => 'documentator_pdf_uploaded',
                ]);

                AuditLogService::record($request->user(), 'UPLOADED_DOCUMENTATOR_PDF', 'project_kyc_documents', $kyc->id, [
                    'project_id' => $locked->id,
                    'compiled_pdf_r2_key' => $compiledStored['path'],
                    'notary_pdf_r2_key' => $notaryPath,
                ]);

                return $kyc->fresh();
            });
        } catch (\Throwable $e) {
            $this->r2->delete($compiledStored['path']);
            if ($notaryStored) {
                $this->r2->delete($notaryStored['path']);
            }
            throw $e;
        }

        $freshProject = Project::with([
            'lead.latestSiteVisit',
            'quotations',
            'siteAssessmentForm',
            'kycDocuments',
            'discrepancies',
            'equipmentSerials',
            'installerProofs',
            'installer:id,custom_id,name',
            'documentator:id,custom_id,name',
            'installerChecklistVerifier:id,custom_id,name',
        ])->findOrFail($project->id);
        $this->hydrateLeadFallbackRelations($freshProject);

        return $this->apiSuccess([
            'documentator_compiled_pdf_r2_url' => $this->r2->getSignedUrl($kyc->documentator_compiled_pdf_r2_url),
            'documentator_compiled_pdf_filename' => $cleanFilename,
            'documentator_compiled_pdf_size_kb' => $compiledStored['size_kb'] ?? null,
            'download_filename' => $cleanFilename,
            'compiled_download_url' => $this->r2->signedDownloadUrl('documentator_compiled', $kyc->id),
            'notary_document_pdf_r2_url' => $this->r2->getSignedUrl($kyc->notary_document_pdf_r2_url),
            'project' => (new DocumentatorProjectResource($freshProject))->toArray($request),
        ], 'Compliance PDF uploaded & saved. You may now Submit & Forward to Subsidy Team.');
    }

    /**
     * POST /api/documentator/projects/{id}/forward-to-subsidy
     * Strict PDF gate: forwards project from documentation to subsidy_processing/subsidy_team inside DB::transaction().
     */
    public function forwardToSubsidy(Request $request, int $id)
    {
        $project = Project::findOrFail($id);
        $this->authorizeDocumentator($request->user(), $project);

        $validated = $request->validate([
            'remarks' => 'nullable|string|max:1000',
        ]);

        $result = DB::transaction(function () use ($project, $validated, $request) {
            /** @var Project $locked */
            $locked = Project::with(['lead', 'kycDocuments'])
                ->where('id', $project->id)
                ->lockForUpdate()
                ->firstOrFail();

            if ($locked->current_stage !== 'documentation') {
                return [
                    'error' => true,
                    'message' => "Project {$locked->project_code} is already in '{$locked->current_stage}' stage.",
                    'data' => [
                        'current_stage' => $locked->current_stage,
                        'active_team' => $locked->active_team,
                    ],
                ];
            }

            $kyc = $locked->kycDocuments ?? ProjectKycDocument::where('lead_id', $locked->lead_id)->lockForUpdate()->first();
            $compiledUrl = $kyc?->documentator_compiled_pdf_r2_url;

            if (empty($compiledUrl)) {
                return [
                    'error' => true,
                    'message' => 'Upload and save the compliance PDF before forwarding to Subsidy Team.',
                    'data' => [
                        'documentator_compiled_pdf_r2_url' => null,
                    ],
                ];
            }

            $updated = $this->workflow->forwardToSubsidyTeam(
                $locked,
                $request->user(),
                $compiledUrl,
                $kyc?->notary_document_pdf_r2_url,
                null
            );

            return [
                'error' => false,
                'project' => $updated,
                'compiled_url' => $compiledUrl,
            ];
        });

        if ($result['error']) {
            return $this->apiError($result['message'], 422, $result['data']);
        }

        Cache::forget('ztrack:admin:overview:v1');

        /** @var Project $updated */
        $updated = $result['project'];

        return $this->apiSuccess([
            'documentator_compiled_pdf_r2_url' => $this->r2->getSignedUrl($result['compiled_url']),
            'project' => (new ProjectResource($updated))->toArray($request),
            'current_stage' => $updated->current_stage,
            'active_team' => $updated->active_team,
        ], "Project {$updated->project_code} forwarded to Subsidy Team.");
    }

    /**
     * POST /api/documentator/projects/{id}/submit-pdf
     * Uploads compiled compliance PDF (and optional notary PDF) to R2 and forwards project to Subsidy Team.
     */
    public function submitPdf(Request $request, int $id)
    {
        $project = Project::with('lead')->findOrFail($id);
        $this->authorizeDocumentator($request->user(), $project);

        $validated = $request->validate([
            'compiled_pdf' => 'nullable|file|mimes:pdf|max:25600',
            'documentator_compiled_pdf' => 'nullable|file|mimes:pdf|max:25600',
            'notary_pdf' => 'nullable|file|mimes:pdf,jpeg,jpg,png|max:25600',
            'notary_document_pdf' => 'nullable|file|mimes:pdf,jpeg,jpg,png|max:25600',
            'remarks' => 'nullable|string|max:1000',
        ]);

        $compiledFile = $request->file('documentator_compiled_pdf') ?? $request->file('compiled_pdf');
        $cleanFilename = DocumentFilenameHelper::compliancePacket($project->project_code, $project->lead?->consumer_name);
        if ($compiledFile) {
            $exactPath = "projects/{$project->id}/documents/compiled/" . Str::random(8) . "/{$cleanFilename}";
            $compiledStored = $this->r2->uploadRawFile($compiledFile, "projects/{$project->id}/documents/compiled", $exactPath, $cleanFilename);
        } else {
            $compiledStored = $this->pdf->generateDocumentatorCompiledPdf(
                $project,
                $request->user(),
                $validated['remarks'] ?? null
            );
        }

        $notaryFile = $request->file('notary_document_pdf') ?? $request->file('notary_pdf');
        $notaryPath = null;
        if ($notaryFile) {
            $notaryFilename = DocumentFilenameHelper::notaryDocument(
                $project->project_code,
                $project->lead?->consumer_name,
                $notaryFile->getClientOriginalExtension() ?: 'pdf'
            );
            $notaryPath = $this->r2->uploadPhotoOrPdf($notaryFile, "projects/{$project->id}/documents/notary", null, null, null, $project->lead, null, $notaryFilename)['path'];
        }

        $updated = $this->workflow->forwardToSubsidyTeam(
            $project,
            $request->user(),
            $compiledStored['path'],
            $notaryPath,
            null
        );

        Cache::forget('ztrack:admin:overview:v1');

        return $this->apiSuccess([
            'documentator_compiled_pdf_r2_url' => $this->r2->getSignedUrl($compiledStored['path']),
            'documentator_compiled_pdf_filename' => $compiledStored['filename'] ?? $cleanFilename,
            'download_filename' => $compiledStored['filename'] ?? $cleanFilename,
            'notary_document_pdf_r2_url' => $this->r2->getSignedUrl($notaryPath),
            'project' => (new ProjectResource($updated))->toArray($request),
        ], "Compliance PDF submitted to R2. Project {$updated->project_code} forwarded to Subsidy Team.");
    }

    private function authorizeDocumentator($user, Project $project): void
    {
        if ($user->isAdmin()) {
            return;
        }

        if ($user->isSupervisor() && $user->sub_role === 'documentator') {
            if (
                (int) $project->documentator_id === (int) $user->id
                || in_array($project->current_stage, ['documentation', 'subsidy_processing', 'subsidy_collection', 'closed'], true)
            ) {
                return;
            }
            abort(403, 'This project is not in your department stage or assigned to you.');
        }

        if (!$project->documentator_id || (int) $project->documentator_id !== (int) $user->id) {
            abort(403, 'This project is not assigned to you.');
        }
    }

    private function hydrateLeadFallbackRelations(Project $project): void
    {
        if (!$project->lead_id) {
            return;
        }
        if ($project->siteAssessmentForm === null) {
            $assessment = SiteAssessmentForm::where('lead_id', $project->lead_id)->first();
            if ($assessment) {
                $project->setRelation('siteAssessmentForm', $assessment);
            }
        }
        if ($project->kycDocuments === null) {
            $kyc = ProjectKycDocument::where('lead_id', $project->lead_id)->first();
            if ($kyc) {
                $project->setRelation('kycDocuments', $kyc);
            }
        }
        if ($project->discrepancies->isEmpty()) {
            $discrepancies = ConsumerDetailDiscrepancy::where('lead_id', $project->lead_id)->latest()->get();
            if ($discrepancies->isNotEmpty()) {
                $project->setRelation('discrepancies', $discrepancies);
            }
        }
        if ($project->quotations->isEmpty()) {
            $quotes = Quotation::where('lead_id', $project->lead_id)->latest()->get();
            if ($quotes->isNotEmpty()) {
                $project->setRelation('quotations', $quotes);
            }
        }
    }
}
