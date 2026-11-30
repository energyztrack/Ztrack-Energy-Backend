<?php

namespace Database\Factories;

use App\Models\Project;
use Illuminate\Database\Eloquent\Factories\Factory;

class ProjectStageFactory extends Factory
{
    public function definition()
    {
        return [
            'project_id' => Project::factory(),
            'order' => 1,
            'stage_key' => 'before_site',
            'name' => 'Before Site Inspection',
            'name_hi' => 'साइट निरीक्षण (कार्य से पहले)',
            'is_completed' => false,
            'notes' => $this->faker->sentence(),
        ];
    }

    public function completed()
    {
        return $this->state(fn () => [
            'is_completed' => true,
            'completed_at' => now(),
        ]);
    }
}
