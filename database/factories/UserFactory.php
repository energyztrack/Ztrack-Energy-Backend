<?php

namespace Database\Factories;

use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

class UserFactory extends Factory
{
    public function definition()
    {
        return [
            'name' => $this->faker->name(),
            'email' => $this->faker->unique()->safeEmail(),
            'phone' => '98' . $this->faker->unique()->numerify('########'),
            'email_verified_at' => now(),
            'password' => Hash::make('password'),
            'remember_token' => Str::random(10),
            'role' => 'employee',
            'sub_role' => $this->faker->randomElement(User::SUB_ROLES),
            'assigned_pincodes' => ['201301', '110001'],
            'max_daily_visits' => 5,
            'preferred_language' => 'en',
            'is_active' => true,
        ];
    }

    public function admin()
    {
        return $this->state(fn () => [
            'role' => 'admin',
            'sub_role' => null,
        ]);
    }

    public function employee(string $subRole = 'sales_executive')
    {
        return $this->state(fn () => [
            'role' => 'employee',
            'sub_role' => $subRole,
        ]);
    }
}
