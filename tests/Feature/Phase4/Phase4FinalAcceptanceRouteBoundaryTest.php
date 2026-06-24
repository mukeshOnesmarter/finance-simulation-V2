<?php

use App\Enums\CourseQuarterState;
use App\Enums\CourseState;
use App\Enums\EnrollmentState;
use App\Enums\RoleName;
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

beforeEach(function () {
    $this->seed(RolePermissionSeeder::class);
    $this->seed(ProductScenarioSeeder::class);
    $this->seed(CfManufacturingScenarioSeeder::class);
});

function phase4FinalRouteUser(RoleName ...$roles): User
{
    $user = User::factory()->create();

    foreach ($roles as $role) {
        $user->assignRole($role->value);
    }

    return $user;
}

function phase4FinalRouteScenario(): Scenario
{
    return Scenario::query()
        ->where('code', 'MANUFACTURING')
        ->whereHas('product', fn ($query) => $query->where('code', 'CF'))
        ->firstOrFail();
}

function phase4FinalRouteCourse(string $name = 'Phase 4 Route Boundary Course'): Course
{
    return Course::factory()->create([
        'scenario_id' => phase4FinalRouteScenario()->id,
        'name' => $name,
        'state' => CourseState::ACTIVE,
    ]);
}

function phase4FinalRouteAssignFaculty(Course $course, User $faculty, string $role = 'primary'): void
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

function phase4FinalRouteQuarter(Course $course, int $quarterNumber = 1): CourseQuarter
{
    return CourseQuarter::factory()->for($course)->create([
        'quarter_number' => $quarterNumber,
        'state' => CourseQuarterState::CLOSED,
        'opened_at' => now()->subDays(3),
        'closed_at' => now()->subDay(),
    ]);
}

function phase4FinalRouteFirm(Course $course, int $firmNumber, string $name): Firm
{
    return Firm::factory()->for($course)->create([
        'firm_number' => $firmNumber,
        'name' => $name,
    ]);
}

function phase4FinalRouteEnroll(User $student, Course $course, Firm $firm): Enrollment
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

function phase4FinalRouteResult(CourseQuarter $quarter, Firm $firm, array $overrides = []): EngineResult
{
    return EngineResult::factory()
        ->forCourseQuarter($quarter)
        ->forFirm($firm)
        ->create([
            'results' => array_merge(array_fill_keys(ManufacturingCFEngine::FIELD_KEYS, 0.0), $overrides),
            'generated_at' => now()->subDay(),
        ]);
}

function phase4FinalRouteCertificate(Enrollment $enrollment, CourseQuarter $quarter, User $issuedBy): Certificate
{
    return Certificate::factory()->create([
        'certificate_number' => 'FLEXEE-CF-FINAL-'.$enrollment->id,
        'course_id' => $enrollment->course_id,
        'enrollment_id' => $enrollment->id,
        'user_id' => $enrollment->user_id,
        'firm_id' => $enrollment->assigned_to_firm_id,
        'course_quarter_id' => $quarter->id,
        'status' => Certificate::STATUS_ISSUED_PENDING_GENERATION,
        'issued_at' => now()->subHour(),
        'issued_by_user_id' => $issuedBy->id,
        'metadata' => [],
    ]);
}

function phase4FinalRouteFixture(): array
{
    $faculty = phase4FinalRouteUser(RoleName::FACULTY);
    $coFaculty = phase4FinalRouteUser(RoleName::FACULTY);
    $unassignedFaculty = phase4FinalRouteUser(RoleName::FACULTY);
    $otherFaculty = phase4FinalRouteUser(RoleName::FACULTY);
    $student = phase4FinalRouteUser(RoleName::STUDENT);
    $otherStudent = phase4FinalRouteUser(RoleName::STUDENT);
    $admin = phase4FinalRouteUser(RoleName::ADMIN);
    $course = phase4FinalRouteCourse();
    $quarter = phase4FinalRouteQuarter($course);
    $firm = phase4FinalRouteFirm($course, 1, 'Private Student Firm');
    $otherFirm = phase4FinalRouteFirm($course, 2, 'Other Private Firm');
    $otherCourse = phase4FinalRouteCourse('Other Phase 4 Route Course');
    $otherQuarter = phase4FinalRouteQuarter($otherCourse);
    $otherCourseFirm = phase4FinalRouteFirm($otherCourse, 1, 'Other Course Firm');
    $enrollment = phase4FinalRouteEnroll($student, $course, $firm);
    $otherEnrollment = phase4FinalRouteEnroll($otherStudent, $course, $otherFirm);
    $otherCourseEnrollment = phase4FinalRouteEnroll($otherStudent, $otherCourse, $otherCourseFirm);

    phase4FinalRouteAssignFaculty($course, $faculty);
    phase4FinalRouteAssignFaculty($course, $coFaculty, 'co');
    phase4FinalRouteAssignFaculty($otherCourse, $otherFaculty);
    phase4FinalRouteResult($quarter, $firm, [
        'is_p1_rev' => 1000.0,
        'bs_cash' => 900.0,
        'cf_net_income' => 700.0,
        'n5_balance' => 300.0,
    ]);
    phase4FinalRouteResult($quarter, $otherFirm, [
        'is_p1_rev' => 888888.0,
        'bs_cash' => 777777.0,
        'cf_net_income' => 666666.0,
        'n5_balance' => 555555.0,
    ]);
    phase4FinalRouteResult($otherQuarter, $otherCourseFirm);

    $certificate = phase4FinalRouteCertificate($enrollment, $quarter, $faculty);
    $otherCertificate = phase4FinalRouteCertificate($otherEnrollment, $quarter, $faculty);

    return compact(
        'faculty',
        'coFaculty',
        'unassignedFaculty',
        'otherFaculty',
        'student',
        'otherStudent',
        'admin',
        'course',
        'quarter',
        'firm',
        'otherFirm',
        'otherCourse',
        'otherQuarter',
        'otherCourseFirm',
        'enrollment',
        'otherEnrollment',
        'otherCourseEnrollment',
        'certificate',
        'otherCertificate',
    );
}

it('audits approved and unapproved Phase 4 routes', function () {
    foreach ([
        'faculty.courses.quarters',
        'faculty.courses.quarters.results',
        'faculty.courses.quarters.firms.result',
        'faculty.courses.quarters.firms.financial-results',
        'faculty.courses.quarters.firms.income-statement',
        'faculty.courses.quarters.firms.balance-sheet',
        'faculty.courses.quarters.firms.cash-flow',
        'faculty.courses.quarters.firms.notes',
        'faculty.courses.quarters.firm-comparison',
        'faculty.courses.quarters.firms.statement-pack',
        'faculty.courses.certification-readiness',
        'faculty.courses.certificates',
        'student.dashboard',
        'student.results.index',
        'student.results.income-statement',
        'student.results.balance-sheet',
        'student.results.cash-flow',
        'student.results.notes',
        'student.certificate.status',
        'public.certificates.verify',
    ] as $routeName) {
        expect(Route::has($routeName))->toBeTrue($routeName.' should exist');
    }

    foreach ([
        'student.results.raw',
        'student.results.result',
        'student.results.detail',
        'student.results.firm-comparison',
        'student.results.comparison',
        'student.results.statement-pack',
        'student.results.print',
        'student.results.export',
        'student.results.pdf',
        'student.results.csv',
        'student.results.excel',
        'student.results.edit',
        'faculty.courses.quarters.firms.statement-pack.pdf',
        'faculty.courses.quarters.firms.statement-pack.export',
        'faculty.courses.quarters.firms.statement-pack.csv',
        'faculty.courses.quarters.firms.statement-pack.excel',
        'faculty.courses.certificates.pdf',
        'faculty.courses.certificates.download',
        'faculty.courses.certificates.email',
        'faculty.courses.certificates.template',
        'faculty.courses.certificates.reissue',
        'student.certificates.index',
        'student.certificates.download',
        'faculty.courses.quarters.reopen',
        'faculty.courses.quarters.reverse',
        'faculty.courses.quarters.firms.result.edit',
        'faculty.courses.quarters.rerun-engine',
    ] as $routeName) {
        expect(Route::has($routeName))->toBeFalse($routeName.' should not exist');
    }
});

it('audits faculty Phase 4 authorization boundaries', function () {
    [
        'faculty' => $faculty,
        'coFaculty' => $coFaculty,
        'unassignedFaculty' => $unassignedFaculty,
        'otherFaculty' => $otherFaculty,
        'student' => $student,
        'admin' => $admin,
        'course' => $course,
        'quarter' => $quarter,
        'firm' => $firm,
        'otherCourse' => $otherCourse,
        'otherQuarter' => $otherQuarter,
        'otherCourseFirm' => $otherCourseFirm,
    ] = phase4FinalRouteFixture();

    $facultyRoutes = [
        'faculty.courses.quarters' => [$course],
        'faculty.courses.quarters.results' => [$course, $quarter],
        'faculty.courses.quarters.firm-comparison' => [$course, $quarter],
        'faculty.courses.quarters.firms.result' => [$course, $quarter, $firm],
        'faculty.courses.quarters.firms.financial-results' => [$course, $quarter, $firm],
        'faculty.courses.quarters.firms.income-statement' => [$course, $quarter, $firm],
        'faculty.courses.quarters.firms.balance-sheet' => [$course, $quarter, $firm],
        'faculty.courses.quarters.firms.cash-flow' => [$course, $quarter, $firm],
        'faculty.courses.quarters.firms.notes' => [$course, $quarter, $firm],
        'faculty.courses.quarters.firms.statement-pack' => [$course, $quarter, $firm],
        'faculty.courses.certification-readiness' => [$course],
        'faculty.courses.certificates' => [$course],
    ];

    foreach ($facultyRoutes as $routeName => $parameters) {
        $this->actingAs($faculty)->get(route($routeName, $parameters))->assertOk();
        $this->actingAs($coFaculty)->get(route($routeName, $parameters))->assertOk();
        $this->actingAs($unassignedFaculty)->get(route($routeName, $parameters))->assertForbidden();
        $this->actingAs($otherFaculty)->get(route($routeName, $parameters))->assertForbidden();
        $this->actingAs($student)->get(route($routeName, $parameters))->assertForbidden();
        $this->actingAs($admin)->get(route($routeName, $parameters))->assertForbidden();
    }

    $this->actingAs($faculty)
        ->get(route('faculty.courses.quarters.results', [$course, $otherQuarter]))
        ->assertForbidden();

    $this->actingAs($faculty)
        ->get(route('faculty.courses.quarters.firms.result', [$course, $quarter, $otherCourseFirm]))
        ->assertForbidden();

    $this->actingAs($faculty)
        ->get(route('faculty.courses.quarters.firms.statement-pack', [$otherCourse, $quarter, $firm]))
        ->assertForbidden();
});

it('audits student scoping query resistance and data privacy', function () {
    [
        'student' => $student,
        'otherStudent' => $otherStudent,
        'faculty' => $faculty,
        'admin' => $admin,
        'course' => $course,
        'quarter' => $quarter,
        'firm' => $firm,
        'otherFirm' => $otherFirm,
        'enrollment' => $enrollment,
        'otherEnrollment' => $otherEnrollment,
        'certificate' => $certificate,
        'otherCertificate' => $otherCertificate,
    ] = phase4FinalRouteFixture();

    foreach ([
        'student.results.index',
        'student.results.income-statement',
        'student.results.balance-sheet',
        'student.results.cash-flow',
        'student.results.notes',
        'student.certificate.status',
    ] as $routeName) {
        $url = route($routeName).'?course_id='.$course->id
            .'&quarter_id='.$quarter->id
            .'&firm_id='.$otherFirm->id
            .'&enrollment_id='.$otherEnrollment->id
            .'&certificate_id='.$otherCertificate->id;

        $response = $this->actingAs($student)->get($url);

        $response->assertOk()
            ->assertSee('Private Student Firm')
            ->assertDontSee('Other Private Firm')
            ->assertDontSee('888,888.00')
            ->assertDontSee('777,777.00')
            ->assertDontSee('666,666.00')
            ->assertDontSee('555,555.00')
            ->assertDontSee('Raw Detail');
    }

    foreach ([
        'student.results.income-statement',
        'student.results.balance-sheet',
        'student.results.cash-flow',
        'student.results.notes',
    ] as $routeName) {
        $this->actingAs($student)
            ->get(route($routeName))
            ->assertOk()
            ->assertDontSee('is_p1_rev')
            ->assertDontSee('bs_cash')
            ->assertDontSee('cf_net_income')
            ->assertDontSee('n5_balance');
    }

    $this->actingAs($student)
        ->get(route('student.certificate.status').'?certificate_id='.$otherCertificate->id)
        ->assertOk()
        ->assertSee($certificate->certificate_number)
        ->assertDontSee($otherCertificate->certificate_number);

    $this->actingAs($otherStudent)
        ->get(route('student.results.index').'?firm_id='.$firm->id.'&enrollment_id='.$enrollment->id)
        ->assertOk()
        ->assertSee('Other Private Firm')
        ->assertDontSee('Private Student Firm');

    foreach ([
        'student.results.index',
        'student.results.income-statement',
        'student.results.balance-sheet',
        'student.results.cash-flow',
        'student.results.notes',
        'student.certificate.status',
    ] as $routeName) {
        $this->actingAs($faculty)->get(route($routeName))->assertForbidden();
        $this->actingAs($admin)->get(route($routeName))->assertForbidden();
        auth()->logout();
        $this->get(route($routeName))->assertRedirect(route('login'));
    }
});
