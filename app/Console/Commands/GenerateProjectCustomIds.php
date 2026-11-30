<?php

namespace App\Console\Commands;

use App\Models\Project;
use Illuminate\Console\Command;

class GenerateProjectCustomIds extends Command
{
    protected $signature = 'generate:project-custom-ids';
    protected $description = 'Generate custom IDs for existing projects';

    public function handle()
    {
        $this->info('Generating custom IDs for projects...');

        $projects = Project::whereNull('custom_id')->get();

        foreach ($projects as $project) {
            $prefix = 'SRP';
            $lastProject = Project::withTrashed()
                ->where('custom_id', 'like', $prefix . '%')
                ->orderBy('id', 'desc')
                ->first();

            $nextNumber = ($lastProject && $lastProject->custom_id)
                ? ((int) substr($lastProject->custom_id, 3)) + 1
                : 1;

            $project->custom_id = $prefix . str_pad((string) $nextNumber, 4, '0', STR_PAD_LEFT);
            $project->save();

            $this->info("Generated custom ID {$project->custom_id} for project: {$project->name}");
        }

        $this->info('Custom IDs generated successfully for all projects!');
    }
}
