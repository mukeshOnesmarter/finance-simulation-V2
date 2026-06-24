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
use App\Models\Enrollment;
use App\Models\Firm;
use App\Models\FirmTeamMember;
use App\Models\Institution;
use App\Models\Scenario;
use App\Models\User;
use App\Support\Certification\CertificateTemplateDataBuilder;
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

function certificatePreviewUser(RoleName ...$roles): User
{
    $user = User::factory()->create();

    foreach ($roles as $role) {
        $user->assignRole($role->value);
    }

    return $user;
}

function certificatePreviewScenario(): Scenario
{
    return Scenario::query()
        ->where('code', 'MANUFACTURING')
        ->whereHas('product', fn ($query) => $query->where('code', 'CF'))
        ->firstOrFail();
}

function certificatePreviewCourse(string $name = 'Certificate Preview Course'): Course
{
    $institution = Institution::factory()->create([
        'name' => 'Preview University',
    ]);

    return Course::factory()
        ->forInstitution($institution)
        ->create([
            'scenario_id' => certificatePreviewScenario()->id,
            'name' => $name,
            'session_code' => 'PR'.Str::upper(Str::random(6)),
            'state' => CourseState::ACTIVE,
        ]);
}

function certificatePreviewAssignFaculty(Course $course, User $faculty, string $role = 'primary'): void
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

function certificatePreviewQuarter(Course $course, int $quarterNumber = 4): CourseQuarter
{
    return CourseQuarter::factory()->for($course)->create([
        'quarter_number' => $quarterNumber,
        'state' => CourseQuarterState::CLOSED,
        'opened_at' => now()->subDays(5),
        'closed_at' => now()->subDays(3),
    ]);
}

function certificatePreviewEnrollment(User $student, Course $course, Firm $firm): Enrollment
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

function certificatePreviewCertificate(Enrollment $enrollment, CourseQuarter $quarter, User $issuer, array $attributes = []): Certificate
{
    return Certificate::factory()
        ->forEnrollment($enrollment)
        ->forCourse($enrollment->course)
        ->forFirm($enrollment->assignedFirm)
        ->forCourseQuarter($quarter)
        ->issuedBy($issuer)
        ->create(array_merge([
            'certificate_number' => 'FLEXEE-CF-PREVIEW-'.substr($enrollment->id, 0, 8),
            'status' => Certificate::STATUS_ISSUED_PENDING_GENERATION,
            'issued_at' => now()->subDay()->setTime(9, 45),
            'metadata' => ['internal_note' => 'not for preview'],
        ], $attributes));
}

function certificatePreviewFixture(string $facultyRole = 'primary'): array
{
    $faculty = certificatePreviewUser(RoleName::FACULTY);
    $issuer = certificatePreviewUser(RoleName::FACULTY);
    $student = certificatePreviewUser(RoleName::STUDENT);
    $course = certificatePreviewCourse();
    $quarter = certificatePreviewQuarter($course);
    $firm = Firm::factory()->for($course)->create([
        'firm_number' => 1,
        'name' => 'Preview Firm',
    ]);
    $enrollment = certificatePreviewEnrollment($student, $course, $firm);
    certificatePreviewAssignFaculty($course, $faculty, $facultyRole);
    $certificate = certificatePreviewCertificate($enrollment, $quarter, $issuer);

    return compact('faculty', 'issuer', 'student', 'course', 'quarter', 'firm', 'enrollment', 'certificate');
}

it('allows assigned faculty and co-faculty to preview certificates', function (string $role) {
    ['faculty' => $faculty, 'course' => $course, 'certificate' => $certificate] = certificatePreviewFixture($role);

    Livewire::actingAs($faculty)
        ->test(CertificatePreview::class, ['course' => $course, 'certificate' => $certificate])
        ->assertOk()
        ->assertSee('Certificate of Completion')
        ->assertSee($certificate->certificate_number);
})->with(['primary', 'co']);

it('denies unassigned faculty students and admin-only users', function (RoleName $role) {
    $user = certificatePreviewUser($role);
    ['course' => $course, 'certificate' => $certificate] = certificatePreviewFixture();

    $this->actingAs($user)
        ->get(route('faculty.courses.certificates.preview', [$course, $certificate]))
        ->assertForbidden();
})->with([RoleName::FACULTY, RoleName::STUDENT, RoleName::ADMIN]);

it('blocks cross-course certificate preview', function () {
    ['faculty' => $faculty, 'certificate' => $certificate] = certificatePreviewFixture();
    $otherCourse = certificatePreviewCourse('Other Preview Course');
    certificatePreviewAssignFaculty($otherCourse, $faculty);

    $this->actingAs($faculty)
        ->get(route('faculty.courses.certificates.preview', [$otherCourse, $certificate]))
        ->assertForbidden();
});

it('renders certificate context and HTML preview details', function () {
    ['faculty' => $faculty, 'course' => $course, 'certificate' => $certificate, 'student' => $student, 'firm' => $firm, 'issuer' => $issuer] = certificatePreviewFixture();

    Livewire::actingAs($faculty)
        ->test(CertificatePreview::class, ['course' => $course, 'certificate' => $certificate])
        ->assertSee('FLEXEE Corporate Finance Manufacturing Simulation')
        ->assertSee($student->name)
        ->assertSee('has successfully completed the FLEXEE Corporate Finance Manufacturing simulation.')
        ->assertSee($course->name)
        ->assertSee('Preview University')
        ->assertSee($firm->name)
        ->assertSee($certificate->issued_at->format('M j, Y'))
        ->assertSee($certificate->certificate_number)
        ->assertSee(Certificate::STATUS_ISSUED_PENDING_GENERATION)
        ->assertSee($issuer->name)
        ->assertSee('PDF generation stores the certificate file for student download and faculty email delivery. Public verification will be added later.')
        ->assertSee('window.print()', false);
});

it('renders revoked warning and reason for revoked certificates', function () {
    ['faculty' => $faculty, 'course' => $course, 'certificate' => $certificate] = certificatePreviewFixture();
    $revoker = certificatePreviewUser(RoleName::FACULTY);
    $certificate->forceFill([
        'status' => Certificate::STATUS_REVOKED,
        'revoked_at' => now()->subHour(),
        'revoked_by_user_id' => $revoker->id,
        'revocation_reason' => 'Revoked after faculty review',
    ])->save();

    Livewire::actingAs($faculty)
        ->test(CertificatePreview::class, ['course' => $course, 'certificate' => $certificate->fresh()])
        ->assertSee('Certificate revoked')
        ->assertSee('Revoked after faculty review')
        ->assertSee(Certificate::STATUS_REVOKED);
});

it('uses CertificateTemplateDataBuilder output for rendering', function () {
    ['faculty' => $faculty, 'course' => $course, 'certificate' => $certificate] = certificatePreviewFixture();

    app()->bind(CertificateTemplateDataBuilder::class, fn () => new class extends CertificateTemplateDataBuilder
    {
        public function build(Certificate $certificate): array
        {
            return [
                'certificate' => [
                    'id' => 'fake-id',
                    'certificate_number' => 'BUILDER-CERT-001',
                    'status' => Certificate::STATUS_GENERATED,
                    'issued_at' => '2026-06-01 00:00:00',
                    'issued_date_display' => 'Jun 1, 2026',
                    'revoked_at' => null,
                    'revoked_date_display' => null,
                    'revocation_reason' => null,
                ],
                'student' => ['id' => 'student-id', 'name' => 'Builder Student', 'email' => 'builder@example.test'],
                'course' => ['id' => 'course-id', 'name' => 'Builder Course', 'session_code' => 'BUILDER'],
                'institution' => ['id' => 'institution-id', 'name' => 'Builder Institution'],
                'firm' => ['id' => 'firm-id', 'name' => 'Builder Firm'],
                'quarter' => ['id' => 10, 'quarter_number' => 2],
                'issuer' => ['id' => 'issuer-id', 'name' => 'Builder Issuer', 'email' => 'issuer@example.test'],
                'revoked_by' => ['id' => null, 'name' => null, 'email' => null],
                'program' => [
                    'title' => 'Builder Program Title',
                    'completion_text' => 'builder completion text',
                ],
                'verification' => ['public_verification_enabled' => false, 'verification_url' => null],
            ];
        }
    });

    Livewire::actingAs($faculty)
        ->test(CertificatePreview::class, ['course' => $course, 'certificate' => $certificate])
        ->assertSee('Builder Program Title')
        ->assertSee('Builder Student')
        ->assertSee('builder completion text')
        ->assertSee('Builder Course')
        ->assertSee('Builder Institution')
        ->assertSee('Builder Firm')
        ->assertSee('BUILDER-CERT-001');
});

it('does not modify certificate status or create files downloads or emails', function () {
    Storage::fake('local');
    ['faculty' => $faculty, 'course' => $course, 'certificate' => $certificate] = certificatePreviewFixture();
    $original = $certificate->fresh()->getAttributes();
    $count = Certificate::query()->count();

    Livewire::actingAs($faculty)
        ->test(CertificatePreview::class, ['course' => $course, 'certificate' => $certificate])
        ->assertOk()
        ->assertDontSee('Download Certificate')
        ->assertDontSee('Email Certificate');

    expect(Certificate::query()->count())->toBe($count)
        ->and($certificate->fresh()->getAttributes())->toBe($original)
        ->and(Storage::disk('local')->allFiles())->toBe([]);
});

it('links to preview from certificate management page', function () {
    ['faculty' => $faculty, 'course' => $course, 'certificate' => $certificate] = certificatePreviewFixture();

    Livewire::actingAs($faculty)
        ->test(CertificateManagement::class, ['course' => $course])
        ->assertSee('Preview')
        ->assertSee(route('faculty.courses.certificates.preview', [$course, $certificate]), false);
});

it('does not add student preview pdf download email routes or buttons', function () {
    ['faculty' => $faculty, 'course' => $course, 'certificate' => $certificate] = certificatePreviewFixture();

    $this->actingAs($faculty)
        ->get(route('faculty.courses.certificates.preview', [$course, $certificate]))
        ->assertOk()
        ->assertDontSee('Download Certificate')
        ->assertDontSee('Email Certificate');

    expect(Route::has('student.certificate.preview'))->toBeFalse()
        ->and(Route::has('student.certificates.preview'))->toBeFalse()
        ->and(Route::has('public.certificates.verify'))->toBeTrue()
        ->and(Route::has('faculty.courses.certificates.pdf'))->toBeFalse()
        ->and(Route::has('faculty.courses.certificates.download'))->toBeFalse()
        ->and(Route::has('faculty.courses.certificates.email'))->toBeFalse();
});
