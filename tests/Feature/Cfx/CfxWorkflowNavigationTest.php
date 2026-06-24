<?php

use App\Enums\CourseQuarterState;
use App\Enums\CourseState;
use App\Enums\EnrollmentState;
use App\Enums\ProductCode;
use App\Enums\RoleName;
use App\Enums\ScenarioCode;
use App\Livewire\Faculty\Courses\CourseShow;
use App\Livewire\Student\Dashboard as StudentDashboard;
use App\Models\Course;
use App\Models\CourseFaculty;
use App\Models\CourseQuarter;
use App\Models\CfxOverallScore;
use App\Models\Enrollment;
use App\Models\Firm;
use App\Models\Product;
use App\Models\Scenario;
use App\Models\User;
use App\Services\Cfx\CfxFinalResultsPublicationService;
use App\Services\Cfx\CfxTransitionService;
use Database\Seeders\CfManufacturingScenarioSeeder;
use Database\Seeders\CfxManufacturingScenarioSeeder;
use Database\Seeders\ProductScenarioSeeder;
use Database\Seeders\RolePermissionSeeder;
use Livewire\Livewire;

beforeEach(function () {
    $this->seed(RolePermissionSeeder::class);
    $this->seed(ProductScenarioSeeder::class);
    $this->seed(CfManufacturingScenarioSeeder::class);
    $this->seed(CfxManufacturingScenarioSeeder::class);
});

function cfxWorkflowNavigationFaculty(): User
{
    $faculty = User::factory()->create(['name' => 'CFX Workflow Faculty']);
    $faculty->assignRole(RoleName::FACULTY->value);

    return $faculty;
}

function cfxWorkflowNavigationStudent(): User
{
    $student = User::factory()->create(['name' => 'CFX Workflow Student']);
    $student->assignRole(RoleName::STUDENT->value);

    return $student;
}

function cfxWorkflowNavigationScenario(): Scenario
{
    return Scenario::query()
        ->where('code', CfxManufacturingScenarioSeeder::SCENARIO_CODE)
        ->firstOrFail();
}

function cfxWorkflowNavigationCfScenario(): Scenario
{
    $product = Product::where('code', ProductCode::CF->value)->firstOrFail();

    return Scenario::query()
        ->where('product_id', $product->id)
        ->where('code', ScenarioCode::MANUFACTURING->value)
        ->firstOrFail();
}

function cfxWorkflowNavigationCourse(?Scenario $scenario = null): Course
{
    return Course::factory()->forScenario($scenario ?? cfxWorkflowNavigationScenario())->create([
        'name' => 'CFX Workflow Course',
        'state' => CourseState::ACTIVE,
        'num_quarters' => 13,
    ]);
}

function cfxWorkflowNavigationAssignFaculty(Course $course, User $faculty): void
{
    $course->forceFill(['primary_faculty_user_id' => $faculty->id])->save();

    CourseFaculty::query()->create([
        'course_id' => $course->id,
        'user_id' => $faculty->id,
        'role' => 'primary',
        'added_at' => now(),
    ]);
}

function cfxWorkflowNavigationQuarter(Course $course, int $quarterNumber, CourseQuarterState $state = CourseQuarterState::OPEN): CourseQuarter
{
    return CourseQuarter::factory()->for($course)->create([
        'quarter_number' => $quarterNumber,
        'state' => $state,
    ]);
}

function cfxWorkflowNavigationFirm(Course $course, int $firmNumber, string $name): Firm
{
    return Firm::factory()->for($course)->create([
        'firm_number' => $firmNumber,
        'name' => $name,
    ]);
}

function cfxWorkflowNavigationEnroll(Course $course, User $student, Firm $firm): Enrollment
{
    return Enrollment::factory()->forCourse($course)->create([
        'user_id' => $student->id,
        'assigned_to_firm_id' => $firm->id,
        'assigned_at' => now(),
        'state' => EnrollmentState::ASSIGNED,
    ]);
}

function cfxWorkflowNavigationOverallScore(Course $course, Firm $firm, float $overall = 86.0): CfxOverallScore
{
    return CfxOverallScore::query()->create([
        'course_id' => $course->id,
        'firm_id' => $firm->id,
        'build_score' => 80.0,
        'adversarial_score' => 85.0,
        'post_bid_score' => 90.0,
        'overall_score' => $overall,
        'build_weight' => 0.3,
        'adversarial_weight' => 0.4,
        'post_bid_weight' => 0.3,
        'score_inputs' => [],
        'computed_at' => now(),
    ]);
}

function cfxWorkflowNavigationFacultyFixture(?Scenario $scenario = null): array
{
    $faculty = cfxWorkflowNavigationFaculty();
    $course = cfxWorkflowNavigationCourse($scenario);
    cfxWorkflowNavigationAssignFaculty($course, $faculty);
    cfxWorkflowNavigationQuarter($course, 7);

    return [$faculty, $course];
}

function cfxWorkflowNavigationStudentFixture(?Scenario $scenario = null): array
{
    $student = cfxWorkflowNavigationStudent();
    $course = cfxWorkflowNavigationCourse($scenario);
    $firm = cfxWorkflowNavigationFirm($course, 1, 'Atlas Components');
    cfxWorkflowNavigationEnroll($course, $student, $firm);

    return [$student, $course, $firm];
}

it('does not show CFX workflow panel for non CFX faculty courses', function () {
    [$faculty, $course] = cfxWorkflowNavigationFacultyFixture(cfxWorkflowNavigationCfScenario());

    Livewire::actingAs($faculty)
        ->test(CourseShow::class, ['course' => $course])
        ->assertOk()
        ->assertDontSee('CFX Faculty Workflow')
        ->assertDontSee('Ground Truth')
        ->assertDontSee(route('faculty.courses.cfx.overall-scores', $course), false);
});

it('shows CFX workflow panel and faculty links for CFX courses', function () {
    [$faculty, $course] = cfxWorkflowNavigationFacultyFixture();

    Livewire::actingAs($faculty)
        ->test(CourseShow::class, ['course' => $course])
        ->assertOk()
        ->assertSee('CFX Faculty Workflow')
        ->assertSee('Adversarial phase active')
        ->assertSee('Build disclosure pending')
        ->assertSee('Final results not published')
        ->assertSee('Ground Truth')
        ->assertSee('Reasoning Grading')
        ->assertSee('Adversarial Rankings')
        ->assertSee('Post-Bid Scores')
        ->assertSee('Overall Scores')
        ->assertSee(route('faculty.courses.cfx.ground-truth', $course), false)
        ->assertSee(route('faculty.courses.cfx.reasoning-grading', $course), false)
        ->assertSee(route('faculty.courses.cfx.adversarial-rankings', $course), false)
        ->assertSee(route('faculty.courses.cfx.post-bid-scores', $course), false)
        ->assertSee(route('faculty.courses.cfx.overall-scores', $course), false);
});

it('does not show CFX workflow links on non CFX student dashboard', function () {
    [$student] = cfxWorkflowNavigationStudentFixture(cfxWorkflowNavigationCfScenario());

    Livewire::actingAs($student)
        ->test(StudentDashboard::class)
        ->assertOk()
        ->assertDontSee('CFX Student Workflow')
        ->assertDontSee('Rival Statements')
        ->assertDontSee(route('student.cfx.rivals'), false);
});

it('keeps adversarial student links locked before disclosure', function () {
    [$student] = cfxWorkflowNavigationStudentFixture();

    Livewire::actingAs($student)
        ->test(StudentDashboard::class)
        ->assertOk()
        ->assertSee('CFX Student Workflow')
        ->assertSee('Build disclosure pending')
        ->assertSee('Final Results locked')
        ->assertDontSee('Rival Statements')
        ->assertDontSee('Target Analysis')
        ->assertDontSee('Bid Submission')
        ->assertDontSee(route('student.cfx.rivals'), false)
        ->assertDontSee(route('student.cfx.target-analysis'), false)
        ->assertDontSee(route('student.cfx.bid-submission'), false);
});

it('shows student adversarial workflow links after disclosure', function () {
    [$student, $course] = cfxWorkflowNavigationStudentFixture();
    app(CfxTransitionService::class)->triggerBuildDisclosure($course);

    Livewire::actingAs($student)
        ->test(StudentDashboard::class)
        ->assertOk()
        ->assertSee('Adversarial access open')
        ->assertSee('Rival Statements')
        ->assertSee('Target Analysis')
        ->assertSee('Bid Submission')
        ->assertSee(route('student.cfx.rivals'), false)
        ->assertSee(route('student.cfx.target-analysis'), false)
        ->assertSee(route('student.cfx.bid-submission'), false);
});

it('does not show unlocked final results link before publication', function () {
    [$student, $course, $firm] = cfxWorkflowNavigationStudentFixture();
    cfxWorkflowNavigationOverallScore($course, $firm);
    app(CfxTransitionService::class)->triggerBuildDisclosure($course);

    Livewire::actingAs($student)
        ->test(StudentDashboard::class)
        ->assertOk()
        ->assertSee('Final Results locked')
        ->assertDontSee(route('student.cfx.final-results'), false);
});

it('shows student final results link after publication', function () {
    [$student, $course, $firm] = cfxWorkflowNavigationStudentFixture();
    cfxWorkflowNavigationOverallScore($course, $firm);
    app(CfxFinalResultsPublicationService::class)->publish($course);

    Livewire::actingAs($student)
        ->test(StudentDashboard::class)
        ->assertOk()
        ->assertSee('Final results published')
        ->assertSee('Final Results')
        ->assertSee(route('student.cfx.final-results'), false);
});

it('does not expose faculty-only CFX links on student navigation panel', function () {
    [$student, $course, $firm] = cfxWorkflowNavigationStudentFixture();
    cfxWorkflowNavigationOverallScore($course, $firm);
    app(CfxTransitionService::class)->triggerBuildDisclosure($course);
    app(CfxFinalResultsPublicationService::class)->publish($course);

    Livewire::actingAs($student)
        ->test(StudentDashboard::class)
        ->assertOk()
        ->assertDontSee('Ground Truth')
        ->assertDontSee('Reasoning Grading')
        ->assertDontSee('Adversarial Rankings')
        ->assertDontSee('Post-Bid Scores')
        ->assertDontSee('Overall Scores')
        ->assertDontSee(route('faculty.courses.cfx.ground-truth', $course), false)
        ->assertDontSee(route('faculty.courses.cfx.overall-scores', $course), false);
});
