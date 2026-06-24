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
use App\Models\EngineResult;
use App\Models\Enrollment;
use App\Models\Firm;
use App\Models\FirmTeamMember;
use App\Models\Institution;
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
use Illuminate\Support\Str;
use Livewire\Livewire;

beforeEach(function () {
    $this->seed(RolePermissionSeeder::class);
    $this->seed(ProductScenarioSeeder::class);
    $this->seed(CfManufacturingScenarioSeeder::class);
});

function certificateEmailActionUser(RoleName ...$roles): User
{
    $user = User::factory()->create();

    foreach ($roles as $role) {
        $user->assignRole($role->value);
    }

    return $user;
}

function certificateEmailActionScenario(): Scenario
{
    return Scenario::query()
        ->where('code', 'MANUFACTURING')
        ->whereHas('product', fn ($query) => $query->where('code', 'CF'))
        ->firstOrFail();
}

function certificateEmailActionCourse(string $name = 'Certificate Email Course'): Course
{
    return Course::factory()
        ->forInstitution(Institution::factory()->create(['name' => 'Email University']))
        ->create([
            'scenario_id' => certificateEmailActionScenario()->id,
            'name' => $name,
            'session_code' => 'EM'.Str::upper(Str::random(6)),
            'state' => CourseState::ACTIVE,
        ]);
}

function certificateEmailActionAssignFaculty(Course $course, User $faculty, string $role = 'primary'): void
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

function certificateEmailActionFixture(string $facultyRole = 'primary', array $certificateAttributes = [], bool $storePdf = true): array
{
    $faculty = certificateEmailActionUser(RoleName::FACULTY);
    $issuer = certificateEmailActionUser(RoleName::FACULTY);
    $student = certificateEmailActionUser(RoleName::STUDENT);
    $course = certificateEmailActionCourse();
    $quarter = CourseQuarter::factory()->for($course)->create([
        'quarter_number' => 4,
        'state' => CourseQuarterState::CLOSED,
    ]);
    $firm = Firm::factory()->for($course)->create([
        'firm_number' => 1,
        'name' => 'Email Firm',
    ]);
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

    certificateEmailActionAssignFaculty($course, $faculty, $facultyRole);

    $certificate = Certificate::factory()
        ->forEnrollment($enrollment)
        ->forCourse($course)
        ->forFirm($firm)
        ->forCourseQuarter($quarter)
        ->issuedBy($issuer)
        ->create(array_merge([
            'certificate_number' => 'FLEXEE-CF-EMAIL-'.substr($enrollment->id, 0, 8),
            'status' => Certificate::STATUS_GENERATED,
            'issued_at' => now()->subDay()->setTime(9, 0),
            'metadata' => [
                'pdf_path' => 'certificates/email-action-'.$enrollment->id.'/certificate.pdf',
                'pdf_generated_at' => now()->subHour()->toDateTimeString(),
                'pdf_generated_by_user_id' => $issuer->id,
            ],
        ], $certificateAttributes));

    $path = data_get($certificate->metadata, 'pdf_path');

    if ($storePdf && is_string($path) && $path !== '') {
        Storage::disk('local')->put($path, '%PDF-1.4 fake email action certificate');
    }

    return compact('faculty', 'issuer', 'student', 'course', 'quarter', 'firm', 'enrollment', 'certificate');
}

it('allows assigned faculty and co-faculty to email certificates from preview', function (string $role) {
    Mail::fake();
    Storage::fake('local');
    ['faculty' => $faculty, 'student' => $student, 'course' => $course, 'certificate' => $certificate] = certificateEmailActionFixture($role);

    Livewire::actingAs($faculty)
        ->test(CertificatePreview::class, ['course' => $course, 'certificate' => $certificate])
        ->call('sendEmail')
        ->assertSet('emailMessage', 'Certificate email sent.')
        ->assertSee('Certificate email sent to '.$student->email);

    Mail::assertSent(CertificateGeneratedMail::class, fn (CertificateGeneratedMail $mail) => $mail->hasTo($student->email));

    $fresh = $certificate->fresh();

    expect($fresh->status)->toBe(Certificate::STATUS_GENERATED)
        ->and($fresh->metadata['email_sent_at'])->not->toBeNull()
        ->and($fresh->metadata['email_sent_by_user_id'])->toBe($faculty->id)
        ->and($fresh->metadata['email_sent_to'])->toBe($student->email);
})->with(['primary', 'co']);

it('denies unassigned faculty students and admin-only users', function (RoleName $role) {
    Storage::fake('local');
    $user = certificateEmailActionUser($role);
    ['course' => $course, 'certificate' => $certificate] = certificateEmailActionFixture();

    $this->actingAs($user)
        ->get(route('faculty.courses.certificates.preview', [$course, $certificate]))
        ->assertForbidden();
})->with([RoleName::FACULTY, RoleName::STUDENT, RoleName::ADMIN]);

it('blocks cross-course certificate email actions', function () {
    Storage::fake('local');
    ['faculty' => $faculty, 'certificate' => $certificate] = certificateEmailActionFixture();
    $otherCourse = certificateEmailActionCourse('Other Email Course');
    certificateEmailActionAssignFaculty($otherCourse, $faculty);

    $this->actingAs($faculty)
        ->get(route('faculty.courses.certificates.preview', [$otherCourse, $certificate]))
        ->assertForbidden();
});

it('shows safe messages and does not send for pending revoked or missing-file certificates', function (array $attributes, bool $storePdf, string $uiMessage, string $errorMessage) {
    Mail::fake();
    Storage::fake('local');
    ['faculty' => $faculty, 'course' => $course, 'certificate' => $certificate] = certificateEmailActionFixture(certificateAttributes: $attributes, storePdf: $storePdf);

    Livewire::actingAs($faculty)
        ->test(CertificatePreview::class, ['course' => $course, 'certificate' => $certificate])
        ->assertSee($uiMessage)
        ->call('sendEmail')
        ->assertSet('emailError', $errorMessage);

    Mail::assertNothingSent();
})->with([
    'pending' => [[
        'status' => Certificate::STATUS_ISSUED_PENDING_GENERATION,
    ], true, 'Generate the PDF before emailing.', 'Only generated certificates can be emailed.'],
    'revoked' => [[
        'status' => Certificate::STATUS_REVOKED,
        'revoked_at' => now(),
        'revocation_reason' => 'Revoked before email',
    ], true, 'Revoked certificates cannot be emailed.', 'Revoked certificates cannot be emailed.'],
    'missing file' => [[], false, 'Generated PDF file is missing.', 'Generated certificate PDF file is missing.'],
]);

it('shows email sent indicator on certificate management page', function () {
    Mail::fake();
    Storage::fake('local');
    ['faculty' => $faculty, 'course' => $course, 'certificate' => $certificate] = certificateEmailActionFixture();

    Livewire::actingAs($faculty)
        ->test(CertificatePreview::class, ['course' => $course, 'certificate' => $certificate])
        ->call('sendEmail')
        ->assertSee('Certificate email sent.');

    Livewire::actingAs($faculty)
        ->test(CertificateManagement::class, ['course' => $course])
        ->assertSee('Email sent');
});

it('keeps email route boundaries narrow while allowing public verification', function () {
    expect(Route::has('faculty.courses.certificates.email'))->toBeFalse()
        ->and(Route::has('faculty.courses.certificates.bulk-email'))->toBeFalse()
        ->and(Route::has('student.certificate.email'))->toBeFalse()
        ->and(Route::has('public.certificates.verify'))->toBeTrue();
});

it('does not generate PDFs run the engine or mutate engine results', function () {
    Mail::fake();
    Storage::fake('local');
    ['faculty' => $faculty, 'course' => $course, 'quarter' => $quarter, 'firm' => $firm, 'certificate' => $certificate] = certificateEmailActionFixture();
    $engineResult = EngineResult::factory()->create([
        'course_quarter_id' => $quarter->id,
        'firm_id' => $firm->id,
        'results' => array_fill_keys(ManufacturingCFEngine::FIELD_KEYS, 1.0),
    ]);
    $originalEngineResult = $engineResult->fresh()->getAttributes();

    app()->instance(CertificatePdfGenerator::class, new class
    {
        public function generate(): array
        {
            throw new RuntimeException('Email action must not generate PDFs.');
        }
    });

    app()->instance(ManufacturingCFEngine::class, new class extends ManufacturingCFEngine
    {
        public function calculate(CourseQuarter $quarter): array
        {
            throw new RuntimeException('Email action must not run the engine.');
        }
    });

    Livewire::actingAs($faculty)
        ->test(CertificatePreview::class, ['course' => $course, 'certificate' => $certificate])
        ->call('sendEmail');

    expect($engineResult->fresh()->getAttributes())->toBe($originalEngineResult);
});
