<?php

use App\Enums\CourseQuarterState;
use App\Enums\CourseState;
use App\Enums\EnrollmentState;
use App\Enums\RoleName;
use App\Livewire\Student\Dashboard;
use App\Livewire\Student\Results\BalanceSheet;
use App\Livewire\Student\Results\CashFlowStatement;
use App\Livewire\Student\Results\FinancialResults;
use App\Livewire\Student\Results\IncomeStatement;
use App\Livewire\Student\Results\Notes;
use App\Models\Course;
use App\Models\CourseFaculty;
use App\Models\CourseQuarter;
use App\Models\EngineResult;
use App\Models\Enrollment;
use App\Models\Firm;
use App\Models\FirmTeamMember;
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

function task102AuthUser(RoleName ...$roles): User
{
    $user = User::factory()->create();

    foreach ($roles as $role) {
        $user->assignRole($role->value);
    }

    return $user;
}

function task102AuthScenario(): Scenario
{
    return Scenario::query()
        ->where('code', 'MANUFACTURING')
        ->whereHas('product', fn ($query) => $query->where('code', 'CF'))
        ->firstOrFail();
}

function task102AuthCourse(string $name): Course
{
    return Course::factory()->create([
        'scenario_id' => task102AuthScenario()->id,
        'name' => $name,
        'state' => CourseState::ACTIVE,
    ]);
}

function task102AuthQuarter(Course $course, int $quarterNumber = 1, CourseQuarterState $state = CourseQuarterState::CLOSED): CourseQuarter
{
    return CourseQuarter::factory()->for($course)->create([
        'quarter_number' => $quarterNumber,
        'state' => $state,
        'opened_at' => now()->subDays(2),
        'closed_at' => $state === CourseQuarterState::CLOSED ? now()->subDay() : null,
    ]);
}

function task102AuthFirm(Course $course, int $firmNumber, string $name): Firm
{
    return Firm::factory()->for($course)->create([
        'firm_number' => $firmNumber,
        'name' => $name,
    ]);
}

function task102AuthAssign(User $student, Course $course, Firm $firm, EnrollmentState $state = EnrollmentState::ASSIGNED): Enrollment
{
    $enrollment = Enrollment::factory()->forCourse($course)->create([
        'user_id' => $student->id,
        'state' => $state,
        'assigned_to_firm_id' => $firm->id,
        'assigned_at' => now(),
        'registered_at' => now(),
    ]);

    FirmTeamMember::factory()->for($firm)->for($student)->create([
        'active' => true,
        'removed_at' => null,
    ]);

    return $enrollment;
}

function task102AuthResult(CourseQuarter $quarter, Firm $firm, array $overrides = []): EngineResult
{
    return EngineResult::factory()
        ->forCourseQuarter($quarter)
        ->forFirm($firm)
        ->create([
            'results' => array_merge(array_fill_keys(ManufacturingCFEngine::FIELD_KEYS, 0.0), [
                'is_p1_rev' => 1000.0,
                'bs_cash' => 500.0,
                'cf_net_income' => 50.0,
                'n5_balance' => 75.0,
            ], $overrides),
            'generated_at' => now()->subDay()->setTime(13, 0),
        ]);
}

function task102AuthAssignFaculty(Course $course, User $faculty): void
{
    $course->forceFill(['primary_faculty_user_id' => $faculty->id])->save();

    CourseFaculty::query()->create([
        'course_id' => $course->id,
        'user_id' => $faculty->id,
        'role' => 'primary',
        'added_at' => now(),
    ]);
}

function task102AuthFixture(): array
{
    $studentA = task102AuthUser(RoleName::STUDENT);
    $studentB = task102AuthUser(RoleName::STUDENT);
    $otherCourseStudent = task102AuthUser(RoleName::STUDENT);
    $faculty = task102AuthUser(RoleName::FACULTY);
    $admin = task102AuthUser(RoleName::ADMIN);
    $multiRole = task102AuthUser(RoleName::STUDENT, RoleName::ADMIN);
    $course = task102AuthCourse('Task 102 Student Course');
    $otherCourse = task102AuthCourse('Task 102 Other Course');
    $quarter = task102AuthQuarter($course, 3);
    $otherQuarter = task102AuthQuarter($otherCourse, 5);
    $firmA = task102AuthFirm($course, 1, 'Scoped Firm A');
    $firmB = task102AuthFirm($course, 2, 'Scoped Firm B');
    $otherCourseFirm = task102AuthFirm($otherCourse, 1, 'Other Course Firm');

    task102AuthAssign($studentA, $course, $firmA);
    task102AuthAssign($studentB, $course, $firmB);
    task102AuthAssign($otherCourseStudent, $otherCourse, $otherCourseFirm);
    task102AuthAssign($multiRole, $course, $firmA);
    task102AuthAssignFaculty($course, $faculty);

    task102AuthResult($quarter, $firmA);
    task102AuthResult($quarter, $firmB, [
        'is_p1_rev' => 888888.0,
        'bs_cash' => 777777.0,
        'cf_net_income' => 666666.0,
        'n5_balance' => 555555.0,
    ]);
    task102AuthResult($otherQuarter, $otherCourseFirm, ['is_p1_rev' => 444444.0]);

    return compact(
        'studentA',
        'studentB',
        'otherCourseStudent',
        'faculty',
        'admin',
        'multiRole',
        'course',
        'otherCourse',
        'quarter',
        'otherQuarter',
        'firmA',
        'firmB',
        'otherCourseFirm',
    );
}

it('shows safe missing and unavailable states without creating engine results', function () {
    $student = task102AuthUser(RoleName::STUDENT);
    $course = task102AuthCourse('No Closed Student Course');
    $firm = task102AuthFirm($course, 1, 'No Closed Firm');
    task102AuthAssign($student, $course, $firm);

    Livewire::actingAs($student)
        ->test(Dashboard::class)
        ->assertSee('Results will appear after your faculty member closes a quarter.');

    Livewire::actingAs($student)
        ->test(FinancialResults::class)
        ->assertSee('Financial results are not available until a quarter is closed.');

    $quarter = task102AuthQuarter($course, 1);
    $otherFirm = task102AuthFirm($course, 2, 'Other Result Firm');
    task102AuthResult($quarter, $otherFirm);

    foreach ([
        Dashboard::class => 'Results are not available for your firm yet.',
        FinancialResults::class => 'Financial results are not available for your firm yet.',
        IncomeStatement::class => 'Income Statement is not available for your firm yet.',
        BalanceSheet::class => 'Balance Sheet is not available for your firm yet.',
        CashFlowStatement::class => 'Cash Flow Statement is not available for your firm yet.',
        Notes::class => 'Notes are not available for your firm yet.',
    ] as $component => $expectedText) {
        Livewire::actingAs($student)
            ->test($component)
            ->assertSee($expectedText)
            ->assertDontSee('Other Result Firm');
    }

    expect(EngineResult::query()->count())->toBe(1);
});

it('keeps student result pages scoped to the authenticated enrollment and resists query parameters', function () {
    $fixture = task102AuthFixture();
    $student = $fixture['studentA'];
    $course = $fixture['course'];
    $quarter = $fixture['quarter'];
    $firmA = $fixture['firmA'];
    $firmB = $fixture['firmB'];
    $otherCourse = $fixture['otherCourse'];
    $otherQuarter = $fixture['otherQuarter'];
    $otherCourseFirm = $fixture['otherCourseFirm'];

    foreach ([
        'student.results.index',
        'student.results.income-statement',
        'student.results.balance-sheet',
        'student.results.cash-flow',
        'student.results.notes',
    ] as $routeName) {
        $this->actingAs($student)
            ->get(route($routeName, [
                'course_id' => $otherCourse->id,
                'quarter_id' => $otherQuarter->id,
                'firm_id' => $otherCourseFirm->id,
                'enrollment_id' => 'not-yours',
            ]))
            ->assertOk()
            ->assertSee('Task 102 Student Course')
            ->assertSee('Scoped Firm A')
            ->assertDontSee('Task 102 Other Course')
            ->assertDontSee('Other Course Firm')
            ->assertDontSee('Scoped Firm B')
            ->assertDontSee('888,888.00')
            ->assertDontSee('777,777.00')
            ->assertDontSee('666,666.00')
            ->assertDontSee('555,555.00')
            ->assertDontSee('444,444.00');
    }

    $this->actingAs($student)
        ->get(route('faculty.courses.quarters.firms.result', [$course, $quarter, $firmA]))
        ->assertForbidden();

    $this->actingAs($student)
        ->get(route('faculty.courses.quarters.firm-comparison', [$course, $quarter]))
        ->assertForbidden();

    $this->actingAs($student)
        ->get(route('faculty.courses.quarters.firms.statement-pack', [$course, $quarter, $firmA]))
        ->assertForbidden();

    $this->actingAs($fixture['studentB'])
        ->get(route('student.results.index'))
        ->assertOk()
        ->assertSee('Scoped Firm B')
        ->assertDontSee('Scoped Firm A')
        ->assertDontSee('1,000.00');
});

it('enforces student role and enrollment boundaries', function () {
    $fixture = task102AuthFixture();
    $studentRoutes = [
        'student.results.index',
        'student.results.income-statement',
        'student.results.balance-sheet',
        'student.results.cash-flow',
        'student.results.notes',
    ];

    foreach ([$fixture['faculty'], $fixture['admin']] as $deniedUser) {
        foreach ($studentRoutes as $routeName) {
            $this->actingAs($deniedUser)
                ->get(route($routeName))
                ->assertForbidden();
        }
    }

    foreach ($studentRoutes as $routeName) {
        $this->app['auth']->guard()->logout();

        $this->get(route($routeName))
            ->assertRedirect(route('login'));

        $this->actingAs($fixture['multiRole'])
            ->get(route($routeName))
            ->assertOk()
            ->assertSee('Task 102 Student Course')
            ->assertSee('Scoped Firm A');
    }
});

it('keeps student result route boundaries explicit', function () {
    $approvedStudentRoutes = [
        'student.results.index',
        'student.results.income-statement',
        'student.results.balance-sheet',
        'student.results.cash-flow',
        'student.results.notes',
    ];

    foreach ($approvedStudentRoutes as $routeName) {
        expect(Route::has($routeName))->toBeTrue();
    }

    expect(Route::has('student.results.raw'))->toBeFalse()
        ->and(Route::has('student.results.result'))->toBeFalse()
        ->and(Route::has('student.results.detail'))->toBeFalse()
        ->and(Route::has('student.results.firm-comparison'))->toBeFalse()
        ->and(Route::has('student.results.comparison'))->toBeFalse()
        ->and(Route::has('student.results.statement-pack'))->toBeFalse()
        ->and(Route::has('student.results.print'))->toBeFalse()
        ->and(Route::has('student.results.export'))->toBeFalse()
        ->and(Route::has('student.results.pdf'))->toBeFalse()
        ->and(Route::has('student.results.certification'))->toBeFalse()
        ->and(Route::has('student.results.edit'))->toBeFalse()
        ->and(Route::has('faculty.courses.quarters.reopen'))->toBeFalse()
        ->and(Route::has('faculty.courses.quarters.reverse'))->toBeFalse();

    $studentResultRouteNames = collect(Route::getRoutes())
        ->map(fn ($route) => $route->getName())
        ->filter()
        ->filter(fn (string $name): bool => str_starts_with($name, 'student.results.'))
        ->values();

    expect($studentResultRouteNames->diff($approvedStudentRoutes))->toBeEmpty()
        ->and($studentResultRouteNames->filter(fn (string $name): bool => str_contains($name, 'certification')))->toBeEmpty()
        ->and($studentResultRouteNames->filter(fn (string $name): bool => str_contains($name, 'pdf')))->toBeEmpty()
        ->and($studentResultRouteNames->filter(fn (string $name): bool => str_contains($name, 'export')))->toBeEmpty()
        ->and($studentResultRouteNames->filter(fn (string $name): bool => str_contains($name, 'print')))->toBeEmpty()
        ->and($studentResultRouteNames->filter(fn (string $name): bool => str_contains($name, 'edit')))->toBeEmpty();
});
