<?php

namespace Database\Factories;

use App\Models\Course;
use App\Models\CourseQuarter;
use App\Models\Firm;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends \Illuminate\Database\Eloquent\Factories\Factory<\App\Models\EngineResult>
 */
class EngineResultFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        $course = Course::factory()->create();

        return [
            'course_quarter_id' => CourseQuarter::factory()->for($course),
            'firm_id' => Firm::factory()->for($course),
            'results' => [],
            'generated_at' => now(),
            'generated_by_user_id' => null,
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

    public function generatedBy(?User $user = null): static
    {
        return $this->state(fn (array $attributes) => [
            'generated_by_user_id' => $user?->id ?? User::factory(),
        ]);
    }
}