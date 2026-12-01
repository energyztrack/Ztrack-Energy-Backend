<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Resources\DocumentatorProjectResource;
use App\Models\Project;
use App\Services\PdfDocumentService;
use App\Services\ProjectWorkflowService;
use App\Services\R2MediaService;
use Illuminate\Http\Request;

class DocumentatorController extends Controller
{
    public function __construct(
        private R2MediaService $r2,
        private PdfDocumentService $pdf,
        private ProjectWorkflowService $workflow
    ) {}

    /**
     * GET /api/documentator/projects
     */
    public function indexProjects(Request $request)
    {
        $user = $request->user();
        $query = Project::with([
            'lead',
            'siteAssessmentForm',
            'kycDocuments',
            'discrepancies',
            'equipmentSerials',
            'installerProofs',
            'installer:id,custom_id,name',
        ])->whereIn('current_stage', [
            'documentation',
            'subsidy_processing',
            'subsidy_collection',
        ])->latest();

        if (!$user->isAdmin()) {
            $query->where(function ($q) use ($user) {
                $q->where('documentator_id', $user->id)
                    ->orWhereNull('documentator_id');
            });
        }

        if ($request->filled('current_stage')) {
            $query->where('current_stage', $request->current_stage);
        }

        $projects = $query->paginate($request->integer('per_page', 20));
        $projects->getCollection()->transform(fn (Project $p) => (new DocumentatorProjectResource($p))->toArray($request));

        return response()->json([
            'success' => true,
            'projects' => $projects,
        ]);
    }

    /**
     * GET /api/documentator/projects/{id}
     * Returns DocumentatorProjectResource with downloadable URLs for Panel Serials, Inverter Serial,
     * Earthing Pit Connection Photos, Both Security Cheque Images, Discrepancy PDF, and Sales Executive files.
     */
    public function showProject(Request $request, int $id)
    {
        $project = Project::with([
            'lead',
            'siteAssessmentForm',
            'kycDocuments',
            'discrepancies',
            'equipmentSerials',
            'installerProofs',
            'installer:id,custom_id,name',
        ])->findOrFail($id);

        $this->authorizeDocumentator($request->user(), $project);

        return response()->json([
            'success' => true,
            'project' => (new DocumentatorProjectResource($project))->toArray($request),
        ]);
    }

    /**
     * POST /api/documentator/projects/{id}/submit-pdf
     * Uploads compiled compliance PDF (and optional notary PDF) to R2 and forwards project to Subsidy Team.
     */
    public function submitPdf(Request $request, int $id)
    {
        $project = Project::findOrFail($id);
        $this->authorizeDocumentator($request->user(), $project);

        $validated = $request->validate([
            'compiled_pdf' => 'nullable|file|mimes:pdf|max:20480',
            'documentator_compiled_pdf' => 'nullable|file|mimes:pdf|max:20480',
            'notary_pdf' => 'nullable|file|mimes:pdf,jpeg,jpg,png|max:15360',
            'notary_document_pdf' => 'nullable|file|mimes:pdf,jpeg,jpg,png|max:15360',
            'subsidy_team_id' => 'nullable|exists:users,id',
            'remarks' => 'nullable|string|max:1000',
        ]);

        $compiledFile = $request->file('compiled_pdf') ?? $request->file('documentator_compiled_pdf');
        if ($compiledFile) {
            $compiledStored = $this->r2->uploadRawFile($compiledFile, "projects/{$project->id}/documents/compiled");
        } else {
            $compiledStored = $this->pdf->generateDocumentatorCompiledPdf(
                $project,
                $request->user(),
                $validated['remarks'] ?? null
            );
        }

        $notaryFile = $request->file('notary_pdf') ?? $request->file('notary_document_pdf');
        $notaryUrl = null;
        if ($notaryFile) {
            $notaryUrl = $this->r2->uploadPhotoOrPdf($notaryFile, "projects/{$project->id}/documents/notary")['url'];
        }

        $updated = $this->workflow->forwardToSubsidyTeam(
            $project,
            $request->user(),
            $compiledStored['url'],
            $notaryUrl,
            isset($validated['subsidy_team_id']) ? (int) $validated['subsidy_team_id'] : null
        );

        return response()->json([
            'success' => true,
            'message' => "Compliance PDF submitted to R2. Project {$updated->project_code} forwarded to Subsidy Team.",
            'documentator_compiled_pdf_r2_url' => $compiledStored['url'],
            'notary_document_pdf_r2_url' => $notaryUrl,
            'project' => $updated,
        ]);
    }

    private function authorizeDocumentator($user, Project $project): void
    {
        if ($user->isAdmin()) {
            return;
        }

        if ($project->documentator_id && (int) $project->documentator_id !== (int) $user->id) {
            abort(403, 'This project is assigned to another Documentator.');
        }
    }
}
