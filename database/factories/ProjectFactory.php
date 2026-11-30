<?php

namespace Database\Factories;

use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

class ProjectFactory extends Factory
{
    public function definition()
    {
        $capacity = $this->faker->randomElement([2.00, 3.00, 5.00, 10.00]);

        return [
            'name' => $capacity . ' kW Solar Project - ' . $this->faker->name(),
            'description' => $this->faker->sentence(),
            'consumer_name' => $this->faker->name(),
            'consumer_phone' => '97' . $this->faker->numerify('########'),
            'consumer_address' => $this->faker->address(),
            'pincode' => $this->faker->randomElement(['201301', '110001', '226001']),
            'state' => 'UP',
            'capacity_kw' => $capacity,
            'system_type' => 'On-Grid',
            'property_type' => 'RESIDENTIAL',
            'payment_mode' => $capacity <= 3.00 ? 'post_connection' : 'pre_payment',
            'assigned_to' => User::factory(),
            'total_value' => $capacity * 55000,
            'advance_payment' => 0,
            'main_payment' => 0,
            'final_payment' => 0,
            'utility_provider' => $this->faker->randomElement(['BRPL', 'BYPL', 'TATA', 'PVVNL']),
            'status' => 'upcoming',
            'progress' => 0,
            'estimated_completion' => $this->faker->dateTimeBetween('+1 month', '+3 months'),
        ];
    }
}
