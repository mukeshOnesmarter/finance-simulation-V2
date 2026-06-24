<?php

use App\Enums\CourseQuarterState;
use App\Enums\CourseState;
use App\Enums\RoleName;
use App\Livewire\Faculty\Courses\QuarterFirmResult;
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
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Route;
use Livewire\Livewire;

beforeEach(function () {
    $this->seed(RolePermissionSeeder::class);
    $this->seed(ProductScenarioSeeder::class);
    $this->seed(CfManufacturingScenarioSeeder::class);
});

function quarterFirmResultUser(RoleName ...$roles): User
{
    $user = User::factory()->create();

    foreach ($roles as $role) {
        $user->assignRole($role->value);
    }

    return $user;
}

function quarterFirmResultScenario(): Scenario
{
    return Scenario::query()
        ->where('code', 'MANUFACTURING')
        ->whereHas('product', fn ($query) => $query->where('code', 'CF'))
        ->firstOrFail();
}

function quarterFirmResultCourse(array $attributes = []): Course
{
    return Course::factory()->create(array_merge([
        'scenario_id' => quarterFirmResultScenario()->id,
        'name' => 'Firm Result Course',
        'state' => CourseState::ACTIVE,
    ], $attributes));
}

function quarterFirmResultAssignFaculty(Course $course, User $faculty, string $role = 'primary'): void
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

function quarterFirmResultQuarter(Course $course, CourseQuarterState $state = CourseQuarterState::CLOSED, int $quarterNumber = 1): CourseQuarter
{
    return CourseQuarter::factory()->for($course)->create([
        'quarter_number' => $quarterNumber,
        'state' => $state,
        'opened_at' => now()->subDays(2),
        'closed_at' => $state === CourseQuarterState::CLOSED ? now()->subDay() : null,
    ]);
}

function quarterFirmResultFirm(Course $course, int $firmNumber = 1, string $name = 'Detail Firm'): Firm
{
    return Firm::factory()->for($course)->create([
        'firm_number' => $firmNumber,
        'name' => $name,
    ]);
}

function quarterFirmResultPayload(?int $count = null): array
{
    $keys = $count === null
        ? ManufacturingCFEngine::FIELD_KEYS
        : array_slice(ManufacturingCFEngine::FIELD_KEYS, 0, $count);
    $payload = [];

    foreach ($keys as $index => $key) {
        $payload[$key] = (float) ($index + 1);
    }

    $payload['is_p1_rev'] = 123456.0;
    $payload['bs_cash'] = 98765.0;
    $payload['cf_net_income'] = 54321.0;
    $payload['n5_balance'] = 22222.0;

    return array_intersect_key($payload, array_flip($keys));
}

function quarterFirmResultEngineResult(CourseQuarter $quarter, Firm $firm, ?User $generatedBy = null, ?int $fieldCount = null): EngineResult
{
    return EngineResult::factory()
        ->forCourseQuarter($quarter)
        ->forFirm($firm)
        ->create([
            'results' => quarterFirmResultPayload($fieldCount),
            'generated_at' => now()->subDay()->setTime(10, 30),
            'generated_by_user_id' => $generatedBy?->id,
        ]);
}

function quarterFirmResultSetup(string $facultyRole = 'primary', ?int $fieldCount = null): array
{
    $faculty = quarterFirmResultUser(RoleName::FACULTY);
    $generator = quarterFirmResultUser(RoleName::FACULTY);
    $course = quarterFirmResultCourse();
    $quarter = quarterFirmResultQuarter($course);
    $firm = quarterFirmResultFirm($course, 1, 'Detail Firm');
    $engineResult = quarterFirmResultEngineResult($quarter, $firm, $generator, $fieldCount);
    quarterFirmResultAssignFaculty($course, $faculty, $facultyRole);

    return compact('faculty', 'generator', 'course', 'quarter', 'firm', 'engineResult');
}

it('allows assigned faculty and co-faculty to view firm result detail', function (string $facultyRole) {
    ['faculty' => $faculty, 'generator' => $generator, 'course' => $course, 'quarter' => $quarter, 'firm' => $firm] = quarterFirmResultSetup($facultyRole);

    Livewire::actingAs($faculty)
        ->test(QuarterFirmResult::class, ['course' => $course, 'quarter' => $quarter, 'firm' => $firm])
        ->assertOk()
        ->assertSee('Firm Result Course')
        ->assertSee('Q1')
        ->assertSee('Detail Firm')
        ->assertSee('CLOSED')
        ->assertSee(now()->subDay()->setTime(10, 30)->format('Y-m-d H:i'))
        ->assertSee($generator->name)
        ->assertSee('125')
        ->assertSee('Complete');
})->with(['primary', 'co']);

it('denies unassigned faculty students and admin-only users', function (RoleName $role) {
    $user = quarterFirmResultUser($role);
    ['course' => $course, 'quarter' => $quarter, 'firm' => $firm] = quarterFirmResultSetup();

    $this->actingAs($user)
        ->get(route('faculty.courses.quarters.firms.result', [$course, $quarter, $firm]))
        ->assertForbidden();
})->with([
    RoleName::FACULTY,
    RoleName::STUDENT,
    RoleName::ADMIN,
]);

it('denies quarters and firms from another course', function (string $mismatch) {
    $faculty = quarterFirmResultUser(RoleName::FACULTY);
    $course = quarterFirmResultCourse();
    $quarter = quarterFirmResultQuarter($course);
    $firm = quarterFirmResultFirm($course);
    quarterFirmResultAssignFaculty($course, $faculty);

    $otherCourse = quarterFirmResultCourse();
    $otherQuarter = quarterFirmResultQuarter($otherCourse);
    $otherFirm = quarterFirmResultFirm($otherCourse);

    $params = $mismatch === 'quarter'
        ? ['course' => $course, 'quarter' => $otherQuarter, 'firm' => $firm]
        : ['course' => $course, 'quarter' => $quarter, 'firm' => $otherFirm];

    Livewire::actingAs($faculty)
        ->test(QuarterFirmResult::class, $params)
        ->assertForbidden();
})->with(['quarter', 'firm']);

it('does not show engine results from another firm or quarter', function () {
    $faculty = quarterFirmResultUser(RoleName::FACULTY);
    $course = quarterFirmResultCourse();
    $quarter = quarterFirmResultQuarter($course);
    $targetFirm = quarterFirmResultFirm($course, 1, 'Target Firm');
    $otherFirm = quarterFirmResultFirm($course, 2, 'Other Firm');
    $otherQuarter = quarterFirmResultQuarter($course, CourseQuarterState::CLOSED, 2);
    quarterFirmResultAssignFaculty($course, $faculty);
    quarterFirmResultEngineResult($quarter, $otherFirm);
    quarterFirmResultEngineResult($otherQuarter, $targetFirm);

    Livewire::actingAs($faculty)
        ->test(QuarterFirmResult::class, ['course' => $course, 'quarter' => $quarter, 'firm' => $targetFirm])
        ->assertSee('Target Firm')
        ->assertSee('Missing')
        ->assertDontSee('Complete')
        ->assertDontSee('123,456.00');
});

it('shows safe unavailable state for non closed quarters without creating engine results', function () {
    $faculty = quarterFirmResultUser(RoleName::FACULTY);
    $course = quarterFirmResultCourse();
    $quarter = quarterFirmResultQuarter($course, CourseQuarterState::OPEN);
    $firm = quarterFirmResultFirm($course);
    quarterFirmResultAssignFaculty($course, $faculty);

    Livewire::actingAs($faculty)
        ->test(QuarterFirmResult::class, ['course' => $course, 'quarter' => $quarter, 'firm' => $firm])
        ->assertSee('Results are not available until the quarter is closed.')
        ->assertSee('Unavailable')
        ->assertDontSee('Income Statement');

    expect(EngineResult::query()->count())->toBe(0);
});

it('shows missing complete and invalid status safely', function () {
    $faculty = quarterFirmResultUser(RoleName::FACULTY);
    $course = quarterFirmResultCourse();
    $missingQuarter = quarterFirmResultQuarter($course, CourseQuarterState::CLOSED, 1);
    $completeQuarter = quarterFirmResultQuarter($course, CourseQuarterState::CLOSED, 2);
    $invalidQuarter = quarterFirmResultQuarter($course, CourseQuarterState::CLOSED, 3);
    $firm = quarterFirmResultFirm($course);
    quarterFirmResultAssignFaculty($course, $faculty);
    quarterFirmResultEngineResult($completeQuarter, $firm);
    quarterFirmResultEngineResult($invalidQuarter, $firm, fieldCount: 4);

    Livewire::actingAs($faculty)
        ->test(QuarterFirmResult::class, ['course' => $course, 'quarter' => $missingQuarter, 'firm' => $firm])
        ->assertSee('Missing')
        ->assertSee('No EngineResult exists for this firm and quarter.');

    Livewire::actingAs($faculty)
        ->test(QuarterFirmResult::class, ['course' => $course, 'quarter' => $completeQuarter, 'firm' => $firm])
        ->assertSee('Complete')
        ->assertSee('125');

    Livewire::actingAs($faculty)
        ->test(QuarterFirmResult::class, ['course' => $course, 'quarter' => $invalidQuarter, 'firm' => $firm])
        ->assertSee('Invalid field count')
        ->assertSee('4');
});

it('groups result fields into diagnostic sections and renders sample values', function () {
    ['faculty' => $faculty, 'course' => $course, 'quarter' => $quarter, 'firm' => $firm] = quarterFirmResultSetup();

    Livewire::actingAs($faculty)
        ->test(QuarterFirmResult::class, ['course' => $course, 'quarter' => $quarter, 'firm' => $firm])
        ->assertSee('Income Statement')
        ->assertSee('Balance Sheet')
        ->assertSee('Cash Flow')
        ->assertSee('Note 2')
        ->assertSee('Note 3')
        ->assertSee('Note 4')
        ->assertSee('Note 5')
        ->assertSee('Note 6')
        ->assertSee('is_p1_rev')
        ->assertSee('123,456.00')
        ->assertSee('bs_cash')
        ->assertSee('98,765.00')
        ->assertSee('cf_net_income')
        ->assertSee('54,321.00')
        ->assertSee('n5_balance')
        ->assertSee('22,222.00');
});

it('links from quarter results only when an engine result exists', function () {
    ['faculty' => $faculty, 'course' => $course, 'quarter' => $quarter, 'firm' => $firm] = quarterFirmResultSetup();
    $missingFirm = quarterFirmResultFirm($course, 2, 'Missing Detail Firm');

    Livewire::actingAs($faculty)
        ->test(QuarterResults::class, ['course' => $course, 'quarter' => $quarter])
        ->assertSee('View detail')
        ->assertSee(route('faculty.courses.quarters.firms.result', [$course, $quarter, $firm]), false)
        ->assertDontSee(route('faculty.courses.quarters.firms.result', [$course, $quarter, $missingFirm]), false)
        ->assertSee('Not available');
});

it('does not run ManufacturingCFEngine when viewing detail', function () {
    ['faculty' => $faculty, 'course' => $course, 'quarter' => $quarter, 'firm' => $firm] = quarterFirmResultSetup();

    app()->instance(ManufacturingCFEngine::class, new class extends ManufacturingCFEngine
    {
        public function calculate(CourseQuarter $quarter): array
        {
            throw new RuntimeException('engine should not run');
        }
    });

    Livewire::actingAs($faculty)
        ->test(QuarterFirmResult::class, ['course' => $course, 'quarter' => $quarter, 'firm' => $firm])
        ->assertSee('Complete');
});

it('does not create or modify engine results when viewing detail', function () {
    ['faculty' => $faculty, 'course' => $course, 'quarter' => $quarter, 'firm' => $firm, 'engineResult' => $engineResult] = quarterFirmResultSetup();
    $originalGeneratedAt = $engineResult->generated_at;
    $originalPayload = $engineResult->results;

    Livewire::actingAs($faculty)
        ->test(QuarterFirmResult::class, ['course' => $course, 'quarter' => $quarter, 'firm' => $firm])
        ->assertSee('Complete');

    $engineResult->refresh();

    expect(EngineResult::query()->count())->toBe(1)
        ->and($engineResult->generated_at->equalTo($originalGeneratedAt))->toBeTrue()
        ->and($engineResult->results)->toBe($originalPayload);
});

it('adds no student raw-result route or unsupported formal statement route or view', function () {
    expect(Route::has('faculty.courses.quarters.firms.result'))->toBeTrue()
        ->and(Route::has('faculty.courses.quarters.firms.income-statement'))->toBeTrue()
        ->and(Route::has('student.results.income-statement'))->toBeTrue()
        ->and(Route::has('faculty.courses.quarters.firms.balance-sheet'))->toBeTrue()
        ->and(Route::has('student.results.balance-sheet'))->toBeTrue()
        ->and(Route::has('faculty.courses.quarters.firms.cash-flow'))->toBeTrue()
        ->and(Route::has('student.results.cash-flow'))->toBeTrue()
        ->and(Route::has('student.courses.quarters.firms.result'))->toBeFalse()
        ->and(Route::has('student.courses.quarters.results'))->toBeFalse()
        ->and(Route::has('student.courses.quarters.statements'))->toBeFalse()
        ->and(Route::has('faculty.courses.quarters.statements'))->toBeFalse()
        ->and(Route::has('student.results.notes'))->toBeTrue()
        ->and(Route::has('faculty.courses.quarters.firms.notes'))->toBeTrue()
        ->and(Route::has('faculty.courses.quarters.dashboard'))->toBeFalse()
        ->and(File::exists(resource_path('views/livewire/faculty/statements')))->toBeFalse()
        ->and(File::exists(resource_path('views/livewire/student/statements')))->toBeFalse();
});
