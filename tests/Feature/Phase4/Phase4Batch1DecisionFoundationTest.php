<?php

use App\Enums\CourseQuarterState;
use App\Enums\CourseState;
use App\Enums\EnrollmentState;
use App\Enums\RoleName;
use App\Livewire\Faculty\Courses\QuarterManagement;
use App\Livewire\Student\Dashboard;
use App\Livewire\Student\Decisions\DecisionWorkspace;
use App\Models\Course;
use App\Models\CourseFaculty;
use App\Models\CourseQuarter;
use App\Models\CourseQuarterDecisionEnabled;
use App\Models\Enrollment;
use App\Models\Firm;
use App\Models\FirmQuarterDecision;
use App\Models\FirmTeamMember;
use App\Models\Scenario;
use App\Models\ScenarioDecisionCategory;
use App\Models\User;
use Database\Seeders\CfManufacturingScenarioSeeder;
use Database\Seeders\ProductScenarioSeeder;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Livewire\Livewire;
use Spatie\Activitylog\Models\Activity;

beforeEach(function () {
    $this->seed(RolePermissionSeeder::class);
    $this->seed(ProductScenarioSeeder::class);
    $this->seed(CfManufacturingScenarioSeeder::class);
});

function phase4FoundationUser(RoleName ...$roles): User
{
    $user = User::factory()->create();

    foreach ($roles as $role) {
        $user->assignRole($role->value);
    }

    return $user;
}

function phase4FoundationScenario(): Scenario
{
    return Scenario::query()
        ->where('code', 'MANUFACTURING')
        ->whereHas('product', fn ($query) => $query->where('code', 'CF'))
        ->firstOrFail();
}

function phase4FoundationCourse(array $attributes = []): Course
{
    return Course::factory()->create(array_merge([
        'scenario_id' => phase4FoundationScenario()->id,
        'name' => 'Phase 4 Decision Foundation Course',
        'state' => CourseState::DEPLOYED_TO_STUDENTS,
    ], $attributes));
}

function phase4FoundationAssignFaculty(Course $course, User $faculty): void
{
    $course->forceFill(['primary_faculty_user_id' => $faculty->id])->save();

    CourseFaculty::query()->create([
        'course_id' => $course->id,
        'user_id' => $faculty->id,
        'role' => 'primary',
        'added_at' => now(),
    ]);
}

function phase4FoundationAssignStudent(Course $course, User $student, ?Firm $firm = null): Firm
{
    $firm ??= Firm::factory()->for($course)->create(['firm_number' => 1, 'name' => 'Phase 4 Firm']);

    Enrollment::factory()->forCourse($course)->create([
        'user_id' => $student->id,
        'state' => EnrollmentState::ASSIGNED,
        'assigned_to_firm_id' => $firm->id,
        'assigned_at' => now(),
        'registered_at' => now(),
    ]);

    FirmTeamMember::factory()->for($firm)->for($student)->create([
        'active' => true,
        'removed_at' => null,
    ]);

    return $firm;
}

function phase4FoundationQuarter(Course $course, int $quarterNumber = 1, CourseQuarterState $state = CourseQuarterState::LOCKED): CourseQuarter
{
    return CourseQuarter::factory()->for($course)->create([
        'quarter_number' => $quarterNumber,
        'state' => $state,
    ]);
}

function phase4FoundationEnable(Course $course, string $code, bool $enabled = true, bool $readOnly = false, int $quarterNumber = 1): CourseQuarterDecisionEnabled
{
    $category = ScenarioDecisionCategory::query()
        ->where('scenario_id', $course->scenario_id)
        ->where('code', $code)
        ->firstOrFail();

    return CourseQuarterDecisionEnabled::query()->create([
        'course_id' => $course->id,
        'quarter_number' => $quarterNumber,
        'scenario_decision_category_id' => $category->id,
        'enabled' => $enabled,
        'read_only' => $readOnly,
    ]);
}

function phase4FoundationSetValues(\Livewire\Features\SupportTesting\Testable $component, array $values): \Livewire\Features\SupportTesting\Testable
{
    foreach ($values as $path => $value) {
        $component->set($path, $value);
    }

    return $component;
}

function phase4FoundationTableCount(string $table): int
{
    return Schema::hasTable($table) ? DB::table($table)->count() : 0;
}

it('proves the full Phase 4 Batch 1 student decision foundation flow end to end', function () {
    $faculty = phase4FoundationUser(RoleName::FACULTY);
    $student = phase4FoundationUser(RoleName::STUDENT);
    $course = phase4FoundationCourse();
    phase4FoundationAssignFaculty($course, $faculty);
    phase4FoundationAssignStudent($course, $student);
    $quarter = phase4FoundationQuarter($course, 1, CourseQuarterState::LOCKED);
    phase4FoundationEnable($course, 'forecasting');
    phase4FoundationEnable($course, 'pricing');

    Livewire::actingAs($faculty)
        ->test(QuarterManagement::class, ['course' => $course])
        ->call('openNextQuarter')
        ->assertHasNoErrors();

    $course->refresh();
    $quarter->refresh();

    expect($quarter->state)->toBe(CourseQuarterState::OPEN)
        ->and($course->state)->toBe(CourseState::ACTIVE);

    Livewire::actingAs($student)
        ->test(Dashboard::class)
        ->assertSee('Current Quarter Decisions')
        ->assertSee('Quarter 1')
        ->assertSee(route('student.courses.quarters.decisions', [$course, $quarter]));

    $workspace = Livewire::actingAs($student)
        ->test(DecisionWorkspace::class, ['course' => $course, 'quarter' => $quarter])
        ->assertSee('Forecasting')
        ->assertSee('Pricing');

    phase4FoundationSetValues($workspace, [
        'decisionValues.forecasting.forecast_p1_r1' => 180,
        'decisionValues.forecasting.forecast_p1_r2' => 180,
        'decisionValues.forecasting.forecast_p1_r3' => 180,
        'decisionValues.forecasting.forecast_p2_r1' => 260,
        'decisionValues.forecasting.forecast_p2_r2' => 260,
        'decisionValues.forecasting.forecast_p2_r3' => 260,
        'decisionValues.forecasting.forecast_confidence' => 'high',
    ])->call('saveDraft', 'forecasting')->assertHasNoErrors();

    $forecastingDecision = FirmQuarterDecision::query()->where('category', 'forecasting')->firstOrFail();

    expect($forecastingDecision->decisions)->toBe([
        'forecast_p1_r1' => 180,
        'forecast_p1_r2' => 180,
        'forecast_p1_r3' => 180,
        'forecast_p2_r1' => 260,
        'forecast_p2_r2' => 260,
        'forecast_p2_r3' => 260,
        'forecast_confidence' => 'high',
    ])->and($forecastingDecision->submitted_at)->toBeNull();

    $workspace->call('submitDecision', 'forecasting')->assertHasNoErrors();
    $forecastingDecision->refresh();

    expect($forecastingDecision->submitted_at)->not->toBeNull()
        ->and($forecastingDecision->submitted_by_user_id)->toBe($student->id);

    phase4FoundationSetValues($workspace, [
        'decisionValues.pricing.price_p1_r1' => 510,
        'decisionValues.pricing.price_p1_r2' => 510,
        'decisionValues.pricing.price_p1_r3' => 510,
        'decisionValues.pricing.price_p2_r1' => 860,
        'decisionValues.pricing.price_p2_r2' => 860,
        'decisionValues.pricing.price_p2_r3' => 860,
        'decisionValues.pricing.discount_policy' => 'moderate',
    ])->call('saveDraft', 'pricing')->assertHasNoErrors();

    $pricingDecision = FirmQuarterDecision::query()->where('category', 'pricing')->firstOrFail();

    expect($pricingDecision->decisions)->toBe([
        'price_p1_r1' => 510,
        'price_p1_r2' => 510,
        'price_p1_r3' => 510,
        'price_p2_r1' => 860,
        'price_p2_r2' => 860,
        'price_p2_r3' => 860,
        'discount_policy' => 'moderate',
    ]);

    $workspace->call('submitDecision', 'pricing')->assertHasNoErrors();
    $pricingDecision->refresh();

    expect($pricingDecision->submitted_at)->not->toBeNull()
        ->and($pricingDecision->submitted_by_user_id)->toBe($student->id)
        ->and(Activity::query()->where('log_name', 'course_quarter')->where('subject_id', (string) $quarter->id)->count())->toBe(1)
        ->and(Activity::query()->where('log_name', 'course_state')->where('subject_id', $course->id)->where('properties->new_state', CourseState::ACTIVE->value)->count())->toBe(1)
        ->and(Activity::query()->where('log_name', 'decision_state')->where('properties->source', 'draft')->count())->toBe(2)
        ->and(Activity::query()->where('log_name', 'decision_state')->where('properties->source', 'submit')->count())->toBe(2)
        ->and(phase4FoundationTableCount('engine_results'))->toBe(0)
        ->and(phase4FoundationTableCount('statements'))->toBe(0)
        ->and(phase4FoundationTableCount('certifications'))->toBe(0);
});
