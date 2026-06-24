<?php

use App\Enums\CourseQuarterState;
use App\Enums\CourseState;
use App\Enums\EnrollmentState;
use App\Enums\RoleName;
use App\Livewire\Student\Certificates\CertificateStatus;
use App\Models\Certificate;
use App\Models\Course;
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
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;

beforeEach(function () {
    $this->seed(RolePermissionSeeder::class);
    $this->seed(ProductScenarioSeeder::class);
    $this->seed(CfManufacturingScenarioSeeder::class);
});

function studentCertificateDownloadUser(RoleName ...$roles): User
{
    $user = User::factory()->create();

    foreach ($roles as $role) {
        $user->assignRole($role->value);
    }

    return $user;
}

function studentCertificateDownloadScenario(): Scenario
{
    return Scenario::query()
        ->where('code', 'MANUFACTURING')
        ->whereHas('product', fn ($query) => $query->where('code', 'CF'))
        ->firstOrFail();
}

function studentCertificateDownloadFixture(array $certificateAttributes = [], bool $storePdf = true): array
{
    $student = studentCertificateDownloadUser(RoleName::STUDENT);
    $issuer = studentCertificateDownloadUser(RoleName::FACULTY);
    $course = Course::factory()->create([
        'scenario_id' => studentCertificateDownloadScenario()->id,
        'name' => 'Download Certificate Course',
        'state' => CourseState::ACTIVE,
    ]);
    $quarter = CourseQuarter::factory()->for($course)->create([
        'quarter_number' => 4,
        'state' => CourseQuarterState::CLOSED,
    ]);
    $firm = Firm::factory()->for($course)->create([
        'firm_number' => 1,
        'name' => 'Download Firm',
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

    $certificate = Certificate::factory()
        ->forEnrollment($enrollment)
        ->forCourse($course)
        ->forFirm($firm)
        ->forCourseQuarter($quarter)
        ->issuedBy($issuer)
        ->create(array_merge([
            'certificate_number' => 'FLEXEE-CF-DOWNLOAD-'.substr($enrollment->id, 0, 8),
            'status' => Certificate::STATUS_GENERATED,
            'issued_at' => now()->subDay(),
            'metadata' => [
                'pdf_path' => 'certificates/download-test-'.$enrollment->id.'/certificate.pdf',
                'pdf_generated_at' => now()->subHour()->toDateTimeString(),
                'pdf_generated_by_user_id' => $issuer->id,
            ],
        ], $certificateAttributes));

    $path = data_get($certificate->metadata, 'pdf_path');

    if ($storePdf && is_string($path) && $path !== '') {
        Storage::disk('local')->put($path, '%PDF-1.4 fake test certificate');
    }

    return compact('student', 'issuer', 'course', 'quarter', 'firm', 'enrollment', 'certificate');
}

it('allows a student to download their own generated non-revoked certificate PDF', function () {
    Storage::fake('local');
    ['student' => $student, 'certificate' => $certificate] = studentCertificateDownloadFixture();

    $this->actingAs($student)
        ->get(route('student.certificate.download'))
        ->assertOk()
        ->assertHeader('content-disposition', 'attachment; filename=certificate-'.$certificate->certificate_number.'.pdf');
});

it('blocks pending revoked missing path and missing file certificates safely', function (array $attributes, bool $storePdf, string $message) {
    Storage::fake('local');
    ['student' => $student] = studentCertificateDownloadFixture($attributes, $storePdf);

    $this->actingAs($student)
        ->get(route('student.certificate.download'))
        ->assertRedirect(route('student.certificate.status'))
        ->assertSessionHas('certificate_download_message', $message);
})->with([
    'pending' => [[
        'status' => Certificate::STATUS_ISSUED_PENDING_GENERATION,
    ], true, 'Certificate PDF is not available yet.'],
    'revoked' => [[
        'status' => Certificate::STATUS_REVOKED,
        'revoked_at' => now(),
        'revocation_reason' => 'Revoked before download',
    ], true, 'Revoked certificates cannot be downloaded.'],
    'missing path' => [[
        'metadata' => [],
    ], false, 'Certificate PDF is not available yet.'],
    'missing file' => [[], false, 'Certificate PDF file is not available yet.'],
]);

it('does not let query params change certificate scope or download another student certificate', function () {
    Storage::fake('local');
    ['student' => $student, 'certificate' => $ownCertificate] = studentCertificateDownloadFixture();
    ['certificate' => $otherCertificate, 'course' => $otherCourse, 'firm' => $otherFirm, 'enrollment' => $otherEnrollment] = studentCertificateDownloadFixture([
        'certificate_number' => 'FLEXEE-CF-OTHER-DOWNLOAD',
        'metadata' => [
            'pdf_path' => 'certificates/other-student/certificate.pdf',
        ],
    ]);

    Storage::disk('local')->put('certificates/other-student/certificate.pdf', '%PDF-1.4 other certificate');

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

it('denies faculty-only and admin-only users', function (RoleName $role) {
    Storage::fake('local');
    $user = studentCertificateDownloadUser($role);

    $this->actingAs($user)
        ->get(route('student.certificate.download'))
        ->assertForbidden();
})->with([RoleName::FACULTY, RoleName::ADMIN]);

it('redirects unauthenticated users to login', function () {
    $this->get(route('student.certificate.download'))
        ->assertRedirect(route('login'));
});

it('shows the download link only when generated non-revoked PDF file exists', function () {
    Storage::fake('local');
    ['student' => $student, 'certificate' => $certificate] = studentCertificateDownloadFixture();

    Livewire::actingAs($student)
        ->test(CertificateStatus::class)
        ->assertSee('Download Certificate')
        ->assertSee(route('student.certificate.download'), false);

    $certificate->forceFill([
        'status' => Certificate::STATUS_ISSUED_PENDING_GENERATION,
    ])->save();

    Livewire::actingAs($student)
        ->test(CertificateStatus::class)
        ->assertSee('Certificate PDF is not available yet.')
        ->assertDontSee(route('student.certificate.download'), false);

    $certificate->forceFill([
        'status' => Certificate::STATUS_REVOKED,
        'revoked_at' => now(),
        'revocation_reason' => 'No longer valid',
    ])->save();

    Livewire::actingAs($student)
        ->test(CertificateStatus::class)
        ->assertSee('Revoked certificates cannot be downloaded.')
        ->assertDontSee(route('student.certificate.download'), false);
});

it('hides the download link when the generated file is missing', function () {
    Storage::fake('local');
    ['student' => $student] = studentCertificateDownloadFixture(storePdf: false);

    Livewire::actingAs($student)
        ->test(CertificateStatus::class)
        ->assertSee('Certificate PDF file is not available yet.')
        ->assertDontSee(route('student.certificate.download'), false);
});

it('does not generate PDFs or modify certificate rows or run the engine', function () {
    Storage::fake('local');
    ['student' => $student, 'certificate' => $certificate] = studentCertificateDownloadFixture();
    $original = $certificate->fresh()->getAttributes();

    app()->instance(CertificatePdfGenerator::class, new class
    {
        public function generate(): array
        {
            throw new RuntimeException('Student download must not generate PDFs.');
        }
    });

    app()->instance(ManufacturingCFEngine::class, new class extends ManufacturingCFEngine
    {
        public function calculate(CourseQuarter $quarter): array
        {
            throw new RuntimeException('Student certificate download must not run the engine.');
        }
    });

    $this->actingAs($student)
        ->get(route('student.certificate.download'))
        ->assertOk();

    expect($certificate->fresh()->getAttributes())->toBe($original);
});

it('keeps student download route boundaries narrow while allowing public verification', function () {
    expect(Route::has('public.certificates.verify'))->toBeTrue()
        ->and(Route::has('certificate.verify'))->toBeFalse()
        ->and(Route::has('student.certificate.email'))->toBeFalse()
        ->and(Route::has('faculty.courses.certificates.email'))->toBeFalse()
        ->and(Route::has('faculty.courses.certificates.pdf'))->toBeFalse();
});
