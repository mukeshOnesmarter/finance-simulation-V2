<?php

use App\Enums\CourseQuarterState;
use App\Enums\CourseState;
use App\Enums\EnrollmentState;
use App\Enums\RoleName;
use App\Livewire\Faculty\Courses\CertificateManagement;
use App\Livewire\Faculty\Courses\CertificatePreview;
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
use Database\Seeders\CfManufacturingScenarioSeeder;
use Database\Seeders\ProductScenarioSeeder;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Livewire\Livewire;

beforeEach(function () {
    $this->seed(RolePermissionSeeder::class);
    $this->seed(ProductScenarioSeeder::class);
    $this->seed(CfManufacturingScenarioSeeder::class);
});

function certificatePdfActionUser(RoleName ...$roles): User
{
    $user = User::factory()->create();

    foreach ($roles as $role) {
        $user->assignRole($role->value);
    }

    return $user;
}

function certificatePdfActionScenario(): Scenario
{
    return Scenario::query()
        ->where('code', 'MANUFACTURING')
        ->whereHas('product', fn ($query) => $query->where('code', 'CF'))
        ->firstOrFail();
}

function certificatePdfActionCourse(string $name = 'Certificate PDF Course'): Course
{
    return Course::factory()
        ->forInstitution(Institution::factory()->create(['name' => 'PDF University']))
        ->create([
            'scenario_id' => certificatePdfActionScenario()->id,
            'name' => $name,
            'session_code' => 'PD'.Str::upper(Str::random(6)),
            'state' => CourseState::ACTIVE,
        ]);
}

function certificatePdfActionAssignFaculty(Course $course, User $faculty, string $role = 'primary'): void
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

function certificatePdfActionFixture(string $facultyRole = 'primary', array $certificateAttributes = []): array
{
    $faculty = certificatePdfActionUser(RoleName::FACULTY);
    $issuer = certificatePdfActionUser(RoleName::FACULTY);
    $student = certificatePdfActionUser(RoleName::STUDENT);
    $course = certificatePdfActionCourse();
    $quarter = CourseQuarter::factory()->for($course)->create([
        'quarter_number' => 4,
        'state' => CourseQuarterState::CLOSED,
        'opened_at' => now()->subDays(6),
        'closed_at' => now()->subDays(4),
    ]);
    $firm = Firm::factory()->for($course)->create([
        'firm_number' => 1,
        'name' => 'PDF Firm',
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

    certificatePdfActionAssignFaculty($course, $faculty, $facultyRole);

    $certificate = Certificate::factory()
        ->forEnrollment($enrollment)
        ->forCourse($course)
        ->forFirm($firm)
        ->forCourseQuarter($quarter)
        ->issuedBy($issuer)
        ->create(array_merge([
            'certificate_number' => 'FLEXEE-CF-PDF-'.substr($enrollment->id, 0, 8),
            'status' => Certificate::STATUS_ISSUED_PENDING_GENERATION,
            'issued_at' => now()->subDay()->setTime(9, 0),
            'metadata' => [],
        ], $certificateAttributes));

    return compact('faculty', 'issuer', 'student', 'course', 'quarter', 'firm', 'enrollment', 'certificate');
}

it('allows assigned faculty and co-faculty to generate PDFs from preview', function (string $role) {
    Storage::fake('local');
    ['faculty' => $faculty, 'course' => $course, 'certificate' => $certificate] = certificatePdfActionFixture($role);

    Livewire::actingAs($faculty)
        ->test(CertificatePreview::class, ['course' => $course, 'certificate' => $certificate])
        ->call('generatePdf')
        ->assertSet('pdfGenerationMessage', 'Certificate PDF generated.')
        ->assertSee('PDF generated and stored.');

    $fresh = $certificate->fresh();

    expect($fresh->status)->toBe(Certificate::STATUS_GENERATED)
        ->and($fresh->metadata['pdf_path'])->toBe('certificates/'.$certificate->id.'/certificate.pdf')
        ->and(Storage::disk('local')->exists($fresh->metadata['pdf_path']))->toBeTrue();
})->with(['primary', 'co']);

it('denies unassigned faculty students and admin-only users', function (RoleName $role) {
    Storage::fake('local');
    $user = certificatePdfActionUser($role);
    ['course' => $course, 'certificate' => $certificate] = certificatePdfActionFixture();

    $this->actingAs($user)
        ->get(route('faculty.courses.certificates.preview', [$course, $certificate]))
        ->assertForbidden();
})->with([RoleName::FACULTY, RoleName::STUDENT, RoleName::ADMIN]);

it('blocks cross-course certificate PDF generation', function () {
    Storage::fake('local');
    ['faculty' => $faculty, 'certificate' => $certificate] = certificatePdfActionFixture();
    $otherCourse = certificatePdfActionCourse('Other PDF Course');
    certificatePdfActionAssignFaculty($otherCourse, $faculty);

    $this->actingAs($faculty)
        ->get(route('faculty.courses.certificates.preview', [$otherCourse, $certificate]))
        ->assertForbidden();
});

it('does not generate revoked certificates and hides the generate button', function () {
    Storage::fake('local');
    ['faculty' => $faculty, 'course' => $course, 'certificate' => $certificate] = certificatePdfActionFixture(certificateAttributes: [
        'status' => Certificate::STATUS_REVOKED,
        'revoked_at' => now()->subHour(),
        'revocation_reason' => 'Revoked before PDF',
    ]);

    Livewire::actingAs($faculty)
        ->test(CertificatePreview::class, ['course' => $course, 'certificate' => $certificate])
        ->assertDontSee('Generate PDF')
        ->call('generatePdf')
        ->assertSet('pdfGenerationError', 'Revoked certificates cannot be generated.');

    expect($certificate->fresh()->status)->toBe(Certificate::STATUS_REVOKED)
        ->and(Storage::disk('local')->allFiles())->toBe([]);
});

it('updates generated status on preview and management pages without download email or public links', function () {
    Storage::fake('local');
    ['faculty' => $faculty, 'course' => $course, 'certificate' => $certificate] = certificatePdfActionFixture();

    Livewire::actingAs($faculty)
        ->test(CertificatePreview::class, ['course' => $course, 'certificate' => $certificate])
        ->call('generatePdf')
        ->assertSee(Certificate::STATUS_GENERATED)
        ->assertSee('PDF generated and stored.')
        ->assertDontSee('Download Certificate')
        ->assertDontSee('Email Certificate')
        ->assertDontSee('href="http://localhost/certificates/verify', false);

    Livewire::actingAs($faculty)
        ->test(CertificateManagement::class, ['course' => $course])
        ->assertSee(Certificate::STATUS_GENERATED)
        ->assertSee('PDF stored')
        ->assertDontSee('Download Certificate')
        ->assertDontSee('Email Certificate')
        ->assertDontSee('href="http://localhost/certificates/verify', false);
});

it('keeps pdf route boundaries narrow while allowing public verification', function () {
    expect(Route::has('student.certificate.download'))->toBeTrue()
        ->and(Route::has('student.certificates.download'))->toBeFalse()
        ->and(Route::has('public.certificates.verify'))->toBeTrue()
        ->and(Route::has('faculty.courses.certificates.download'))->toBeFalse()
        ->and(Route::has('faculty.courses.certificates.email'))->toBeFalse()
        ->and(Route::has('faculty.courses.certificates.pdf'))->toBeFalse();
});

it('does not create duplicate certificate rows or run the engine or mutate engine results', function () {
    Storage::fake('local');
    ['faculty' => $faculty, 'course' => $course, 'quarter' => $quarter, 'firm' => $firm, 'certificate' => $certificate] = certificatePdfActionFixture();
    $engineResult = EngineResult::factory()->create([
        'course_quarter_id' => $quarter->id,
        'firm_id' => $firm->id,
        'results' => array_fill_keys(ManufacturingCFEngine::FIELD_KEYS, 1.0),
    ]);
    $originalEngineResult = $engineResult->fresh()->getAttributes();
    $certificateCount = Certificate::query()->count();

    app()->instance(ManufacturingCFEngine::class, new class extends ManufacturingCFEngine
    {
        public function calculate(\App\Models\CourseQuarter $quarter): array
        {
            throw new RuntimeException('ManufacturingCFEngine should not run while generating certificate PDFs.');
        }
    });

    Livewire::actingAs($faculty)
        ->test(CertificatePreview::class, ['course' => $course, 'certificate' => $certificate])
        ->call('generatePdf')
        ->call('generatePdf')
        ->assertSet('pdfGenerationMessage', 'Certificate PDF generated.');

    expect(Certificate::query()->count())->toBe($certificateCount)
        ->and(Certificate::query()->where('enrollment_id', $certificate->enrollment_id)->count())->toBe(1)
        ->and($engineResult->fresh()->getAttributes())->toBe($originalEngineResult);
});
