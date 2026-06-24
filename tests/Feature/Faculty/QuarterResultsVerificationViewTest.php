<?php

use App\Enums\CourseQuarterState;
use App\Enums\CourseState;
use App\Enums\RoleName;
use App\Livewire\Faculty\Courses\QuarterManagement;
use App\Livewire\Faculty\Courses\QuarterResults;
use App\Models\Course;
use App\Models\CourseFaculty;
use App\Models\CourseQuarter;
use App\Models\EngineResult;
use App\Models\Firm;
use App\Models\Scenario;
use App\Models\User;
use App\Services\Engines\CorporateFinance\ManufacturingCFEngine;
use Database\Seeders\CfManufacturingScenarioSeeder;
use Database\Seeders\ProductScenarioSeeder;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Support\Facades\Route;
use Livewire\Livewire;

beforeEach(function () {
    $this->seed(RolePermissionSeeder::class);
    $this->seed(ProductScenarioSeeder::class);
    $this->seed(CfManufacturingScenarioSeeder::class);
});

function quarterResultsUser(RoleName ...$roles): User
{
    $user = User::factory()->create();

    foreach ($roles as $role) {
        $user->assignRole($role->value);
    }

    return $user;
}

function quarterResultsScenario(): Scenario
{
    return Scenario::query()
        ->where('code', 'MANUFACTURING')
        ->whereHas('product', fn ($query) => $query->where('code', 'CF'))
        ->firstOrFail();
}

function quarterResultsCourse(array $attributes = []): Course
{
    return Course::factory()->create(array_merge([
        'scenario_id' => quarterResultsScenario()->id,
        'name' => 'Verification Course',
        'state' => CourseState::ACTIVE,
    ], $attributes));
}

function quarterResultsAssignFaculty(Course $course, User $faculty, string $role = 'primary'): void
{
    if ($role === 'primary') {
        $course->forceFill(['primary_faculty_user_id' => $faculty->id])->save();
    }

    CourseFaculty::query()->create([
        'course_id' => $course->id,
        'user_id' => $faculty->id,
        'role' => $role,
        'added_at' => now(),
    ]);
}

function quarterResultsQuarter(Course $course, CourseQuarterState $state = CourseQuarterState::CLOSED): CourseQuarter
{
    return CourseQuarter::factory()->for($course)->create([
        'quarter_number' => 1,
        'state' => $state,
        'opened_at' => now()->subDays(2),
        'closed_at' => $state === CourseQuarterState::CLOSED ? now()->subDay() : null,
    ]);
}

function quarterResultsFirm(Course $course, int $firmNumber, string $name): Firm
{
    return Firm::factory()->for($course)->create([
        'firm_number' => $firmNumber,
        'name' => $name,
    ]);
}

function quarterResultsPayload(?int $count = null): array
{
    $keys = $count === null
        ? ManufacturingCFEngine::FIELD_KEYS
        : array_slice(ManufacturingCFEngine::FIELD_KEYS, 0, $count);

    return array_fill_keys($keys, 1.0);
}

function quarterResultsEngineResult(CourseQuarter $quarter, Firm $firm, ?User $generatedBy = null, ?int $fieldCount = null, ?DateTimeInterface $generatedAt = null): EngineResult
{
    return EngineResult::factory()
        ->forCourseQuarter($quarter)
        ->forFirm($firm)
        ->create([
            'results' => quarterResultsPayload($fieldCount),
            'generated_at' => $generatedAt ?? now(),
            'generated_by_user_id' => $generatedBy?->id,
        ]);
}

function quarterResultsSetup(string $facultyRole = 'primary'): array
{
    $faculty = quarterResultsUser(RoleName::FACULTY);
    $generator = quarterResultsUser(RoleName::FACULTY);
    $course = quarterResultsCourse();
    $quarter = quarterResultsQuarter($course);
    $firmA = quarterResultsFirm($course, 1, 'Firm Alpha');
    $firmB = quarterResultsFirm($course, 2, 'Firm Beta');
    $firmC = quarterResultsFirm($course, 3, 'Firm Gamma');

    quarterResultsAssignFaculty($course, $faculty, $facultyRole);
    quarterResultsEngineResult($quarter, $firmA, $generator, generatedAt: now()->subDay()->setTime(9, 15));
    quarterResultsEngineResult($quarter, $firmC, null, 10, now()->subDay()->setTime(11, 45));

    return compact('faculty', 'generator', 'course', 'quarter', 'firmA', 'firmB', 'firmC');
}

it('allows assigned faculty and co-faculty to view closed quarter results', function (string $facultyRole) {
    ['faculty' => $faculty, 'generator' => $generator, 'course' => $course, 'quarter' => $quarter] = quarterResultsSetup($facultyRole);

    Livewire::actingAs($faculty)
        ->test(QuarterResults::class, ['course' => $course, 'quarter' => $quarter])
        ->assertOk()
        ->assertSee('Verification Course')
        ->assertSee('Q1')
        ->assertSee('CLOSED')
        ->assertSee($generator->name);
})->with(['primary', 'co']);

it('denies unassigned faculty students and admin-only users', function (RoleName $role) {
    $user = quarterResultsUser($role);
    ['course' => $course, 'quarter' => $quarter] = quarterResultsSetup();

    $this->actingAs($user)
        ->get(route('faculty.courses.quarters.results', [$course, $quarter]))
        ->assertForbidden();
})->with([
    RoleName::FACULTY,
    RoleName::STUDENT,
    RoleName::ADMIN,
]);

it('denies a quarter from another course', function () {
    $faculty = quarterResultsUser(RoleName::FACULTY);
    $course = quarterResultsCourse();
    $otherCourse = quarterResultsCourse();
    $otherQuarter = quarterResultsQuarter($otherCourse);
    quarterResultsAssignFaculty($course, $faculty);

    Livewire::actingAs($faculty)
        ->test(QuarterResults::class, ['course' => $course, 'quarter' => $otherQuarter])
        ->assertForbidden();
});

it('shows counts and per-firm complete missing and invalid statuses', function () {
    ['faculty' => $faculty, 'course' => $course, 'quarter' => $quarter] = quarterResultsSetup();

    Livewire::actingAs($faculty)
        ->test(QuarterResults::class, ['course' => $course, 'quarter' => $quarter])
        ->assertSee('Firms')
        ->assertSee('3')
        ->assertSee('Engine results')
        ->assertSee('2')
        ->assertSee('Missing results')
        ->assertSee('1')
        ->assertSee('Firm Alpha')
        ->assertSee('Complete')
        ->assertSee('125')
        ->assertSee('Firm Beta')
        ->assertSee('Missing')
        ->assertSee('None')
        ->assertSee('Firm Gamma')
        ->assertSee('Invalid field count')
        ->assertSee('10');
});

it('displays generated at range and generated by users safely', function () {
    ['faculty' => $faculty, 'generator' => $generator, 'course' => $course, 'quarter' => $quarter] = quarterResultsSetup();

    Livewire::actingAs($faculty)
        ->test(QuarterResults::class, ['course' => $course, 'quarter' => $quarter])
        ->assertSee('Generated range')
        ->assertSee(now()->subDay()->setTime(9, 15)->format('Y-m-d H:i'))
        ->assertSee(now()->subDay()->setTime(11, 45)->format('Y-m-d H:i'))
        ->assertSee('Generated by')
        ->assertSee($generator->name)
        ->assertSee('Not recorded');
});

it('shows a safe unavailable state for non closed quarters without creating engine results', function () {
    $faculty = quarterResultsUser(RoleName::FACULTY);
    $course = quarterResultsCourse();
    $quarter = quarterResultsQuarter($course, CourseQuarterState::OPEN);
    quarterResultsAssignFaculty($course, $faculty);
    quarterResultsFirm($course, 1, 'Open Firm');

    Livewire::actingAs($faculty)
        ->test(QuarterResults::class, ['course' => $course, 'quarter' => $quarter])
        ->assertSee('Results are not available until the quarter is closed.')
        ->assertSee('This page only verifies existing engine results and does not run the engine.')
        ->assertDontSee('Firm result verification');

    expect(EngineResult::query()->count())->toBe(0);
});

it('does not run ManufacturingCFEngine when visiting the results page', function () {
    ['faculty' => $faculty, 'course' => $course, 'quarter' => $quarter] = quarterResultsSetup();

    app()->instance(ManufacturingCFEngine::class, new class extends ManufacturingCFEngine
    {
        public function calculate(CourseQuarter $quarter): array
        {
            throw new RuntimeException('engine should not run');
        }
    });

    Livewire::actingAs($faculty)
        ->test(QuarterResults::class, ['course' => $course, 'quarter' => $quarter])
        ->assertOk()
        ->assertSee('Firm result verification');
});

it('links to results from quarter management for closed quarters only', function () {
    ['faculty' => $faculty, 'course' => $course, 'quarter' => $closedQuarter] = quarterResultsSetup();
    $openQuarter = CourseQuarter::factory()->for($course)->create([
        'quarter_number' => 2,
        'state' => CourseQuarterState::OPEN,
        'opened_at' => now(),
    ]);

    Livewire::actingAs($faculty)
        ->test(QuarterManagement::class, ['course' => $course])
        ->assertSee('View results')
        ->assertSee(route('faculty.courses.quarters.results', [$course, $closedQuarter]), false)
        ->assertDontSee(route('faculty.courses.quarters.results', [$course, $openQuarter]), false);
});

it('adds only the quarter results verification route without statement dashboard or certification routes', function () {
    expect(Route::has('faculty.courses.quarters.results'))->toBeTrue()
        ->and(Route::has('faculty.courses.quarters.statements'))->toBeFalse()
        ->and(Route::has('faculty.courses.quarters.dashboard'))->toBeFalse()
        ->and(Route::has('faculty.courses.quarters.certifications'))->toBeFalse()
        ->and(Route::has('student.courses.quarters.results'))->toBeFalse()
        ->and(Route::has('student.courses.quarters.statements'))->toBeFalse()
        ->and(Route::has('student.courses.quarters.certifications'))->toBeFalse();
});
