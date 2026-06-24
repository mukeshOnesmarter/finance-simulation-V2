<?php

use App\Enums\CourseQuarterState;
use App\Enums\CourseState;
use App\Enums\EnrollmentState;
use App\Enums\RoleName;
use App\Models\Course;
use App\Models\CourseQuarter;
use App\Models\EngineResult;
use App\Models\Enrollment;
use App\Models\Firm;
use App\Models\FirmTeamMember;
use App\Models\Scenario;
use App\Models\User;
use App\Services\Engines\CorporateFinance\ManufacturingCFEngine;
use App\Support\Certification\CertificationReadinessEvaluator;
use Database\Seeders\CfManufacturingScenarioSeeder;
use Database\Seeders\ProductScenarioSeeder;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

uses(TestCase::class, RefreshDatabase::class);

beforeEach(function () {
    $this->seed(RolePermissionSeeder::class);
    $this->seed(ProductScenarioSeeder::class);
    $this->seed(CfManufacturingScenarioSeeder::class);
});

function certificationReadinessUnitUser(RoleName ...$roles): User
{
    $user = User::factory()->create();

    foreach ($roles as $role) {
        $user->assignRole($role->value);
    }

    return $user;
}

function certificationReadinessUnitScenario(): Scenario
{
    return Scenario::query()
        ->where('code', 'MANUFACTURING')
        ->whereHas('product', fn ($query) => $query->where('code', 'CF'))
        ->firstOrFail();
}

function certificationReadinessUnitCourse(): Course
{
    return Course::factory()->create([
        'scenario_id' => certificationReadinessUnitScenario()->id,
        'name' => 'Readiness Unit Course',
        'state' => CourseState::ACTIVE,
    ]);
}

function certificationReadinessUnitQuarter(Course $course, int $quarterNumber = 1): CourseQuarter
{
    return CourseQuarter::factory()->for($course)->create([
        'quarter_number' => $quarterNumber,
        'state' => CourseQuarterState::CLOSED,
        'opened_at' => now()->subDays(2),
        'closed_at' => now()->subDay(),
    ]);
}

function certificationReadinessUnitFirm(Course $course, int $firmNumber = 1, string $name = 'Readiness Firm'): Firm
{
    return Firm::factory()->for($course)->create([
        'firm_number' => $firmNumber,
        'name' => $name,
    ]);
}

function certificationReadinessUnitAssign(User $student, Course $course, ?Firm $firm, EnrollmentState $state = EnrollmentState::ASSIGNED): Enrollment
{
    $enrollment = Enrollment::factory()->forCourse($course)->create([
        'user_id' => $student->id,
        'state' => $state,
        'assigned_to_firm_id' => $firm?->id,
        'assigned_at' => $firm === null ? null : now(),
        'registered_at' => now(),
    ]);

    if ($firm !== null) {
        FirmTeamMember::factory()->for($firm)->for($student)->create([
            'active' => true,
            'removed_at' => null,
        ]);
    }

    return $enrollment;
}

function certificationReadinessUnitResult(CourseQuarter $quarter, Firm $firm): EngineResult
{
    return EngineResult::factory()
        ->forCourseQuarter($quarter)
        ->forFirm($firm)
        ->create([
            'results' => array_fill_keys(ManufacturingCFEngine::FIELD_KEYS, 0.0),
            'generated_at' => now()->subDay(),
        ]);
}

function certificationReadinessUnitEvaluate(Course $course): array
{
    return app(CertificationReadinessEvaluator::class)->evaluate($course);
}

it('marks a course with no closed quarter as not ready', function () {
    $course = certificationReadinessUnitCourse();
    $firm = certificationReadinessUnitFirm($course);
    certificationReadinessUnitAssign(certificationReadinessUnitUser(RoleName::STUDENT), $course, $firm);

    $result = certificationReadinessUnitEvaluate($course);

    expect($result['course_ready'])->toBeFalse()
        ->and($result['latest_closed_quarter'])->toBeNull()
        ->and($result['blockers'])->toContain('no_closed_quarter')
        ->and($result['firms'][0]['blockers'])->toContain('no_closed_quarter')
        ->and($result['students'][0]['blockers'])->toContain('no_closed_quarter');
});

it('marks a course ready when latest closed quarter firms results and assigned students are ready', function () {
    $course = certificationReadinessUnitCourse();
    $quarter = certificationReadinessUnitQuarter($course, 2);
    $firmA = certificationReadinessUnitFirm($course, 1, 'Ready Firm A');
    $firmB = certificationReadinessUnitFirm($course, 2, 'Ready Firm B');
    certificationReadinessUnitAssign(certificationReadinessUnitUser(RoleName::STUDENT), $course, $firmA);
    certificationReadinessUnitAssign(certificationReadinessUnitUser(RoleName::STUDENT), $course, $firmB, EnrollmentState::ACTIVE);
    certificationReadinessUnitResult($quarter, $firmA);
    certificationReadinessUnitResult($quarter, $firmB);

    $result = certificationReadinessUnitEvaluate($course);

    expect($result['course_ready'])->toBeTrue()
        ->and($result['latest_closed_quarter']->is($quarter))->toBeTrue()
        ->and($result['firm_count'])->toBe(2)
        ->and($result['firm_ready_count'])->toBe(2)
        ->and($result['student_count'])->toBe(2)
        ->and($result['student_ready_count'])->toBe(2)
        ->and($result['blockers'])->toBe([]);
});

it('marks a firm missing EngineResult as not ready', function () {
    $course = certificationReadinessUnitCourse();
    certificationReadinessUnitQuarter($course);
    $firm = certificationReadinessUnitFirm($course);
    certificationReadinessUnitAssign(certificationReadinessUnitUser(RoleName::STUDENT), $course, $firm);

    $result = certificationReadinessUnitEvaluate($course);

    expect($result['course_ready'])->toBeFalse()
        ->and($result['firms'][0]['ready'])->toBeFalse()
        ->and($result['firms'][0]['blockers'])->toContain('missing_engine_result');
});

it('marks a firm with no active members as not ready', function () {
    $course = certificationReadinessUnitCourse();
    $quarter = certificationReadinessUnitQuarter($course);
    $firm = certificationReadinessUnitFirm($course);
    certificationReadinessUnitResult($quarter, $firm);

    $result = certificationReadinessUnitEvaluate($course);

    expect($result['course_ready'])->toBeFalse()
        ->and($result['firms'][0]['active_member_count'])->toBe(0)
        ->and($result['firms'][0]['blockers'])->toContain('no_active_firm_members');
});

it('marks a student with no assigned firm as not ready', function () {
    $course = certificationReadinessUnitCourse();
    certificationReadinessUnitQuarter($course);
    certificationReadinessUnitAssign(certificationReadinessUnitUser(RoleName::STUDENT), $course, null);

    $result = certificationReadinessUnitEvaluate($course);

    expect($result['students'][0]['ready'])->toBeFalse()
        ->and($result['students'][0]['firm_id'])->toBeNull()
        ->and($result['students'][0]['blockers'])->toContain('no_assigned_firm');
});

it('marks a student whose firm lacks EngineResult as not ready', function () {
    $course = certificationReadinessUnitCourse();
    certificationReadinessUnitQuarter($course);
    $firm = certificationReadinessUnitFirm($course);
    certificationReadinessUnitAssign(certificationReadinessUnitUser(RoleName::STUDENT), $course, $firm);

    $result = certificationReadinessUnitEvaluate($course);

    expect($result['students'][0]['ready'])->toBeFalse()
        ->and($result['students'][0]['blockers'])->toContain('missing_engine_result');
});

it('marks enrollment not assigned or active as not ready', function () {
    $course = certificationReadinessUnitCourse();
    $quarter = certificationReadinessUnitQuarter($course);
    $firm = certificationReadinessUnitFirm($course);
    certificationReadinessUnitAssign(certificationReadinessUnitUser(RoleName::STUDENT), $course, $firm, EnrollmentState::ENROLLED);
    certificationReadinessUnitResult($quarter, $firm);

    $result = certificationReadinessUnitEvaluate($course);

    expect($result['students'][0]['ready'])->toBeFalse()
        ->and($result['students'][0]['blockers'])->toContain('enrollment_not_assigned_or_active');
});

it('reports counts and blockers correctly', function () {
    $course = certificationReadinessUnitCourse();
    $quarter = certificationReadinessUnitQuarter($course);
    $readyFirm = certificationReadinessUnitFirm($course, 1, 'Ready Firm');
    $missingFirm = certificationReadinessUnitFirm($course, 2, 'Missing Firm');
    certificationReadinessUnitAssign(certificationReadinessUnitUser(RoleName::STUDENT), $course, $readyFirm);
    certificationReadinessUnitAssign(certificationReadinessUnitUser(RoleName::STUDENT), $course, $missingFirm);
    certificationReadinessUnitResult($quarter, $readyFirm);

    $result = certificationReadinessUnitEvaluate($course);

    expect($result['firm_count'])->toBe(2)
        ->and($result['firm_ready_count'])->toBe(1)
        ->and($result['student_count'])->toBe(2)
        ->and($result['student_ready_count'])->toBe(1)
        ->and($result['blockers'])->toContain('missing_engine_result');
});

it('does not mutate database records', function () {
    $course = certificationReadinessUnitCourse();
    $quarter = certificationReadinessUnitQuarter($course);
    $firm = certificationReadinessUnitFirm($course);
    $enrollment = certificationReadinessUnitAssign(certificationReadinessUnitUser(RoleName::STUDENT), $course, $firm);
    $engineResult = certificationReadinessUnitResult($quarter, $firm);

    $originalCourse = $course->fresh()->getAttributes();
    $originalQuarter = $quarter->fresh()->getAttributes();
    $originalFirm = $firm->fresh()->getAttributes();
    $originalEnrollment = $enrollment->fresh()->getAttributes();
    $originalEngineResult = $engineResult->fresh()->getAttributes();

    certificationReadinessUnitEvaluate($course);

    expect($course->fresh()->getAttributes())->toBe($originalCourse)
        ->and($quarter->fresh()->getAttributes())->toBe($originalQuarter)
        ->and($firm->fresh()->getAttributes())->toBe($originalFirm)
        ->and($enrollment->fresh()->getAttributes())->toBe($originalEnrollment)
        ->and($engineResult->fresh()->getAttributes())->toBe($originalEngineResult);
});
