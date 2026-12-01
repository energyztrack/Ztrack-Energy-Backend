<?php

namespace App\Console\Commands;

use App\Models\Project;
use Illuminate\Console\Command;

class GenerateProjectCustomIds extends Command
{
    protected $signature = 'generate:project-custom-ids';
    protected $description = 'Generate project codes for existing projects';

    public function handle()
    {
        $this->info('Generating project codes for projects...');

        $projects = Project::whereNull('project_code')->get();

        foreach ($projects as $project) {
            $prefix = 'SRP';
            $lastProject = Project::withTrashed()
                ->where('project_code', 'like', $prefix . '%')
                ->orderBy('id', 'desc')
                ->first();

            $nextNumber = ($lastProject && $lastProject->project_code)
                ? ((int) substr($lastProject->project_code, 3)) + 1
                : 1;

            $project->project_code = $prefix . str_pad((string) $nextNumber, 4, '0', STR_PAD_LEFT);
            $project->save();

            $this->info("Generated project code {$project->project_code} for project #{$project->id}");
        }

        $this->info('Project codes generated successfully for all projects!');
    }
}
