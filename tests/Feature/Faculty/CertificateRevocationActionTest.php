<?php

use App\Enums\CourseQuarterState;
use App\Enums\CourseState;
use App\Enums\EnrollmentState;
use App\Enums\RoleName;
use App\Livewire\Faculty\Courses\CertificateManagement;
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

function certificateRevocationUser(RoleName ...$roles): User
{
    $user = User::factory()->create();

    foreach ($roles as $role) {
        $user->assignRole($role->value);
    }

    return $user;
}

function certificateRevocationScenario(): Scenario
{
    return Scenario::query()
        ->where('code', 'MANUFACTURING')
        ->whereHas('product', fn ($query) => $query->where('code', 'CF'))
        ->firstOrFail();
}

function certificateRevocationCourse(string $name = 'Certificate Revocation Course'): Course
{
    return Course::factory()->create([
        'scenario_id' => certificateRevocationScenario()->id,
        'name' => $name,
        'state' => CourseState::ACTIVE,
    ]);
}

function certificateRevocationAssignFaculty(Course $course, User $faculty, string $role = 'primary'): void
{
    CourseFaculty::query()->create([
        'course_id' => $course->id,
        'user_id' => $faculty->id,
        'role' => $role,
        'added_at' => now(),
    ]);
}

function certificateRevocationQuarter(Course $course, int $quarterNumber = 3): CourseQuarter
{
    return CourseQuarter::factory()->for($course)->create([
        'quarter_number' => $quarterNumber,
        'state' => CourseQuarterState::CLOSED,
        'opened_at' => now()->subDays(4),
        'closed_at' => now()->subDays(2),
    ]);
}

function certificateRevocationFirm(Course $course, int $firmNumber, string $name): Firm
{
    return Firm::factory()->for($course)->create([
        'firm_number' => $firmNumber,
        'name' => $name,
    ]);
}

function certificateRevocationEnrollment(User $student, Course $course, Firm $firm): Enrollment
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

function certificateRevocationCertificate(Enrollment $enrollment, CourseQuarter $quarter, User $issuer, array $attributes = []): Certificate
{
    return Certificate::factory()
        ->forEnrollment($enrollment)
        ->forCourse($enrollment->course)
        ->forFirm($enrollment->assignedFirm)
        ->forCourseQuarter($quarter)
        ->issuedBy($issuer)
        ->create(array_merge([
            'certificate_number' => 'FLEXEE-CF-REVOKE-'.$enrollment->id,
            'status' => Certificate::STATUS_ISSUED_PENDING_GENERATION,
            'issued_at' => now()->subDay()->setTime(10, 20),
            'metadata' => ['source' => 'test'],
        ], $attributes));
}

function certificateRevocationFixture(string $role = 'primary'): array
{
    $faculty = certificateRevocationUser(RoleName::FACULTY);
    $issuer = certificateRevocationUser(RoleName::FACULTY);
    $course = certificateRevocationCourse();
    $quarter = certificateRevocationQuarter($course, 4);
    $firm = certificateRevocationFirm($course, 1, 'Certificate Revocation Firm');
    $student = certificateRevocationUser(RoleName::STUDENT);
    $enrollment = certificateRevocationEnrollment($student, $course, $firm);
    certificateRevocationAssignFaculty($course, $faculty, $role);
    $certificate = certificateRevocationCertificate($enrollment, $quarter, $issuer);

    return compact('faculty', 'issuer', 'course', 'quarter', 'firm', 'student', 'enrollment', 'certificate');
}

it('allows assigned faculty and co-faculty to revoke from management page', function (string $role) {
    ['faculty' => $faculty, 'course' => $course, 'certificate' => $certificate] = certificateRevocationFixture($role);

    Livewire::actingAs($faculty)
        ->test(CertificateManagement::class, ['course' => $course])
        ->call('beginRevocation', $certificate->id)
        ->set('revocationReason', '  Faculty review complete  ')
        ->call('revokeCertificate')
        ->assertSee('Certificate revoked successfully.');

    $certificate->refresh();

    expect($certificate->status)->toBe(Certificate::STATUS_REVOKED)
        ->and($certificate->revocation_reason)->toBe('Faculty review complete')
        ->and($certificate->revoked_by_user_id)->toBe($faculty->id);
})->with(['primary', 'co']);

it('denies unassigned faculty students and admin-only users at the management route', function (RoleName $role) {
    $user = certificateRevocationUser($role);
    ['course' => $course] = certificateRevocationFixture();

    $this->actingAs($user)
        ->get(route('faculty.courses.certificates', $course))
        ->assertForbidden();
})->with([RoleName::FACULTY, RoleName::STUDENT, RoleName::ADMIN]);

it('blocks cross-course certificate revocation', function () {
    ['faculty' => $faculty, 'course' => $course] = certificateRevocationFixture();
    ['certificate' => $otherCertificate] = certificateRevocationFixture();

    Livewire::actingAs($faculty)
        ->test(CertificateManagement::class, ['course' => $course])
        ->call('beginRevocation', $otherCertificate->id)
        ->assertForbidden();

    expect($otherCertificate->fresh()->status)->toBe(Certificate::STATUS_ISSUED_PENDING_GENERATION);
});

it('requires revocation reason', function () {
    ['faculty' => $faculty, 'course' => $course, 'certificate' => $certificate] = certificateRevocationFixture();

    Livewire::actingAs($faculty)
        ->test(CertificateManagement::class, ['course' => $course])
        ->call('beginRevocation', $certificate->id)
        ->set('revocationReason', '')
        ->call('revokeCertificate')
        ->assertHasErrors(['revocationReason' => 'required']);

    expect($certificate->fresh()->status)->toBe(Certificate::STATUS_ISSUED_PENDING_GENERATION);
});

it('displays revoked status details and hides revoke button for revoked certificate', function () {
    ['faculty' => $faculty, 'course' => $course, 'certificate' => $certificate] = certificateRevocationFixture();

    Livewire::actingAs($faculty)
        ->test(CertificateManagement::class, ['course' => $course])
        ->call('beginRevocation', $certificate->id)
        ->set('revocationReason', 'Policy issue')
        ->call('revokeCertificate')
        ->assertSee(Certificate::STATUS_REVOKED)
        ->assertSee('Policy issue')
        ->assertSee('Revoked')
        ->assertDontSee('Revoke</button>', false);
});

it('does not delete or duplicate certificates', function () {
    ['faculty' => $faculty, 'course' => $course, 'certificate' => $certificate] = certificateRevocationFixture();

    Livewire::actingAs($faculty)
        ->test(CertificateManagement::class, ['course' => $course])
        ->call('beginRevocation', $certificate->id)
        ->set('revocationReason', 'Still stored')
        ->call('revokeCertificate');

    expect(Certificate::query()->count())->toBe(1)
        ->and(Certificate::query()->whereKey($certificate->id)->exists())->toBeTrue();
});

it('does not modify EngineResult rows or run ManufacturingCFEngine', function () {
    ['faculty' => $faculty, 'course' => $course, 'quarter' => $quarter, 'firm' => $firm, 'certificate' => $certificate] = certificateRevocationFixture();
    $engineResult = EngineResult::factory()
        ->forCourseQuarter($quarter)
        ->forFirm($firm)
        ->create([
            'results' => array_fill_keys(ManufacturingCFEngine::FIELD_KEYS, 1.0),
            'generated_at' => now()->subDay(),
        ]);
    $originalEngineResult = $engineResult->fresh()->getAttributes();

    app()->instance(ManufacturingCFEngine::class, new class extends ManufacturingCFEngine
    {
        public function calculate(CourseQuarter $quarter): array
        {
            throw new RuntimeException('certificate revocation must not run the engine');
        }
    });

    Livewire::actingAs($faculty)
        ->test(CertificateManagement::class, ['course' => $course])
        ->call('beginRevocation', $certificate->id)
        ->set('revocationReason', 'No engine side effects')
        ->call('revokeCertificate');

    expect($engineResult->fresh()->getAttributes())->toBe($originalEngineResult);
});

it('does not add pdf download email or template routes and buttons', function () {
    ['faculty' => $faculty, 'course' => $course, 'certificate' => $certificate] = certificateRevocationFixture();

    Livewire::actingAs($faculty)
        ->test(CertificateManagement::class, ['course' => $course])
        ->call('beginRevocation', $certificate->id)
        ->set('revocationReason', 'Check routes')
        ->call('revokeCertificate')
        ->assertDontSee('Download Certificate')
        ->assertDontSee('Generate PDF')
        ->assertDontSee('Email Certificate');

    expect(Route::has('faculty.courses.certificates.pdf'))->toBeFalse()
        ->and(Route::has('faculty.courses.certificates.download'))->toBeFalse()
        ->and(Route::has('faculty.courses.certificates.email'))->toBeFalse()
        ->and(Route::has('faculty.courses.certificates.template'))->toBeFalse()
        ->and(Route::has('student.certificate.download'))->toBeTrue()
        ->and(Route::has('student.certificates.download'))->toBeFalse();
});

it('student certificate status page shows revoked details after revocation', function () {
    ['faculty' => $faculty, 'course' => $course, 'student' => $student, 'certificate' => $certificate] = certificateRevocationFixture();

    Livewire::actingAs($faculty)
        ->test(CertificateManagement::class, ['course' => $course])
        ->call('beginRevocation', $certificate->id)
        ->set('revocationReason', 'Student-visible reason')
        ->call('revokeCertificate');

    Livewire::actingAs($student)
        ->test(CertificateStatus::class)
        ->assertSee(Certificate::STATUS_REVOKED)
        ->assertSee('Revoked status')
        ->assertSee('Student-visible reason');
});
