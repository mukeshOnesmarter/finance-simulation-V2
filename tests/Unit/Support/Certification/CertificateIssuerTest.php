<?php

use App\Enums\CourseQuarterState;
use App\Enums\CourseState;
use App\Enums\EnrollmentState;
use App\Enums\RoleName;
use App\Models\Certificate;
use App\Models\Course;
use App\Models\CourseQuarter;
use App\Models\EngineResult;
use App\Models\Enrollment;
use App\Models\Firm;
use App\Models\FirmTeamMember;
use App\Models\Scenario;
use App\Models\User;
use App\Services\Engines\CorporateFinance\ManufacturingCFEngine;
use App\Support\Certification\CertificateIssuer;
use Database\Seeders\CfManufacturingScenarioSeeder;
use Database\Seeders\ProductScenarioSeeder;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Route;
use Tests\TestCase;

uses(TestCase::class, RefreshDatabase::class);

beforeEach(function () {
    $this->seed(RolePermissionSeeder::class);
    $this->seed(ProductScenarioSeeder::class);
    $this->seed(CfManufacturingScenarioSeeder::class);
});

function certificateIssuerUnitUser(RoleName ...$roles): User
{
    $user = User::factory()->create();

    foreach ($roles as $role) {
        $user->assignRole($role->value);
    }

    return $user;
}

function certificateIssuerUnitScenario(): Scenario
{
    return Scenario::query()
        ->where('code', 'MANUFACTURING')
        ->whereHas('product', fn ($query) => $query->where('code', 'CF'))
        ->firstOrFail();
}

function certificateIssuerUnitCourse(): Course
{
    return Course::factory()->create([
        'scenario_id' => certificateIssuerUnitScenario()->id,
        'name' => 'Certificate Issuer Course',
        'state' => CourseState::ACTIVE,
    ]);
}

function certificateIssuerUnitQuarter(Course $course, int $quarterNumber = 1): CourseQuarter
{
    return CourseQuarter::factory()->for($course)->create([
        'quarter_number' => $quarterNumber,
        'state' => CourseQuarterState::CLOSED,
        'opened_at' => now()->subDays(2),
        'closed_at' => now()->subDay(),
    ]);
}

function certificateIssuerUnitFirm(Course $course, int $firmNumber, string $name): Firm
{
    return Firm::factory()->for($course)->create([
        'firm_number' => $firmNumber,
        'name' => $name,
    ]);
}

function certificateIssuerUnitAssign(User $student, Course $course, ?Firm $firm, EnrollmentState $state = EnrollmentState::ASSIGNED): Enrollment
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

function certificateIssuerUnitResult(CourseQuarter $quarter, Firm $firm): EngineResult
{
    return EngineResult::factory()
        ->forCourseQuarter($quarter)
        ->forFirm($firm)
        ->create([
            'results' => array_fill_keys(ManufacturingCFEngine::FIELD_KEYS, 0.0),
            'generated_at' => now()->subDay(),
        ]);
}

function certificateIssuerUnitIssue(Course $course, User $issuedBy): array
{
    return app(CertificateIssuer::class)->issue($course, $issuedBy);
}

it('issues certificate for one ready student', function () {
    $course = certificateIssuerUnitCourse();
    $quarter = certificateIssuerUnitQuarter($course, 3);
    $firm = certificateIssuerUnitFirm($course, 1, 'Ready Firm');
    $student = certificateIssuerUnitUser(RoleName::STUDENT);
    $faculty = certificateIssuerUnitUser(RoleName::FACULTY);
    $enrollment = certificateIssuerUnitAssign($student, $course, $firm);
    certificateIssuerUnitResult($quarter, $firm);

    $result = certificateIssuerUnitIssue($course, $faculty);

    $certificate = Certificate::query()->sole();

    expect($result['issued_count'])->toBe(1)
        ->and($result['skipped_count'])->toBe(0)
        ->and($result['already_issued_count'])->toBe(0)
        ->and($result['certificates'])->toHaveCount(1)
        ->and($certificate->enrollment_id)->toBe($enrollment->id)
        ->and($certificate->user_id)->toBe($student->id)
        ->and($certificate->status)->toBe(Certificate::STATUS_ISSUED_PENDING_GENERATION)
        ->and($certificate->issued_at)->not->toBeNull()
        ->and($certificate->issued_by_user_id)->toBe($faculty->id)
        ->and($certificate->firm_id)->toBe($firm->id)
        ->and($certificate->course_quarter_id)->toBe($quarter->id)
        ->and($certificate->metadata['source'])->toBe('faculty_certification_readiness')
        ->and($certificate->metadata['course_name'])->toBe('Certificate Issuer Course')
        ->and($certificate->metadata['firm_name'])->toBe('Ready Firm')
        ->and($certificate->metadata['quarter_number'])->toBe(3);
});

it('skips not-ready students and creates one certificate per ready enrollment', function () {
    $course = certificateIssuerUnitCourse();
    $quarter = certificateIssuerUnitQuarter($course);
    $readyFirm = certificateIssuerUnitFirm($course, 1, 'Ready Firm');
    $blockedFirm = certificateIssuerUnitFirm($course, 2, 'Blocked Firm');
    $faculty = certificateIssuerUnitUser(RoleName::FACULTY);
    $readyEnrollment = certificateIssuerUnitAssign(certificateIssuerUnitUser(RoleName::STUDENT), $course, $readyFirm);
    $blockedEnrollment = certificateIssuerUnitAssign(certificateIssuerUnitUser(RoleName::STUDENT), $course, $blockedFirm);
    certificateIssuerUnitResult($quarter, $readyFirm);

    $result = certificateIssuerUnitIssue($course, $faculty);

    expect($result['issued_count'])->toBe(1)
        ->and($result['skipped_count'])->toBe(1)
        ->and($result['skipped'][0]['enrollment_id'])->toBe($blockedEnrollment->id)
        ->and(Certificate::query()->where('enrollment_id', $readyEnrollment->id)->exists())->toBeTrue()
        ->and(Certificate::query()->where('enrollment_id', $blockedEnrollment->id)->exists())->toBeFalse();
});

it('does not duplicate certificate on second run and reports already issued count', function () {
    $course = certificateIssuerUnitCourse();
    $quarter = certificateIssuerUnitQuarter($course);
    $firm = certificateIssuerUnitFirm($course, 1, 'Ready Firm');
    $faculty = certificateIssuerUnitUser(RoleName::FACULTY);
    certificateIssuerUnitAssign(certificateIssuerUnitUser(RoleName::STUDENT), $course, $firm);
    certificateIssuerUnitResult($quarter, $firm);

    certificateIssuerUnitIssue($course, $faculty);
    $second = certificateIssuerUnitIssue($course, $faculty);

    expect(Certificate::query()->count())->toBe(1)
        ->and($second['issued_count'])->toBe(0)
        ->and($second['already_issued_count'])->toBe(1)
        ->and($second['certificates'])->toHaveCount(1);
});

it('skips students without assigned or active enrollment and without an assigned firm', function () {
    $course = certificateIssuerUnitCourse();
    certificateIssuerUnitQuarter($course);
    $firm = certificateIssuerUnitFirm($course, 1, 'Firm');
    $faculty = certificateIssuerUnitUser(RoleName::FACULTY);
    certificateIssuerUnitAssign(certificateIssuerUnitUser(RoleName::STUDENT), $course, $firm, EnrollmentState::ENROLLED);
    certificateIssuerUnitAssign(certificateIssuerUnitUser(RoleName::STUDENT), $course, null, EnrollmentState::ASSIGNED);

    $result = certificateIssuerUnitIssue($course, $faculty);

    expect($result['issued_count'])->toBe(0)
        ->and($result['skipped_count'])->toBe(2)
        ->and(Certificate::query()->count())->toBe(0);
});

it('does not create pdf email download routes or artifacts', function () {
    $course = certificateIssuerUnitCourse();
    $quarter = certificateIssuerUnitQuarter($course);
    $firm = certificateIssuerUnitFirm($course, 1, 'Ready Firm');
    $faculty = certificateIssuerUnitUser(RoleName::FACULTY);
    certificateIssuerUnitAssign(certificateIssuerUnitUser(RoleName::STUDENT), $course, $firm);
    certificateIssuerUnitResult($quarter, $firm);

    certificateIssuerUnitIssue($course, $faculty);

    expect(Route::has('student.results.certificates'))->toBeFalse()
        ->and(Route::has('student.results.certificate-download'))->toBeFalse()
        ->and(Route::has('faculty.courses.certificates.pdf'))->toBeFalse()
        ->and(Route::has('faculty.courses.certificates.email'))->toBeFalse();
});
