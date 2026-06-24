<?php

namespace Database\Factories;

use App\Models\Product;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends \Illuminate\Database\Eloquent\Factories\Factory<\App\Models\Scenario>
 */
class ScenarioFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        $code = strtoupper(fake()->unique()->bothify('SCENARIO_####'));

        return [
            'product_id' => Product::factory(),
            'code' => $code,
            'name' => str($code)->replace('_', ' ')->title()->toString(),
            'narrative_text' => fake()->optional()->paragraphs(2, true),
            'version' => '1.0',
            'engine_class_name' => "App\\Engines\\{$code}Engine",
            'active' => true,
        ];
    }
}
