<?php

namespace Database\Factories;

use App\Enums\EnrollmentState;
use App\Models\Course;
use App\Models\Firm;
use App\Models\Invitation;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends \Illuminate\Database\Eloquent\Factories\Factory<\App\Models\Enrollment>
 */
class EnrollmentFactory extends Factory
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
            'user_id' => User::factory(),
            'invitation_id' => null,
            'state' => EnrollmentState::INVITED,
            'invited_at' => now(),
            'invited_by_faculty_id' => User::factory(),
            'registered_at' => null,
            'assigned_to_firm_id' => null,
            'assigned_at' => null,
            'paid_at' => null,
            'payment_amount' => null,
        ];
    }

    public function forCourse(Course $course): static
    {
        return $this->state(fn (array $attributes) => [
            'course_id' => $course->id,
        ]);
    }

    public function forInvitation(Invitation $invitation): static
    {
        return $this->state(fn (array $attributes) => [
            'course_id' => $invitation->course_id,
            'invitation_id' => $invitation->id,
        ]);
    }

    public function assignedToFirm(?Firm $firm = null): static
    {
        return $this->state(fn (array $attributes) => [
            'assigned_to_firm_id' => $firm?->id ?? Firm::factory(),
            'assigned_at' => now(),
            'state' => EnrollmentState::ASSIGNED,
        ]);
    }
}
