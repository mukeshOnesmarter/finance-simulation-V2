<?php

namespace Database\Factories;

use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * @extends \Illuminate\Database\Eloquent\Factories\Factory<\App\Models\Institution>
 */
class InstitutionFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'id' => (string) Str::uuid(),
            'name' => fake()->unique()->company(),
            'contact_email' => fake()->optional()->companyEmail(),
            'billing_address' => fake()->optional()->address(),
            'billing_contact_name' => fake()->optional()->name(),
            'timezone' => 'UTC',
            'default_currency' => 'USD',
            'active' => true,
        ];
    }
}
