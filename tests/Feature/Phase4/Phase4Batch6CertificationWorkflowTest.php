<?php

use App\Enums\CourseQuarterState;
use App\Enums\CourseState;
use App\Enums\EnrollmentState;
use App\Enums\RoleName;
use App\Livewire\Faculty\Courses\CertificateManagement;
use App\Livewire\Faculty\Courses\CertificationReadiness;
use App\Livewire\Student\Certificates\CertificateStatus;
use App\Models\Certificate;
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

function phase4Batch6WorkflowUser(RoleName ...$roles): User
{
    $user = User::factory()->create();

    foreach ($roles as $role) {
        $user->assignRole($role->value);
    }

    return $user;
}

function phase4Batch6WorkflowScenario(): Scenario
{
    return Scenario::query()
        ->where('code', 'MANUFACTURING')
        ->whereHas('product', fn ($query) => $query->where('code', 'CF'))
        ->firstOrFail();
}

function phase4Batch6WorkflowCourse(string $name = 'Phase 4 Batch 6 Certification Course'): Course
{
    return Course::factory()->create([
        'scenario_id' => phase4Batch6WorkflowScenario()->id,
        'name' => $name,
        'state' => CourseState::ACTIVE,
    ]);
}

function phase4Batch6WorkflowAssignFaculty(Course $course, User $faculty, string $role = 'primary'): void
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

function phase4Batch6WorkflowQuarter(Course $course, int $quarterNumber = 4): CourseQuarter
{
    return CourseQuarter::factory()->for($course)->create([
        'quarter_number' => $quarterNumber,
        'state' => CourseQuarterState::CLOSED,
        'opened_at' => now()->subDays(5),
        'closed_at' => now()->subDays(3),
    ]);
}

function phase4Batch6WorkflowFirm(Course $course, int $firmNumber, string $name): Firm
{
    return Firm::factory()->for($course)->create([
        'firm_number' => $firmNumber,
        'name' => $name,
    ]);
}

function phase4Batch6WorkflowEnrollment(User $student, Course $course, ?Firm $firm, EnrollmentState $state = EnrollmentState::ASSIGNED): Enrollment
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

function phase4Batch6WorkflowResult(CourseQuarter $quarter, Firm $firm): EngineResult
{
    return EngineResult::factory()
        ->forCourseQuarter($quarter)
        ->forFirm($firm)
        ->create([
            'results' => array_fill_keys(ManufacturingCFEngine::FIELD_KEYS, 1.0),
            'generated_at' => now()->subDays(2),
        ]);
}

function phase4Batch6WorkflowReadyFixture(): array
{
    $faculty = phase4Batch6WorkflowUser(RoleName::FACULTY);
    $coFaculty = phase4Batch6WorkflowUser(RoleName::FACULTY);
    $course = phase4Batch6WorkflowCourse();
    $quarter = phase4Batch6WorkflowQuarter($course, 4);
    $firmA = phase4Batch6WorkflowFirm($course, 1, 'Certification Firm A');
    $firmB = phase4Batch6WorkflowFirm($course, 2, 'Certification Firm B');
    $studentA = phase4Batch6WorkflowUser(RoleName::STUDENT);
    $studentB = phase4Batch6WorkflowUser(RoleName::STUDENT);
    $enrollmentA = phase4Batch6WorkflowEnrollment($studentA, $course, $firmA);
    $enrollmentB = phase4Batch6WorkflowEnrollment($studentB, $course, $firmB, EnrollmentState::ACTIVE);

    phase4Batch6WorkflowAssignFaculty($course, $faculty);
    phase4Batch6WorkflowAssignFaculty($course, $coFaculty, 'co');
    phase4Batch6WorkflowResult($quarter, $firmA);
    phase4Batch6WorkflowResult($quarter, $firmB);

    return compact('faculty', 'coFaculty', 'course', 'quarter', 'firmA', 'firmB', 'studentA', 'studentB', 'enrollmentA', 'enrollmentB');
}

it('covers the full readiness issuance management student status and revocation workflow', function () {
    ['faculty' => $faculty, 'course' => $course, 'studentA' => $studentA, 'studentB' => $studentB] = phase4Batch6WorkflowReadyFixture();

    Livewire::actingAs($faculty)
        ->test(CertificationReadiness::class, ['course' => $course])
        ->assertSee('Ready')
        ->assertSee('2 / 2')
        ->call('issueCertificates')
        ->assertSee('Issued 2 certificate record(s).')
        ->call('issueCertificates')
        ->assertSee('All ready students already have certificate records.');

    expect(Certificate::query()->count())->toBe(2);

    $certificateA = Certificate::query()->where('user_id', $studentA->id)->firstOrFail();
    $certificateB = Certificate::query()->where('user_id', $studentB->id)->firstOrFail();

    Livewire::actingAs($faculty)
        ->test(CertificateManagement::class, ['course' => $course])
        ->assertSee($certificateA->certificate_number)
        ->assertSee($certificateB->certificate_number)
        ->assertSee(Certificate::STATUS_ISSUED_PENDING_GENERATION)
        ->assertSee('Pending generation')
        ->call('beginRevocation', $certificateA->id)
        ->set('revocationReason', 'Workflow closeout review')
        ->call('revokeCertificate')
        ->assertSee('Certificate revoked successfully.')
        ->assertSee(Certificate::STATUS_REVOKED)
        ->assertSee('Workflow closeout review');

    expect(Certificate::query()->count())->toBe(2)
        ->and($certificateA->fresh()->status)->toBe(Certificate::STATUS_REVOKED)
        ->and($certificateB->fresh()->status)->toBe(Certificate::STATUS_ISSUED_PENDING_GENERATION);

    Livewire::actingAs($studentA)
        ->test(CertificateStatus::class)
        ->assertSee($certificateA->certificate_number)
        ->assertSee(Certificate::STATUS_REVOKED)
        ->assertSee('Workflow closeout review');

    Livewire::actingAs($studentB)
        ->test(CertificateStatus::class)
        ->assertSee($certificateB->certificate_number)
        ->assertSee(Certificate::STATUS_ISSUED_PENDING_GENERATION)
        ->assertDontSee('Workflow closeout review');
});

it('issues only ready students in a mixed readiness course', function () {
    $faculty = phase4Batch6WorkflowUser(RoleName::FACULTY);
    $course = phase4Batch6WorkflowCourse('Mixed Batch 6 Certification Course');
    $quarter = phase4Batch6WorkflowQuarter($course);
    $readyFirm = phase4Batch6WorkflowFirm($course, 1, 'Ready Certification Firm');
    $missingResultFirm = phase4Batch6WorkflowFirm($course, 2, 'Missing Result Certification Firm');
    $readyStudent = phase4Batch6WorkflowUser(RoleName::STUDENT);
    $noFirmStudent = phase4Batch6WorkflowUser(RoleName::STUDENT);
    $missingResultStudent = phase4Batch6WorkflowUser(RoleName::STUDENT);
    $enrolledStudent = phase4Batch6WorkflowUser(RoleName::STUDENT);
    $readyEnrollment = phase4Batch6WorkflowEnrollment($readyStudent, $course, $readyFirm);
    $noFirmEnrollment = phase4Batch6WorkflowEnrollment($noFirmStudent, $course, null);
    $missingResultEnrollment = phase4Batch6WorkflowEnrollment($missingResultStudent, $course, $missingResultFirm);
    $enrolledEnrollment = phase4Batch6WorkflowEnrollment($enrolledStudent, $course, $readyFirm, EnrollmentState::ENROLLED);
    phase4Batch6WorkflowAssignFaculty($course, $faculty);
    phase4Batch6WorkflowResult($quarter, $readyFirm);

    Livewire::actingAs($faculty)
        ->test(CertificationReadiness::class, ['course' => $course])
        ->assertSee('Engine result is missing for the latest closed quarter.')
        ->assertSee('Student is not assigned to a firm.')
        ->assertSee('Enrollment is not assigned or active.')
        ->call('issueCertificates')
        ->assertSee('Issued 1 certificate record(s).');

    expect(Certificate::query()->where('enrollment_id', $readyEnrollment->id)->exists())->toBeTrue()
        ->and(Certificate::query()->where('enrollment_id', $noFirmEnrollment->id)->exists())->toBeFalse()
        ->and(Certificate::query()->where('enrollment_id', $missingResultEnrollment->id)->exists())->toBeFalse()
        ->and(Certificate::query()->where('enrollment_id', $enrolledEnrollment->id)->exists())->toBeFalse()
        ->and(Certificate::query()->count())->toBe(1);

    Livewire::actingAs($faculty)
        ->test(CertificateManagement::class, ['course' => $course])
        ->assertSee('FLEXEE-CF-')
        ->assertSee($readyStudent->email)
        ->assertDontSee($noFirmStudent->email)
        ->assertDontSee($missingResultStudent->email)
        ->assertDontSee($enrolledStudent->email);
});

it('keeps certification pages and actions free of unapproved side effects', function () {
    ['faculty' => $faculty, 'course' => $course, 'studentA' => $studentA] = phase4Batch6WorkflowReadyFixture();
    $originalEngineResults = EngineResult::query()
        ->orderBy('id')
        ->get()
        ->mapWithKeys(fn (EngineResult $result): array => [$result->id => $result->getAttributes()])
        ->all();

    app()->instance(ManufacturingCFEngine::class, new class extends ManufacturingCFEngine
    {
        public function calculate(CourseQuarter $quarter): array
        {
            throw new RuntimeException('certification pages must not run the engine');
        }
    });

    Livewire::actingAs($faculty)
        ->test(CertificationReadiness::class, ['course' => $course])
        ->assertSee('Ready');

    expect(Certificate::query()->count())->toBe(0);

    Livewire::actingAs($faculty)
        ->test(CertificationReadiness::class, ['course' => $course])
        ->call('issueCertificates')
        ->assertSee('Issued 2 certificate record(s).');

    $certificate = Certificate::query()->where('user_id', $studentA->id)->firstOrFail();
    $originalCertificateCount = Certificate::query()->count();

    Livewire::actingAs($faculty)
        ->test(CertificateManagement::class, ['course' => $course])
        ->assertSee($certificate->certificate_number);

    Livewire::actingAs($studentA)
        ->test(CertificateStatus::class)
        ->assertSee($certificate->certificate_number);

    expect(Certificate::query()->count())->toBe($originalCertificateCount)
        ->and(EngineResult::query()->count())->toBe(count($originalEngineResults))
        ->and(EngineResult::query()->orderBy('id')->get()->mapWithKeys(fn (EngineResult $result): array => [$result->id => $result->getAttributes()])->all())->toBe($originalEngineResults);

    Livewire::actingAs($faculty)
        ->test(CertificateManagement::class, ['course' => $course])
        ->call('beginRevocation', $certificate->id)
        ->set('revocationReason', 'No side effects')
        ->call('revokeCertificate');

    expect(Certificate::query()->count())->toBe($originalCertificateCount)
        ->and(Certificate::query()->whereKey($certificate->id)->exists())->toBeTrue()
        ->and(Route::has('faculty.courses.certificates.pdf'))->toBeFalse()
        ->and(Route::has('faculty.courses.certificates.download'))->toBeFalse()
        ->and(Route::has('faculty.courses.certificates.email'))->toBeFalse()
        ->and(Route::has('faculty.courses.certificates.template'))->toBeFalse()
        ->and(Route::has('faculty.courses.certificates.reissue'))->toBeFalse()
        ->and(Route::has('student.certificate.download'))->toBeTrue()
        ->and(Route::has('student.certificates.download'))->toBeFalse();
});
