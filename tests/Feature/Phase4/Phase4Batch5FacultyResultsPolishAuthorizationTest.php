<?php

use App\Enums\CourseQuarterState;
use App\Enums\CourseState;
use App\Enums\RoleName;
use App\Livewire\Faculty\Courses\QuarterFirmComparison;
use App\Livewire\Faculty\Courses\QuarterFirmStatementPack;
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

function task101AuthUser(RoleName ...$roles): User
{
    $user = User::factory()->create();

    foreach ($roles as $role) {
        $user->assignRole($role->value);
    }

    return $user;
}

function task101AuthScenario(): Scenario
{
    return Scenario::query()
        ->where('code', 'MANUFACTURING')
        ->whereHas('product', fn ($query) => $query->where('code', 'CF'))
        ->firstOrFail();
}

function task101AuthCourse(string $name): Course
{
    return Course::factory()->create([
        'scenario_id' => task101AuthScenario()->id,
        'name' => $name,
        'state' => CourseState::ACTIVE,
    ]);
}

function task101AuthAssignFaculty(Course $course, User $faculty, string $role = 'primary'): void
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

function task101AuthQuarter(Course $course, CourseQuarterState $state = CourseQuarterState::CLOSED, int $quarterNumber = 1): CourseQuarter
{
    return CourseQuarter::factory()->for($course)->create([
        'quarter_number' => $quarterNumber,
        'state' => $state,
        'opened_at' => now()->subDays(2),
        'closed_at' => $state === CourseQuarterState::CLOSED ? now()->subDay() : null,
    ]);
}

function task101AuthFirm(Course $course, int $firmNumber, string $name): Firm
{
    return Firm::factory()->for($course)->create([
        'firm_number' => $firmNumber,
        'name' => $name,
    ]);
}

function task101AuthResult(CourseQuarter $quarter, Firm $firm): EngineResult
{
    return EngineResult::factory()
        ->forCourseQuarter($quarter)
        ->forFirm($firm)
        ->create([
            'results' => array_fill_keys(ManufacturingCFEngine::FIELD_KEYS, 0.0),
            'generated_at' => now()->subDay(),
        ]);
}

function task101AuthFixture(): array
{
    $primaryFaculty = task101AuthUser(RoleName::FACULTY);
    $coFaculty = task101AuthUser(RoleName::FACULTY);
    $unassignedFaculty = task101AuthUser(RoleName::FACULTY);
    $otherCourseFaculty = task101AuthUser(RoleName::FACULTY);
    $student = task101AuthUser(RoleName::STUDENT);
    $admin = task101AuthUser(RoleName::ADMIN);
    $course = task101AuthCourse('Task 101 Authorized Course');
    $otherCourse = task101AuthCourse('Task 101 Other Course');
    $quarter = task101AuthQuarter($course);
    $openQuarter = task101AuthQuarter($course, CourseQuarterState::OPEN, 2);
    $otherQuarter = task101AuthQuarter($otherCourse);
    $firm = task101AuthFirm($course, 1, 'Authorized Firm');
    $missingFirm = task101AuthFirm($course, 2, 'Missing Result Firm');
    $otherFirm = task101AuthFirm($otherCourse, 1, 'Other Course Firm');

    task101AuthAssignFaculty($course, $primaryFaculty);
    task101AuthAssignFaculty($course, $coFaculty, 'co');
    task101AuthAssignFaculty($otherCourse, $otherCourseFaculty);
    task101AuthResult($quarter, $firm);
    task101AuthResult($otherQuarter, $otherFirm);

    return compact(
        'primaryFaculty',
        'coFaculty',
        'unassignedFaculty',
        'otherCourseFaculty',
        'student',
        'admin',
        'course',
        'otherCourse',
        'quarter',
        'openQuarter',
        'otherQuarter',
        'firm',
        'missingFirm',
        'otherFirm',
    );
}

it('enforces faculty comparison and statement pack authorization boundaries', function () {
    $fixture = task101AuthFixture();
    $course = $fixture['course'];
    $quarter = $fixture['quarter'];
    $firm = $fixture['firm'];

    foreach ([$fixture['primaryFaculty'], $fixture['coFaculty']] as $faculty) {
        $this->actingAs($faculty)
            ->get(route('faculty.courses.quarters.firm-comparison', [$course, $quarter]))
            ->assertOk();

        $this->actingAs($faculty)
            ->get(route('faculty.courses.quarters.firms.statement-pack', [$course, $quarter, $firm]))
            ->assertOk();
    }

    foreach ([
        $fixture['unassignedFaculty'],
        $fixture['otherCourseFaculty'],
        $fixture['student'],
        $fixture['admin'],
    ] as $deniedUser) {
        $this->actingAs($deniedUser)
            ->get(route('faculty.courses.quarters.firm-comparison', [$course, $quarter]))
            ->assertForbidden();

        $this->actingAs($deniedUser)
            ->get(route('faculty.courses.quarters.firms.statement-pack', [$course, $quarter, $firm]))
            ->assertForbidden();
    }
});

it('denies wrong course quarter and firm combinations', function () {
    $fixture = task101AuthFixture();
    $faculty = $fixture['primaryFaculty'];
    $course = $fixture['course'];
    $quarter = $fixture['quarter'];
    $otherQuarter = $fixture['otherQuarter'];
    $firm = $fixture['firm'];
    $otherFirm = $fixture['otherFirm'];

    Livewire::actingAs($faculty)
        ->test(QuarterFirmComparison::class, ['course' => $course, 'quarter' => $otherQuarter])
        ->assertForbidden();

    Livewire::actingAs($faculty)
        ->test(QuarterFirmStatementPack::class, ['course' => $course, 'quarter' => $otherQuarter, 'firm' => $firm])
        ->assertForbidden();

    Livewire::actingAs($faculty)
        ->test(QuarterFirmStatementPack::class, ['course' => $course, 'quarter' => $quarter, 'firm' => $otherFirm])
        ->assertForbidden();
});

it('shows safe states for non closed quarters and missing statement pack results', function () {
    $fixture = task101AuthFixture();
    $faculty = $fixture['primaryFaculty'];
    $course = $fixture['course'];
    $openQuarter = $fixture['openQuarter'];
    $quarter = $fixture['quarter'];
    $firm = $fixture['firm'];
    $missingFirm = $fixture['missingFirm'];

    Livewire::actingAs($faculty)
        ->test(QuarterFirmComparison::class, ['course' => $course, 'quarter' => $openQuarter])
        ->assertSee('Firm comparison is not available until the quarter is closed.')
        ->assertDontSee('Comparison metrics');

    Livewire::actingAs($faculty)
        ->test(QuarterFirmStatementPack::class, ['course' => $course, 'quarter' => $openQuarter, 'firm' => $firm])
        ->assertSee('Statement pack is not available until the quarter is closed.')
        ->assertDontSee('Net Income');

    Livewire::actingAs($faculty)
        ->test(QuarterFirmStatementPack::class, ['course' => $course, 'quarter' => $quarter, 'firm' => $missingFirm])
        ->assertSee('Statement pack is not available for this firm yet.')
        ->assertDontSee('Net Income');
});

it('keeps batch 5 route boundaries explicit', function () {
    $approvedFacultyRoutes = [
        'faculty.courses.quarters.results',
        'faculty.courses.quarters.firms.result',
        'faculty.courses.quarters.firms.financial-results',
        'faculty.courses.quarters.firms.income-statement',
        'faculty.courses.quarters.firms.balance-sheet',
        'faculty.courses.quarters.firms.cash-flow',
        'faculty.courses.quarters.firms.notes',
        'faculty.courses.quarters.firm-comparison',
        'faculty.courses.quarters.firms.statement-pack',
    ];

    $approvedStudentRoutes = [
        'student.results.index',
        'student.results.income-statement',
        'student.results.balance-sheet',
        'student.results.cash-flow',
        'student.results.notes',
    ];

    foreach ([...$approvedFacultyRoutes, ...$approvedStudentRoutes] as $routeName) {
        expect(Route::has($routeName))->toBeTrue();
    }

    expect(Route::has('student.results.raw'))->toBeFalse()
        ->and(Route::has('student.results.statement-pack'))->toBeFalse()
        ->and(Route::has('student.results.print'))->toBeFalse()
        ->and(Route::has('student.results.export'))->toBeFalse()
        ->and(Route::has('student.results.pdf'))->toBeFalse()
        ->and(Route::has('faculty.courses.quarters.firms.statement-pack.pdf'))->toBeFalse()
        ->and(Route::has('faculty.courses.quarters.firms.statement-pack.export'))->toBeFalse()
        ->and(Route::has('faculty.courses.quarters.firms.statement-pack.csv'))->toBeFalse()
        ->and(Route::has('faculty.courses.quarters.firms.statement-pack.excel'))->toBeFalse()
        ->and(Route::has('faculty.courses.quarters.firms.certification'))->toBeFalse()
        ->and(Route::has('student.results.certification'))->toBeFalse()
        ->and(Route::has('faculty.courses.quarters.reopen'))->toBeFalse()
        ->and(Route::has('faculty.courses.quarters.reverse'))->toBeFalse()
        ->and(Route::has('faculty.courses.quarters.firms.result.edit'))->toBeFalse()
        ->and(Route::has('faculty.courses.quarters.firms.results.edit'))->toBeFalse();

    $resultRouteNames = collect(Route::getRoutes())
        ->map(fn ($route) => $route->getName())
        ->filter()
        ->filter(fn (string $name): bool => str_contains($name, 'result')
            || str_contains($name, 'statement-pack')
            || str_contains($name, 'firm-comparison')
            || str_contains($name, 'quarters.reopen')
            || str_contains($name, 'quarters.reverse'))
        ->values();

    expect($resultRouteNames->filter(fn (string $name): bool => str_contains($name, 'certification')))->toBeEmpty()
        ->and($resultRouteNames->filter(fn (string $name): bool => str_contains($name, 'pdf')))->toBeEmpty()
        ->and($resultRouteNames->filter(fn (string $name): bool => str_contains($name, 'export')))->toBeEmpty()
        ->and($resultRouteNames->filter(fn (string $name): bool => str_contains($name, 'reopen')))->toBeEmpty()
        ->and($resultRouteNames->filter(fn (string $name): bool => str_contains($name, 'reverse')))->toBeEmpty()
        ->and($resultRouteNames->filter(fn (string $name): bool => str_contains($name, 'edit')))->toBeEmpty();
});
