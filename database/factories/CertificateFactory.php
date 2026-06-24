<?php

namespace Database\Factories;

use App\Models\Certificate;
use App\Models\Course;
use App\Models\CourseQuarter;
use App\Models\Enrollment;
use App\Models\Firm;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * @extends \Illuminate\Database\Eloquent\Factories\Factory<\App\Models\Certificate>
 */
class CertificateFactory extends Factory
{
    public function definition(): array
    {
        $course = Course::factory()->create();
        $user = User::factory()->create();
        $firm = Firm::factory()->for($course)->create();
        $enrollment = Enrollment::factory()->forCourse($course)->create([
            'user_id' => $user->id,
            'assigned_to_firm_id' => $firm->id,
        ]);

        return [
            'certificate_number' => 'FLEXEE-CF-TEST-'.Str::upper(Str::random(12)),
            'course_id' => $course->id,
            'enrollment_id' => $enrollment->id,
            'user_id' => $user->id,
            'firm_id' => $firm->id,
            'course_quarter_id' => CourseQuarter::factory()->for($course),
            'status' => Certificate::STATUS_ISSUED_PENDING_GENERATION,
            'issued_at' => now(),
            'issued_by_user_id' => User::factory(),
            'revoked_at' => null,
            'revoked_by_user_id' => null,
            'revocation_reason' => null,
            'metadata' => [],
        ];
    }

    public function forEnrollment(Enrollment $enrollment): static
    {
        return $this->state(fn (array $attributes) => [
            'course_id' => $enrollment->course_id,
            'enrollment_id' => $enrollment->id,
            'user_id' => $enrollment->user_id,
            'firm_id' => $enrollment->assigned_to_firm_id,
        ]);
    }

    public function forCourse(Course $course): static
    {
        return $this->state(fn (array $attributes) => [
            'course_id' => $course->id,
        ]);
    }

    public function forFirm(?Firm $firm): static
    {
        return $this->state(fn (array $attributes) => [
            'firm_id' => $firm?->id,
        ]);
    }

    public function forCourseQuarter(?CourseQuarter $courseQuarter): static
    {
        return $this->state(fn (array $attributes) => [
            'course_quarter_id' => $courseQuarter?->id,
        ]);
    }

    public function issuedBy(?User $user): static
    {
        return $this->state(fn (array $attributes) => [
            'issued_by_user_id' => $user?->id,
        ]);
    }

    public function revokedBy(?User $user): static
    {
        return $this->state(fn (array $attributes) => [
            'revoked_by_user_id' => $user?->id,
        ]);
    }
}
