<?php

use App\Enums\CourseQuarterState;
use App\Enums\CourseState;
use App\Enums\EnrollmentState;
use App\Enums\RoleName;
use App\Livewire\Faculty\Courses\CertificateManagement;
use App\Livewire\Faculty\Courses\CertificatePreview;
use App\Livewire\Faculty\Courses\CertificationReadiness;
use App\Livewire\Faculty\Courses\QuarterAnalyticsOverview;
use App\Livewire\Faculty\Courses\QuarterManagement;
use App\Livewire\Public\CertificateVerification;
use App\Livewire\Student\Certificates\CertificateStatus;
use App\Livewire\Student\Dashboard;
use App\Livewire\Student\Decisions\DecisionWorkspace;
use App\Mail\CertificateGeneratedMail;
use App\Models\Certificate;
use App\Models\Course;
use App\Models\CourseFaculty;
use App\Models\CourseQuarter;
use App\Models\CourseQuarterDecisionEnabled;
use App\Models\EngineResult;
use App\Models\Enrollment;
use App\Models\Firm;
use App\Models\FirmQuarterDecision;
use App\Models\FirmTeamMember;
use App\Models\Scenario;
use App\Models\ScenarioDecisionCategory;
use App\Models\User;
use App\Services\Engines\CorporateFinance\ManufacturingCFEngine;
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

function phase6SmokeUser(RoleName ...$roles): User
{
    $user = User::factory()->create();

    foreach ($roles as $role) {
        $user->assignRole($role->value);
    }

    return $user;
}

function phase6SmokeScenario(): Scenario
{
    return Scenario::query()
        ->where('code', 'MANUFACTURING')
        ->whereHas('product', fn ($query) => $query->where('code', 'CF'))
        ->firstOrFail();
}

function phase6SmokeCourse(string $name = 'Phase 6 Production Smoke Course'): Course
{
    return Course::factory()->create([
        'scenario_id' => phase6SmokeScenario()->id,
        'name' => $name,
        'state' => CourseState::ACTIVE,
    ]);
}

function phase6SmokeAssignFaculty(Course $course, User $faculty): void
{
    $course->forceFill(['primary_faculty_user_id' => $faculty->id])->save();

    CourseFaculty::query()->create([
        'course_id' => $course->id,
        'user_id' => $faculty->id,
        'role' => 'primary',
        'added_at' => now(),
    ]);
}

function phase6SmokeFirm(Course $course, int $firmNumber = 1, string $name = 'Smoke Test Firm'): Firm
{
    return Firm::factory()->for($course)->create([
        'firm_number' => $firmNumber,
        'name' => $name,
    ]);
}

function phase6SmokeAssignStudent(User $student, Course $course, Firm $firm): Enrollment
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

function phase6SmokeQuarter(Course $course): CourseQuarter
{
    return CourseQuarter::factory()->for($course)->create([
        'quarter_number' => 1,
        'state' => CourseQuarterState::OPEN,
        'opened_at' => now()->subDay(),
        'closed_at' => null,
    ]);
}

function phase6SmokeEnableDecision(Course $course, string $code): void
{
    $category = ScenarioDecisionCategory::query()
        ->where('scenario_id', $course->scenario_id)
        ->where('code', $code)
        ->firstOrFail();

    CourseQuarterDecisionEnabled::query()->create([
        'course_id' => $course->id,
        'quarter_number' => 1,
        'scenario_decision_category_id' => $category->id,
        'enabled' => true,
        'read_only' => false,
    ]);
}

function phase6SmokeSetValues(\Livewire\Features\SupportTesting\Testable $component, array $values): \Livewire\Features\SupportTesting\Testable
{
    foreach ($values as $path => $value) {
        $component->set($path, $value);
    }

    return $component;
}

function phase6SmokeSubmitDecisions(User $student, Course $course, CourseQuarter $quarter): void
{
    $workspace = Livewire::actingAs($student)
        ->test(DecisionWorkspace::class, ['course' => $course, 'quarter' => $quarter])
        ->assertSee('Forecasting')
        ->assertSee('Pricing');

    phase6SmokeSetValues($workspace, [
        'decisionValues.forecasting.forecast_p1_r1' => 180,
        'decisionValues.forecasting.forecast_p1_r2' => 185,
        'decisionValues.forecasting.forecast_p1_r3' => 190,
        'decisionValues.forecasting.forecast_p2_r1' => 280,
        'decisionValues.forecasting.forecast_p2_r2' => 285,
        'decisionValues.forecasting.forecast_p2_r3' => 290,
        'decisionValues.forecasting.forecast_confidence' => 'high',
    ])->call('saveDraft', 'forecasting')->assertHasNoErrors()
        ->call('submitDecision', 'forecasting')->assertHasNoErrors();

    phase6SmokeSetValues($workspace, [
        'decisionValues.pricing.price_p1_r1' => 520,
        'decisionValues.pricing.price_p1_r2' => 520,
        'decisionValues.pricing.price_p1_r3' => 520,
        'decisionValues.pricing.price_p2_r1' => 820,
        'decisionValues.pricing.price_p2_r2' => 820,
        'decisionValues.pricing.price_p2_r3' => 820,
        'decisionValues.pricing.discount_policy' => 'moderate',
    ])->call('saveDraft', 'pricing')->assertHasNoErrors()
        ->call('submitDecision', 'pricing')->assertHasNoErrors();
}

function phase6SmokeBuildOpenFixture(): array
{
    $faculty = phase6SmokeUser(RoleName::FACULTY);
    $student = phase6SmokeUser(RoleName::STUDENT);
    $course = phase6SmokeCourse();
    $quarter = phase6SmokeQuarter($course);
    $firm = phase6SmokeFirm($course);
    $enrollment = phase6SmokeAssignStudent($student, $course, $firm);

    phase6SmokeAssignFaculty($course, $faculty);
    phase6SmokeEnableDecision($course, 'forecasting');
    phase6SmokeEnableDecision($course, 'pricing');

    return compact('faculty', 'student', 'course', 'quarter', 'firm', 'enrollment');
}

function phase6SmokeBuildClosedFixture(): array
{
    $fixture = phase6SmokeBuildOpenFixture();

    phase6SmokeSubmitDecisions($fixture['student'], $fixture['course'], $fixture['quarter']);

    Livewire::actingAs($fixture['faculty'])
        ->test(QuarterManagement::class, ['course' => $fixture['course']])
        ->call('closeCurrentQuarter')
        ->assertHasNoErrors()
        ->assertDispatched('quarter-closed');

    $fixture['course']->refresh();
    $fixture['quarter']->refresh();

    return $fixture;
}

function phase6SmokeIssueCertificate(User $faculty, Course $course, Enrollment $enrollment): Certificate
{
    Livewire::actingAs($faculty)
        ->test(CertificationReadiness::class, ['course' => $course])
        ->assertSee('Ready')
        ->call('issueCertificates')
        ->assertSee('Issued 1 certificate record(s).');

    return Certificate::query()->where('enrollment_id', $enrollment->id)->firstOrFail();
}

function phase6SmokeSnapshot(CourseQuarter $quarter): array
{
    return [
        'engine_result_count' => EngineResult::query()->count(),
        'engine_results' => EngineResult::query()
            ->orderBy('id')
            ->get()
            ->mapWithKeys(fn (EngineResult $result): array => [$result->id => [
                'results' => $result->results,
                'generated_at' => $result->generated_at?->toDateTimeString(),
                'updated_at' => $result->updated_at?->toDateTimeString(),
            ]])
            ->all(),
        'certificate_count' => Certificate::query()->count(),
        'certificates' => Certificate::query()
            ->orderBy('id')
            ->get()
            ->mapWithKeys(fn (Certificate $certificate): array => [$certificate->id => [
                'status' => $certificate->status,
                'metadata' => $certificate->metadata,
                'revoked_at' => $certificate->revoked_at?->toDateTimeString(),
                'revocation_reason' => $certificate->revocation_reason,
                'updated_at' => $certificate->updated_at?->toDateTimeString(),
            ]])
            ->all(),
        'quarter_state' => $quarter->fresh()->state->value,
    ];
}

it('smoke tests the faculty and student financial workflow', function () {
    ['faculty' => $faculty, 'student' => $student, 'course' => $course, 'quarter' => $quarter, 'firm' => $firm] = phase6SmokeBuildOpenFixture();

    $this->actingAs($faculty)
        ->get(route('faculty.courses.show', $course))
        ->assertOk()
        ->assertSee($course->name);

    Livewire::actingAs($student)
        ->test(Dashboard::class)
        ->assertOk();

    phase6SmokeSubmitDecisions($student, $course, $quarter);

    Livewire::actingAs($faculty)
        ->test(QuarterManagement::class, ['course' => $course])
        ->call('closeCurrentQuarter')
        ->assertHasNoErrors()
        ->assertDispatched('quarter-closed');

    $quarter->refresh();
    $engineResult = EngineResult::query()
        ->where('course_quarter_id', $quarter->id)
        ->where('firm_id', $firm->id)
        ->firstOrFail();

    expect($quarter->state)->toBe(CourseQuarterState::CLOSED)
        ->and(FirmQuarterDecision::query()->where('course_quarter_id', $quarter->id)->whereNull('locked_at')->count())->toBe(0)
        ->and($engineResult->results)->toHaveCount(125)
        ->and(array_keys($engineResult->results))->toBe(ManufacturingCFEngine::FIELD_KEYS);

    foreach ([
        route('faculty.courses.quarters.results', [$course, $quarter]) => 'Complete',
        route('faculty.courses.quarters.firms.financial-results', [$course, $quarter, $firm]) => 'Financial Results Overview',
        route('faculty.courses.quarters.firms.income-statement', [$course, $quarter, $firm]) => 'Net Income',
        route('faculty.courses.quarters.firms.balance-sheet', [$course, $quarter, $firm]) => 'Total Assets',
        route('faculty.courses.quarters.firms.cash-flow', [$course, $quarter, $firm]) => 'Net Cash Provided by Operating Activities',
        route('faculty.courses.quarters.firms.notes', [$course, $quarter, $firm]) => 'Debt Balance',
        route('faculty.courses.quarters.analytics', [$course, $quarter]) => 'Analytics Overview',
    ] as $url => $expectedText) {
        $this->actingAs($faculty)
            ->get($url)
            ->assertOk()
            ->assertSee($expectedText);
    }

    Livewire::actingAs($student)
        ->test(Dashboard::class)
        ->assertOk()
        ->assertSee('Results Available');

    foreach ([
        route('student.results.index') => 'Results Overview',
        route('student.results.income-statement') => 'Net Income',
        route('student.results.balance-sheet') => 'Total Assets',
        route('student.results.cash-flow') => 'Net Cash Provided by Operating Activities',
        route('student.results.notes') => 'Debt Balance',
    ] as $url => $expectedText) {
        $this->actingAs($student)
            ->get($url)
            ->assertOk()
            ->assertSee($expectedText)
            ->assertDontSee('is_p1_rev')
            ->assertDontSee('bs_cash')
            ->assertDontSee('cf_net_income');
    }
});

it('smoke tests certificate output public verification and revocation', function () {
    Mail::fake();
    Storage::fake(config('certificates.disk', 'local'));
    ['faculty' => $faculty, 'student' => $student, 'course' => $course, 'enrollment' => $enrollment] = phase6SmokeBuildClosedFixture();

    $this->actingAs($faculty)
        ->get(route('faculty.courses.certification-readiness', $course))
        ->assertOk()
        ->assertSee('Certification Readiness');

    $certificate = phase6SmokeIssueCertificate($faculty, $course, $enrollment);

    $this->actingAs($faculty)
        ->get(route('faculty.courses.certificates', $course))
        ->assertOk()
        ->assertSee($certificate->certificate_number);

    Livewire::actingAs($faculty)
        ->test(CertificatePreview::class, ['course' => $course, 'certificate' => $certificate])
        ->assertSee($certificate->certificate_number)
        ->call('generatePdf')
        ->assertSet('pdfGenerationMessage', 'Certificate PDF generated.');

    $certificate->refresh();

    expect($certificate->status)->toBe(Certificate::STATUS_GENERATED)
        ->and($certificate->metadata['pdf_path'])->toBe('certificates/'.$certificate->id.'/certificate.pdf')
        ->and(Storage::disk(config('certificates.disk', 'local'))->exists($certificate->metadata['pdf_path']))->toBeTrue();

    Livewire::actingAs($student)
        ->test(CertificateStatus::class)
        ->assertSee('Download Certificate');

    $this->actingAs($student)
        ->get(route('student.certificate.download'))
        ->assertOk();

    Livewire::actingAs($faculty)
        ->test(CertificatePreview::class, ['course' => $course, 'certificate' => $certificate])
        ->call('sendEmail')
        ->assertSet('emailMessage', 'Certificate email sent.');

    Mail::assertSent(CertificateGeneratedMail::class, fn (CertificateGeneratedMail $mail): bool => $mail->hasTo($student->email));

    Livewire::test(CertificateVerification::class)
        ->set('certificateNumber', $certificate->certificate_number)
        ->call('verify')
        ->assertSee('Certificate verified.')
        ->assertDontSee($student->email);

    Livewire::actingAs($faculty)
        ->test(CertificateManagement::class, ['course' => $course])
        ->call('beginRevocation', $certificate->id)
        ->set('revocationReason', 'Production smoke revocation')
        ->call('revokeCertificate')
        ->assertSee('Certificate revoked successfully.');

    $certificate->refresh();

    expect($certificate->status)->toBe(Certificate::STATUS_REVOKED);

    Livewire::actingAs($student)
        ->test(CertificateStatus::class)
        ->assertSee(Certificate::STATUS_REVOKED)
        ->assertSee('Production smoke revocation');

    $this->actingAs($student)
        ->get(route('student.certificate.download'))
        ->assertRedirect(route('student.certificate.status'));

    Livewire::test(CertificateVerification::class)
        ->set('certificateNumber', $certificate->certificate_number)
        ->call('verify')
        ->assertSee('Certificate revoked.')
        ->assertDontSee('Certificate not found.');
});

it('smoke tests public and role privacy boundaries', function () {
    ['faculty' => $faculty, 'student' => $student, 'course' => $course, 'quarter' => $quarter, 'firm' => $firm, 'enrollment' => $enrollment] = phase6SmokeBuildClosedFixture();
    $certificate = phase6SmokeIssueCertificate($faculty, $course, $enrollment);

    $this->get(route('public.certificates.verify'))
        ->assertOk()
        ->assertSee('Verify Certificate')
        ->assertDontSee($student->email);

    Livewire::test(CertificateVerification::class)
        ->set('certificateNumber', $certificate->certificate_number)
        ->call('verify')
        ->assertSee($certificate->certificate_number)
        ->assertDontSee($student->email)
        ->assertDontSee('pdf_path')
        ->assertDontSee('download_url')
        ->assertDontSee('EngineResult');

    $this->actingAs($student)
        ->get(route('faculty.courses.quarters.results', [$course, $quarter]))
        ->assertForbidden();

    $this->actingAs($student)
        ->get(route('faculty.courses.certificates', $course))
        ->assertForbidden();

    $this->actingAs($student)
        ->get(route('faculty.courses.quarters.firms.result', [$course, $quarter, $firm]))
        ->assertForbidden();

    foreach ([
        route('student.results.index'),
        route('student.results.income-statement'),
        route('student.results.balance-sheet'),
        route('student.results.cash-flow'),
        route('student.results.notes'),
    ] as $url) {
        $this->actingAs($student)
            ->get($url)
            ->assertOk()
            ->assertDontSee('is_p1_rev')
            ->assertDontSee('bs_cash')
            ->assertDontSee('cf_net_income')
            ->assertDontSee('n5_balance');
    }
});

it('smoke tests representative read-only pages for no side effects', function () {
    ['faculty' => $faculty, 'student' => $student, 'course' => $course, 'quarter' => $quarter, 'firm' => $firm, 'enrollment' => $enrollment] = phase6SmokeBuildClosedFixture();
    $certificate = phase6SmokeIssueCertificate($faculty, $course, $enrollment);
    $before = phase6SmokeSnapshot($quarter);

    app()->instance(ManufacturingCFEngine::class, new class extends ManufacturingCFEngine
    {
        public function calculate(CourseQuarter $quarter): array
        {
            throw new RuntimeException('Production smoke read-only pages must not run the engine.');
        }
    });

    $this->actingAs($faculty)
        ->get(route('faculty.courses.quarters.firms.financial-results', [$course, $quarter, $firm]))
        ->assertOk();

    $this->actingAs($student)
        ->get(route('student.results.index'))
        ->assertOk();

    $this->actingAs($faculty)
        ->get(route('faculty.courses.quarters.analytics', [$course, $quarter]))
        ->assertOk();

    Livewire::actingAs($student)
        ->test(CertificateStatus::class)
        ->assertOk();

    Livewire::test(CertificateVerification::class)
        ->set('certificateNumber', $certificate->certificate_number)
        ->call('verify')
        ->assertSee($certificate->certificate_number);

    expect(phase6SmokeSnapshot($quarter))->toBe($before);
});
