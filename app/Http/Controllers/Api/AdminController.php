<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Resources\LeadResource;
use App\Http\Resources\ProjectResource;
use App\Models\EmployeeProfile;
use App\Models\InventoryItem;
use App\Models\InventoryTransaction;
use App\Models\Lead;
use App\Models\Project;
use App\Models\ProjectEquipmentSerial;
use App\Models\ProjectInstallerProof;
use App\Models\ProjectKycDocument;
use App\Models\ProjectSubsidyAndCollection;
use App\Models\ProjectUpdate;
use App\Models\Quotation;
use App\Models\User;
use App\Services\AuditLogService;
use App\Services\FcmNotificationService;
use App\Services\R2MediaService;
use App\Support\DocumentFilenameHelper;
use App\Support\EditPermissions;
use App\Support\InventoryStockGuard;
use App\Support\SimpleXlsxWriter;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\URL;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Spatie\Permission\Models\Role;

class AdminController extends Controller
{
    private const SUPERVISOR_ELIGIBLE_SUB_ROLES = [
        'tele_sales',
        'sales_executive',
        'documentator',
        'subsidy_team',
        'collection_team',
    ];

    public function __construct(
        private R2MediaService $r2,
        private FcmNotificationService $fcm
    ) {}

    /**
     * Redis-cached Master Overview KPIs (60s TTL).
     */
    public function overview(Request $request)
    {
        $refresh = $request->boolean('refresh', false);
        $cacheKey = 'ztrack:admin:overview:v1';

        if ($refresh) {
            Cache::forget($cacheKey);
        }

        $kpis = Cache::remember($cacheKey, 60, function () {
            $todayStart = now()->startOfDay()->toDateTimeString();
            $todayEnd = now()->endOfDay()->toDateTimeString();

            $byStage = Project::select('current_stage', DB::raw('COUNT(*) as count'))
                ->groupBy('current_stage')
                ->pluck('count', 'current_stage');

            $leadByStage = Lead::select('current_stage', DB::raw('COUNT(*) as count'))
                ->groupBy('current_stage')
                ->pluck('count', 'current_stage');

            $subAgg = ProjectSubsidyAndCollection::selectRaw("
                SUM(CASE WHEN central_subsidy_status = 'received' THEN 1 ELSE 0 END) as central_received_count,
                SUM(CASE WHEN central_subsidy_status IN ('disbursed', 'subsidy_disbursed', 'subsidy_reimbursed') THEN 1 ELSE 0 END) as central_disbursed_count,
                SUM(CASE WHEN central_subsidy_status = 'in_progress' THEN 1 ELSE 0 END) as central_in_progress_count,
                SUM(CASE WHEN central_subsidy_status = 'pending' THEN 1 ELSE 0 END) as central_pending_count,
                SUM(CASE WHEN central_subsidy_status = 'not_processed' THEN 1 ELSE 0 END) as central_not_processed_count,
                COALESCE(SUM(central_expected_amount), 0) as central_expected_amount,
                COALESCE(SUM(central_received_amount), 0) as central_received_amount,
                COALESCE(SUM(central_pending_amount), 0) as central_pending_amount,
                SUM(CASE WHEN state_subsidy_status = 'received' THEN 1 ELSE 0 END) as state_received_count,
                SUM(CASE WHEN state_subsidy_status IN ('disbursed', 'subsidy_disbursed', 'subsidy_reimbursed') THEN 1 ELSE 0 END) as state_disbursed_count,
                SUM(CASE WHEN state_subsidy_status = 'in_progress' THEN 1 ELSE 0 END) as state_in_progress_count,
                SUM(CASE WHEN state_subsidy_status = 'pending' THEN 1 ELSE 0 END) as state_pending_count,
                SUM(CASE WHEN state_subsidy_status = 'not_processed' THEN 1 ELSE 0 END) as state_not_processed_count,
                COALESCE(SUM(state_expected_amount), 0) as state_expected_amount,
                COALESCE(SUM(state_received_amount), 0) as state_received_amount,
                COALESCE(SUM(state_pending_amount), 0) as state_pending_amount
            ")->first();

            $centralTotals = [
                'received_count' => (int) ($subAgg->central_received_count ?? 0),
                'disbursed_count' => (int) ($subAgg->central_disbursed_count ?? 0),
                'in_progress_count' => (int) ($subAgg->central_in_progress_count ?? 0),
                'pending_count' => (int) ($subAgg->central_pending_count ?? 0),
                'not_processed_count' => (int) ($subAgg->central_not_processed_count ?? 0),
                'expected_amount' => round((float) ($subAgg->central_expected_amount ?? 0), 2),
                'received_amount' => round((float) ($subAgg->central_received_amount ?? 0), 2),
                'pending_amount' => round((float) ($subAgg->central_pending_amount ?? 0), 2),
            ];

            $stateTotals = [
                'received_count' => (int) ($subAgg->state_received_count ?? 0),
                'disbursed_count' => (int) ($subAgg->state_disbursed_count ?? 0),
                'in_progress_count' => (int) ($subAgg->state_in_progress_count ?? 0),
                'pending_count' => (int) ($subAgg->state_pending_count ?? 0),
                'not_processed_count' => (int) ($subAgg->state_not_processed_count ?? 0),
                'expected_amount' => round((float) ($subAgg->state_expected_amount ?? 0), 2),
                'received_amount' => round((float) ($subAgg->state_received_amount ?? 0), 2),
                'pending_amount' => round((float) ($subAgg->state_pending_amount ?? 0), 2),
            ];

            $invAgg = InventoryItem::selectRaw('
                COUNT(*) as total_skus,
                COALESCE(SUM(available_quantity), 0) as total_units_available,
                SUM(CASE WHEN available_quantity <= low_stock_threshold THEN 1 ELSE 0 END) as low_stock_count
            ')->first();

            $empBySubRole = User::active()
                ->where('role', 'employee')
                ->select('sub_role', DB::raw('COUNT(*) as count'))
                ->groupBy('sub_role')
                ->pluck('count', 'sub_role');

            $projAgg = Project::selectRaw("
                COUNT(*) as total,
                SUM(CASE WHEN status = 'upcoming' THEN 1 ELSE 0 END) as upcoming,
                SUM(CASE WHEN status = 'undergoing' THEN 1 ELSE 0 END) as undergoing,
                SUM(CASE WHEN status = 'completed' THEN 1 ELSE 0 END) as completed,
                COALESCE(SUM(total_value), 0) as total_pipeline_value
            ")->first();

            $totalCapacityKw = round((float) Project::join('leads', 'projects.lead_id', '=', 'leads.id')
                ->whereNull('leads.deleted_at')
                ->sum('leads.capacity_kw'), 2);

            $leadAgg = Lead::selectRaw("
                COUNT(*) as total,
                SUM(CASE WHEN payment_mode = 'post_connection' THEN 1 ELSE 0 END) as post_connection_count,
                SUM(CASE WHEN payment_mode = 'pre_payment' THEN 1 ELSE 0 END) as pre_payment_count,
                SUM(CASE WHEN created_at BETWEEN ? AND ? THEN 1 ELSE 0 END) as today_inquiries,
                SUM(CASE WHEN sales_executive_id IS NOT NULL THEN 1 ELSE 0 END) as total_visits_assigned
            ", [$todayStart, $todayEnd])->first();

            return [
                'generated_at' => now()->toIso8601String(),
                'cache_ttl_seconds' => 60,
                'inventory' => [
                    'total_skus' => (int) ($invAgg->total_skus ?? 0),
                    'total_units_available' => (int) ($invAgg->total_units_available ?? 0),
                    'low_stock_count' => (int) ($invAgg->low_stock_count ?? 0),
                    'low_stock_items' => InventoryItem::lowStock()->get(['id', 'sku', 'item_name', 'available_quantity', 'low_stock_threshold']),
                ],
                'employees' => [
                    'total_active' => (int) $empBySubRole->sum(),
                    'by_sub_role' => $empBySubRole,
                    'total_visits_assigned' => (int) ($leadAgg->total_visits_assigned ?? 0),
                ],
                'projects' => [
                    'total' => (int) ($projAgg->total ?? 0),
                    'upcoming' => (int) ($projAgg->upcoming ?? 0),
                    'undergoing' => (int) ($projAgg->undergoing ?? 0),
                    'completed' => (int) ($projAgg->completed ?? 0),
                    'by_stage' => $byStage,
                    'total_capacity_kw' => $totalCapacityKw,
                    'total_pipeline_value' => round((float) ($projAgg->total_pipeline_value ?? 0), 2),
                ],
                'leads' => [
                    'total' => (int) ($leadAgg->total ?? 0),
                    'by_stage' => $leadByStage,
                    'post_connection_count' => (int) ($leadAgg->post_connection_count ?? 0),
                    'pre_payment_count' => (int) ($leadAgg->pre_payment_count ?? 0),
                    'today_inquiries' => (int) ($leadAgg->today_inquiries ?? 0),
                ],
                'subsidies' => [
                    'received' => $centralTotals['received_count'] + $stateTotals['received_count'],
                    'pending' => $centralTotals['pending_count'] + $stateTotals['pending_count'],
                    'not_processed' => $centralTotals['not_processed_count'] + $stateTotals['not_processed_count'],
                    'total_received_amount' => round($centralTotals['received_amount'] + $stateTotals['received_amount'], 2),
                    'total_pending_amount' => round($centralTotals['pending_amount'] + $stateTotals['pending_amount'], 2),
                    'central' => $centralTotals,
                    'state' => $stateTotals,
                ],
                'quotations_total' => Quotation::count(),
            ];
        });

        return $this->apiSuccess([
            'overview' => $kpis,
            'kpis' => $kpis,
            'sidebar_counts' => \App\Http\Controllers\Web\PortalController::sidebarCountsFor($request->user()),
        ], 'Admin overview KPIs fetched.');
    }

    /**
     * List projects across all stages with filters.
     */
    public function projects(Request $request)
    {
        $query = Project::select([
            'id', 'project_code', 'lead_id', 'approved_quote_id',
            'tele_sales_id', 'sales_executive_id', 'manager_id', 'installer_id',
            'documentator_id', 'subsidy_team_id', 'collection_team_id',
            'current_stage', 'active_team', 'status', 'total_value',
            'estimated_completion', 'installer_checklist_verified_at',
            'installer_checklist_verified_by', 'installer_checklist_items_json',
            'wiring_video_r2_url', 'wiring_video_lat', 'wiring_video_lng', 'wiring_video_captured_at',
            'created_at', 'updated_at',
        ])->with([
            'lead:id,reference_no,consumer_name,phone,ca_number,pincode,whatsapp_location_link,capacity_kw,payment_mode,current_stage,active_team',
            'siteAssessmentForm:id,lead_id,project_id,ca_number',
            'approvedQuote:id,quote_number,capacity_kw,base_amount,gst_amount,net_payable,pdf_r2_url',
            'teleSales:id,custom_id,name',
            'salesExecutive:id,custom_id,name',
            'manager:id,custom_id,name',
            'installer:id,custom_id,name',
            'installerChecklistVerifier:id,custom_id,name',
            'documentator:id,custom_id,name',
            'subsidyTeam:id,custom_id,name',
            'collectionTeam:id,custom_id,name',
            'subsidyAndCollection:id,project_id,central_subsidy_status,state_subsidy_status,central_expected_amount,central_disbursed_amount,central_received_amount,central_pending_amount,state_expected_amount,state_disbursed_amount,state_received_amount,state_pending_amount',
        ])->latest();

        $bucket = $request->input('bucket');
        if ($bucket === 'upcoming') {
            $query->upcoming();
        } elseif ($bucket === 'undergoing') {
            $query->undergoing();
        } elseif ($bucket === 'completed') {
            $query->completed();
        }

        if ($request->filled('status')) {
            $query->where('status', $request->status);
        }
        if ($request->filled('current_stage')) {
            $query->where('current_stage', $request->current_stage);
        }
        if ($request->filled('active_team')) {
            $query->where('active_team', $request->active_team);
        }
        if ($request->filled('pincode')) {
            $query->whereHas('lead', fn ($q) => $q->where('pincode', $request->pincode));
        }
        if ($request->filled('payment_mode')) {
            $query->whereHas('lead', fn ($q) => $q->where('payment_mode', $request->payment_mode));
        }
        if ($request->filled('search')) {
            $term = '%' . trim($request->search) . '%';
            $query->where(function ($q) use ($term) {
                $q->where('project_code', 'like', $term)
                    ->orWhereHas('lead', function ($lq) use ($term) {
                        $lq->where('consumer_name', 'like', $term)
                            ->orWhere('phone', 'like', $term)
                            ->orWhere('ca_number', 'like', $term)
                            ->orWhere('reference_no', 'like', $term);
                    })
                    ->orWhereHas('siteAssessmentForm', fn ($sq) => $sq->where('ca_number', 'like', $term))
                    ->orWhereHas('equipmentSerials', fn ($eq) => $eq->where('serial_number', 'like', $term));
            });
        }

        $projects = $query->paginate($this->resolvePerPage($request))->withQueryString();
        $projects->getCollection()->transform(fn (Project $project) => (new ProjectResource($project))->toArray($request));

        return $this->apiSuccess([
            'projects' => $projects,
        ], 'Projects fetched.');
    }

    /**
     * Full project details: active stage/team badge, all R2 images, all PDFs, barcode serials, and subsidy ledger.
     */
    public function showProject(Request $request, int $id)
    {
        $project = Project::with([
            'lead.siteVisits',
            'lead.quotations',
            'approvedQuote',
            'teleSales:id,custom_id,name,phone',
            'salesExecutive:id,custom_id,name,phone',
            'manager:id,custom_id,name,phone',
            'installer:id,custom_id,name,phone',
            'installerChecklistVerifier:id,custom_id,name',
            'documentator:id,custom_id,name,phone',
            'subsidyTeam:id,custom_id,name,phone',
            'collectionTeam:id,custom_id,name,phone',
            'siteAssessmentForm',
            'kycDocuments',
            'discrepancies',
            'equipmentSerials.inventoryItem:id,sku,item_name,category,panel_capacity_wp,make_model,unit',
            'installerProofs',
            'subsidyAndCollection',
            'updates.user:id,custom_id,name,role,sub_role',
        ])->findOrFail($id);

        $uploadedByCode = $project->installerProofs->keyBy('proof_code');
        $proofChecklist = collect(ProjectInstallerProof::PROOF_DEFINITIONS)->map(function ($labels, $code) use ($uploadedByCode) {
            $record = $uploadedByCode->get($code);
            $proofArr = $record ? $this->r2->signPayloadColumns($record->toArray(), ['photo_r2_url']) : null;
            return [
                'proof_code' => $code,
                'label_en' => $labels['en'],
                'label_hi' => $labels['hi'],
                'uploaded' => $record !== null,
                'proof' => $proofArr,
            ];
        })->values();

        $kyc = $project->kycDocuments;
        $artifactLocs = is_array($kyc?->artifact_locations_json) ? $kyc->artifact_locations_json : [];
        $legacyStateCheque = $uploadedByCode->get('state_subsidy_security_cheque');
        $legacyCentralCheque = $uploadedByCode->get('central_subsidy_security_cheque');

        $buildSecurityCheque = function (?string $kycRawUrl, string $mediaType, $legacyProof, string $code) use ($kyc, $artifactLocs, $project): ?array {
            if (!empty($kycRawUrl) && $kyc) {
                $loc = is_array($artifactLocs[$code] ?? null) ? $artifactLocs[$code] : [];
                $isClean = R2MediaService::isCleanDocumentSlot($code) || (($loc['geotagged'] ?? null) === false);
                $url = $this->r2->getSignedUrl($kycRawUrl);
                return [
                    'id' => $kyc->id,
                    'source' => 'sales_executive_kyc',
                    'proof_code' => $code,
                    'photo_r2_url' => $url,
                    'url' => $url,
                    'location_map_url' => $isClean ? null : ($loc['location_map_url'] ?? $kyc->location_map_url),
                    'stamped_at' => $isClean ? null : ($loc['stamped_at'] ?? optional($kyc->stamped_at)->toIso8601String()),
                    'download_url' => $this->r2->signedDownloadUrl($mediaType, $kyc->id),
                    'download_filename' => DocumentFilenameHelper::forMediaType($mediaType, $kyc, $kycRawUrl),
                ];
            }
            if (!$legacyProof) {
                return null;
            }
            $url = $this->r2->getSignedUrl((string) $legacyProof->photo_r2_url);
            return [
                'id' => $legacyProof->id,
                'source' => 'legacy_installer_proof',
                'proof_code' => $code,
                'photo_r2_url' => $url,
                'url' => $url,
                'location_map_url' => $legacyProof->location_map_url,
                'stamped_at' => optional($legacyProof->stamped_at)->toIso8601String(),
                'download_url' => $this->r2->signedDownloadUrl('proof', $legacyProof->id),
                'download_filename' => DocumentFilenameHelper::installerProof($code, $project->project_code),
            ];
        };

        $signedInstallerProofs = $project->installerProofs
            ->map(fn ($p) => $this->r2->signPayloadColumns($p->toArray(), ['photo_r2_url']))
            ->values();
        $signedEquipmentSerials = $project->equipmentSerials
            ->map(fn ($s) => $this->r2->signPayloadColumns($s->toArray(), ['equipment_photo_r2_url']))
            ->values();

        if ($kyc || $legacyStateCheque || $legacyCentralCheque) {
            AuditLogService::recordKycAccess(
                $request->user(),
                $project->id,
                $kyc?->id,
                'admin.projects.show',
                ['project_code' => $project->project_code]
            );
        }

        return $this->apiSuccess([
            'project' => (new ProjectResource($project))->toArray($request),
            'stage_badge' => [
                'current_stage' => $project->current_stage,
                'active_team' => $project->active_team,
                'status' => $project->status,
                'proof_progress_percent' => $project->proofProgressPercent(),
                'missing_proofs_count' => count($project->missingProofCodes()),
            ],
            'media_summary' => [
                'site_assessment_form_id' => $project->siteAssessmentForm?->id,
                'site_assessment_pdf_r2_url' => $this->r2->getSignedUrl($project->siteAssessmentForm?->assessment_pdf_r2_url),
                'site_assessment_download_url' => $project->siteAssessmentForm?->assessment_pdf_r2_url
                    ? $this->r2->signedDownloadUrl('site_assessment', $project->siteAssessmentForm->id)
                    : null,
                'site_assessment_filename' => $project->siteAssessmentForm?->assessment_pdf_r2_url
                    ? DocumentFilenameHelper::siteAssessment($project->lead?->reference_no, $project->lead?->consumer_name)
                    : null,
                'discrepancy_pdfs' => $project->discrepancies
                    ->pluck('discrepancy_pdf_r2_url')
                    ->filter()
                    ->map(fn ($u) => $this->r2->getSignedUrl((string) $u))
                    ->values(),
                'discrepancy_items' => $project->discrepancies
                    ->filter(fn ($d) => !empty($d->discrepancy_pdf_r2_url))
                    ->map(fn ($d) => [
                        'id' => $d->id,
                        'url' => $this->r2->getSignedUrl((string) $d->discrepancy_pdf_r2_url),
                        'download_url' => $this->r2->signedDownloadUrl('discrepancy', $d->id),
                        'download_filename' => DocumentFilenameHelper::consumerDiscrepancy(
                            $project->lead?->reference_no,
                            $project->lead?->consumer_name
                        ),
                    ])->values(),
                'executive_selfie_visit_id' => $project->lead?->siteVisits?->last()?->id,
                'executive_selfie_r2_url' => $this->r2->getSignedUrl($project->lead?->siteVisits?->last()?->executive_selfie_r2_url),
                'executive_selfie_map_url' => $project->lead?->siteVisits?->last()?->location_map_url,
                'kyc_documents' => $kyc
                    ? $this->r2->signPayloadColumns($kyc->toArray(), R2MediaService::KYC_URL_COLUMNS)
                    : null,
                'security_cheques' => [
                    'state_subsidy_security_cheque' => $buildSecurityCheque(
                        $kyc?->state_subsidy_security_cheque_r2_url,
                        'kyc_state_security_cheque',
                        $legacyStateCheque,
                        'state_subsidy_security_cheque'
                    ),
                    'central_subsidy_security_cheque' => $buildSecurityCheque(
                        $kyc?->central_subsidy_security_cheque_r2_url,
                        'kyc_central_security_cheque',
                        $legacyCentralCheque,
                        'central_subsidy_security_cheque'
                    ),
                ],
                'installer_proofs' => $signedInstallerProofs,
                'proof_checklist' => $proofChecklist,
                'equipment_serials' => $signedEquipmentSerials,
                'wiring_video_r2_url' => $project->wiring_video_r2_url ? $this->r2->getSignedUrl((string) $project->wiring_video_r2_url) : null,
                'wiring_video_download_url' => $project->wiring_video_r2_url ? $this->r2->signedDownloadUrl('wiring_video', $project->id) : null,
                'wiring_video_download_filename' => $project->wiring_video_r2_url
                    ? DocumentFilenameHelper::labeledDocument(
                        'Wiring_Video',
                        $project->project_code,
                        DocumentFilenameHelper::normalizeExtension($project->wiring_video_r2_url, 'mp4')
                    )
                    : null,
                'wiring_video_lat' => $project->wiring_video_lat !== null ? (float) $project->wiring_video_lat : null,
                'wiring_video_lng' => $project->wiring_video_lng !== null ? (float) $project->wiring_video_lng : null,
                'wiring_video_location_map_url' => $this->r2->buildGoogleMapsUrl(
                    $project->wiring_video_lat !== null ? (float) $project->wiring_video_lat : null,
                    $project->wiring_video_lng !== null ? (float) $project->wiring_video_lng : null
                ),
                'wiring_video_captured_at' => optional($project->wiring_video_captured_at)->toIso8601String(),
                'wiring_video_watermark_text' => $project->wiring_video_watermark_text,
            ],
            'edit_permissions' => EditPermissions::forProject($request->user(), $project),
        ], 'Project details fetched.');
    }

    /**
     * Edit any project detail, stage, or subsidy financial figures.
     */
    public function updateProject(Request $request, int $id)
    {
        $project = Project::with(['lead', 'siteAssessmentForm', 'subsidyAndCollection'])->findOrFail($id);

        $validated = $request->validate([
            'current_stage' => 'sometimes|in:lead,follow_up,visit_assigned,manager_review,installers_onsite,documentation,subsidy_processing,subsidy_collection,closed',
            'active_team' => 'sometimes|in:tele_sales,sales_executive,manager,installer,documentator,subsidy_team,collection_team,none',
            'status' => 'sometimes|in:upcoming,undergoing,completed',
            'total_value' => 'sometimes|numeric|min:0',
            'estimated_completion' => 'nullable|date',
            'custom_fields_json' => 'nullable|array',
            // Lead baseline fields editable by Admin/Super Admin
            'consumer_name' => 'sometimes|string|max:255',
            'phone' => 'sometimes|string|regex:/^[0-9]{10,15}$/',
            'ca_number' => 'sometimes|nullable|string|max:60',
            'address' => 'sometimes|string|max:1000',
            'pincode' => 'sometimes|string|regex:/^[0-9]{6}$/',
            'capacity_kw' => 'sometimes|numeric|min:0.5|max:1000',
            // Subsidy financials
            'central_app_no' => 'nullable|string|max:100',
            'central_subsidy_status' => 'sometimes|in:not_processed,pending,in_progress,disbursed,subsidy_disbursed,subsidy_reimbursed,received',
            'central_portal_stage' => 'nullable|string|max:60',
            'central_expected_amount' => 'sometimes|numeric|min:0',
            'central_received_amount' => 'sometimes|numeric|min:0',
            'state_app_no' => 'nullable|string|max:100',
            'state_subsidy_status' => 'sometimes|in:not_processed,pending,in_progress,disbursed,subsidy_disbursed,subsidy_reimbursed,received',
            'state_portal_stage' => 'nullable|string|max:60',
            'state_expected_amount' => 'sometimes|numeric|min:0',
            'state_received_amount' => 'sometimes|numeric|min:0',
            'collection_remarks' => 'nullable|string|max:1000',
        ]);

        $updated = DB::transaction(function () use ($project, $validated, $request) {
            $locked = Project::with(['lead', 'subsidyAndCollection'])->where('id', $project->id)->lockForUpdate()->firstOrFail();
            $before = $locked->toArray();

            $projectFields = array_intersect_key($validated, array_flip([
                'current_stage',
                'active_team',
                'status',
                'total_value',
                'estimated_completion',
                'custom_fields_json',
            ]));

            if (!empty($projectFields)) {
                $locked->update($projectFields);
            }

            $leadFields = array_intersect_key($validated, array_flip([
                'consumer_name',
                'phone',
                'ca_number',
                'address',
                'pincode',
                'capacity_kw',
                'current_stage',
                'active_team',
            ]));

            if (array_key_exists('ca_number', $leadFields)) {
                $trimmedCa = trim((string) ($leadFields['ca_number'] ?? ''));
                $leadFields['ca_number'] = $trimmedCa !== '' ? $trimmedCa : null;
            }

            if (!empty($leadFields) && $locked->lead) {
                $locked->lead->update($leadFields);
            }

            if (array_key_exists('ca_number', $leadFields) && $locked->siteAssessmentForm) {
                $locked->siteAssessmentForm->update(['ca_number' => $leadFields['ca_number']]);
            }

            $subsidyFields = array_intersect_key($validated, array_flip([
                'central_app_no',
                'central_subsidy_status',
                'central_portal_stage',
                'central_expected_amount',
                'central_received_amount',
                'state_app_no',
                'state_subsidy_status',
                'state_portal_stage',
                'state_expected_amount',
                'state_received_amount',
                'collection_remarks',
            ]));

            if (!empty($subsidyFields)) {
                $subsidy = ProjectSubsidyAndCollection::firstOrCreate(['project_id' => $locked->id]);
                $subsidy->fill($subsidyFields);
                $subsidy->updated_by_user_id = $request->user()->id;
                $subsidy->saveQuietly(); // Admin direct edit shouldn't unexpectedly hijack stage if Admin specified stage
                // Still recompute pending amounts cleanly
                $subsidy->saveQuietly();
            }

            ProjectUpdate::create([
                'project_id' => $locked->id,
                'user_id' => $request->user()->id,
                'update_text' => 'Admin updated project record / subsidy financials.',
                'update_type' => 'admin_update',
                'from_status' => $before['current_stage'],
                'to_status' => $locked->current_stage,
            ]);

            AuditLogService::record($request->user(), 'EDITED_PROJECT', 'projects', $locked->id, [
                'before' => $before,
                'changes' => $validated,
            ]);

            return $locked->fresh(['lead', 'siteAssessmentForm', 'subsidyAndCollection']);
        });

        Cache::forget('ztrack:admin:overview:v1');

        return $this->apiSuccess([
            'project' => (new ProjectResource($updated))->toArray($request),
        ], 'Project updated successfully.');
    }

    /**
     * Assign, unassign (null), or change employee assignments on any project.
     */
    public function updateProjectAssignments(Request $request, int $id)
    {
        $project = Project::with('lead')->findOrFail($id);

        $validated = $request->validate([
            'tele_sales_id' => 'nullable|exists:users,id',
            'sales_executive_id' => 'nullable|exists:users,id',
            'manager_id' => 'nullable|exists:users,id',
            'installer_id' => 'nullable|exists:users,id',
            'documentator_id' => 'nullable|exists:users,id',
            'subsidy_team_id' => 'nullable|exists:users,id',
            'collection_team_id' => 'nullable|exists:users,id',
        ]);

        $assignmentFields = [
            'tele_sales_id',
            'sales_executive_id',
            'manager_id',
            'installer_id',
            'documentator_id',
            'subsidy_team_id',
            'collection_team_id',
        ];

        $updated = DB::transaction(function () use ($project, $request, $validated, $assignmentFields) {
            $locked = Project::with('lead')->where('id', $project->id)->lockForUpdate()->firstOrFail();
            $before = [];
            $changes = [];

            foreach ($assignmentFields as $field) {
                if ($request->exists($field)) {
                    $before[$field] = $locked->{$field};
                    $changes[$field] = $validated[$field] ?? null;
                }
            }

            if (!empty($changes)) {
                $locked->update($changes);

                if ($locked->lead) {
                    $leadSync = array_intersect_key($changes, array_flip(['tele_sales_id', 'sales_executive_id']));
                    if (!empty($leadSync)) {
                        $locked->lead->update($leadSync);
                    }
                }
            }

            ProjectUpdate::create([
                'project_id' => $locked->id,
                'user_id' => $request->user()->id,
                'update_text' => 'Admin updated project team assignments.',
                'update_type' => 'team_reassignment',
                'metadata' => ['before' => $before, 'after' => $changes],
            ]);

            AuditLogService::record($request->user(), 'REASSIGNED_PROJECT_EMPLOYEE', 'projects', $locked->id, [
                'before' => $before,
                'after' => $changes,
            ]);

            foreach ($changes as $field => $newUserId) {
                if ($newUserId && ($newUserId !== ($before[$field] ?? null)) && ($assignee = User::find($newUserId))) {
                    if ($field === 'sales_executive_id' && $locked->lead) {
                        $this->fcm->notifySalesExecutiveAssigned($assignee, $locked->lead);
                    } elseif ($field === 'installer_id') {
                        $this->fcm->notifyInstallerAssigned($assignee, $locked);
                    } elseif ($field === 'documentator_id') {
                        $this->fcm->notifyDocumentatorAssigned($assignee, $locked);
                    } else {
                        $this->fcm->notifyUser(
                            $assignee,
                            'Project Assigned to You',
                            "You have been assigned to Project {$locked->project_code} as " . str_replace('_id', '', $field) . '.',
                            ['project_id' => $locked->id, 'project_code' => $locked->project_code, 'type' => 'project_assignment']
                        );
                    }
                }
            }

            return $locked->fresh([
                'teleSales:id,custom_id,name',
                'salesExecutive:id,custom_id,name',
                'manager:id,custom_id,name',
                'installer:id,custom_id,name',
                'documentator:id,custom_id,name',
                'subsidyTeam:id,custom_id,name',
                'collectionTeam:id,custom_id,name',
            ]);
        });

        Cache::forget('ztrack:admin:overview:v1');

        return $this->apiSuccess([
            'project' => $updated,
        ], 'Project employee assignments updated.');
    }

    /**
     * Inventory Management + Resupply.
     */
    public function indexInventory(Request $request)
    {
        $query = InventoryItem::select([
            'id', 'sku', 'item_name', 'category', 'panel_capacity_wp',
            'make_model', 'unit', 'available_quantity', 'low_stock_threshold',
            'updated_by', 'created_at', 'updated_at',
        ])->with('updatedBy:id,custom_id,name')->orderBy('item_name');

        if ($request->filled('category')) {
            $query->where('category', $request->category);
        }
        if ($request->boolean('low_stock_only')) {
            $query->lowStock();
        }
        if ($request->filled('search')) {
            $term = '%' . trim($request->search) . '%';
            $query->where(function ($q) use ($term) {
                $q->where('sku', 'like', $term)
                    ->orWhere('item_name', 'like', $term)
                    ->orWhere('make_model', 'like', $term);
            });
        }

        return $this->apiSuccess([
            'low_stock_alerts' => InventoryItem::lowStock()->get(['id', 'sku', 'item_name', 'category', 'available_quantity', 'low_stock_threshold']),
            'inventory' => $query->paginate($this->resolvePerPage($request))->withQueryString(),
        ], 'Inventory fetched.');
    }

    public function storeInventory(Request $request)
    {
        $validated = $request->validate([
            'sku' => 'required|string|max:80|unique:inventory_items,sku',
            'item_name' => 'required|string|max:255',
            'category' => 'required|string|max:80',
            'panel_capacity_wp' => 'nullable|integer|min:1',
            'make_model' => 'nullable|string|max:150',
            'unit' => 'nullable|string|max:30',
            'available_quantity' => 'nullable|integer|min:0',
            'low_stock_threshold' => 'nullable|integer|min:0',
            'supplier_invoice_no' => 'nullable|string|max:100',
        ]);

        $item = DB::transaction(function () use ($validated, $request) {
            $qty = (int) ($validated['available_quantity'] ?? 0);

            $item = InventoryItem::create([
                'sku' => strtoupper(trim($validated['sku'])),
                'item_name' => $validated['item_name'],
                'category' => $validated['category'],
                'panel_capacity_wp' => $validated['panel_capacity_wp'] ?? null,
                'make_model' => $validated['make_model'] ?? null,
                'unit' => $validated['unit'] ?? 'nos',
                'available_quantity' => $qty,
                'low_stock_threshold' => (int) ($validated['low_stock_threshold'] ?? 10),
                'updated_by' => $request->user()->id,
            ]);

            if ($qty > 0) {
                InventoryTransaction::create([
                    'inventory_item_id' => $item->id,
                    'user_id' => $request->user()->id,
                    'project_id' => null,
                    'transaction_type' => 'resupply_in',
                    'quantity_change' => $qty,
                    'balance_after' => $qty,
                    'supplier_invoice_no' => $validated['supplier_invoice_no'] ?? 'INITIAL-SKU',
                    'remarks' => 'Initial SKU registration stock',
                    'created_at' => now(),
                ]);
            }

            AuditLogService::record($request->user(), 'CREATED_INVENTORY_SKU', 'inventory_items', $item->id, $item->toArray());

            return $item;
        });

        InventoryStockGuard::flushAdminKpiCache();

        return $this->apiSuccess([
            'item' => $item,
        ], 'Inventory SKU created.', 201);
    }

    public function updateInventory(Request $request, int $id)
    {
        $item = InventoryItem::findOrFail($id);

        $validated = $request->validate([
            'item_name' => 'sometimes|string|max:255',
            'category' => 'sometimes|string|max:80',
            'panel_capacity_wp' => 'nullable|integer|min:1',
            'make_model' => 'nullable|string|max:150',
            'unit' => 'sometimes|string|max:30',
            'available_quantity' => 'sometimes|integer|min:0',
            'low_stock_threshold' => 'sometimes|integer|min:0',
            'remarks' => 'nullable|string|max:500',
        ]);

        $updated = DB::transaction(function () use ($item, $validated, $request) {
            $locked = InventoryItem::where('id', $item->id)->lockForUpdate()->firstOrFail();
            $before = $locked->toArray();
            $oldQty = (int) $locked->available_quantity;

            $fields = array_intersect_key($validated, array_flip([
                'item_name',
                'category',
                'panel_capacity_wp',
                'make_model',
                'unit',
                'available_quantity',
                'low_stock_threshold',
            ]));
            $fields['updated_by'] = $request->user()->id;

            $locked->update($fields);

            if (array_key_exists('available_quantity', $validated) && (int) $validated['available_quantity'] !== $oldQty) {
                $diff = (int) $validated['available_quantity'] - $oldQty;
                InventoryTransaction::create([
                    'inventory_item_id' => $locked->id,
                    'user_id' => $request->user()->id,
                    'project_id' => null,
                    'transaction_type' => 'admin_adjustment',
                    'quantity_change' => $diff,
                    'balance_after' => (int) $validated['available_quantity'],
                    'remarks' => $validated['remarks'] ?? 'Manual admin inventory adjustment',
                    'created_at' => now(),
                ]);
            }

            AuditLogService::record($request->user(), 'EDITED_INVENTORY', 'inventory_items', $locked->id, [
                'before' => $before,
                'after' => $locked->fresh()->toArray(),
            ]);

            return $locked->fresh();
        });

        InventoryStockGuard::flushAdminKpiCache();

        return $this->apiSuccess([
            'item' => $updated,
        ], 'Inventory item updated.');
    }

    public function resupplyInventory(Request $request, int $id)
    {
        $validated = $request->validate([
            'resupply_quantity' => 'required|integer|min:1',
            'supplier_invoice_no' => 'nullable|string|max:100',
            'remarks' => 'nullable|string|max:500',
        ]);

        $result = DB::transaction(function () use ($id, $validated, $request) {
            $item = InventoryItem::where('id', $id)->lockForUpdate()->firstOrFail();
            $qty = (int) $validated['resupply_quantity'];
            $newBalance = (int) $item->available_quantity + $qty;

            $item->update([
                'available_quantity' => $newBalance,
                'updated_by' => $request->user()->id,
            ]);

            $tx = InventoryTransaction::create([
                'inventory_item_id' => $item->id,
                'user_id' => $request->user()->id,
                'project_id' => null,
                'transaction_type' => 'resupply_in',
                'quantity_change' => $qty,
                'balance_after' => $newBalance,
                'supplier_invoice_no' => $validated['supplier_invoice_no'] ?? null,
                'remarks' => $validated['remarks'] ?? 'Warehouse stock resupply',
                'created_at' => now(),
            ]);

            AuditLogService::record($request->user(), 'RESUPPLIED_INVENTORY', 'inventory_items', $item->id, [
                'sku' => $item->sku,
                'resupply_quantity' => $qty,
                'balance_after' => $newBalance,
                'supplier_invoice_no' => $validated['supplier_invoice_no'] ?? null,
            ]);

            return ['item' => $item->fresh(), 'transaction' => $tx];
        });

        InventoryStockGuard::flushAdminKpiCache();

        return $this->apiSuccess([
            'item' => $result['item'],
            'transaction' => $result['transaction'],
        ], "Resupplied {$validated['resupply_quantity']} units to {$result['item']->sku}.");
    }

    public function inventoryTransactions(Request $request)
    {
        $query = InventoryTransaction::with([
            'inventoryItem:id,sku,item_name,category,unit',
            'user:id,custom_id,name,role,sub_role',
            'project:id,project_code',
        ])->latest('created_at');

        if ($request->filled('inventory_item_id')) {
            $query->where('inventory_item_id', $request->inventory_item_id);
        }
        if ($request->filled('transaction_type')) {
            $query->where('transaction_type', $request->transaction_type);
        }
        if ($request->filled('project_id')) {
            $query->where('project_id', $request->project_id);
        }
        if ($request->filled('search')) {
            $term = '%' . trim($request->search) . '%';
            $query->where(function ($q) use ($term) {
                $q->where('remarks', 'like', $term)
                    ->orWhere('supplier_invoice_no', 'like', $term)
                    ->orWhereHas('inventoryItem', fn ($iq) => $iq->where('sku', 'like', $term)->orWhere('item_name', 'like', $term))
                    ->orWhereHas('project', fn ($pq) => $pq->where('project_code', 'like', $term));
            });
        }

        return $this->apiSuccess([
            'transactions' => $query->paginate($this->resolvePerPage($request))->withQueryString(),
        ], 'Inventory transactions fetched.');
    }

    public function equipmentSerials(Request $request)
    {
        $query = ProjectEquipmentSerial::with([
            'project:id,project_code,current_stage,status,lead_id',
            'project.lead:id,reference_no,consumer_name,phone,pincode',
            'inventoryItem:id,sku,item_name,category,unit',
            'installer:id,custom_id,name',
        ])->latest('scanned_at');

        if ($request->filled('equipment_type')) {
            $query->where('equipment_type', $request->equipment_type);
        }
        if ($request->filled('project_id')) {
            $query->where('project_id', $request->project_id);
        }
        if ($request->filled('inventory_item_id')) {
            $query->where('inventory_item_id', $request->inventory_item_id);
        }
        if ($request->filled('search')) {
            $term = '%' . trim($request->search) . '%';
            $query->where(function ($q) use ($term) {
                $q->where('serial_number', 'like', $term)
                    ->orWhere('make_and_type', 'like', $term)
                    ->orWhere('equipment_type', 'like', $term)
                    ->orWhereHas('inventoryItem', fn ($iq) => $iq->where('sku', 'like', $term)->orWhere('item_name', 'like', $term))
                    ->orWhereHas('project', function ($pq) use ($term) {
                        $pq->where('project_code', 'like', $term)
                            ->orWhereHas('lead', fn ($lq) => $lq->where('consumer_name', 'like', $term)->orWhere('phone', 'like', $term));
                    });
            });
        }

        return $this->apiSuccess([
            'equipment_serials' => $query->paginate($this->resolvePerPage($request))->withQueryString(),
        ], 'Equipment serials fetched.');
    }

    /**
     * GET /api/admin/serials/{barcode}
     * Global serial lookup across all projects for Admin & Super Admin.
     */
    public function lookupSerial(Request $request, string $barcode)
    {
        $normalized = strtoupper(trim($barcode));
        if ($normalized === '') {
            return $this->apiError('Provide a barcode or serial number to search.', 422);
        }

        $serial = ProjectEquipmentSerial::with([
            'project.lead:id,reference_no,consumer_name,phone,address,pincode,ca_number,capacity_kw,panel_capacity_wp,payment_mode,current_stage,active_team',
            'project.siteAssessmentForm:id,lead_id,project_id,ca_number',
            'project.installer:id,custom_id,name,phone',
            'project.documentator:id,custom_id,name,phone',
            'project.equipmentSerials',
            'inventoryItem:id,sku,item_name,category,panel_capacity_wp,make_model,unit',
            'installer:id,custom_id,name,phone',
        ])
            ->whereRaw('UPPER(serial_number) = ?', [$normalized])
            ->first();

        if (!$serial) {
            return $this->apiError("No equipment serial found matching '{$normalized}'.", 404);
        }

        return $this->apiSuccess([
            'equipment_serial' => $serial,
            'project' => $serial->project ? (new ProjectResource($serial->project))->toArray($request) : null,
        ], "Equipment serial '{$normalized}' found.");
    }

    /**
     * Employee Directory & ID Management (with total_visits_assigned count).
     */
    public function indexEmployees(Request $request)
    {
        $today = now()->toDateString();

        $query = User::select([
            'id', 'custom_id', 'name', 'email', 'phone',
            'role', 'sub_role', 'is_supervisor', 'is_active',
            'preferred_language', 'created_at', 'updated_at',
        ])->with('employeeProfile')
            ->withCount([
                'salesExecutiveLeads as total_visits_assigned',
                'salesExecutiveLeads as today_visits_assigned' => fn ($q) => $q
                    ->whereDate('scheduled_visit_date', $today)
                    ->whereNotIn('current_stage', array_merge(['lost'], Lead::FOLLOW_UP_STAGES)),
                'installerProjects as active_installations_count' => fn ($q) => $q->where('current_stage', 'installers_onsite'),
            ])
            ->orderByDesc('created_at');

        if ($request->filled('role')) {
            $query->where('role', $request->role);
        }
        if ($request->filled('sub_role')) {
            $query->where('sub_role', $request->sub_role);
        }
        if ($request->filled('is_active')) {
            $query->where('is_active', filter_var($request->is_active, FILTER_VALIDATE_BOOLEAN));
        }
        if ($request->filled('is_supervisor')) {
            $query->where('is_supervisor', filter_var($request->is_supervisor, FILTER_VALIDATE_BOOLEAN));
        }
        if ($request->filled('pincode')) {
            $query->byPincode($request->pincode);
        }
        if ($request->filled('search')) {
            $term = '%' . trim($request->search) . '%';
            $query->where(function ($q) use ($term) {
                $q->where('name', 'like', $term)
                    ->orWhere('phone', 'like', $term)
                    ->orWhere('email', 'like', $term)
                    ->orWhere('custom_id', 'like', $term)
                    ->orWhereHas('employeeProfile', fn ($pq) => $pq->where('employee_code', 'like', $term));
            });
        }

        $employees = $query->paginate($this->resolvePerPage($request))->withQueryString();
        $employees->getCollection()->transform(function (User $u) {
            $u->setAttribute('assigned_pincodes', $u->assigned_pincodes);
            $u->setAttribute('max_daily_visits', $u->max_daily_visits);
            $u->setAttribute('today_visits_assigned', (int) ($u->today_visits_assigned ?? 0));
            $u->setAttribute('has_pin', !empty($u->pin_hash));
            $u->setAttribute(
                'is_supervisor',
                $u->role === 'employee'
                    && in_array($u->sub_role, self::SUPERVISOR_ELIGIBLE_SUB_ROLES, true)
                    && $u->isSupervisor()
            );
            return $u;
        });

        return $this->apiSuccess([
            'employees' => $employees,
        ], 'Employees fetched.');
    }

    public function storeEmployee(Request $request)
    {
        $actor = $request->user();
        $allowedRoles = $actor->isSuperAdmin() ? 'admin,employee' : 'employee';
        $this->normalizeEmployeeInput($request);

        $validated = $request->validate([
            'name' => 'required|string|max:255',
            'email' => 'nullable|email|unique:users,email',
            'phone' => 'required|string|regex:/^[0-9]{10,15}$/|unique:users,phone',
            'password' => 'required|string|min:8',
            'role' => "nullable|in:{$allowedRoles}",
            'sub_role' => 'nullable|required_if:role,employee|in:tele_sales,sales_executive,manager,installer,documentator,subsidy_team,collection_team',
            'employee_code' => 'nullable|string|max:30|unique:employee_profiles,employee_code',
            'assigned_pincodes' => 'nullable|array',
            'assigned_pincodes.*' => 'string|max:10',
            'max_daily_visits' => 'nullable|integer|min:1|max:50',
            'pin_code' => 'nullable|string|regex:/^[0-9]{4}$/',
            'preferred_language' => 'nullable|in:en,hi',
            'designation' => 'nullable|string|max:100',
            'department' => 'nullable|string|max:100',
            'is_active' => 'nullable|boolean',
            'is_supervisor' => 'nullable|boolean',
        ], $this->employeeValidationMessages());

        $role = $validated['role'] ?? 'employee';
        if ($role === 'employee' && empty($validated['sub_role'])) {
            throw ValidationException::withMessages([
                'sub_role' => ['sub_role is required when creating an employee.'],
            ]);
        }

        $user = DB::transaction(function () use ($validated, $role, $actor) {
            $subRole = $role === 'employee' ? $validated['sub_role'] : null;
            $isSupervisor = ($role === 'employee' && in_array($subRole, self::SUPERVISOR_ELIGIBLE_SUB_ROLES, true))
                ? (bool) ($validated['is_supervisor'] ?? false)
                : false;

            $user = User::create([
                'name' => $validated['name'],
                'email' => $validated['email'] ?? null,
                'phone' => $validated['phone'],
                'password' => Hash::make($validated['password']),
                'pin_hash' => !empty($validated['pin_code']) ? Hash::make($validated['pin_code']) : null,
                'role' => $role,
                'sub_role' => $subRole,
                'is_supervisor' => $isSupervisor,
                'preferred_language' => $validated['preferred_language'] ?? ($subRole === 'installer' ? 'hi' : 'en'),
                'is_active' => $validated['is_active'] ?? true,
            ]);

            $effectiveRole = $user->effectiveRole();
            Role::findOrCreate($effectiveRole, 'web');
            $user->syncRoles([$effectiveRole]);

            if ($subRole) {
                EmployeeProfile::create([
                    'user_id' => $user->id,
                    'employee_code' => !empty($validated['employee_code']) ? $validated['employee_code'] : null,
                    'assigned_pincodes' => $validated['assigned_pincodes'] ?? [],
                    'max_daily_visits' => $validated['max_daily_visits'] ?? 5,
                    'designation' => $validated['designation'] ?? ucwords(str_replace('_', ' ', $subRole)),
                    'department' => $validated['department'] ?? 'Ztrack Operations',
                    'joining_date' => now()->toDateString(),
                ]);
            }

            AuditLogService::record($actor, 'CREATED_EMPLOYEE', 'users', $user->id, [
                'name' => $user->name,
                'role' => $role,
                'sub_role' => $subRole,
                'is_supervisor' => $isSupervisor,
                'phone' => $user->phone,
            ]);

            return $user;
        });

        Cache::forget('ztrack:admin:overview:v1');

        $freshEmp = $user->load('employeeProfile');
        $freshEmp->setAttribute('has_pin', !empty($freshEmp->pin_hash));

        return $this->apiSuccess([
            'employee' => $freshEmp,
        ], 'Employee created successfully.', 201);
    }

    public function updateEmployee(Request $request, int $id)
    {
        $user = User::with('employeeProfile')->findOrFail($id);
        $actor = $request->user();

        if (!$actor->isSuperAdmin() && in_array($user->role, ['super_admin', 'admin'], true)) {
            return $this->apiError('Only Super Admin can modify Admin or Super Admin accounts.', 403);
        }

        $this->normalizeEmployeeInput($request);

        $allowedRoles = $actor->isSuperAdmin() ? 'super_admin,admin,employee' : 'employee';

        $validated = $request->validate([
            'name' => 'sometimes|string|max:255',
            'email' => ['nullable', 'email', Rule::unique('users', 'email')->ignore($user->id)],
            'phone' => ['sometimes', 'string', 'regex:/^[0-9]{10,15}$/', Rule::unique('users', 'phone')->ignore($user->id)],
            'password' => 'nullable|string|min:8',
            'role' => "sometimes|in:{$allowedRoles}",
            'sub_role' => 'nullable|in:tele_sales,sales_executive,manager,installer,documentator,subsidy_team,collection_team',
            'assigned_pincodes' => 'nullable|array',
            'assigned_pincodes.*' => 'string|max:10',
            'max_daily_visits' => 'nullable|integer|min:1|max:50',
            'pin_code' => 'nullable|string|regex:/^[0-9]{4}$/',
            'clear_pin' => 'nullable|boolean',
            'preferred_language' => 'nullable|in:en,hi',
            'is_active' => 'nullable|boolean',
            'is_supervisor' => 'nullable|boolean',
            'designation' => 'nullable|string|max:100',
            'department' => 'nullable|string|max:100',
        ], $this->employeeValidationMessages());

        $role = $validated['role'] ?? $user->role;
        $subRole = $role === 'employee' ? ($validated['sub_role'] ?? $user->sub_role) : null;
        if ($role === 'employee' && empty($subRole)) {
            throw ValidationException::withMessages([
                'sub_role' => ['sub_role is required when role is employee.'],
            ]);
        }

        DB::transaction(function () use ($user, $validated, $actor, $request, $role, $subRole) {
            $before = $user->toArray();

            $updateData = array_filter([
                'name' => $validated['name'] ?? null,
                'phone' => $validated['phone'] ?? null,
                'preferred_language' => $validated['preferred_language'] ?? null,
            ], fn ($v) => $v !== null);
            $updateData['role'] = $role;
            $updateData['sub_role'] = $subRole;
            if (array_key_exists('email', $validated)) {
                $updateData['email'] = $validated['email'];
            }

            if (array_key_exists('is_active', $validated)) {
                $updateData['is_active'] = (bool) $validated['is_active'];
            }
            if ($role !== 'employee' || !in_array($subRole, self::SUPERVISOR_ELIGIBLE_SUB_ROLES, true)) {
                $updateData['is_supervisor'] = false;
            } elseif (array_key_exists('is_supervisor', $validated)) {
                $updateData['is_supervisor'] = (bool) $validated['is_supervisor'];
            }
            if (!empty($validated['password'])) {
                $updateData['password'] = Hash::make($validated['password']);
            }
            if ($request->boolean('clear_pin')) {
                $updateData['pin_hash'] = null;
            } elseif (!empty($validated['pin_code'])) {
                $updateData['pin_hash'] = Hash::make($validated['pin_code']);
            }

            $user->update($updateData);
            $effectiveRole = $user->fresh()->effectiveRole();
            Role::findOrCreate($effectiveRole, 'web');
            $user->syncRoles([$effectiveRole]);

            if ($subRole) {
                EmployeeProfile::updateOrCreate(
                    ['user_id' => $user->id],
                    [
                        'assigned_pincodes' => $validated['assigned_pincodes'] ?? ($user->employeeProfile?->assigned_pincodes ?? []),
                        'max_daily_visits' => $validated['max_daily_visits'] ?? ($user->employeeProfile?->max_daily_visits ?? 5),
                        'designation' => $validated['designation'] ?? ($user->employeeProfile?->designation ?? ucwords(str_replace('_', ' ', $subRole))),
                        'department' => $validated['department'] ?? ($user->employeeProfile?->department ?? 'Ztrack Operations'),
                    ]
                );
            }

            AuditLogService::record($actor, 'UPDATED_EMPLOYEE', 'users', $user->id, [
                'before' => $before,
                'after' => $user->fresh('employeeProfile')->toArray(),
            ]);
        });

        Cache::forget('ztrack:admin:overview:v1');

        $freshEmp = $user->fresh('employeeProfile');
        $freshEmp->setAttribute('has_pin', !empty($freshEmp->pin_hash));

        return $this->apiSuccess([
            'employee' => $freshEmp,
        ], 'Employee updated successfully.');
    }

    private function normalizeEmployeeInput(Request $request): void
    {
        $pin = $request->input('pin_code', $request->input('pin'));
        if ($pin !== null) {
            $trimmedPin = trim((string) $pin);
            $request->merge(['pin_code' => $trimmedPin === '' ? null : $trimmedPin]);
        }

        if ($request->has('email')) {
            $email = trim((string) $request->input('email', ''));
            $request->merge(['email' => $email === '' ? null : strtolower($email)]);
        }

        if ($request->has('phone')) {
            $phone = trim((string) $request->input('phone', ''));
            $request->merge(['phone' => $phone === '' ? null : $phone]);
        }

        if ($request->has('employee_code')) {
            $code = trim((string) $request->input('employee_code', ''));
            $request->merge(['employee_code' => $code === '' ? null : strtoupper($code)]);
        }
    }

    private function employeeValidationMessages(): array
    {
        return [
            'name.required' => 'Employee full name is required.',
            'email.email' => 'Please enter a valid work email address.',
            'email.unique' => 'This email address is already registered.',
            'phone.required' => 'Phone number is required.',
            'phone.regex' => 'Phone number must be 10 to 15 digits.',
            'phone.unique' => 'This phone number is already registered.',
            'password.required' => 'Password is required (minimum 8 characters).',
            'password.min' => 'Password must be at least 8 characters.',
            'role.in' => 'Selected account role is invalid.',
            'sub_role.required_if' => 'sub_role is required when creating an employee.',
            'sub_role.in' => 'Please select a valid employee team role.',
            'employee_code.unique' => 'This employee code is already registered.',
            'pin_code.regex' => 'Installer PIN must be exactly 4 digits.',
            'max_daily_visits.integer' => 'Max daily visits must be a whole number.',
            'max_daily_visits.min' => 'Max daily visits must be at least 1.',
            'max_daily_visits.max' => 'Max daily visits cannot exceed 50.',
        ];
    }

    public function destroyEmployee(Request $request, int $id)
    {
        $user = User::findOrFail($id);
        $actor = $request->user();

        if ((int) $actor->id === (int) $user->id) {
            return $this->apiError('You cannot delete your own account.', 422);
        }

        if (!$actor->isSuperAdmin() && in_array($user->role, ['super_admin', 'admin'], true)) {
            return $this->apiError('Only Super Admin can delete Admin accounts.', 403);
        }

        DB::transaction(function () use ($user, $actor) {
            $user->update(['is_active' => false]);
            $user->delete();

            AuditLogService::record($actor, 'DELETED_EMPLOYEE', 'users', $user->id, [
                'name' => $user->name,
                'role' => $user->role,
                'sub_role' => $user->sub_role,
            ]);
        });

        Cache::forget('ztrack:admin:overview:v1');

        return $this->apiSuccess([], 'Employee deactivated and removed.');
    }

    public function dailyOccupancy(Request $request)
    {
        $date = $request->input('date', now()->toDateString());

        $salesExecUsers = User::with('employeeProfile')
            ->withCount('salesExecutiveLeads as total_visits_assigned')
            ->active()
            ->bySubRole('sales_executive')
            ->get();

        $execIds = $salesExecUsers->pluck('id')->all();
        $visitsByExec = empty($execIds)
            ? collect()
            : Lead::whereIn('sales_executive_id', $execIds)
                ->whereDate('scheduled_visit_date', $date)
                ->whereNotIn('current_stage', array_merge(['lost'], Lead::FOLLOW_UP_STAGES))
                ->get(['id', 'sales_executive_id', 'reference_no', 'consumer_name', 'pincode', 'capacity_kw', 'current_stage', 'visit_slot'])
                ->groupBy('sales_executive_id');

        $salesExecs = $salesExecUsers->map(function (User $exec) use ($visitsByExec) {
            $visits = $visitsByExec->get($exec->id, collect())->values();

            return [
                'employee_id' => $exec->id,
                'custom_id' => $exec->custom_id,
                'employee_code' => $exec->employeeProfile?->employee_code,
                'name' => $exec->name,
                'sub_role' => $exec->sub_role,
                'assigned_pincodes' => $exec->assigned_pincodes,
                'booked_visits' => $visits->count(),
                'total_visits_assigned' => (int) ($exec->total_visits_assigned ?? 0),
                'max_daily_visits' => $exec->max_daily_visits,
                'remaining_slots' => max(0, $exec->max_daily_visits - $visits->count()),
                'total_capacity_kw' => round((float) $visits->sum('capacity_kw'), 2),
                'visits' => $visits,
            ];
        });

        $installerUsers = User::with('employeeProfile')
            ->active()
            ->bySubRole('installer')
            ->get();

        $installerIds = $installerUsers->pluck('id')->all();
        $projectsByInstaller = empty($installerIds)
            ? collect()
            : Project::with('lead:id,consumer_name,pincode,capacity_kw')
                ->whereIn('installer_id', $installerIds)
                ->where('current_stage', 'installers_onsite')
                ->get(['id', 'installer_id', 'project_code', 'lead_id', 'current_stage', 'status'])
                ->groupBy('installer_id');

        $installers = $installerUsers->map(function (User $inst) use ($projectsByInstaller) {
            $activeProjects = $projectsByInstaller->get($inst->id, collect())->values();

            return [
                'employee_id' => $inst->id,
                'custom_id' => $inst->custom_id,
                'employee_code' => $inst->employeeProfile?->employee_code,
                'name' => $inst->name,
                'sub_role' => $inst->sub_role,
                'assigned_pincodes' => $inst->assigned_pincodes,
                'active_installations' => $activeProjects->count(),
                'total_capacity_kw' => round((float) $activeProjects->sum(fn ($p) => $p->lead?->capacity_kw ?? 0), 2),
                'projects' => $activeProjects,
            ];
        });

        return $this->apiSuccess([
            'date' => $date,
            'sales_executives' => $salesExecs,
            'installers' => $installers,
        ], 'Daily occupancy fetched.');
    }

    public function leads(Request $request)
    {
        $query = Lead::select([
            'id', 'reference_no', 'source', 'consumer_name', 'phone', 'ca_number', 'email',
            'address', 'city', 'state', 'pincode', 'whatsapp_location_link',
            'capacity_kw', 'panel_capacity_wp', 'connection_type', 'system_type',
            'property_type', 'payment_mode', 'current_stage', 'active_team',
            'tele_sales_id', 'claimed_at', 'sales_executive_id', 'scheduled_visit_date',
            'next_follow_up_at', 'follow_up_remarks', 'remark', 'created_at', 'updated_at',
        ])->with([
            'teleSales:id,custom_id,name',
            'salesExecutive:id,custom_id,name',
            'latestFollowUp:lead_follow_ups.id,lead_follow_ups.lead_id,lead_follow_ups.callback_date,lead_follow_ups.reason,lead_follow_ups.remarks,lead_follow_ups.status,lead_follow_ups.created_at',
            'project:id,lead_id,project_code,current_stage,active_team,status',
        ])->latest();

        $bucket = $request->input('bucket');
        if ($bucket === 'past') {
            $query->past();
        } elseif ($bucket === 'follow_up') {
            $query->whereIn('current_stage', Lead::FOLLOW_UP_STAGES);
        } elseif ($bucket === 'current') {
            $query->current();
        } elseif ($bucket === 'converted') {
            $query->converted();
        }

        if ($request->filled('current_stage')) {
            $query->where('current_stage', $request->current_stage);
        }
        if ($request->filled('pincode')) {
            $query->where('pincode', $request->pincode);
        }
        if ($request->filled('search')) {
            $term = '%' . trim($request->search) . '%';
            $query->where(function ($q) use ($term) {
                $q->where('consumer_name', 'like', $term)
                    ->orWhere('phone', 'like', $term)
                    ->orWhere('ca_number', 'like', $term)
                    ->orWhere('reference_no', 'like', $term)
                    ->orWhere('pincode', 'like', $term);
            });
        }

        $leadAgg = Lead::selectRaw("
            COUNT(*) as total,
            SUM(CASE WHEN current_stage IN ('lead', 'follow_up', 'tele_follow_up', 'reverted_follow_up', 'visit_assigned') THEN 1 ELSE 0 END) as current_count,
            SUM(CASE WHEN current_stage IN ('follow_up', 'tele_follow_up', 'reverted_follow_up') THEN 1 ELSE 0 END) as follow_up_count,
            SUM(CASE WHEN current_stage IN ('manager_review', 'installers_onsite', 'documentation', 'subsidy_processing', 'subsidy_collection', 'closed') THEN 1 ELSE 0 END) as converted_count,
            SUM(CASE WHEN current_stage = 'lost' THEN 1 ELSE 0 END) as lost_count,
            SUM(CASE WHEN current_stage IN ('closed', 'lost') THEN 1 ELSE 0 END) as past_count
        ")->first();

        $leads = $query->paginate($this->resolvePerPage($request))->withQueryString();
        $leads->getCollection()->transform(fn (Lead $lead) => (new LeadResource($lead))->toArray($request));

        return $this->apiSuccess([
            'analytics' => [
                'total' => (int) ($leadAgg->total ?? 0),
                'current' => (int) ($leadAgg->current_count ?? 0),
                'follow_up' => (int) ($leadAgg->follow_up_count ?? 0),
                'converted' => (int) ($leadAgg->converted_count ?? 0),
                'lost' => (int) ($leadAgg->lost_count ?? 0),
                'past' => (int) ($leadAgg->past_count ?? 0),
            ],
            'leads' => $leads,
        ], 'Admin leads fetched.');
    }

    /**
     * GET /api/admin/website-data
     * Website Form Data monitor with occupancy/employee/date/search filters and exact From-To row range slicing.
     */
    public function websiteData(Request $request)
    {
        $range = $this->resolveWebsiteDataRange($request);

        $allCountsRow = Lead::query()
            ->where('source', 'website_form')
            ->selectRaw('
                COUNT(*) as total_count,
                SUM(CASE WHEN tele_sales_id IS NULL THEN 1 ELSE 0 END) as unclaimed_count,
                SUM(CASE WHEN tele_sales_id IS NOT NULL THEN 1 ELSE 0 END) as occupied_count
            ')
            ->first();

        $query = $this->buildWebsiteDataQuery($request);
        $filteredTotal = (clone $query)->count();
        $perPage = $this->resolvePerPage($request, 25, 100);
        $page = max(1, $request->integer('page', 1));

        if ($range['has_range']) {
            $offset = $range['offset'];
            $limit = $range['limit'];
            $sliceTotal = min(max(0, $filteredTotal - $offset), $limit);
            $pageOffset = $offset + (($page - 1) * $perPage);
            $take = max(0, min($perPage, $limit - (($page - 1) * $perPage)));
            $rows = $take > 0 ? (clone $query)->skip($pageOffset)->take($take)->get() : collect();
            $serialBase = $pageOffset;
        } else {
            $sliceTotal = $filteredTotal;
            $pageOffset = ($page - 1) * $perPage;
            $rows = (clone $query)->skip($pageOffset)->take($perPage)->get();
            $serialBase = $pageOffset;
        }

        $transformed = $rows->values()->map(function (Lead $lead, int $idx) use ($request, $serialBase) {
            $data = (new LeadResource($lead))->toArray($request);
            $data['serial_no'] = $serialBase + $idx + 1;
            $data['is_occupied'] = $lead->tele_sales_id !== null;
            $data['occupancy_status'] = $lead->tele_sales_id !== null ? 'occupied' : 'unclaimed';
            $data['occupied_by_name'] = $lead->teleSales?->name;
            $data['occupied_by_id'] = $lead->tele_sales_id;
            $data['submitted_at'] = optional($lead->created_at)->toIso8601String();

            return $data;
        });

        $paginator = new LengthAwarePaginator(
            $transformed,
            $sliceTotal,
            $perPage,
            $page,
            [
                'path' => $request->url(),
                'query' => $request->query(),
            ]
        );

        $teleSalesAgents = User::query()
            ->where('role', 'employee')
            ->where('sub_role', 'tele_sales')
            ->orderBy('name')
            ->get(['id', 'custom_id', 'name', 'phone', 'is_active']);

        return $this->apiSuccess([
            'counts' => [
                'total' => (int) ($allCountsRow->total_count ?? 0),
                'unclaimed' => (int) ($allCountsRow->unclaimed_count ?? 0),
                'occupied' => (int) ($allCountsRow->occupied_count ?? 0),
                'filtered_total' => $filteredTotal,
                'showing_total' => $sliceTotal,
            ],
            'applied_range' => [
                'has_range' => $range['has_range'],
                'from' => $range['from'],
                'to' => $range['to'],
            ],
            'tele_sales_agents' => $teleSalesAgents,
            'website_leads' => $paginator,
        ], 'Admin website form data fetched.');
    }

    /**
     * GET /api/admin/website-data/export
     * Downloadable Excel (.xlsx default, or ?format=csv) respecting all active filters and From-To range.
     */
    public function exportWebsiteData(Request $request)
    {
        return $this->buildWebsiteDataExportResponse($request, $request->user());
    }

    /**
     * GET /api/admin/website-data/export-url
     * Generate a short-lived relative signed URL so mobile/browser download managers can download the .xlsx directly.
     */
    public function websiteDataExportUrl(Request $request)
    {
        $this->resolveWebsiteDataRange($request);

        $params = array_filter([
            'uid' => $request->user()->id,
            'format' => strtolower((string) $request->input('format', 'xlsx')) === 'csv' ? 'csv' : 'xlsx',
            'occupancy' => $request->input('occupancy') ?? $request->input('status'),
            'tele_sales_id' => $request->input('tele_sales_id'),
            'date_from' => $request->input('date_from'),
            'date_to' => $request->input('date_to'),
            'pincode' => $request->input('pincode'),
            'search' => $request->input('search'),
            'from' => $request->input('from'),
            'to' => $request->input('to'),
        ], static fn ($v) => $v !== null && $v !== '');

        $relativeSigned = URL::temporarySignedRoute(
            'admin.website_data.export.signed',
            now()->addMinutes(10),
            $params,
            false
        );

        return $this->apiSuccess([
            'export_url' => $relativeSigned,
        ], 'Signed export URL generated.');
    }

    /**
     * GET /downloads/website-data-export (relative signed URL for mobile Download Manager).
     */
    public function exportWebsiteDataSigned(Request $request)
    {
        if (!URL::hasValidSignature($request, false)) {
            abort(403, 'Invalid or expired export link.');
        }

        $actor = User::find($request->integer('uid'));
        if (!$actor || !$actor->isAdmin() || !$actor->is_active) {
            abort(403, 'Admin access required.');
        }

        return $this->buildWebsiteDataExportResponse($request, $actor);
    }

    private function buildWebsiteDataQuery(Request $request)
    {
        $query = Lead::query()
            ->where('source', 'website_form')
            ->select([
                'id', 'reference_no', 'source', 'consumer_name', 'phone', 'ca_number', 'email',
                'address', 'city', 'state', 'pincode', 'whatsapp_location_link',
                'capacity_kw', 'panel_capacity_wp', 'connection_type', 'system_type',
                'property_type', 'payment_mode', 'current_stage', 'active_team',
                'tele_sales_id', 'claimed_at', 'sales_executive_id', 'scheduled_visit_date',
                'next_follow_up_at', 'follow_up_remarks', 'remark', 'created_at', 'updated_at',
            ])
            ->with([
                'teleSales:id,custom_id,name,phone',
                'salesExecutive:id,custom_id,name',
                'project:id,lead_id,project_code,current_stage,active_team,status',
            ])
            ->orderByDesc('created_at')
            ->orderByDesc('id');

        $occupancy = strtolower(trim((string) ($request->input('occupancy') ?? $request->input('status') ?? 'all')));
        if (in_array($occupancy, ['unclaimed', 'available', 'unassigned'], true)) {
            $query->whereNull('tele_sales_id');
        } elseif (in_array($occupancy, ['occupied', 'claimed', 'assigned'], true)) {
            $query->whereNotNull('tele_sales_id');
        }

        if ($request->filled('tele_sales_id')) {
            $query->where('tele_sales_id', $request->integer('tele_sales_id'));
        }
        if ($request->filled('date_from')) {
            $query->whereDate('created_at', '>=', $request->input('date_from'));
        }
        if ($request->filled('date_to')) {
            $query->whereDate('created_at', '<=', $request->input('date_to'));
        }
        if ($request->filled('pincode')) {
            $query->where('pincode', trim((string) $request->input('pincode')));
        }
        if ($request->filled('search')) {
            $term = '%' . trim((string) $request->input('search')) . '%';
            $query->where(function ($q) use ($term) {
                $q->where('consumer_name', 'like', $term)
                    ->orWhere('phone', 'like', $term)
                    ->orWhere('reference_no', 'like', $term)
                    ->orWhere('pincode', 'like', $term)
                    ->orWhere('address', 'like', $term)
                    ->orWhere('remark', 'like', $term);
            });
        }

        return $query;
    }

    /**
     * @return array{has_range: bool, from: int|null, to: int|null, offset: int, limit: int|null}
     */
    private function resolveWebsiteDataRange(Request $request): array
    {
        $hasFrom = $request->filled('from');
        $hasTo = $request->filled('to');
        if (!$hasFrom && !$hasTo) {
            return [
                'has_range' => false,
                'from' => null,
                'to' => null,
                'offset' => 0,
                'limit' => null,
            ];
        }

        $validated = $request->validate([
            'from' => 'nullable|integer|min:1|max:100000',
            'to' => 'nullable|integer|min:1|max:100000',
        ]);

        $from = isset($validated['from']) ? (int) $validated['from'] : 1;
        $to = isset($validated['to']) ? (int) $validated['to'] : ($from + 9);

        if ($to < $from) {
            throw ValidationException::withMessages([
                'to' => ['"To" row number must be greater than or equal to "From" row number.'],
            ]);
        }

        $limit = min(10000, $to - $from + 1);

        return [
            'has_range' => true,
            'from' => $from,
            'to' => $to,
            'offset' => $from - 1,
            'limit' => $limit,
        ];
    }

    private function buildWebsiteDataExportResponse(Request $request, ?User $actor = null)
    {
        $range = $this->resolveWebsiteDataRange($request);
        $format = strtolower(trim((string) $request->input('format', 'xlsx')));
        if (!in_array($format, ['xlsx', 'csv'], true)) {
            $format = 'xlsx';
        }

        $query = $this->buildWebsiteDataQuery($request);
        if ($range['has_range']) {
            $leads = (clone $query)->skip($range['offset'])->take($range['limit'])->get();
        } else {
            $leads = (clone $query)->take(10000)->get();
        }

        $headers = [
            'Serial No.',
            'Consumer Name',
            'Phone',
            'Address',
            'Pincode',
            'Capacity kW',
            'Payment Plan',
            'Remark',
            'Submitted Date',
            'Occupied By (Tele-Sales Name)',
            'Current Stage',
        ];

        $tz = config('app.timezone', 'Asia/Kolkata') ?: 'UTC';
        $rows = [];
        foreach ($leads->values() as $idx => $lead) {
            $serialNo = ($range['has_range'] ? $range['offset'] : 0) + $idx + 1;
            $paymentPlan = $lead->payment_mode === Lead::PAYMENT_POST_CONNECTION
                ? 'Pay After Connection (<= 3 kW)'
                : 'Pre-Payment (> 3 kW)';
            $submittedDate = $lead->created_at
                ? $lead->created_at->copy()->timezone($tz)->format('Y-m-d H:i')
                : '';

            $rows[] = [
                (int) $serialNo,
                (string) ($lead->consumer_name ?? ''),
                (string) ($lead->phone ?? ''),
                (string) ($lead->address ?? ''),
                (string) ($lead->pincode ?? ''),
                $lead->capacity_kw !== null ? (float) $lead->capacity_kw : '',
                $paymentPlan,
                (string) ($lead->remark ?? ''),
                $submittedDate,
                (string) ($lead->teleSales?->name ?: 'Unassigned'),
                (string) ($lead->current_stage ?? 'lead'),
            ];
        }

        $rangeTag = $range['has_range'] ? "rows_{$range['from']}_to_{$range['to']}" : 'all';
        $dateTag = now()->format('Ymd_His');

        AuditLogService::record(
            $actor ?? $request->user(),
            'EXPORTED_WEBSITE_EXCEL',
            'leads',
            null,
            [
                'format' => $format,
                'row_count' => $leads->count(),
                'range' => $rangeTag,
                'signed' => $request->routeIs('admin.website_data.export.signed'),
            ]
        );

        if ($format === 'csv') {
            $content = SimpleXlsxWriter::buildCsv($headers, $rows);
            $filename = "ztrack_website_data_{$rangeTag}_{$dateTag}.csv";

            return response($content, 200, [
                'Content-Type' => 'text/csv; charset=UTF-8',
                'Content-Disposition' => "attachment; filename=\"{$filename}\"",
                'Cache-Control' => 'no-store, no-cache',
                'Access-Control-Expose-Headers' => 'Content-Disposition',
            ]);
        }

        $binary = SimpleXlsxWriter::build($headers, $rows, 'Website Form Data');
        $filename = "ztrack_website_data_{$rangeTag}_{$dateTag}.xlsx";

        return response($binary, 200, [
            'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
            'Content-Disposition' => "attachment; filename=\"{$filename}\"",
            'Content-Length' => (string) strlen($binary),
            'Cache-Control' => 'no-store, no-cache',
            'Access-Control-Expose-Headers' => 'Content-Disposition',
        ]);
    }

    public function quotations(Request $request)
    {
        return app(QuotationController::class)->index($request);
    }

    public function kycVault(Request $request)
    {
        $query = ProjectKycDocument::select([
            'id', 'lead_id', 'project_id', 'uploaded_by_user_id',
            'aadhaar_front_r2_url', 'aadhaar_back_r2_url', 'pan_front_r2_url',
            'cancelled_cheque_image_r2_url', 'electricity_bill_pdf_r2_url',
            'vendor_customer_agreement_pdf_r2_url', 'installation_site_image_r2_url',
            'consumer_signature_image_r2_url', 'documentator_compiled_pdf_r2_url',
            'notary_document_pdf_r2_url', 'latitude', 'longitude', 'location_map_url',
            'stamped_at', 'verification_status', 'rejection_reason',
            'verified_by', 'verified_at', 'created_at', 'updated_at',
        ])->with([
            'lead:id,reference_no,consumer_name,phone,pincode',
            'lead.siteAssessmentForm:id,lead_id,project_id,assessment_pdf_r2_url,dev_done_by_sign_url,location_map_url',
            'lead.discrepancies:id,lead_id,project_id,mismatched_fields,discrepancy_pdf_r2_url',
            'project:id,project_code,current_stage,status',
            'project.siteAssessmentForm:id,lead_id,project_id,assessment_pdf_r2_url,dev_done_by_sign_url,location_map_url',
            'project.discrepancies:id,lead_id,project_id,mismatched_fields,discrepancy_pdf_r2_url',
            'uploadedBy:id,custom_id,name',
            'verifier:id,custom_id,name',
        ])->latest();

        if ($request->filled('project_id')) {
            $query->where('project_id', $request->project_id);
        }
        if ($request->filled('verification_status')) {
            $query->where('verification_status', $request->verification_status);
        }
        if ($request->filled('search')) {
            $term = '%' . trim($request->search) . '%';
            $query->where(function ($q) use ($term) {
                $q->whereHas('project', fn ($pq) => $pq->where('project_code', 'like', $term))
                    ->orWhereHas('lead', function ($lq) use ($term) {
                        $lq->where('consumer_name', 'like', $term)
                            ->orWhere('phone', 'like', $term)
                            ->orWhere('ca_number', 'like', $term)
                            ->orWhere('reference_no', 'like', $term);
                    })
                    ->orWhereHas('siteAssessmentForm', fn ($sq) => $sq->where('ca_number', 'like', $term))
                    ->orWhereHas('equipmentSerials', fn ($eq) => $eq->where('serial_number', 'like', $term));
            });
        }

        $paginator = $query->paginate($this->resolvePerPage($request))->withQueryString();
        $paginator->getCollection()->transform(function (ProjectKycDocument $doc) {
            $arr = $this->r2->signPayloadColumns($doc->toArray(), R2MediaService::KYC_URL_COLUMNS);
            foreach (['lead', 'project'] as $rel) {
                if (isset($arr[$rel]['site_assessment_form']) && is_array($arr[$rel]['site_assessment_form'])) {
                    $arr[$rel]['site_assessment_form'] = $this->r2->signPayloadColumns(
                        $arr[$rel]['site_assessment_form'],
                        ['assessment_pdf_r2_url', 'dev_done_by_sign_url']
                    );
                }
                if (isset($arr[$rel]['discrepancies']) && is_array($arr[$rel]['discrepancies'])) {
                    $arr[$rel]['discrepancies'] = array_map(
                        fn ($d) => is_array($d) ? $this->r2->signPayloadColumns($d, ['discrepancy_pdf_r2_url']) : $d,
                        $arr[$rel]['discrepancies']
                    );
                }
            }
            return $arr;
        });

        AuditLogService::recordKycAccess(
            $request->user(),
            $request->filled('project_id') ? (int) $request->project_id : null,
            null,
            'admin.kyc_vault',
            ['result_count' => $paginator->count()]
        );

        return $this->apiSuccess([
            'kyc_documents' => $paginator,
        ], 'KYC vault fetched.');
    }

    public function verifyKycDocument(Request $request, ProjectKycDocument $kycDocument)
    {
        $validated = $request->validate([
            'verification_status' => 'required|in:verified,rejected',
            'rejection_reason' => 'nullable|string|max:500',
        ]);

        $kycDocument->update([
            'verification_status' => $validated['verification_status'],
            'rejection_reason' => $validated['rejection_reason'] ?? null,
            'verified_by' => $request->user()->id,
            'verified_at' => now(),
        ]);

        AuditLogService::record($request->user(), 'VERIFIED_KYC_DOCUMENT', 'project_kyc_documents', $kycDocument->id, $validated);

        return $this->apiSuccess([
            'kyc_document' => $kycDocument->fresh(),
        ], 'KYC document verification updated.');
    }

    /**
     * POST /api/admin/kyc-vault/{kycDocument}/upload-pdf
     * Allow Admin / Super Admin to upload or replace any PDF slot directly from KYC Vault (up to 25 MB).
     */
    public function uploadKycPdf(Request $request, ProjectKycDocument $kycDocument)
    {
        $slotMap = [
            'electricity_bill_pdf' => ['column' => 'electricity_bill_pdf_r2_url', 'dir_sub' => 'kyc/electricity_bill'],
            'vendor_customer_agreement_pdf' => ['column' => 'vendor_customer_agreement_pdf_r2_url', 'dir_sub' => 'kyc/agreement'],
            'documentator_compiled_pdf' => ['column' => 'documentator_compiled_pdf_r2_url', 'dir_sub' => 'documents/compiled'],
            'notary_document_pdf' => ['column' => 'notary_document_pdf_r2_url', 'dir_sub' => 'documents/notary'],
        ];

        $validated = $request->validate([
            'slot' => ['required', 'string', Rule::in(array_keys($slotMap))],
            'file' => 'required|file|mimes:pdf|max:25600',
        ]);

        $kycDocument->loadMissing(['lead', 'project']);
        $slot = $validated['slot'];
        $meta = $slotMap[$slot];
        $file = $request->file('file');
        $cleanFilename = DocumentFilenameHelper::forKycSlot(
            $slot,
            $kycDocument->lead,
            $kycDocument->project,
            'pdf'
        );

        $dir = $kycDocument->project_id
            ? "projects/{$kycDocument->project_id}/{$meta['dir_sub']}"
            : "leads/{$kycDocument->lead_id}/{$meta['dir_sub']}";

        $stored = $this->r2->uploadRawFile($file, $dir, null, $cleanFilename);
        $oldPath = $kycDocument->{$meta['column']};

        try {
            $kycDocument->update([
                $meta['column'] => $stored['path'],
            ]);
        } catch (\Throwable $e) {
            $this->r2->delete($stored['path']);
            throw $e;
        }

        if ($oldPath && $oldPath !== $stored['path']) {
            $this->r2->delete($oldPath);
        }

        AuditLogService::record($request->user(), 'ADMIN_UPLOADED_KYC_PDF', 'project_kyc_documents', $kycDocument->id, [
            'slot' => $slot,
            'r2_key' => $stored['path'],
            'filename' => $cleanFilename,
        ]);

        $fresh = $kycDocument->fresh(['lead', 'project']);

        return $this->apiSuccess([
            'slot' => $slot,
            'url' => $this->r2->getSignedUrl($stored['path']),
            'filename' => $stored['filename'] ?? $cleanFilename,
            'size_kb' => $stored['size_kb'] ?? null,
            'kyc_document' => $this->r2->signPayloadColumns($fresh->toArray(), R2MediaService::KYC_URL_COLUMNS),
        ], 'PDF uploaded and saved securely.');
    }

    public function subsidyOverview(Request $request)
    {
        $query = Project::select([
            'id', 'project_code', 'lead_id', 'current_stage', 'active_team',
            'status', 'subsidy_team_id', 'collection_team_id', 'created_at', 'updated_at',
        ])->with([
            'lead:id,reference_no,consumer_name,phone,ca_number,state,pincode,capacity_kw',
            'siteAssessmentForm:id,lead_id,project_id,ca_number',
            'subsidyTeam:id,custom_id,name',
            'collectionTeam:id,custom_id,name',
            'subsidyAndCollection:id,project_id,central_app_no,central_subsidy_status,central_portal_stage,central_expected_amount,central_disbursed_amount,central_received_amount,central_pending_amount,state_app_no,state_subsidy_status,state_portal_stage,state_expected_amount,state_disbursed_amount,state_received_amount,state_pending_amount,collection_remarks,reconciled_at',
        ])
            ->whereIn('current_stage', ['subsidy_processing', 'subsidy_collection', 'closed'])
            ->latest();

        if ($request->filled('current_stage')) {
            $query->where('current_stage', $request->current_stage);
        }
        if ($request->filled('central_subsidy_status')) {
            $query->whereHas('subsidyAndCollection', fn ($q) => $q->where('central_subsidy_status', $request->central_subsidy_status));
        }
        if ($request->filled('state_subsidy_status')) {
            $query->whereHas('subsidyAndCollection', fn ($q) => $q->where('state_subsidy_status', $request->state_subsidy_status));
        }
        if ($request->filled('search')) {
            $term = '%' . trim($request->search) . '%';
            $query->where(function ($q) use ($term) {
                $q->where('project_code', 'like', $term)
                    ->orWhereHas('lead', function ($lq) use ($term) {
                        $lq->where('consumer_name', 'like', $term)
                            ->orWhere('phone', 'like', $term)
                            ->orWhere('ca_number', 'like', $term)
                            ->orWhere('reference_no', 'like', $term);
                    })
                    ->orWhereHas('siteAssessmentForm', fn ($sq) => $sq->where('ca_number', 'like', $term))
                    ->orWhereHas('subsidyAndCollection', function ($sq) use ($term) {
                        $sq->where('central_app_no', 'like', $term)
                            ->orWhere('state_app_no', 'like', $term);
                    });
            });
        }

        return $this->apiSuccess([
            'projects' => $query->paginate($this->resolvePerPage($request))->withQueryString(),
        ], 'Subsidy overview fetched.');
    }

    public function reports(Request $request)
    {
        $byPincode = Lead::whereHas('project')
            ->select('pincode', DB::raw('COUNT(*) as projects_count'), DB::raw('SUM(capacity_kw) as total_kw'))
            ->groupBy('pincode')
            ->orderByDesc('total_kw')
            ->limit(20)
            ->get();

        $byPaymentMode = Lead::whereHas('project')
            ->select('payment_mode', DB::raw('COUNT(*) as count'), DB::raw('SUM(capacity_kw) as total_kw'))
            ->groupBy('payment_mode')
            ->get();

        $totalLeads = Lead::count();
        $conversionRate = $totalLeads > 0 ? round((Lead::converted()->count() / $totalLeads) * 100, 2) : 0;

        return $this->apiSuccess([
            'lead_conversion_rate_percent' => $conversionRate,
            'by_pincode' => $byPincode,
            'by_payment_mode' => $byPaymentMode,
        ], 'Reports generated.');
    }
}
