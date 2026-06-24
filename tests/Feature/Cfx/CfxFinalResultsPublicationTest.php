<?php

use App\Enums\CourseState;
use App\Enums\EnrollmentState;
use App\Enums\ProductCode;
use App\Enums\RoleName;
use App\Enums\ScenarioCode;
use App\Livewire\Faculty\Courses\Cfx\OverallScores;
use App\Livewire\Student\Cfx\FinalResults;
use App\Models\Course;
use App\Models\CourseFaculty;
use App\Models\CfxOverallScore;
use App\Models\Enrollment;
use App\Models\Firm;
use App\Models\Product;
use App\Models\Scenario;
use App\Models\User;
use App\Services\Cfx\CfxFinalResultsPublicationService;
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

function cfxFinalResultsFaculty(): User
{
    $faculty = User::factory()->create(['name' => 'Final Results Faculty']);
    $faculty->assignRole(RoleName::FACULTY->value);

    return $faculty;
}

function cfxFinalResultsStudent(string $name = 'Final Results Student'): User
{
    $student = User::factory()->create(['name' => $name]);
    $student->assignRole(RoleName::STUDENT->value);

    return $student;
}

function cfxFinalResultsScenario(): Scenario
{
    return Scenario::query()
        ->where('code', CfxManufacturingScenarioSeeder::SCENARIO_CODE)
        ->firstOrFail();
}

function cfxFinalResultsCfScenario(): Scenario
{
    $product = Product::where('code', ProductCode::CF->value)->firstOrFail();

    return Scenario::query()
        ->where('product_id', $product->id)
        ->where('code', ScenarioCode::MANUFACTURING->value)
        ->firstOrFail();
}

function cfxFinalResultsCourse(?Scenario $scenario = null): Course
{
    return Course::factory()->forScenario($scenario ?? cfxFinalResultsScenario())->create([
        'name' => 'CFX Final Results Course',
        'state' => CourseState::ACTIVE,
        'num_quarters' => 13,
    ]);
}

function cfxFinalResultsAssignFaculty(Course $course, User $faculty): void
{
    $course->forceFill(['primary_faculty_user_id' => $faculty->id])->save();

    CourseFaculty::query()->create([
        'course_id' => $course->id,
        'user_id' => $faculty->id,
        'role' => 'primary',
        'added_at' => now(),
    ]);
}

function cfxFinalResultsFirm(Course $course, int $firmNumber, string $name): Firm
{
    return Firm::factory()->for($course)->create([
        'firm_number' => $firmNumber,
        'name' => $name,
    ]);
}

function cfxFinalResultsEnroll(Course $course, User $student, Firm $firm): Enrollment
{
    return Enrollment::factory()->forCourse($course)->create([
        'user_id' => $student->id,
        'assigned_to_firm_id' => $firm->id,
        'assigned_at' => now(),
        'state' => EnrollmentState::ASSIGNED,
    ]);
}

function cfxFinalResultsScore(Course $course, Firm $firm, float $overall = 88.0): CfxOverallScore
{
    return CfxOverallScore::query()->create([
        'course_id' => $course->id,
        'firm_id' => $firm->id,
        'build_score' => 81.0,
        'adversarial_score' => 82.0,
        'post_bid_score' => 83.0,
        'overall_score' => $overall,
        'build_weight' => 0.3,
        'adversarial_weight' => 0.4,
        'post_bid_weight' => 0.3,
        'score_inputs' => [
            'faculty_only_audit_marker' => 'raw audit payload',
            'source_engine_result_ids' => ['hidden-id'],
        ],
        'computed_at' => now(),
    ]);
}

function cfxFinalResultsFixture(?Scenario $scenario = null): array
{
    $faculty = cfxFinalResultsFaculty();
    $student = cfxFinalResultsStudent();
    $course = cfxFinalResultsCourse($scenario);
    cfxFinalResultsAssignFaculty($course, $faculty);
    $firmA = cfxFinalResultsFirm($course, 1, 'Atlas Components');
    $firmB = cfxFinalResultsFirm($course, 2, 'Beacon Systems');
    cfxFinalResultsEnroll($course, $student, $firmA);

    return [$faculty, $student, $course, $firmA, $firmB];
}

it('blocks non CFX course publication', function () {
    [, , $course, $firmA] = cfxFinalResultsFixture(cfxFinalResultsCfScenario());
    cfxFinalResultsScore($course, $firmA);

    app(CfxFinalResultsPublicationService::class)->publish($course);
})->throws(DomainException::class, 'Final CFX results publication is available only for CFX courses.');

it('blocks publication when no overall scores exist', function () {
    [, , $course] = cfxFinalResultsFixture();

    app(CfxFinalResultsPublicationService::class)->publish($course);
})->throws(DomainException::class, 'Overall CFX scores must be calculated before final results can be published.');

it('faculty can publish final results when scores exist', function () {
    [$faculty, , $course, $firmA] = cfxFinalResultsFixture();
    cfxFinalResultsScore($course, $firmA);

    Livewire::actingAs($faculty)
        ->test(OverallScores::class, ['course' => $course])
        ->call('publishFinalResults')
        ->assertSee('Final CFX results published to students.')
        ->assertSee('Published');

    expect(app(CfxFinalResultsPublicationService::class)->isPublished($course->refresh()))->toBeTrue();
});

it('faculty can unpublish final results', function () {
    [$faculty, , $course, $firmA] = cfxFinalResultsFixture();
    cfxFinalResultsScore($course, $firmA);
    app(CfxFinalResultsPublicationService::class)->publish($course, $faculty);

    Livewire::actingAs($faculty)
        ->test(OverallScores::class, ['course' => $course->refresh()])
        ->call('unpublishFinalResults')
        ->assertSee('Final CFX results unpublished.')
        ->assertSee('Unpublished');

    expect(app(CfxFinalResultsPublicationService::class)->isPublished($course->refresh()))->toBeFalse();
});

it('persists publication state in course industry config', function () {
    [$faculty, , $course, $firmA] = cfxFinalResultsFixture();
    cfxFinalResultsScore($course, $firmA);

    app(CfxFinalResultsPublicationService::class)->publish($course, $faculty);

    $state = $course->refresh()->industry_config['cfx_state'];
    expect($state['final_results_published'])->toBeTrue()
        ->and($state['final_results_published_at'])->toBeString()
        ->and($state['final_results_published_by_user_id'])->toBe($faculty->id);

    app(CfxFinalResultsPublicationService::class)->unpublish($course, $faculty);

    $state = $course->refresh()->industry_config['cfx_state'];
    expect($state['final_results_published'])->toBeFalse()
        ->and($state['final_results_unpublished_at'])->toBeString()
        ->and($state['final_results_unpublished_by_user_id'])->toBe($faculty->id);
});

it('student cannot see final results before publication', function () {
    [, $student, $course, $firmA] = cfxFinalResultsFixture();
    cfxFinalResultsScore($course, $firmA);

    Livewire::actingAs($student)
        ->test(FinalResults::class)
        ->assertOk()
        ->assertSee('Final CFX results are not yet published.')
        ->assertDontSee('88.00');
});

it('student can see own final results after publication', function () {
    [$faculty, $student, $course, $firmA, $firmB] = cfxFinalResultsFixture();
    cfxFinalResultsScore($course, $firmA, 88.0);
    cfxFinalResultsScore($course, $firmB, 92.0);
    app(CfxFinalResultsPublicationService::class)->publish($course, $faculty);

    Livewire::actingAs($student)
        ->test(FinalResults::class)
        ->assertSee('Atlas Components Final Result')
        ->assertSee('#2')
        ->assertSee('81.00')
        ->assertSee('82.00')
        ->assertSee('83.00')
        ->assertSee('88.00')
        ->assertSee('Weight 30%')
        ->assertSee('Weight 40%')
        ->assertDontSee('Beacon Systems');
});

it('student route serves final results after publication', function () {
    [$faculty, $student, $course, $firmA] = cfxFinalResultsFixture();
    cfxFinalResultsScore($course, $firmA);
    app(CfxFinalResultsPublicationService::class)->publish($course, $faculty);

    $this->actingAs($student)
        ->get(route('student.cfx.final-results'))
        ->assertOk()
        ->assertSee('Final CFX Results')
        ->assertSee('Atlas Components');
});

it('student sees safe unavailable state for non CFX course', function () {
    [, $student] = cfxFinalResultsFixture(cfxFinalResultsCfScenario());

    Livewire::actingAs($student)
        ->test(FinalResults::class)
        ->assertOk()
        ->assertSee('Final CFX results are unavailable for this course.');
});

it('student does not see raw score inputs JSON or faculty audit data', function () {
    [$faculty, $student, $course, $firmA] = cfxFinalResultsFixture();
    cfxFinalResultsScore($course, $firmA);
    app(CfxFinalResultsPublicationService::class)->publish($course, $faculty);

    Livewire::actingAs($student)
        ->test(FinalResults::class)
        ->assertDontSee('score_inputs')
        ->assertDontSee('faculty_only_audit_marker')
        ->assertDontSee('raw audit payload')
        ->assertDontSee('source_engine_result_ids')
        ->assertDontSee('hidden-id');
});

it('student cannot access faculty publication controls', function () {
    [$faculty, $student, $course, $firmA] = cfxFinalResultsFixture();
    cfxFinalResultsScore($course, $firmA);
    app(CfxFinalResultsPublicationService::class)->publish($course, $faculty);

    $this->actingAs($student)
        ->get(route('faculty.courses.cfx.overall-scores', $course))
        ->assertForbidden();

    Livewire::actingAs($student)
        ->test(FinalResults::class)
        ->assertDontSee('Publish Final Results')
        ->assertDontSee('Unpublish Final Results')
        ->assertDontSee('Recalculate Overall Scores');
});
