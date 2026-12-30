<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\CustomerComplaint;
use App\Models\Lead;
use App\Models\Project;
use App\Models\SiteAssessmentForm;
use App\Models\User;
use App\Services\AuditLogService;
use App\Services\FcmNotificationService;
use App\Services\R2MediaService;
use App\Support\DocumentFilenameHelper;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

class ComplaintController extends Controller
{
    public function __construct(
        private R2MediaService $r2,
        private FcmNotificationService $fcm
    ) {}

    /**
     * POST /api/public/complaints
     * Public Customer Complaint submission -> auto-links project, stores R2 attachment, notifies Managers & Admins.
     */
    public function storePublic(Request $request)
    {
        $rawPhone = preg_replace('/\D+/', '', (string) $request->input('phone', ''));
        if (strlen($rawPhone) === 12 && str_starts_with($rawPhone, '91')) {
            $rawPhone = substr($rawPhone, 2);
        } elseif (strlen($rawPhone) === 11 && str_starts_with($rawPhone, '0')) {
            $rawPhone = substr($rawPhone, 1);
        }
        $request->merge(['phone' => $rawPhone]);

        $validated = $request->validate([
            'consumer_name' => 'required|string|min:2|max:255',
            'phone' => 'required|string|regex:/^[0-9]{10,15}$/',
            'ca_number' => 'nullable|string|max:60',
            'project_code' => 'nullable|string|max:60',
            'address' => 'required|string|min:4|max:1000',
            'pincode' => 'required|string|regex:/^[0-9]{6}$/',
            'category' => ['required', 'string', Rule::in(CustomerComplaint::CATEGORIES)],
            'description' => 'required|string|min:10|max:3000',
            'attachment' => 'nullable|file|mimes:jpg,jpeg,png,webp,pdf|max:15360',
            'dpdp_consent' => 'accepted',
        ], [
            'phone.regex' => 'Enter a valid 10-digit mobile number.',
            'pincode.regex' => 'Enter a valid 6-digit pincode.',
            'dpdp_consent.accepted' => 'Please confirm the consent checkbox before submitting.',
        ]);

        [$linkedProject, $resolvedCaNumber] = $this->resolveLinkedProject(
            $validated['ca_number'] ?? null,
            $validated['project_code'] ?? null,
            $validated['phone']
        );

        $complaint = DB::transaction(function () use ($validated, $linkedProject, $resolvedCaNumber) {
            return CustomerComplaint::create([
                'project_id' => $linkedProject?->id,
                'consumer_name' => trim($validated['consumer_name']),
                'phone' => $validated['phone'],
                'ca_number' => $resolvedCaNumber,
                'address' => trim($validated['address']),
                'pincode' => trim($validated['pincode']),
                'category' => $validated['category'],
                'description' => trim($validated['description']),
                'status' => 'open',
            ]);
        });

        if ($request->hasFile('attachment')) {
            $file = $request->file('attachment');
            $cleanFilename = DocumentFilenameHelper::complaintAttachment(
                $complaint->complaint_code,
                $complaint->consumer_name,
                $file->getClientOriginalExtension() ?: 'pdf'
            );
            $stored = $this->r2->uploadPhotoOrPdf(
                $file,
                "complaints/{$complaint->id}/attachments",
                null,
                null,
                null,
                null,
                null,
                $cleanFilename,
                false
            );
            $complaint->update(['attachment_r2_path' => $stored['path']]);
        }

        $complaint->load(['project:id,project_code,current_stage', 'assignedInstaller:id,custom_id,name']);
        $this->fcm->notifyComplaintReceived($complaint);

        return $this->apiSuccess([
            'complaint' => $this->serializePublicComplaint($complaint),
            'complaint_code' => $complaint->complaint_code,
        ], "Complaint {$complaint->complaint_code} registered. Our service team will contact you shortly.", 201);
    }

    /**
     * GET /api/public/complaints/track?query=ZTC-2026-0001
     * Allows customers to check live status by Ticket ID (complaint_code) or Phone Number.
     */
    public function trackPublic(Request $request)
    {
        $rawQuery = trim((string) ($request->query('query') ?? $request->query('ticket') ?? $request->query('phone') ?? ''));
        if ($rawQuery === '') {
            return $this->apiError('Enter your Complaint Ticket ID (e.g. ZTC-2026-0001) or 10-digit Phone Number.', 422);
        }

        $normalizedDigits = preg_replace('/\D+/', '', $rawQuery);
        if (strlen($normalizedDigits) === 12 && str_starts_with($normalizedDigits, '91')) {
            $normalizedDigits = substr($normalizedDigits, 2);
        } elseif (strlen($normalizedDigits) === 11 && str_starts_with($normalizedDigits, '0')) {
            $normalizedDigits = substr($normalizedDigits, 1);
        }

        $query = CustomerComplaint::with([
            'project:id,project_code',
            'assignedInstaller:id,name',
        ])->latest('id');

        if (str_starts_with(strtoupper($rawQuery), 'ZTC-')) {
            $query->where('complaint_code', strtoupper($rawQuery));
        } elseif (strlen($normalizedDigits) >= 10) {
            $query->where('phone', $normalizedDigits);
        } else {
            $query->where('complaint_code', strtoupper($rawQuery));
        }

        $complaints = $query->limit(10)->get();
        if ($complaints->isEmpty()) {
            return $this->apiError('No complaint ticket found matching that Ticket ID or Mobile Number.', 404);
        }

        return $this->apiSuccess([
            'complaints' => $complaints->map(fn (CustomerComplaint $c) => $this->serializePublicComplaint($c))->values(),
        ], 'Complaint status fetched.');
    }

    /**
     * GET /api/manager/complaints (also accessible to Admin / Super Admin)
     */
    public function indexManager(Request $request)
    {
        $status = trim((string) $request->input('status', ''));

        $countsRow = CustomerComplaint::query()->selectRaw("
            SUM(CASE WHEN status = 'open' THEN 1 ELSE 0 END) as open_count,
            SUM(CASE WHEN status = 'in_progress' THEN 1 ELSE 0 END) as in_progress_count,
            SUM(CASE WHEN status = 'installer_assigned' THEN 1 ELSE 0 END) as installer_assigned_count,
            SUM(CASE WHEN status = 'resolved' THEN 1 ELSE 0 END) as resolved_count,
            SUM(CASE WHEN status != 'resolved' THEN 1 ELSE 0 END) as active_count,
            COUNT(*) as all_count
        ")->first();

        $query = CustomerComplaint::with([
            'project:id,project_code,current_stage,lead_id',
            'project.lead:id,reference_no,consumer_name,ca_number',
            'assignedManager:id,custom_id,name',
            'assignedInstaller:id,custom_id,name,phone',
        ])->latest('id');

        if ($status !== '' && in_array($status, CustomerComplaint::STATUSES, true)) {
            $query->where('status', $status);
        } elseif ($status === 'active') {
            $query->where('status', '!=', 'resolved');
        }

        if ($request->filled('search')) {
            $term = '%' . trim((string) $request->input('search')) . '%';
            $query->where(function ($q) use ($term) {
                $q->where('complaint_code', 'like', $term)
                    ->orWhere('consumer_name', 'like', $term)
                    ->orWhere('phone', 'like', $term)
                    ->orWhere('ca_number', 'like', $term)
                    ->orWhere('pincode', 'like', $term)
                    ->orWhereHas('project', fn ($pq) => $pq->where('project_code', 'like', $term));
            });
        }

        $paginator = $query->paginate($this->resolvePerPage($request))->withQueryString();
        $paginator->getCollection()->transform(fn (CustomerComplaint $c) => $this->serializeStaffComplaint($c));

        return $this->apiSuccess([
            'counts' => [
                'open' => (int) ($countsRow->open_count ?? 0),
                'in_progress' => (int) ($countsRow->in_progress_count ?? 0),
                'installer_assigned' => (int) ($countsRow->installer_assigned_count ?? 0),
                'resolved' => (int) ($countsRow->resolved_count ?? 0),
                'active' => (int) ($countsRow->active_count ?? 0),
                'all' => (int) ($countsRow->all_count ?? 0),
            ],
            'complaints' => $paginator,
        ], 'Customer complaints fetched.');
    }

    /**
     * PATCH /api/manager/complaints/{id}
     */
    public function updateManager(Request $request, int $id)
    {
        $complaint = CustomerComplaint::findOrFail($id);
        $actor = $request->user();

        $validated = $request->validate([
            'status' => ['sometimes', 'string', Rule::in(CustomerComplaint::STATUSES)],
            'resolution_notes' => 'nullable|string|max:3000',
        ]);

        $nextStatus = $validated['status'] ?? $complaint->status;
        $updates = [
            'status' => $nextStatus,
            'assigned_manager_id' => $complaint->assigned_manager_id ?? ($actor->sub_role === 'manager' ? $actor->id : null),
        ];

        if (array_key_exists('resolution_notes', $validated)) {
            $updates['resolution_notes'] = $validated['resolution_notes'] !== null ? trim((string) $validated['resolution_notes']) : null;
        }
        if ($nextStatus === 'resolved') {
            $updates['resolved_at'] = $complaint->resolved_at ?? now();
        } else {
            $updates['resolved_at'] = null;
        }

        $complaint->update($updates);

        AuditLogService::record($actor, 'UPDATED_CUSTOMER_COMPLAINT', 'customer_complaints', $complaint->id, [
            'complaint_code' => $complaint->complaint_code,
            'status' => $complaint->status,
        ]);

        $complaint->load(['project:id,project_code,current_stage', 'assignedManager:id,custom_id,name', 'assignedInstaller:id,custom_id,name,phone']);

        return $this->apiSuccess([
            'complaint' => $this->serializeStaffComplaint($complaint),
        ], "Complaint {$complaint->complaint_code} updated.");
    }

    /**
     * POST /api/manager/complaints/{id}/assign-installer
     */
    public function assignInstaller(Request $request, int $id)
    {
        $complaint = CustomerComplaint::findOrFail($id);
        $actor = $request->user();

        $validated = $request->validate([
            'installer_id' => [
                'required',
                'integer',
                Rule::exists('users', 'id')->where(
                    fn ($q) => $q
                        ->where('role', 'employee')
                        ->where('sub_role', 'installer')
                        ->where('is_active', true)
                ),
            ],
            'resolution_notes' => 'nullable|string|max:3000',
        ], [
            'installer_id.required' => 'Select an active Installer before dispatching.',
            'installer_id.exists' => 'Selected user is not an active Installer.',
        ]);

        $installer = User::findOrFail((int) $validated['installer_id']);

        DB::transaction(function () use ($complaint, $installer, $actor, $validated) {
            $locked = CustomerComplaint::where('id', $complaint->id)->lockForUpdate()->firstOrFail();

            $updates = [
                'assigned_manager_id' => $locked->assigned_manager_id ?? ($actor->sub_role === 'manager' ? $actor->id : null),
                'assigned_installer_id' => $installer->id,
                'status' => 'installer_assigned',
                'resolved_at' => null,
            ];
            if (!empty($validated['resolution_notes'])) {
                $updates['resolution_notes'] = trim((string) $validated['resolution_notes']);
            }
            $locked->update($updates);

            AuditLogService::record($actor, 'ASSIGNED_COMPLAINT_INSTALLER', 'customer_complaints', $locked->id, [
                'complaint_code' => $locked->complaint_code,
                'installer_id' => $installer->id,
            ]);
        });

        $complaint->refresh()->load(['project:id,project_code,current_stage', 'assignedManager:id,custom_id,name', 'assignedInstaller:id,custom_id,name,phone']);
        $this->fcm->notifyComplaintInstallerAssigned($installer, $complaint);

        return $this->apiSuccess([
            'complaint' => $this->serializeStaffComplaint($complaint),
        ], "Installer {$installer->name} assigned to {$complaint->complaint_code}.");
    }

    /**
     * GET /api/installer/complaints
     * Strictly scoped to where('assigned_installer_id', auth()->id()).
     */
    public function indexInstaller(Request $request)
    {
        $user = $request->user();

        $query = CustomerComplaint::with([
            'project:id,project_code,current_stage',
            'assignedManager:id,custom_id,name,phone',
        ])
            ->where('assigned_installer_id', $user->id)
            ->orderByRaw("CASE WHEN status = 'installer_assigned' THEN 0 WHEN status != 'resolved' THEN 1 ELSE 2 END")
            ->latest('id');

        if ($request->filled('status') && in_array($request->input('status'), CustomerComplaint::STATUSES, true)) {
            $query->where('status', $request->input('status'));
        }

        $tickets = $query->paginate($this->resolvePerPage($request))->withQueryString();
        $tickets->getCollection()->transform(fn (CustomerComplaint $c) => $this->serializeStaffComplaint($c));

        return $this->apiSuccess([
            'complaints' => $tickets,
        ], 'Assigned repair tickets fetched.');
    }

    /**
     * POST /api/installer/complaints/{id}/complete
     * Installer completes on-site repair with optional GPS repair proof photo & notes -> notifies Managers & Admins.
     */
    public function completeInstaller(Request $request, int $id)
    {
        $user = $request->user();
        $complaint = CustomerComplaint::findOrFail($id);

        if ((int) $complaint->assigned_installer_id !== (int) $user->id) {
            abort(403, 'This repair ticket is not assigned to you.');
        }

        if ($complaint->status === 'resolved') {
            return $this->apiError("Ticket {$complaint->complaint_code} is already resolved.", 422);
        }

        $validated = $request->validate([
            'resolution_notes' => 'nullable|string|max:3000',
            'repair_proof' => 'nullable|image|mimes:jpeg,jpg,png,webp|max:10240',
            'latitude' => 'nullable|numeric|between:-90,90',
            'longitude' => 'nullable|numeric|between:-180,180',
            'captured_at' => 'nullable|date',
            'captured_at_formatted' => 'nullable|string|max:120',
        ]);

        $proofPath = $complaint->repair_proof_r2_path;
        if ($request->hasFile('repair_proof')) {
            $lat = isset($validated['latitude']) ? (float) $validated['latitude'] : null;
            $lng = isset($validated['longitude']) ? (float) $validated['longitude'] : null;
            $cleanFilename = DocumentFilenameHelper::complaintRepairProof(
                $complaint->complaint_code,
                $complaint->consumer_name,
                'jpg'
            );
            $stored = $this->r2->stampAndUpload(
                $request->file('repair_proof'),
                "complaints/{$complaint->id}/repair-proof",
                $lat,
                $lng,
                $validated['captured_at'] ?? null,
                null,
                [
                    'consumer_name' => $complaint->consumer_name,
                    'pincode' => $complaint->pincode,
                    'address' => $complaint->address,
                    'project_code' => $complaint->complaint_code,
                ],
                $validated['captured_at_formatted'] ?? null,
                $cleanFilename,
                $lat !== null && $lng !== null
            );
            $proofPath = $stored['path'];
        }

        $notes = trim((string) ($validated['resolution_notes'] ?? ''));

        $complaint->update([
            'status' => 'resolved',
            'repair_proof_r2_path' => $proofPath,
            'resolution_notes' => $notes !== '' ? $notes : ($complaint->resolution_notes ?: 'On-site repair completed by Installer.'),
            'resolved_at' => now(),
        ]);

        AuditLogService::record($user, 'COMPLETED_COMPLAINT_REPAIR', 'customer_complaints', $complaint->id, [
            'complaint_code' => $complaint->complaint_code,
            'has_repair_proof' => !empty($proofPath),
        ]);

        $complaint->refresh()->load(['project:id,project_code,current_stage', 'assignedManager:id,custom_id,name', 'assignedInstaller:id,custom_id,name,phone']);
        $this->fcm->notifyComplaintCompleted($complaint, $user);

        return $this->apiSuccess([
            'complaint' => $this->serializeStaffComplaint($complaint),
        ], "Repair ticket {$complaint->complaint_code} marked completed.");
    }

    /**
     * Auto-link project by explicit project_code, CA number (Project / Lead / SiteAssessmentForm), or Lead phone.
     *
     * @return array{0: ?Project, 1: ?string}
     */
    private function resolveLinkedProject(?string $rawCaOrCode, ?string $rawProjectCode, string $phone): array
    {
        $caInput = trim((string) $rawCaOrCode);
        $codeInput = trim((string) $rawProjectCode);

        $project = null;
        $resolvedCa = null;

        if ($codeInput !== '') {
            $project = Project::where('project_code', strtoupper($codeInput))->first();
        }

        if (!$project && $caInput !== '') {
            if (str_starts_with(strtoupper($caInput), 'ZTR-')) {
                $project = Project::where('project_code', strtoupper($caInput))->first();
            } else {
                $resolvedCa = $caInput;
                $project = Project::whereHas('lead', fn ($q) => $q->where('ca_number', $caInput))
                    ->orWhereHas('siteAssessmentForm', fn ($q) => $q->where('ca_number', $caInput))
                    ->latest('id')
                    ->first();
            }
        }

        if (!$project) {
            $lead = Lead::where('phone', $phone)
                ->whereHas('project')
                ->with(['project', 'siteAssessmentForm:id,lead_id,ca_number'])
                ->latest('id')
                ->first();
            if ($lead && $lead->project) {
                $project = $lead->project;
                if ($resolvedCa === null) {
                    $resolvedCa = $lead->siteAssessmentForm?->ca_number ?: $lead->ca_number;
                }
            }
        }

        if ($project && $resolvedCa === null) {
            $project->loadMissing(['lead:id,ca_number', 'siteAssessmentForm:id,project_id,ca_number']);
            $resolvedCa = $project->siteAssessmentForm?->ca_number ?: $project->lead?->ca_number;
        }

        return [$project, $resolvedCa !== '' ? $resolvedCa : null];
    }

    private function serializePublicComplaint(CustomerComplaint $c): array
    {
        return [
            'id' => $c->id,
            'complaint_code' => $c->complaint_code,
            'project_code' => $c->project?->project_code,
            'consumer_name' => $c->consumer_name,
            'category' => $c->category,
            'category_label' => $c->categoryLabel(),
            'status' => $c->status,
            'status_label' => $c->statusLabel(),
            'assigned_technician_name' => $c->assignedInstaller?->name,
            'resolution_notes' => $c->resolution_notes,
            'resolved_at' => optional($c->resolved_at)->toIso8601String(),
            'created_at' => optional($c->created_at)->toIso8601String(),
        ];
    }

    private function serializeStaffComplaint(CustomerComplaint $c): array
    {
        $attachmentUrl = $c->attachment_r2_path ? $this->r2->getSignedUrl($c->attachment_r2_path) : null;
        $repairProofUrl = $c->repair_proof_r2_path ? $this->r2->getSignedUrl($c->repair_proof_r2_path) : null;
        $attachmentIsPdf = $c->attachment_r2_path
            ? strtolower(pathinfo($c->attachment_r2_path, PATHINFO_EXTENSION)) === 'pdf'
            : false;

        return [
            'id' => $c->id,
            'complaint_code' => $c->complaint_code,
            'project_id' => $c->project_id,
            'project_code' => $c->project?->project_code,
            'consumer_name' => $c->consumer_name,
            'phone' => $c->phone,
            'ca_number' => $c->ca_number ?: ($c->project?->lead?->ca_number),
            'address' => $c->address,
            'pincode' => $c->pincode,
            'category' => $c->category,
            'category_label' => $c->categoryLabel(),
            'description' => $c->description,
            'attachment_r2_url' => $attachmentUrl,
            'attachment_download_url' => $c->attachment_r2_path ? $this->r2->signedDownloadUrl('complaint_attachment', $c->id) : null,
            'attachment_filename' => $c->attachment_r2_path
                ? DocumentFilenameHelper::complaintAttachment(
                    $c->complaint_code,
                    $c->consumer_name,
                    pathinfo($c->attachment_r2_path, PATHINFO_EXTENSION) ?: 'pdf'
                )
                : null,
            'attachment_is_pdf' => $attachmentIsPdf,
            'status' => $c->status,
            'status_label' => $c->statusLabel(),
            'assigned_manager_id' => $c->assigned_manager_id,
            'assigned_manager' => $c->assignedManager ? [
                'id' => $c->assignedManager->id,
                'custom_id' => $c->assignedManager->custom_id,
                'name' => $c->assignedManager->name,
            ] : null,
            'assigned_installer_id' => $c->assigned_installer_id,
            'assigned_installer' => $c->assignedInstaller ? [
                'id' => $c->assignedInstaller->id,
                'custom_id' => $c->assignedInstaller->custom_id,
                'name' => $c->assignedInstaller->name,
                'phone' => $c->assignedInstaller->phone,
            ] : null,
            'repair_proof_r2_url' => $repairProofUrl,
            'repair_proof_download_url' => $c->repair_proof_r2_path ? $this->r2->signedDownloadUrl('complaint_repair_proof', $c->id) : null,
            'resolution_notes' => $c->resolution_notes,
            'resolved_at' => optional($c->resolved_at)->toIso8601String(),
            'created_at' => optional($c->created_at)->toIso8601String(),
            'updated_at' => optional($c->updated_at)->toIso8601String(),
        ];
    }
}
