<?php

namespace Database\Factories;

use App\Models\CourseQuarter;
use App\Models\Firm;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends \Illuminate\Database\Eloquent\Factories\Factory<\App\Models\FirmQuarterDecision>
 */
class FirmQuarterDecisionFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'course_quarter_id' => CourseQuarter::factory(),
            'firm_id' => Firm::factory(),
            'category' => fake()->randomElement(['forecasting', 'pricing', 'production']),
            'decisions' => [],
            'submitted_at' => null,
            'submitted_by_user_id' => null,
            'locked_at' => null,
        ];
    }

    public function forCourseQuarter(CourseQuarter $courseQuarter): static
    {
        return $this->state(fn (array $attributes) => [
            'course_quarter_id' => $courseQuarter->id,
        ]);
    }

    public function forFirm(Firm $firm): static
    {
        return $this->state(fn (array $attributes) => [
            'firm_id' => $firm->id,
        ]);
    }

    public function submitted(?User $user = null): static
    {
        return $this->state(fn (array $attributes) => [
            'submitted_at' => now(),
            'submitted_by_user_id' => $user?->id ?? User::factory(),
        ]);
    }
}
