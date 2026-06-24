<?php

use App\Enums\CourseQuarterState;
use App\Enums\CourseState;
use App\Enums\EnrollmentState;
use App\Enums\RoleName;
use App\Livewire\Faculty\Courses\CertificateManagement;
use App\Livewire\Faculty\Courses\CertificatePreview;
use App\Livewire\Faculty\Courses\CertificationReadiness;
use App\Livewire\Student\Certificates\CertificateStatus;
use App\Mail\CertificateGeneratedMail;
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
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;

beforeEach(function () {
    $this->seed(RolePermissionSeeder::class);
    $this->seed(ProductScenarioSeeder::class);
    $this->seed(CfManufacturingScenarioSeeder::class);
});

function phase5CertificateAuditUser(RoleName ...$roles): User
{
    $user = User::factory()->create();

    foreach ($roles as $role) {
        $user->assignRole($role->value);
    }

    return $user;
}

function phase5CertificateAuditScenario(): Scenario
{
    return Scenario::query()
        ->where('code', 'MANUFACTURING')
        ->whereHas('product', fn ($query) => $query->where('code', 'CF'))
        ->firstOrFail();
}

function phase5CertificateAuditCourse(string $name = 'Phase 5 Certificate Audit Course'): Course
{
    return Course::factory()->create([
        'scenario_id' => phase5CertificateAuditScenario()->id,
        'name' => $name,
        'state' => CourseState::ACTIVE,
    ]);
}

function phase5CertificateAuditAssignFaculty(Course $course, User $faculty, string $role = 'primary'): void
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

function phase5CertificateAuditQuarter(Course $course, int $quarterNumber = 4): CourseQuarter
{
    return CourseQuarter::factory()->for($course)->create([
        'quarter_number' => $quarterNumber,
        'state' => CourseQuarterState::CLOSED,
        'opened_at' => now()->subDays(5),
        'closed_at' => now()->subDays(3),
    ]);
}

function phase5CertificateAuditFirm(Course $course, int $firmNumber, string $name): Firm
{
    return Firm::factory()->for($course)->create([
        'firm_number' => $firmNumber,
        'name' => $name,
    ]);
}

function phase5CertificateAuditEnrollment(User $student, Course $course, ?Firm $firm, EnrollmentState $state = EnrollmentState::ASSIGNED): Enrollment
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

function phase5CertificateAuditResult(CourseQuarter $quarter, Firm $firm): EngineResult
{
    return EngineResult::factory()
        ->forCourseQuarter($quarter)
        ->forFirm($firm)
        ->create([
            'results' => array_fill_keys(ManufacturingCFEngine::FIELD_KEYS, 1.0),
            'generated_at' => now()->subDay(),
        ]);
}

function phase5CertificateAuditReadyFixture(): array
{
    $faculty = phase5CertificateAuditUser(RoleName::FACULTY);
    $student = phase5CertificateAuditUser(RoleName::STUDENT);
    $course = phase5CertificateAuditCourse();
    $quarter = phase5CertificateAuditQuarter($course);
    $firm = phase5CertificateAuditFirm($course, 1, 'Audit Ready Firm');
    $enrollment = phase5CertificateAuditEnrollment($student, $course, $firm);

    phase5CertificateAuditAssignFaculty($course, $faculty);
    $engineResult = phase5CertificateAuditResult($quarter, $firm);

    return compact('faculty', 'student', 'course', 'quarter', 'firm', 'enrollment', 'engineResult');
}

function phase5CertificateAuditCertificate(User $faculty, Course $course, Enrollment $enrollment): Certificate
{
    Livewire::actingAs($faculty)
        ->test(CertificationReadiness::class, ['course' => $course])
        ->call('issueCertificates')
        ->assertSee('Issued 1 certificate record(s).');

    return Certificate::query()->where('enrollment_id', $enrollment->id)->firstOrFail();
}

function phase5CertificateAuditGeneratedCertificate(User $faculty, Course $course, Enrollment $enrollment): Certificate
{
    Storage::fake('local');
    $certificate = phase5CertificateAuditCertificate($faculty, $course, $enrollment);

    Livewire::actingAs($faculty)
        ->test(CertificatePreview::class, ['course' => $course, 'certificate' => $certificate])
        ->call('generatePdf')
        ->assertSet('pdfGenerationMessage', 'Certificate PDF generated.');

    return $certificate->fresh();
}

it('keeps the approved certificate route inventory narrow', function () {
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
        ->and(Route::has('faculty.courses.certificates.template'))->toBeFalse()
        ->and(Route::has('student.certificates.index'))->toBeFalse()
        ->and(Route::has('student.certificate.preview'))->toBeFalse()
        ->and(Route::has('student.certificate.email'))->toBeFalse()
        ->and(Route::has('student.certificate.generate'))->toBeFalse();
});

it('audits faculty certificate pages for access boundaries and read-only safety', function () {
    ['faculty' => $faculty, 'student' => $student, 'course' => $course, 'certificate' => $certificate, 'engineResult' => $engineResult] = (function () {
        $fixture = phase5CertificateAuditReadyFixture();
        $fixture['certificate'] = phase5CertificateAuditCertificate($fixture['faculty'], $fixture['course'], $fixture['enrollment']);

        return $fixture;
    })();

    $originalEngineResult = $engineResult->fresh()->getAttributes();

    app()->instance(ManufacturingCFEngine::class, new class extends ManufacturingCFEngine
    {
        public function calculate(CourseQuarter $quarter): array
        {
            throw new RuntimeException('Certificate pages must not run ManufacturingCFEngine.');
        }
    });

    foreach ([
        route('faculty.courses.certification-readiness', $course),
        route('faculty.courses.certificates', $course),
        route('faculty.courses.certificates.preview', [$course, $certificate]),
    ] as $url) {
        $this->actingAs($faculty)->get($url)
            ->assertOk()
            ->assertDontSee(route('student.certificate.download'), false)
            ->assertDontSee('Public Verification')
            ->assertDontSee('Bulk Generate')
            ->assertDontSee('Bulk Email');
    }

    foreach ([RoleName::FACULTY, RoleName::STUDENT, RoleName::ADMIN] as $role) {
        $user = $role === RoleName::STUDENT ? $student : phase5CertificateAuditUser($role);

        $this->actingAs($user)
            ->get(route('faculty.courses.certificates.preview', [$course, $certificate]))
            ->assertForbidden();
    }

    expect(EngineResult::query()->count())->toBe(1)
        ->and($engineResult->fresh()->getAttributes())->toBe($originalEngineResult);
});

it('audits student certificate status and download scoping and safe states', function () {
    Storage::fake('local');
    ['faculty' => $faculty, 'student' => $student, 'course' => $course, 'firm' => $firm, 'enrollment' => $enrollment] = phase5CertificateAuditReadyFixture();
    $certificate = phase5CertificateAuditGeneratedCertificate($faculty, $course, $enrollment);

    $otherStudent = phase5CertificateAuditUser(RoleName::STUDENT);
    $otherFirm = phase5CertificateAuditFirm($course, 2, 'Other Audit Firm');
    $otherEnrollment = phase5CertificateAuditEnrollment($otherStudent, $course, $otherFirm);
    $otherCertificate = Certificate::factory()
        ->forEnrollment($otherEnrollment)
        ->forCourse($course)
        ->forFirm($otherFirm)
        ->forCourseQuarter($certificate->courseQuarter)
        ->create([
            'certificate_number' => 'FLEXEE-CF-AUDIT-OTHER',
            'status' => Certificate::STATUS_GENERATED,
            'metadata' => [
                'pdf_path' => 'certificates/other-audit/certificate.pdf',
            ],
        ]);
    Storage::disk('local')->put('certificates/other-audit/certificate.pdf', '%PDF-1.4 other audit certificate');

    Livewire::actingAs($student)
        ->test(CertificateStatus::class)
        ->assertSee($certificate->certificate_number)
        ->assertSee($firm->name)
        ->assertDontSee($otherCertificate->certificate_number)
        ->assertDontSee($otherFirm->name)
        ->assertDontSee('Public Verification')
        ->assertDontSee('Email Certificate')
        ->assertSee(route('student.certificate.download'), false);

    $this->actingAs($student)
        ->get(route('student.certificate.download', [
            'certificate_id' => $otherCertificate->id,
            'firm_id' => $otherFirm->id,
            'enrollment_id' => $otherEnrollment->id,
        ]))
        ->assertOk()
        ->assertHeader('content-disposition', 'attachment; filename=certificate-'.$certificate->certificate_number.'.pdf');

    $certificate->forceFill(['status' => Certificate::STATUS_ISSUED_PENDING_GENERATION])->save();
    $this->actingAs($student)
        ->get(route('student.certificate.download'))
        ->assertRedirect(route('student.certificate.status'))
        ->assertSessionHas('certificate_download_message', 'Certificate PDF is not available yet.');

    $certificate->forceFill([
        'status' => Certificate::STATUS_REVOKED,
        'revoked_at' => now(),
        'revocation_reason' => 'Audit revoked',
    ])->save();
    $this->actingAs($student)
        ->get(route('student.certificate.download'))
        ->assertRedirect(route('student.certificate.status'))
        ->assertSessionHas('certificate_download_message', 'Revoked certificates cannot be downloaded.');

    $certificate->forceFill([
        'status' => Certificate::STATUS_GENERATED,
        'revoked_at' => null,
        'revocation_reason' => null,
        'metadata' => [
            'pdf_path' => 'certificates/missing-audit/certificate.pdf',
        ],
    ])->save();
    $this->actingAs($student)
        ->get(route('student.certificate.download'))
        ->assertRedirect(route('student.certificate.status'))
        ->assertSessionHas('certificate_download_message', 'Certificate PDF file is not available yet.');
});

it('audits certificate action side effects metadata and storage behavior', function () {
    Mail::fake();
    Storage::fake('local');
    ['faculty' => $faculty, 'student' => $student, 'course' => $course, 'enrollment' => $enrollment] = phase5CertificateAuditReadyFixture();

    $blockedFirm = phase5CertificateAuditFirm($course, 2, 'Audit Blocked Firm');
    $blockedEnrollment = phase5CertificateAuditEnrollment(phase5CertificateAuditUser(RoleName::STUDENT), $course, $blockedFirm);

    Livewire::actingAs($faculty)
        ->test(CertificationReadiness::class, ['course' => $course])
        ->call('issueCertificates')
        ->assertSee('Issued 1 certificate record(s).')
        ->call('issueCertificates')
        ->assertSee('All ready students already have certificate records.');

    $certificate = Certificate::query()->where('enrollment_id', $enrollment->id)->firstOrFail();

    expect(Certificate::query()->where('enrollment_id', $enrollment->id)->count())->toBe(1)
        ->and(Certificate::query()->where('enrollment_id', $blockedEnrollment->id)->exists())->toBeFalse();

    Livewire::actingAs($faculty)
        ->test(CertificatePreview::class, ['course' => $course, 'certificate' => $certificate])
        ->call('generatePdf')
        ->assertSet('pdfGenerationMessage', 'Certificate PDF generated.');

    Mail::assertNothingSent();

    $certificate->refresh();
    $pdfPath = 'certificates/'.$certificate->id.'/certificate.pdf';

    expect($certificate->status)->toBe(Certificate::STATUS_GENERATED)
        ->and($certificate->metadata['pdf_path'])->toBe($pdfPath)
        ->and($certificate->metadata['pdf_generated_at'])->not->toBeNull()
        ->and($certificate->metadata['pdf_generated_by_user_id'])->toBe($faculty->id)
        ->and(Storage::disk('local')->exists($pdfPath))->toBeTrue();

    Livewire::actingAs($faculty)
        ->test(CertificatePreview::class, ['course' => $course, 'certificate' => $certificate])
        ->call('sendEmail')
        ->assertSet('emailMessage', 'Certificate email sent.');

    Mail::assertSent(CertificateGeneratedMail::class, fn (CertificateGeneratedMail $mail) => $mail->hasTo($student->email));

    $certificate->refresh();

    expect($certificate->status)->toBe(Certificate::STATUS_GENERATED)
        ->and($certificate->metadata['pdf_path'])->toBe($pdfPath)
        ->and($certificate->metadata['email_sent_at'])->not->toBeNull()
        ->and($certificate->metadata['email_sent_by_user_id'])->toBe($faculty->id)
        ->and($certificate->metadata['email_sent_to'])->toBe($student->email);

    foreach (['public_url', 'signed_url', 'download_url', 'verification_url', 'file_system_absolute_path'] as $forbiddenKey) {
        expect($certificate->metadata)->not->toHaveKey($forbiddenKey);
    }

    $approvedKeys = [
        'source',
        'course_name',
        'firm_name',
        'quarter_number',
        'pdf_path',
        'pdf_generated_at',
        'pdf_generated_by_user_id',
        'email_sent_at',
        'email_sent_by_user_id',
        'email_sent_to',
    ];

    expect(array_diff(array_keys($certificate->metadata), $approvedKeys))->toBe([]);

    Livewire::actingAs($faculty)
        ->test(CertificateManagement::class, ['course' => $course])
        ->call('beginRevocation', $certificate->id)
        ->set('revocationReason', 'Audit closeout revocation')
        ->call('revokeCertificate')
        ->assertSee('Certificate revoked successfully.');

    $certificate->refresh();

    expect(Certificate::query()->where('enrollment_id', $enrollment->id)->count())->toBe(1)
        ->and(Certificate::query()->whereKey($certificate->id)->exists())->toBeTrue()
        ->and($certificate->status)->toBe(Certificate::STATUS_REVOKED)
        ->and(Storage::disk('local')->exists($pdfPath))->toBeTrue();

    Livewire::actingAs($faculty)
        ->test(CertificatePreview::class, ['course' => $course, 'certificate' => $certificate])
        ->call('generatePdf')
        ->assertSet('pdfGenerationError', 'Revoked certificates cannot be generated.')
        ->call('sendEmail')
        ->assertSet('emailError', 'Revoked certificates cannot be emailed.');

    $this->actingAs($student)
        ->get(route('student.certificate.download'))
        ->assertRedirect(route('student.certificate.status'))
        ->assertSessionHas('certificate_download_message', 'Revoked certificates cannot be downloaded.');
});
