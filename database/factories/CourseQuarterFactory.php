<?php

namespace Database\Factories;

use App\Enums\CourseQuarterState;
use App\Models\Course;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends \Illuminate\Database\Eloquent\Factories\Factory<\App\Models\CourseQuarter>
 */
class CourseQuarterFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        $startDate = now()->addWeeks(fake()->numberBetween(1, 8));

        return [
            'course_id' => Course::factory(),
            'quarter_number' => fake()->numberBetween(1, 8),
            'start_date' => $startDate->toDateString(),
            'end_date' => $startDate->copy()->addDays(7)->toDateString(),
            'state' => CourseQuarterState::LOCKED,
            'opened_at' => null,
            'decision_deadline_at' => null,
            'certification_deadline_at' => null,
            'closed_at' => null,
            'released_at' => null,
            'closed_by_user_id' => null,
            'close_reason' => null,
        ];
    }

    public function quarterNumber(int $quarterNumber): static
    {
        return $this->state(fn (array $attributes) => [
            'quarter_number' => $quarterNumber,
        ]);
    }

    public function closed(): static
    {
        return $this->state(fn (array $attributes) => [
            'state' => CourseQuarterState::CLOSED_RELEASED,
            'closed_at' => now(),
            'released_at' => now(),
            'closed_by_user_id' => User::factory(),
            'close_reason' => 'Closed for test coverage.',
        ]);
    }
}
