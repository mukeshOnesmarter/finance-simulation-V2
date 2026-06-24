<?php

namespace Database\Factories;

use App\Enums\CourseState;
use App\Models\Course;
use App\Models\CourseFaculty;
use App\Models\CourseQuarter;
use App\Models\CourseQuarterDecisionEnabled;
use App\Models\Enrollment;
use App\Models\Firm;
use App\Models\Institution;
use App\Models\Invitation;
use App\Models\Scenario;
use App\Models\ScenarioDecisionCategory;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends \Illuminate\Database\Eloquent\Factories\Factory<\App\Models\Course>
 */
class CourseFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'scenario_id' => Scenario::factory(),
            'institution_id' => Institution::factory(),
            'primary_faculty_user_id' => User::factory(),
            'created_by_admin_user_id' => User::factory(),
            'name' => fake()->sentence(3),
            'session_code' => Course::generateSessionCode(),
            'join_code' => Course::generateJoinCode(),
            'state' => CourseState::CREATED,
            'start_date' => now()->toDateString(),
            'end_date' => now()->addWeeks(8)->toDateString(),
            'timezone' => 'UTC',
            'num_quarters' => 4,
            'num_firms' => 6,
            'days_per_quarter' => 7,
            'max_students' => 120,
            'license_fee_per_student_usd' => 49.00,
            'total_invoice_usd' => 5880.00,
            'payment_mode' => 'invoice',
            'payment_status' => 'pending',
            'ai_analysis_enabled' => false,
            'industry_config' => [],
            'deployed_to_faculty_at' => null,
            'deployed_to_students_at' => null,
            'completed_at' => null,
        ];
    }

    public function forScenario(Scenario $scenario): static
    {
        return $this->state(fn (array $attributes) => [
            'scenario_id' => $scenario->id,
        ]);
    }

    public function forInstitution(Institution $institution): static
    {
        return $this->state(fn (array $attributes) => [
            'institution_id' => $institution->id,
        ]);
    }

    public function withPrimaryFaculty(?User $faculty = null): static
    {
        return $this->state(fn (array $attributes) => [
            'primary_faculty_user_id' => $faculty?->id ?? User::factory(),
        ]);
    }

    public function withCourseFaculty(int $count = 1): static
    {
        return $this->afterCreating(function (Course $course) use ($count): void {
            for ($index = 1; $index <= $count; $index++) {
                CourseFaculty::create([
                    'course_id' => $course->id,
                    'user_id' => User::factory()->create()->id,
                    'role' => $index === 1 ? 'primary' : 'co',
                    'added_by_admin_id' => $course->created_by_admin_user_id,
                    'added_at' => now(),
                ]);
            }
        });
    }

    public function withQuarters(int $count = 4): static
    {
        return $this->afterCreating(function (Course $course) use ($count): void {
            for ($quarterNumber = 1; $quarterNumber <= $count; $quarterNumber++) {
                CourseQuarter::factory()->for($course)->create([
                    'quarter_number' => $quarterNumber,
                ]);
            }
        });
    }

    public function withDecisionEnablements(int $quarterNumber = 1): static
    {
        return $this->afterCreating(function (Course $course) use ($quarterNumber): void {
            ScenarioDecisionCategory::query()
                ->where('scenario_id', $course->scenario_id)
                ->orderBy('sort_order')
                ->get()
                ->each(function (ScenarioDecisionCategory $category) use ($course, $quarterNumber): void {
                    CourseQuarterDecisionEnabled::create([
                        'course_id' => $course->id,
                        'quarter_number' => $quarterNumber,
                        'scenario_decision_category_id' => $category->id,
                    ]);
                });
        });
    }

    public function withFirms(int $count = 2): static
    {
        return $this->afterCreating(function (Course $course) use ($count): void {
            for ($firmNumber = 1; $firmNumber <= $count; $firmNumber++) {
                Firm::factory()->for($course)->create([
                    'firm_number' => $firmNumber,
                ]);
            }
        });
    }

    public function withEnrollments(int $count = 2): static
    {
        return $this->afterCreating(function (Course $course) use ($count): void {
            Enrollment::factory()->count($count)->for($course)->create();
        });
    }

    public function withInvitations(int $count = 2): static
    {
        return $this->afterCreating(function (Course $course) use ($count): void {
            Invitation::factory()->count($count)->for($course)->create();
        });
    }
}


