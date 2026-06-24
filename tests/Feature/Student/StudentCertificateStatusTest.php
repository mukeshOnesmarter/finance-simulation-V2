<?php

use App\Enums\CourseQuarterState;
use App\Enums\CourseState;
use App\Enums\EnrollmentState;
use App\Enums\RoleName;
use App\Livewire\Student\Certificates\CertificateStatus;
use App\Livewire\Student\Dashboard;
use App\Models\Certificate;
use App\Models\Course;
use App\Models\CourseQuarter;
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

function studentCertificateUser(RoleName ...$roles): User
{
    $user = User::factory()->create();

    foreach ($roles as $role) {
        $user->assignRole($role->value);
    }

    return $user;
}

function studentCertificateScenario(): Scenario
{
    return Scenario::query()
        ->where('code', 'MANUFACTURING')
        ->whereHas('product', fn ($query) => $query->where('code', 'CF'))
        ->firstOrFail();
}

function studentCertificateCourse(string $name = 'Student Certificate Course'): Course
{
    return Course::factory()->create([
        'scenario_id' => studentCertificateScenario()->id,
        'name' => $name,
        'state' => CourseState::ACTIVE,
    ]);
}

function studentCertificateQuarter(Course $course, int $quarterNumber = 4): CourseQuarter
{
    return CourseQuarter::factory()->for($course)->create([
        'quarter_number' => $quarterNumber,
        'state' => CourseQuarterState::CLOSED,
        'opened_at' => now()->subDays(4),
        'closed_at' => now()->subDays(2),
    ]);
}

function studentCertificateFirm(Course $course, int $firmNumber, string $name): Firm
{
    return Firm::factory()->for($course)->create([
        'firm_number' => $firmNumber,
        'name' => $name,
    ]);
}

function studentCertificateEnrollment(User $student, Course $course, Firm $firm, EnrollmentState $state = EnrollmentState::ASSIGNED): Enrollment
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

function studentCertificateRecord(Enrollment $enrollment, CourseQuarter $quarter, User $issuer, array $attributes = []): Certificate
{
    return Certificate::factory()
        ->forEnrollment($enrollment)
        ->forCourse($enrollment->course)
        ->forFirm($enrollment->assignedFirm)
        ->forCourseQuarter($quarter)
        ->issuedBy($issuer)
        ->create(array_merge([
            'certificate_number' => 'FLEXEE-CF-STUDENT-'.substr($enrollment->id, 0, 8),
            'status' => Certificate::STATUS_ISSUED_PENDING_GENERATION,
            'issued_at' => now()->subDay()->setTime(9, 15),
            'metadata' => ['source' => 'test'],
        ], $attributes));
}

function studentCertificateFixture(array $certificateAttributes = []): array
{
    $student = studentCertificateUser(RoleName::STUDENT);
    $issuer = studentCertificateUser(RoleName::FACULTY);
    $course = studentCertificateCourse();
    $quarter = studentCertificateQuarter($course, 5);
    $firm = studentCertificateFirm($course, 1, 'Student Certificate Firm');
    $enrollment = studentCertificateEnrollment($student, $course, $firm);
    $certificate = studentCertificateRecord($enrollment, $quarter, $issuer, $certificateAttributes);

    return compact('student', 'issuer', 'course', 'quarter', 'firm', 'enrollment', 'certificate');
}

it('lets a student with certificate view the status page', function () {
    ['student' => $student, 'certificate' => $certificate, 'course' => $course, 'firm' => $firm] = studentCertificateFixture();

    Livewire::actingAs($student)
        ->test(CertificateStatus::class)
        ->assertOk()
        ->assertSee('Certificate Record Found')
        ->assertSee($certificate->certificate_number)
        ->assertSee(Certificate::STATUS_ISSUED_PENDING_GENERATION)
        ->assertSee($course->name)
        ->assertSee($firm->name)
        ->assertSee($certificate->issued_at->format('Y-m-d H:i'))
        ->assertSee('Certificate PDF is not available yet.');
});

it('shows course firm quarter and issued by safely', function () {
    ['student' => $student, 'issuer' => $issuer] = studentCertificateFixture();

    Livewire::actingAs($student)
        ->test(CertificateStatus::class)
        ->assertSee('Q5')
        ->assertSee($issuer->name)
        ->assertSee('Certificate course');
});

it('shows safe unavailable message when no certificate exists', function () {
    $student = studentCertificateUser(RoleName::STUDENT);
    $course = studentCertificateCourse('No Certificate Course');
    $firm = studentCertificateFirm($course, 1, 'No Certificate Firm');
    studentCertificateEnrollment($student, $course, $firm);

    Livewire::actingAs($student)
        ->test(CertificateStatus::class)
        ->assertSee('No certificate record is available yet.')
        ->assertSee('Your faculty member must issue certificate records after certification readiness is complete.');
});

it('shows revoked certificate details without a download link', function () {
    ['student' => $student] = studentCertificateFixture([
        'status' => Certificate::STATUS_REVOKED,
        'revoked_at' => now()->subHours(2)->setMinute(10),
        'revocation_reason' => 'Issued in error',
    ]);

    Livewire::actingAs($student)
        ->test(CertificateStatus::class)
        ->assertSee(Certificate::STATUS_REVOKED)
        ->assertSee('Revoked status')
        ->assertSee(now()->subHours(2)->setMinute(10)->format('Y-m-d H:i'))
        ->assertSee('Issued in error')
        ->assertDontSee('Download Certificate');
});

it('does not show another student certificate or allow query params to change scope', function () {
    ['student' => $student, 'certificate' => $ownCertificate] = studentCertificateFixture();
    $otherStudent = studentCertificateUser(RoleName::STUDENT);
    $otherIssuer = studentCertificateUser(RoleName::FACULTY);
    $otherCourse = studentCertificateCourse('Other Certificate Course');
    $otherQuarter = studentCertificateQuarter($otherCourse, 7);
    $otherFirm = studentCertificateFirm($otherCourse, 2, 'Other Certificate Firm');
    $otherEnrollment = studentCertificateEnrollment($otherStudent, $otherCourse, $otherFirm);
    $otherCertificate = studentCertificateRecord($otherEnrollment, $otherQuarter, $otherIssuer, [
        'certificate_number' => 'FLEXEE-CF-OTHER-STUDENT',
    ]);

    $this->actingAs($student)
        ->get('/student/certificate?course_id='.$otherCourse->id.'&firm_id='.$otherFirm->id.'&certificate_id='.$otherCertificate->id.'&enrollment_id='.$otherEnrollment->id)
        ->assertOk()
        ->assertSee($ownCertificate->certificate_number)
        ->assertDontSee('FLEXEE-CF-OTHER-STUDENT')
        ->assertDontSee($otherFirm->name);
});

it('denies faculty-only and admin-only users', function (RoleName $role) {
    $user = studentCertificateUser($role);

    $this->actingAs($user)
        ->get(route('student.certificate.status'))
        ->assertForbidden();
})->with([RoleName::FACULTY, RoleName::ADMIN]);

it('allows a multi-role user only with a valid student enrollment', function () {
    $multiRole = studentCertificateUser(RoleName::ADMIN, RoleName::STUDENT);

    $this->actingAs($multiRole)
        ->get(route('student.certificate.status'))
        ->assertForbidden();

    $course = studentCertificateCourse('Multi Role Course');
    $firm = studentCertificateFirm($course, 1, 'Multi Role Firm');
    studentCertificateEnrollment($multiRole, $course, $firm);

    $this->actingAs($multiRole)
        ->get(route('student.certificate.status'))
        ->assertOk()
        ->assertSee('No certificate record is available yet.');
});

it('redirects unauthenticated users to login', function () {
    $this->get(route('student.certificate.status'))
        ->assertRedirect(route('login'));
});

it('shows certificate card and status link on dashboard when certificate exists', function () {
    ['student' => $student, 'certificate' => $certificate] = studentCertificateFixture();

    Livewire::actingAs($student)
        ->test(Dashboard::class)
        ->assertSee('Certificate')
        ->assertSee($certificate->status)
        ->assertSee('View Certificate Status')
        ->assertSee(route('student.certificate.status'), false);
});

it('shows not issued message on dashboard when certificate missing', function () {
    $student = studentCertificateUser(RoleName::STUDENT);
    $course = studentCertificateCourse('Missing Dashboard Certificate Course');
    $firm = studentCertificateFirm($course, 1, 'Missing Dashboard Certificate Firm');
    studentCertificateEnrollment($student, $course, $firm);

    Livewire::actingAs($student)
        ->test(Dashboard::class)
        ->assertSee('Certificate not issued yet.')
        ->assertDontSee('View Certificate Status');
});

it('does not show download link for pending certificates or add unapproved pdf routes', function () {
    ['student' => $student] = studentCertificateFixture();

    $this->actingAs($student)
        ->get(route('student.certificate.status'))
        ->assertOk()
        ->assertDontSee('href="/student/certificate/download', false)
        ->assertDontSee('Download Certificate');

    expect(Route::has('student.certificate.download'))->toBeTrue()
        ->and(Route::has('student.certificates.download'))->toBeFalse()
        ->and(Route::has('student.certificate.pdf'))->toBeFalse()
        ->and(Route::has('faculty.courses.certificates.pdf'))->toBeFalse();
});

it('does not create or modify certificate rows when viewed', function () {
    ['student' => $student, 'certificate' => $certificate] = studentCertificateFixture();
    $original = $certificate->fresh()->getAttributes();
    $count = Certificate::query()->count();

    Livewire::actingAs($student)
        ->test(CertificateStatus::class)
        ->assertSee('Certificate Record Found');

    expect(Certificate::query()->count())->toBe($count)
        ->and($certificate->fresh()->getAttributes())->toBe($original);
});

it('does not run ManufacturingCFEngine when viewing certificate status', function () {
    ['student' => $student] = studentCertificateFixture();

    app()->instance(ManufacturingCFEngine::class, new class extends ManufacturingCFEngine
    {
        public function calculate(CourseQuarter $quarter): array
        {
            throw new RuntimeException('certificate status must not run the engine');
        }
    });

    Livewire::actingAs($student)
        ->test(CertificateStatus::class)
        ->assertSee('Certificate Record Found');
});
