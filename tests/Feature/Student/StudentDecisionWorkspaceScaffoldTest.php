<?php

use App\Enums\CourseQuarterState;
use App\Enums\CourseState;
use App\Enums\EnrollmentState;
use App\Enums\RoleName;
use App\Livewire\Student\Decisions\DecisionWorkspace;
use App\Models\Course;
use App\Models\CourseQuarter;
use App\Models\CourseQuarterDecisionEnabled;
use App\Models\Enrollment;
use App\Models\Firm;
use App\Models\FirmQuarterDecision;
use App\Models\Scenario;
use App\Models\ScenarioDecisionCategory;
use App\Models\User;
use Database\Seeders\CfManufacturingScenarioSeeder;
use Database\Seeders\ProductScenarioSeeder;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Livewire\Livewire;

beforeEach(function () {
    $this->seed(RolePermissionSeeder::class);
    $this->seed(ProductScenarioSeeder::class);
    $this->seed(CfManufacturingScenarioSeeder::class);
});

function decisionWorkspaceScaffoldUser(RoleName ...$roles): User
{
    $user = User::factory()->create();

    foreach ($roles as $role) {
        $user->assignRole($role->value);
    }

    return $user;
}

function decisionWorkspaceScaffoldScenario(): Scenario
{
    return Scenario::query()
        ->where('code', 'MANUFACTURING')
        ->whereHas('product', fn ($query) => $query->where('code', 'CF'))
        ->firstOrFail();
}

function decisionWorkspaceScaffoldCourse(array $attributes = []): Course
{
    return Course::factory()->create(array_merge([
        'scenario_id' => decisionWorkspaceScaffoldScenario()->id,
        'name' => 'Scaffold Decisions Course',
        'state' => CourseState::ACTIVE,
    ], $attributes));
}

function decisionWorkspaceScaffoldQuarter(Course $course, int $quarterNumber = 1): CourseQuarter
{
    return CourseQuarter::factory()->for($course)->create([
        'quarter_number' => $quarterNumber,
        'state' => CourseQuarterState::OPEN,
    ]);
}

function decisionWorkspaceScaffoldEnrollment(User $student, Course $course, Firm $firm, EnrollmentState $state = EnrollmentState::ASSIGNED): Enrollment
{
    return Enrollment::factory()->forCourse($course)->create([
        'user_id' => $student->id,
        'state' => $state,
        'assigned_to_firm_id' => $firm->id,
        'assigned_at' => now(),
        'registered_at' => now(),
    ]);
}

function decisionWorkspaceScaffoldCategory(Scenario $scenario, string $code): ScenarioDecisionCategory
{
    return ScenarioDecisionCategory::query()
        ->where('scenario_id', $scenario->id)
        ->where('code', $code)
        ->firstOrFail();
}

function decisionWorkspaceScaffoldEnable(Course $course, int $quarterNumber, string $code, bool $enabled = true): CourseQuarterDecisionEnabled
{
    $category = decisionWorkspaceScaffoldCategory($course->scenario, $code);

    return CourseQuarterDecisionEnabled::query()->create([
        'course_id' => $course->id,
        'quarter_number' => $quarterNumber,
        'scenario_decision_category_id' => $category->id,
        'enabled' => $enabled,
        'read_only' => false,
    ]);
}

function decisionWorkspaceScaffoldTableCount(string $table): int
{
    return Schema::hasTable($table) ? DB::table($table)->count() : 0;
}

it('renders the read-only decision workspace scaffold', function () {
    $student = decisionWorkspaceScaffoldUser(RoleName::STUDENT);
    $course = decisionWorkspaceScaffoldCourse(['name' => 'Q1 Decision Workspace']);
    $quarter = decisionWorkspaceScaffoldQuarter($course);
    $firm = Firm::factory()->for($course)->create(['firm_number' => 1, 'name' => 'Student Team One']);
    decisionWorkspaceScaffoldEnrollment($student, $course, $firm);
    decisionWorkspaceScaffoldEnable($course, 1, 'forecasting');

    Livewire::actingAs($student)
        ->test(DecisionWorkspace::class, ['course' => $course, 'quarter' => $quarter])
        ->assertSee('Decision Workspace')
        ->assertSee('Q1 Decision Workspace')
        ->assertSee('Quarter 1')
        ->assertSee('Student Team One')
        ->assertSee('Forecasting')
        ->assertSee('Save changes')
        ->assertSee('Submit final');
});

it('derives the firm from the authenticated student enrollment and ignores query parameters', function () {
    $student = decisionWorkspaceScaffoldUser(RoleName::STUDENT);
    $course = decisionWorkspaceScaffoldCourse(['name' => 'Scoped Decision Course']);
    $quarter = decisionWorkspaceScaffoldQuarter($course);
    $ownFirm = Firm::factory()->for($course)->create(['firm_number' => 1, 'name' => 'Own Student Firm']);
    $otherFirm = Firm::factory()->for($course)->create(['firm_number' => 2, 'name' => 'Other Student Firm']);
    decisionWorkspaceScaffoldEnrollment($student, $course, $ownFirm);

    $this->actingAs($student)
        ->get(route('student.courses.quarters.decisions', [$course, $quarter]).'?firm_id='.$otherFirm->id.'&enrollment_id=ignored')
        ->assertOk()
        ->assertSee('Own Student Firm')
        ->assertDontSee('Other Student Firm');
});

it('renders enabled decision categories as tabs in scenario sort order', function () {
    $student = decisionWorkspaceScaffoldUser(RoleName::STUDENT);
    $course = decisionWorkspaceScaffoldCourse();
    $quarter = decisionWorkspaceScaffoldQuarter($course);
    $firm = Firm::factory()->for($course)->create(['firm_number' => 1, 'name' => 'Ordered Firm']);
    decisionWorkspaceScaffoldEnrollment($student, $course, $firm);

    decisionWorkspaceScaffoldEnable($course, 1, 'pricing');
    decisionWorkspaceScaffoldEnable($course, 1, 'sourcing', false);
    decisionWorkspaceScaffoldEnable($course, 1, 'forecasting');

    $html = $this->actingAs($student)
        ->get(route('student.courses.quarters.decisions', [$course, $quarter]))
        ->assertOk()
        ->assertSee('Forecasting')
        ->assertSee('Pricing')
        ->assertDontSee('Sourcing')
        ->getContent();

    expect(strpos($html, 'Forecasting'))->toBeLessThan(strpos($html, 'Pricing'));
});

it('renders a safe empty state when no categories are enabled', function () {
    $student = decisionWorkspaceScaffoldUser(RoleName::STUDENT);
    $course = decisionWorkspaceScaffoldCourse();
    $quarter = decisionWorkspaceScaffoldQuarter($course);
    $firm = Firm::factory()->for($course)->create(['firm_number' => 1, 'name' => 'No Category Firm']);
    decisionWorkspaceScaffoldEnrollment($student, $course, $firm);

    Livewire::actingAs($student)
        ->test(DecisionWorkspace::class, ['course' => $course, 'quarter' => $quarter])
        ->assertSee('No decision categories are enabled for this quarter yet.')
        ->assertDontSee('Forecasting')
        ->assertDontSee('Pricing');
});

it('does not create decision engine result or statement records when viewed', function () {
    $student = decisionWorkspaceScaffoldUser(RoleName::STUDENT);
    $course = decisionWorkspaceScaffoldCourse();
    $quarter = decisionWorkspaceScaffoldQuarter($course);
    $firm = Firm::factory()->for($course)->create(['firm_number' => 1, 'name' => 'Side Effect Firm']);
    decisionWorkspaceScaffoldEnrollment($student, $course, $firm);
    decisionWorkspaceScaffoldEnable($course, 1, 'forecasting');

    expect(FirmQuarterDecision::query()->count())->toBe(0);

    Livewire::actingAs($student)
        ->test(DecisionWorkspace::class, ['course' => $course, 'quarter' => $quarter])
        ->assertSee('Forecasting');

    expect(FirmQuarterDecision::query()->count())->toBe(0)
        ->and(decisionWorkspaceScaffoldTableCount('engine_results'))->toBe(0)
        ->and(decisionWorkspaceScaffoldTableCount('statements'))->toBe(0)
        ->and(decisionWorkspaceScaffoldTableCount('certifications'))->toBe(0);
});


