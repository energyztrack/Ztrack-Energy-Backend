<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Document;
use App\Models\Project;
use App\Services\MediaStorageService;
use App\Services\ProjectWorkflowService;
use Illuminate\Http\Request;

class DocumentatorController extends Controller
{
    public function __construct(
        private MediaStorageService $media,
        private ProjectWorkflowService $workflow
    ) {}

    /**
     * Stage 7.1: View incoming completed installation project packets.
     */
    public function incomingProjects(Request $request)
    {
        $user = $request->user();
        $query = Project::with([
            'documents',
            'kycDocuments',
            'securityCheque',
            'installer:id,custom_id,name',
        ])->whereIn('status', [
            'installation_completed',
            'documentation_pending',
            'documentation_completed',
        ])->latest();

        if ($user->role !== 'admin') {
            $query->where(function ($q) use ($user) {
                $q->where('assigned_documentator_id', $user->id)
                    ->orWhereNull('assigned_documentator_id');
            });
        }

        return response()->json([
            'success' => true,
            'projects' => $query->paginate($request->integer('per_page', 20)),
        ]);
    }

    /**
     * Stage 7.2: Upload Agreement, Notary, and Compliance PDFs.
     */
    public function uploadDocument(Request $request, Project $project)
    {
        $this->authorizeDocumentator($request->user(), $project);

        $validated = $request->validate([
            'doc_type' => 'required|in:agreement,notary,compliance,net_metering,commissioning_certificate,other',
            'title' => 'nullable|string|max:150',
            'file' => 'required|file|mimes:pdf,jpeg,jpg,png|max:15360',
            'remarks' => 'nullable|string|max:500',
        ]);

        $stored = $this->media->storeRawFile($request->file('file'), "projects/{$project->id}/documents/{$validated['doc_type']}");

        $document = Document::create([
            'project_id' => $project->id,
            'doc_type' => $validated['doc_type'],
            'title' => $validated['title'] ?? ucfirst(str_replace('_', ' ', $validated['doc_type'])),
            'file_path' => $stored['path'],
            'mime_type' => $stored['mime_type'],
            'file_size_kb' => $stored['size_kb'],
            'uploaded_by' => $request->user()->id,
            'remarks' => $validated['remarks'] ?? null,
        ]);

        if (!$project->assigned_documentator_id && $request->user()->sub_role === 'documentator') {
            $project->update(['assigned_documentator_id' => $request->user()->id]);
        }

        return response()->json([
            'success' => true,
            'message' => ucfirst($validated['doc_type']) . ' document uploaded successfully.',
            'document' => $document,
            'file_url' => $stored['url'],
        ], 201);
    }

    /**
     * Stage 7.3: Forward verified document packet to Subsidy Acquisition Team.
     */
    public function forwardToSubsidy(Request $request, Project $project)
    {
        $this->authorizeDocumentator($request->user(), $project);

        $validated = $request->validate([
            'subsidy_user_id' => 'nullable|exists:users,id',
        ]);

        $updated = $this->workflow->forwardToSubsidyTeam(
            $project,
            $request->user(),
            $validated['subsidy_user_id'] ?? null
        );

        return response()->json([
            'success' => true,
            'message' => "Project {$updated->custom_id} forwarded to Subsidy Acquisition Team.",
            'project' => $updated,
        ]);
    }

    private function authorizeDocumentator($user, Project $project): void
    {
        if ($user->role === 'admin') {
            return;
        }

        if ($project->assigned_documentator_id && (int) $project->assigned_documentator_id !== (int) $user->id) {
            abort(403, 'This project is assigned to another Documentator.');
        }
    }
}
