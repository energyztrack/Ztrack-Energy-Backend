<?php

namespace Database\Factories;

use App\Models\Lead;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

class ProjectFactory extends Factory
{
    public function definition()
    {
        $capacity = $this->faker->randomElement([2.00, 3.00, 5.00, 10.00]);

        $lead = Lead::create([
            'source' => 'website_form',
            'consumer_name' => $this->faker->name(),
            'phone' => '97' . $this->faker->unique()->numerify('########'),
            'address' => $this->faker->address(),
            'pincode' => $this->faker->randomElement(['201301', '110001', '226001']),
            'state' => 'UP',
            'capacity_kw' => $capacity,
            'connection_type' => 'residential',
            'system_type' => 'On-Grid',
            'property_type' => 'RESIDENTIAL',
            'current_stage' => 'installers_onsite',
            'active_team' => 'installer',
        ]);

        return [
            'lead_id' => $lead->id,
            'installer_id' => User::factory()->employee('installer'),
            'current_stage' => 'installers_onsite',
            'active_team' => 'installer',
            'status' => 'upcoming',
            'total_value' => $capacity * 55000,
            'estimated_completion' => $this->faker->dateTimeBetween('+1 month', '+3 months'),
        ];
    }
}
