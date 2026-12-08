<?php

namespace App\Jobs;

use App\Models\Project;
use App\Models\User;
use App\Services\PdfDocumentService;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;

class GenerateProjectPdfJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 2;

    public int $timeout = 90;

    public function __construct(
        public int $projectId,
        public int $actorUserId,
        public ?string $remarks = null
    ) {}

    public function handle(PdfDocumentService $pdfs): void
    {
        $project = Project::find($this->projectId);
        $actor = User::find($this->actorUserId);
        if (!$project || !$actor) {
            return;
        }

        $stored = $pdfs->generateDocumentatorCompiledPdf($project, $actor, $this->remarks);
        if (!empty($stored['url'])) {
            $project->kycDocuments()->updateOrCreate(
                ['project_id' => $project->id],
                [
                    'lead_id' => $project->lead_id,
                    'documentator_compiled_pdf_r2_url' => $stored['url'],
                ]
            );
        }
    }
}
