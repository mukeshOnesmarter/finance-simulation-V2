<?php

namespace Database\Factories;

use App\Models\Course;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * @extends \Illuminate\Database\Eloquent\Factories\Factory<\App\Models\Invitation>
 */
class InvitationFactory extends Factory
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
            'email' => fake()->unique()->safeEmail(),
            'token' => Str::random(40),
            'expires_at' => now()->addDays(7),
            'used_at' => null,
            'sent_at' => now(),
            'sent_by_faculty_id' => User::factory(),
            'superseded_at' => null,
            'superseded_by_invitation_id' => null,
        ];
    }

    public function forCourse(Course $course): static
    {
        return $this->state(fn (array $attributes) => [
            'course_id' => $course->id,
        ]);
    }

    public function sentBy(User $faculty): static
    {
        return $this->state(fn (array $attributes) => [
            'sent_by_faculty_id' => $faculty->id,
        ]);
    }
}
