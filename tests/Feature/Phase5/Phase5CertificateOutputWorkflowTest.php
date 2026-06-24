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
use App\Support\Certification\CertificatePdfGenerator;
use Database\Seeders\CfManufacturingScenarioSeeder;
use Database\Seeders\ProductScenarioSeeder;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;

beforeEach(function () {
    $this->seed(RolePermissionSeeder::class);
    $this->seed(ProductScenarioSeeder::class);
    $this->seed(CfManufacturingScenarioSeeder::class);
});

function phase5OutputWorkflowUser(RoleName ...$roles): User
{
    $user = User::factory()->create();

    foreach ($roles as $role) {
        $user->assignRole($role->value);
    }

    return $user;
}

function phase5OutputWorkflowScenario(): Scenario
{
    return Scenario::query()
        ->where('code', 'MANUFACTURING')
        ->whereHas('product', fn ($query) => $query->where('code', 'CF'))
        ->firstOrFail();
}

function phase5OutputWorkflowCourse(string $name = 'Phase 5 Certificate Output Course'): Course
{
    return Course::factory()->create([
        'scenario_id' => phase5OutputWorkflowScenario()->id,
        'name' => $name,
        'state' => CourseState::ACTIVE,
    ]);
}

function phase5OutputWorkflowAssignFaculty(Course $course, User $faculty, string $role = 'primary'): void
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

function phase5OutputWorkflowFirm(Course $course, int $firmNumber, string $name): Firm
{
    return Firm::factory()->for($course)->create([
        'firm_number' => $firmNumber,
        'name' => $name,
    ]);
}

function phase5OutputWorkflowEnrollment(User $student, Course $course, Firm $firm): Enrollment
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

function phase5OutputWorkflowResult(CourseQuarter $quarter, Firm $firm): EngineResult
{
    return EngineResult::factory()
        ->forCourseQuarter($quarter)
        ->forFirm($firm)
        ->create([
            'results' => array_fill_keys(ManufacturingCFEngine::FIELD_KEYS, 1.0),
            'generated_at' => now()->subDay(),
        ]);
}

function phase5OutputWorkflowReadyFixture(): array
{
    $faculty = phase5OutputWorkflowUser(RoleName::FACULTY);
    $coFaculty = phase5OutputWorkflowUser(RoleName::FACULTY);
    $student = phase5OutputWorkflowUser(RoleName::STUDENT);
    $course = phase5OutputWorkflowCourse();
    $quarter = CourseQuarter::factory()->for($course)->create([
        'quarter_number' => 4,
        'state' => CourseQuarterState::CLOSED,
        'opened_at' => now()->subDays(5),
        'closed_at' => now()->subDays(3),
    ]);
    $firm = phase5OutputWorkflowFirm($course, 1, 'Output Workflow Firm');
    $enrollment = phase5OutputWorkflowEnrollment($student, $course, $firm);

    phase5OutputWorkflowAssignFaculty($course, $faculty);
    phase5OutputWorkflowAssignFaculty($course, $coFaculty, 'co');
    $engineResult = phase5OutputWorkflowResult($quarter, $firm);

    return compact('faculty', 'coFaculty', 'student', 'course', 'quarter', 'firm', 'enrollment', 'engineResult');
}

function phase5OutputWorkflowIssueCertificate(User $faculty, Course $course, Enrollment $enrollment): Certificate
{
    Livewire::actingAs($faculty)
        ->test(CertificationReadiness::class, ['course' => $course])
        ->call('issueCertificates')
        ->assertSee('Issued 1 certificate record(s).');

    return Certificate::query()->where('enrollment_id', $enrollment->id)->firstOrFail();
}

it('covers the full certificate output happy path', function () {
    Mail::fake();
    Storage::fake('local');
    ['faculty' => $faculty, 'student' => $student, 'course' => $course, 'firm' => $firm, 'enrollment' => $enrollment] = phase5OutputWorkflowReadyFixture();

    $certificate = phase5OutputWorkflowIssueCertificate($faculty, $course, $enrollment);

    expect($certificate->status)->toBe(Certificate::STATUS_ISSUED_PENDING_GENERATION)
        ->and(Certificate::query()->where('enrollment_id', $enrollment->id)->count())->toBe(1);

    Livewire::actingAs($faculty)
        ->test(CertificatePreview::class, ['course' => $course, 'certificate' => $certificate])
        ->assertSee($certificate->certificate_number)
        ->assertSee($student->name)
        ->assertSee($course->name)
        ->assertSee($firm->name)
        ->call('generatePdf')
        ->assertSet('pdfGenerationMessage', 'Certificate PDF generated.')
        ->assertSee('PDF generated and stored.');

    $certificate->refresh();
    $pdfPath = 'certificates/'.$certificate->id.'/certificate.pdf';

    expect($certificate->status)->toBe(Certificate::STATUS_GENERATED)
        ->and($certificate->metadata['pdf_path'])->toBe($pdfPath)
        ->and($certificate->metadata['pdf_generated_at'])->not->toBeNull()
        ->and($certificate->metadata['pdf_generated_by_user_id'])->toBe($faculty->id)
        ->and(Storage::disk('local')->exists($pdfPath))->toBeTrue();

    Livewire::actingAs($student)
        ->test(CertificateStatus::class)
        ->assertSee('Download Certificate')
        ->assertSee(route('student.certificate.download'), false);

    $this->actingAs($student)
        ->get(route('student.certificate.download'))
        ->assertOk()
        ->assertHeader('content-disposition', 'attachment; filename=certificate-'.$certificate->certificate_number.'.pdf');

    Livewire::actingAs($faculty)
        ->test(CertificatePreview::class, ['course' => $course, 'certificate' => $certificate])
        ->call('sendEmail')
        ->assertSet('emailMessage', 'Certificate email sent.')
        ->assertSee('Certificate email sent to '.$student->email);

    Mail::assertSent(CertificateGeneratedMail::class, fn (CertificateGeneratedMail $mail) => $mail->hasTo($student->email));

    $certificate->refresh();

    expect($certificate->status)->toBe(Certificate::STATUS_GENERATED)
        ->and($certificate->metadata['email_sent_at'])->not->toBeNull()
        ->and($certificate->metadata['email_sent_by_user_id'])->toBe($faculty->id)
        ->and($certificate->metadata['email_sent_to'])->toBe($student->email)
        ->and(Certificate::query()->where('enrollment_id', $enrollment->id)->count())->toBe(1);
});

it('blocks certificate output after revocation without deleting the generated file or replacing the certificate', function () {
    Mail::fake();
    Storage::fake('local');
    ['faculty' => $faculty, 'student' => $student, 'course' => $course, 'enrollment' => $enrollment] = phase5OutputWorkflowReadyFixture();

    $certificate = phase5OutputWorkflowIssueCertificate($faculty, $course, $enrollment);

    Livewire::actingAs($faculty)
        ->test(CertificatePreview::class, ['course' => $course, 'certificate' => $certificate])
        ->call('generatePdf');

    $certificate->refresh();
    $pdfPath = $certificate->metadata['pdf_path'];

    Livewire::actingAs($faculty)
        ->test(CertificateManagement::class, ['course' => $course])
        ->call('beginRevocation', $certificate->id)
        ->set('revocationReason', 'Output workflow revocation')
        ->call('revokeCertificate')
        ->assertSee('Certificate revoked successfully.');

    $certificate->refresh();

    expect($certificate->status)->toBe(Certificate::STATUS_REVOKED)
        ->and($certificate->revocation_reason)->toBe('Output workflow revocation')
        ->and(Certificate::query()->whereKey($certificate->id)->exists())->toBeTrue()
        ->and(Certificate::query()->where('enrollment_id', $enrollment->id)->count())->toBe(1)
        ->and(Storage::disk('local')->exists($pdfPath))->toBeTrue();

    Livewire::actingAs($student)
        ->test(CertificateStatus::class)
        ->assertSee(Certificate::STATUS_REVOKED)
        ->assertSee('Output workflow revocation')
        ->assertDontSee(route('student.certificate.download'), false);

    $this->actingAs($student)
        ->get(route('student.certificate.download'))
        ->assertRedirect(route('student.certificate.status'))
        ->assertSessionHas('certificate_download_message', 'Revoked certificates cannot be downloaded.');

    Livewire::actingAs($faculty)
        ->test(CertificatePreview::class, ['course' => $course, 'certificate' => $certificate])
        ->assertDontSee('Generate PDF')
        ->assertSee('Revoked certificates cannot be emailed.')
        ->call('generatePdf')
        ->assertSet('pdfGenerationError', 'Revoked certificates cannot be generated.')
        ->call('sendEmail')
        ->assertSet('emailError', 'Revoked certificates cannot be emailed.');

    Mail::assertNothingSent();
});

it('does not run the engine mutate engine results or trigger output actions from read-only views', function () {
    Storage::fake('local');
    ['faculty' => $faculty, 'student' => $student, 'course' => $course, 'enrollment' => $enrollment, 'engineResult' => $engineResult] = phase5OutputWorkflowReadyFixture();
    $certificate = phase5OutputWorkflowIssueCertificate($faculty, $course, $enrollment);
    $originalEngineResult = $engineResult->fresh()->getAttributes();
    $originalCertificate = $certificate->fresh()->getAttributes();

    app()->instance(CertificatePdfGenerator::class, new class
    {
        public function generate(): array
        {
            throw new RuntimeException('Read-only certificate pages must not generate PDFs.');
        }
    });

    app()->instance(ManufacturingCFEngine::class, new class extends ManufacturingCFEngine
    {
        public function calculate(CourseQuarter $quarter): array
        {
            throw new RuntimeException('Read-only certificate pages must not run the engine.');
        }
    });

    Livewire::actingAs($faculty)
        ->test(CertificatePreview::class, ['course' => $course, 'certificate' => $certificate])
        ->assertSee($certificate->certificate_number);

    Livewire::actingAs($student)
        ->test(CertificateStatus::class)
        ->assertSee('Certificate PDF is not available yet.');

    $this->actingAs($student)
        ->get(route('student.certificate.download'))
        ->assertRedirect(route('student.certificate.status'));

    expect($engineResult->fresh()->getAttributes())->toBe($originalEngineResult)
        ->and($certificate->fresh()->getAttributes())->toBe($originalCertificate)
        ->and(Certificate::query()->count())->toBe(1)
        ->and(Storage::disk('local')->allFiles())->toBe([]);
});
