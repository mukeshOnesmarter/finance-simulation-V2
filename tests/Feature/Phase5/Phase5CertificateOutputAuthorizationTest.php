<?php

use App\Enums\CourseQuarterState;
use App\Enums\CourseState;
use App\Enums\EnrollmentState;
use App\Enums\RoleName;
use App\Livewire\Faculty\Courses\CertificateManagement;
use App\Livewire\Faculty\Courses\CertificatePreview;
use App\Mail\CertificateGeneratedMail;
use App\Models\Certificate;
use App\Models\Course;
use App\Models\CourseFaculty;
use App\Models\CourseQuarter;
use App\Models\Enrollment;
use App\Models\Firm;
use App\Models\FirmTeamMember;
use App\Models\Scenario;
use App\Models\User;
use App\Services\Engines\CorporateFinance\ManufacturingCFEngine;
use App\Support\Certification\CertificatePdfGenerator;
use Database\Seeders\CfManufacturingScenarioSeeder;
use Database\Seeders\ProductScenarioSeeder;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;

beforeEach(function () {
    $this->seed(RolePermissionSeeder::class);
    $this->seed(ProductScenarioSeeder::class);
    $this->seed(CfManufacturingScenarioSeeder::class);
});

function phase5OutputAuthUser(RoleName ...$roles): User
{
    $user = User::factory()->create();

    foreach ($roles as $role) {
        $user->assignRole($role->value);
    }

    return $user;
}

function phase5OutputAuthScenario(): Scenario
{
    return Scenario::query()
        ->where('code', 'MANUFACTURING')
        ->whereHas('product', fn ($query) => $query->where('code', 'CF'))
        ->firstOrFail();
}

function phase5OutputAuthCourse(string $name = 'Phase 5 Certificate Auth Course'): Course
{
    return Course::factory()->create([
        'scenario_id' => phase5OutputAuthScenario()->id,
        'name' => $name,
        'state' => CourseState::ACTIVE,
    ]);
}

function phase5OutputAuthAssignFaculty(Course $course, User $faculty, string $role = 'primary'): void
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

function phase5OutputAuthEnrollment(User $student, Course $course, Firm $firm): Enrollment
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

function phase5OutputAuthFixture(string $facultyRole = 'primary', array $certificateAttributes = [], bool $storePdf = true): array
{
    $faculty = phase5OutputAuthUser(RoleName::FACULTY);
    $student = phase5OutputAuthUser(RoleName::STUDENT);
    $issuer = phase5OutputAuthUser(RoleName::FACULTY);
    $course = phase5OutputAuthCourse();
    $quarter = CourseQuarter::factory()->for($course)->create([
        'quarter_number' => 4,
        'state' => CourseQuarterState::CLOSED,
        'opened_at' => now()->subDays(5),
        'closed_at' => now()->subDays(3),
    ]);
    $firm = Firm::factory()->for($course)->create([
        'firm_number' => 1,
        'name' => 'Output Auth Firm',
    ]);
    $enrollment = phase5OutputAuthEnrollment($student, $course, $firm);

    phase5OutputAuthAssignFaculty($course, $faculty, $facultyRole);

    $certificate = Certificate::factory()
        ->forEnrollment($enrollment)
        ->forCourse($course)
        ->forFirm($firm)
        ->forCourseQuarter($quarter)
        ->issuedBy($issuer)
        ->create(array_merge([
            'certificate_number' => 'FLEXEE-CF-OUTPUT-AUTH-'.substr($enrollment->id, 0, 8),
            'status' => Certificate::STATUS_GENERATED,
            'issued_at' => now()->subDay(),
            'metadata' => [
                'pdf_path' => 'certificates/output-auth-'.$enrollment->id.'/certificate.pdf',
                'pdf_generated_at' => now()->subHour()->toDateTimeString(),
                'pdf_generated_by_user_id' => $issuer->id,
            ],
        ], $certificateAttributes));

    $path = data_get($certificate->metadata, 'pdf_path');

    if ($storePdf && is_string($path) && $path !== '') {
        Storage::disk('local')->put($path, '%PDF-1.4 fake phase 5 output auth certificate');
    }

    return compact('faculty', 'student', 'issuer', 'course', 'quarter', 'firm', 'enrollment', 'certificate');
}

it('allows assigned faculty and co-faculty to preview generate email and revoke certificates', function (string $role) {
    Mail::fake();
    Storage::fake('local');
    ['faculty' => $faculty, 'student' => $student, 'course' => $course, 'certificate' => $certificate] = phase5OutputAuthFixture($role, [
        'status' => Certificate::STATUS_ISSUED_PENDING_GENERATION,
        'metadata' => [],
    ], false);

    $this->actingAs($faculty)
        ->get(route('faculty.courses.certificates.preview', [$course, $certificate]))
        ->assertOk();

    Livewire::actingAs($faculty)
        ->test(CertificatePreview::class, ['course' => $course, 'certificate' => $certificate])
        ->call('generatePdf')
        ->assertSet('pdfGenerationMessage', 'Certificate PDF generated.')
        ->call('sendEmail')
        ->assertSet('emailMessage', 'Certificate email sent.');

    Mail::assertSent(CertificateGeneratedMail::class, fn (CertificateGeneratedMail $mail) => $mail->hasTo($student->email));

    Livewire::actingAs($faculty)
        ->test(CertificateManagement::class, ['course' => $course])
        ->call('beginRevocation', $certificate->id)
        ->set('revocationReason', 'Authorized revocation')
        ->call('revokeCertificate')
        ->assertSee('Certificate revoked successfully.');

    expect($certificate->fresh()->status)->toBe(Certificate::STATUS_REVOKED);
})->with(['primary', 'co']);

it('denies unassigned faculty other-course faculty students and admin-only users from faculty certificate output pages', function (RoleName|string $actorType) {
    Storage::fake('local');
    ['course' => $course, 'certificate' => $certificate] = phase5OutputAuthFixture();

    $user = match ($actorType) {
        'other-course-faculty' => tap(phase5OutputAuthUser(RoleName::FACULTY), function (User $faculty) {
            phase5OutputAuthAssignFaculty(phase5OutputAuthCourse('Other Output Auth Course'), $faculty);
        }),
        default => phase5OutputAuthUser($actorType),
    };

    $this->actingAs($user)
        ->get(route('faculty.courses.certificates.preview', [$course, $certificate]))
        ->assertForbidden();

    $this->actingAs($user)
        ->get(route('faculty.courses.certificates', $course))
        ->assertForbidden();
})->with([RoleName::FACULTY, 'other-course-faculty', RoleName::STUDENT, RoleName::ADMIN]);

it('blocks cross-course certificate output actions', function () {
    Storage::fake('local');
    ['faculty' => $faculty, 'certificate' => $certificate] = phase5OutputAuthFixture();
    $otherCourse = phase5OutputAuthCourse('Cross Course Output Auth');
    phase5OutputAuthAssignFaculty($otherCourse, $faculty);

    $this->actingAs($faculty)
        ->get(route('faculty.courses.certificates.preview', [$otherCourse, $certificate]))
        ->assertForbidden();
});

it('lets a student download only their own generated certificate despite query params', function () {
    Storage::fake('local');
    ['student' => $student, 'certificate' => $ownCertificate] = phase5OutputAuthFixture();
    ['certificate' => $otherCertificate, 'course' => $otherCourse, 'firm' => $otherFirm, 'enrollment' => $otherEnrollment] = phase5OutputAuthFixture(certificateAttributes: [
        'certificate_number' => 'FLEXEE-CF-OTHER-OUTPUT-AUTH',
        'metadata' => [
            'pdf_path' => 'certificates/other-output-auth/certificate.pdf',
        ],
    ]);

    Storage::disk('local')->put('certificates/other-output-auth/certificate.pdf', '%PDF-1.4 other certificate');

    $this->actingAs($student)
        ->get(route('student.certificate.download', [
            'certificate_id' => $otherCertificate->id,
            'course_id' => $otherCourse->id,
            'firm_id' => $otherFirm->id,
            'enrollment_id' => $otherEnrollment->id,
        ]))
        ->assertOk()
        ->assertHeader('content-disposition', 'attachment; filename=certificate-'.$ownCertificate->certificate_number.'.pdf');
});

it('denies faculty-only admin-only and guest users from student download', function (RoleName $role) {
    Storage::fake('local');
    $user = phase5OutputAuthUser($role);

    $this->actingAs($user)
        ->get(route('student.certificate.download'))
        ->assertForbidden();
})->with([RoleName::FACULTY, RoleName::ADMIN]);

it('redirects guests from student download', function () {
    $this->get(route('student.certificate.download'))
        ->assertRedirect(route('login'));
});

it('covers certificate output failure states safely', function (array $attributes, bool $storePdf, string $downloadMessage, string $emailError) {
    Mail::fake();
    Storage::fake('local');
    ['faculty' => $faculty, 'student' => $student, 'course' => $course, 'certificate' => $certificate] = phase5OutputAuthFixture(certificateAttributes: $attributes, storePdf: $storePdf);

    $this->actingAs($student)
        ->get(route('student.certificate.download'))
        ->assertRedirect(route('student.certificate.status'))
        ->assertSessionHas('certificate_download_message', $downloadMessage);

    Livewire::actingAs($faculty)
        ->test(CertificatePreview::class, ['course' => $course, 'certificate' => $certificate])
        ->call('sendEmail')
        ->assertSet('emailError', $emailError);

    Mail::assertNothingSent();
})->with([
    'pending certificate' => [[
        'status' => Certificate::STATUS_ISSUED_PENDING_GENERATION,
    ], true, 'Certificate PDF is not available yet.', 'Only generated certificates can be emailed.'],
    'revoked certificate' => [[
        'status' => Certificate::STATUS_REVOKED,
        'revoked_at' => now(),
        'revocation_reason' => 'Already revoked',
    ], true, 'Revoked certificates cannot be downloaded.', 'Revoked certificates cannot be emailed.'],
    'missing pdf path' => [[
        'metadata' => [],
    ], false, 'Certificate PDF is not available yet.', 'Generated certificate PDF file is missing.'],
    'missing storage file' => [[], false, 'Certificate PDF file is not available yet.', 'Generated certificate PDF file is missing.'],
]);

it('blocks email when the certificate recipient email is missing', function () {
    Mail::fake();
    Storage::fake('local');
    ['faculty' => $faculty, 'student' => $student, 'course' => $course, 'certificate' => $certificate] = phase5OutputAuthFixture();
    $student->forceFill(['email' => ''])->save();

    Livewire::actingAs($faculty)
        ->test(CertificatePreview::class, ['course' => $course, 'certificate' => $certificate])
        ->call('sendEmail')
        ->assertSet('emailError', 'Certificate recipient email is missing.');

    Mail::assertNothingSent();
});

it('does not generate PDFs from email or download and does not run the engine', function () {
    Mail::fake();
    Storage::fake('local');
    ['faculty' => $faculty, 'student' => $student, 'course' => $course, 'certificate' => $certificate] = phase5OutputAuthFixture();
    $originalCertificate = $certificate->fresh()->getAttributes();

    app()->instance(CertificatePdfGenerator::class, new class
    {
        public function generate(): array
        {
            throw new RuntimeException('Only explicit faculty generation should create PDFs.');
        }
    });

    app()->instance(ManufacturingCFEngine::class, new class extends ManufacturingCFEngine
    {
        public function calculate(CourseQuarter $quarter): array
        {
            throw new RuntimeException('Certificate output pages must not run the engine.');
        }
    });

    $this->actingAs($student)
        ->get(route('student.certificate.download'))
        ->assertOk();

    Livewire::actingAs($faculty)
        ->test(CertificatePreview::class, ['course' => $course, 'certificate' => $certificate])
        ->call('sendEmail')
        ->assertSet('emailMessage', 'Certificate email sent.');

    expect($certificate->fresh()->status)->toBe($originalCertificate['status'])
        ->and($certificate->fresh()->certificate_number)->toBe($originalCertificate['certificate_number']);
});

it('keeps the certificate output route boundary narrow', function () {
    expect(Route::has('faculty.courses.certification-readiness'))->toBeTrue()
        ->and(Route::has('faculty.courses.certificates'))->toBeTrue()
        ->and(Route::has('faculty.courses.certificates.preview'))->toBeTrue()
        ->and(Route::has('student.certificate.status'))->toBeTrue()
        ->and(Route::has('student.certificate.download'))->toBeTrue()
        ->and(Route::has('public.certificates.verify'))->toBeTrue()
        ->and(Route::has('certificate.verify'))->toBeFalse()
        ->and(Route::has('faculty.courses.certificates.reissue'))->toBeFalse()
        ->and(Route::has('faculty.courses.certificates.bulk-generate'))->toBeFalse()
        ->and(Route::has('faculty.courses.certificates.bulk-email'))->toBeFalse()
        ->and(Route::has('student.certificates.index'))->toBeFalse()
        ->and(Route::has('faculty.courses.certificates.template'))->toBeFalse()
        ->and(Route::has('faculty.courses.certificates.email'))->toBeFalse()
        ->and(Route::has('faculty.courses.certificates.pdf'))->toBeFalse();
});
