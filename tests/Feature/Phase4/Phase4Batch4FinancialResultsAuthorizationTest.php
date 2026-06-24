<?php

use App\Enums\CourseQuarterState;
use App\Enums\CourseState;
use App\Enums\EnrollmentState;
use App\Enums\RoleName;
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

beforeEach(function () {
    $this->seed(RolePermissionSeeder::class);
    $this->seed(ProductScenarioSeeder::class);
    $this->seed(CfManufacturingScenarioSeeder::class);
});

function phase4AuthUser(RoleName ...$roles): User
{
    $user = User::factory()->create();

    foreach ($roles as $role) {
        $user->assignRole($role->value);
    }

    return $user;
}

function phase4AuthScenario(): Scenario
{
    return Scenario::query()
        ->where('code', 'MANUFACTURING')
        ->whereHas('product', fn ($query) => $query->where('code', 'CF'))
        ->firstOrFail();
}

function phase4AuthCourse(string $name = 'Phase 4 Auth Course'): Course
{
    return Course::factory()->create([
        'scenario_id' => phase4AuthScenario()->id,
        'name' => $name,
        'state' => CourseState::ACTIVE,
    ]);
}

function phase4AuthAssignFaculty(Course $course, User $faculty, string $role = 'primary'): void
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

function phase4AuthQuarter(Course $course, int $quarterNumber = 1): CourseQuarter
{
    return CourseQuarter::factory()->for($course)->create([
        'quarter_number' => $quarterNumber,
        'state' => CourseQuarterState::CLOSED,
        'opened_at' => now()->subDays(2),
        'closed_at' => now()->subDay(),
    ]);
}

function phase4AuthFirm(Course $course, int $firmNumber, string $name): Firm
{
    return Firm::factory()->for($course)->create([
        'firm_number' => $firmNumber,
        'name' => $name,
    ]);
}

function phase4AuthResult(CourseQuarter $quarter, Firm $firm): EngineResult
{
    return EngineResult::factory()
        ->forCourseQuarter($quarter)
        ->forFirm($firm)
        ->create([
            'results' => array_fill_keys(ManufacturingCFEngine::FIELD_KEYS, 0.0),
            'generated_at' => now(),
        ]);
}

function phase4AuthAssignStudent(User $student, Course $course, Firm $firm): Enrollment
{
    $enrollment = Enrollment::factory()->forCourse($course)->create([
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

    return $enrollment;
}

function phase4AuthFixture(): array
{
    $primaryFaculty = phase4AuthUser(RoleName::FACULTY);
    $coFaculty = phase4AuthUser(RoleName::FACULTY);
    $unassignedFaculty = phase4AuthUser(RoleName::FACULTY);
    $otherCourseFaculty = phase4AuthUser(RoleName::FACULTY);
    $studentA = phase4AuthUser(RoleName::STUDENT);
    $studentB = phase4AuthUser(RoleName::STUDENT);
    $admin = phase4AuthUser(RoleName::ADMIN);
    $course = phase4AuthCourse('Authorized Results Course');
    $otherCourse = phase4AuthCourse('Other Results Course');
    $quarter = phase4AuthQuarter($course);
    $otherQuarter = phase4AuthQuarter($otherCourse);
    $firmA = phase4AuthFirm($course, 1, 'Authorized Firm A');
    $firmB = phase4AuthFirm($course, 2, 'Authorized Firm B');
    $otherFirm = phase4AuthFirm($otherCourse, 1, 'Other Authorized Firm');

    phase4AuthAssignFaculty($course, $primaryFaculty);
    phase4AuthAssignFaculty($course, $coFaculty, 'co');
    phase4AuthAssignFaculty($otherCourse, $otherCourseFaculty);
    phase4AuthAssignStudent($studentA, $course, $firmA);
    phase4AuthAssignStudent($studentB, $course, $firmB);
    phase4AuthResult($quarter, $firmA);
    phase4AuthResult($quarter, $firmB);
    phase4AuthResult($otherQuarter, $otherFirm);

    return compact(
        'primaryFaculty',
        'coFaculty',
        'unassignedFaculty',
        'otherCourseFaculty',
        'studentA',
        'studentB',
        'admin',
        'course',
        'otherCourse',
        'quarter',
        'otherQuarter',
        'firmA',
        'firmB',
        'otherFirm',
    );
}

it('enforces faculty financial result route boundaries', function () {
    $fixture = phase4AuthFixture();
    $course = $fixture['course'];
    $quarter = $fixture['quarter'];
    $firmA = $fixture['firmA'];
    $firmB = $fixture['firmB'];
    $otherQuarter = $fixture['otherQuarter'];
    $otherFirm = $fixture['otherFirm'];

    $facultyRoutes = [
        'faculty.courses.quarters.results' => [$course, $quarter],
        'faculty.courses.quarters.firms.result' => [$course, $quarter, $firmA],
        'faculty.courses.quarters.firms.financial-results' => [$course, $quarter, $firmA],
        'faculty.courses.quarters.firms.income-statement' => [$course, $quarter, $firmA],
        'faculty.courses.quarters.firms.balance-sheet' => [$course, $quarter, $firmA],
        'faculty.courses.quarters.firms.cash-flow' => [$course, $quarter, $firmA],
        'faculty.courses.quarters.firms.notes' => [$course, $quarter, $firmA],
    ];

    foreach ([$fixture['primaryFaculty'], $fixture['coFaculty']] as $faculty) {
        foreach ($facultyRoutes as $routeName => $params) {
            $this->actingAs($faculty)
                ->get(route($routeName, $params))
                ->assertOk();
        }

        $this->actingAs($faculty)
            ->get(route('faculty.courses.quarters.firms.financial-results', [$course, $quarter, $firmB]))
            ->assertOk();
    }

    foreach ([$fixture['unassignedFaculty'], $fixture['otherCourseFaculty'], $fixture['studentA'], $fixture['admin']] as $deniedUser) {
        foreach ($facultyRoutes as $routeName => $params) {
            $this->actingAs($deniedUser)
                ->get(route($routeName, $params))
                ->assertForbidden();
        }
    }

    $this->actingAs($fixture['primaryFaculty'])
        ->get(route('faculty.courses.quarters.firms.financial-results', [$course, $otherQuarter, $firmA]))
        ->assertForbidden();

    $this->actingAs($fixture['primaryFaculty'])
        ->get(route('faculty.courses.quarters.firms.financial-results', [$course, $quarter, $otherFirm]))
        ->assertForbidden();
});

it('enforces student financial result route boundaries', function () {
    $fixture = phase4AuthFixture();
    $course = $fixture['course'];
    $quarter = $fixture['quarter'];
    $firmA = $fixture['firmA'];
    $firmB = $fixture['firmB'];
    $otherCourse = $fixture['otherCourse'];
    $otherQuarter = $fixture['otherQuarter'];
    $otherFirm = $fixture['otherFirm'];

    $studentRoutes = [
        'student.results.index',
        'student.results.income-statement',
        'student.results.balance-sheet',
        'student.results.cash-flow',
        'student.results.notes',
    ];

    foreach ($studentRoutes as $routeName) {
        $this->actingAs($fixture['studentA'])
            ->get(route($routeName, [
                'course_id' => $otherCourse->id,
                'quarter_id' => $otherQuarter->id,
                'firm_id' => $otherFirm->id,
                'enrollment_id' => 'not-yours',
            ]))
            ->assertOk()
            ->assertSee('Authorized Results Course')
            ->assertSee('Authorized Firm A')
            ->assertDontSee('Other Results Course')
            ->assertDontSee('Other Authorized Firm')
            ->assertDontSee('Authorized Firm B');
    }

    $this->actingAs($fixture['studentB'])
        ->get(route('student.results.index'))
        ->assertOk()
        ->assertSee('Authorized Firm B')
        ->assertDontSee('Authorized Firm A');

    foreach ([$fixture['primaryFaculty'], $fixture['admin']] as $deniedUser) {
        foreach ($studentRoutes as $routeName) {
            $this->actingAs($deniedUser)
                ->get(route($routeName))
                ->assertForbidden();
        }
    }

    $this->actingAs($fixture['studentA'])
        ->get(route('faculty.courses.quarters.firms.result', [$course, $quarter, $firmA]))
        ->assertForbidden();

    $this->actingAs($fixture['studentA'])
        ->get(route('faculty.courses.quarters.firms.financial-results', [$course, $quarter, $firmB]))
        ->assertForbidden();
});

it('keeps financial result and certification route boundaries explicit', function () {
    $approvedRoutes = [
        'faculty.courses.quarters.results',
        'faculty.courses.quarters.firms.result',
        'faculty.courses.quarters.firms.financial-results',
        'faculty.courses.quarters.firms.income-statement',
        'faculty.courses.quarters.firms.balance-sheet',
        'faculty.courses.quarters.firms.cash-flow',
        'faculty.courses.quarters.firms.notes',
        'student.results.index',
        'student.results.income-statement',
        'student.results.balance-sheet',
        'student.results.cash-flow',
        'student.results.notes',
        'student.cfx.final-results',
    ];
    $approvedCertificationReadinessRoutes = [
        'faculty.courses.certification-readiness',
    ];

    foreach ($approvedRoutes as $routeName) {
        expect(Route::has($routeName))->toBeTrue();
    }

    $routeNames = collect(Route::getRoutes())
        ->map(fn ($route) => $route->getName())
        ->filter()
        ->values();

    expect(Route::has('student.courses.quarters.firms.result'))->toBeFalse()
        ->and(Route::has('student.results.raw'))->toBeFalse()
        ->and(Route::has('student.results.edit'))->toBeFalse()
        ->and(Route::has('student.results.certification'))->toBeFalse()
        ->and(Route::has('faculty.courses.quarters.reopen'))->toBeFalse()
        ->and(Route::has('faculty.courses.quarters.reverse'))->toBeFalse()
        ->and($routeNames->filter(fn (string $name): bool => str_contains($name, 'certification') && ! in_array($name, $approvedCertificationReadinessRoutes, true)))->toBeEmpty()
        ->and($routeNames->filter(fn (string $name): bool => str_contains($name, 'results') && ! in_array($name, $approvedRoutes, true)))->toBeEmpty();
});
