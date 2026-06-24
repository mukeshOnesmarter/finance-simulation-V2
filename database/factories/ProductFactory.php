<?php

namespace Database\Factories;

use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * @extends \Illuminate\Database\Eloquent\Factories\Factory<\App\Models\Product>
 */
class ProductFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        $code = strtoupper(fake()->unique()->bothify('???##'));

        return [
            'code' => $code,
            'name' => fake()->words(2, true),
            'description' => fake()->optional()->paragraph(),
            'subdomain' => Str::slug($code),
            'version' => '1.0',
            'active' => true,
        ];
    }
}
