<?php

namespace Database\Factories;

use App\Enums\FirmState;
use App\Models\Course;
use App\Models\Firm;
use App\Models\FirmTeamMember;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends \Illuminate\Database\Eloquent\Factories\Factory<\App\Models\Firm>
 */
class FirmFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'course_id' => Course::factory(),
            'firm_number' => fake()->unique()->numberBetween(1, 999),
            'name' => fake()->company(),
            'is_automated' => false,
            'engine_seed' => null,
            'state' => FirmState::ACTIVE,
        ];
    }

    public function firmNumber(int $firmNumber): static
    {
        return $this->state(fn (array $attributes) => [
            'firm_number' => $firmNumber,
        ]);
    }

    public function withTeamMembers(int $count = 2): static
    {
        return $this->afterCreating(function (Firm $firm) use ($count): void {
            FirmTeamMember::factory()->count($count)->for($firm)->create();
        });
    }

    public function automated(): static
    {
        return $this->state(fn (array $attributes) => [
            'is_automated' => true,
            'state' => FirmState::AUTOMATED,
        ]);
    }
}
