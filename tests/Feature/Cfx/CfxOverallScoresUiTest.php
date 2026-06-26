<?php

use App\Enums\CourseState;
use App\Enums\ProductCode;
use App\Enums\RoleName;
use App\Enums\ScenarioCode;
use App\Livewire\Faculty\Courses\Cfx\OverallScores;
use App\Models\AcquisitionBid;
use App\Models\BidScore;
use App\Models\Course;
use App\Models\CourseFaculty;
use App\Models\CourseQuarter;
use App\Models\CfxOverallScore;
use App\Models\CfxPostBidScore;
use App\Models\EngineResult;
use App\Models\Enrollment;
use App\Models\Firm;
use App\Models\Product;
use App\Models\Scenario;
use App\Models\User;
use Database\Seeders\CfManufacturingScenarioSeeder;
use Database\Seeders\CfxManufacturingScenarioSeeder;
use Database\Seeders\ProductScenarioSeeder;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Support\Facades\Route;
use Livewire\Livewire;

beforeEach(function () {
    $this->seed(RolePermissionSeeder::class);
    $this->seed(ProductScenarioSeeder::class);
    $this->seed(CfManufacturingScenarioSeeder::class);
    $this->seed(CfxManufacturingScenarioSeeder::class);
});

function cfxOverallScoresFaculty(): User
{
    $faculty = User::factory()->create(['name' => 'Overall Scores Faculty']);
    $faculty->assignRole(RoleName::FACULTY->value);

    return $faculty;
}

function cfxOverallScoresStudent(): User
{
    $student = User::factory()->create();
    $student->assignRole(RoleName::STUDENT->value);

    return $student;
}

function cfxOverallScoresScenario(): Scenario
{
    return Scenario::query()
        ->where('code', CfxManufacturingScenarioSeeder::SCENARIO_CODE)
        ->firstOrFail();
}

function cfxOverallScoresCfScenario(): Scenario
{
    $product = Product::where('code', ProductCode::CF->value)->firstOrFail();

    return Scenario::query()
        ->where('product_id', $product->id)
        ->where('code', ScenarioCode::MANUFACTURING->value)
        ->firstOrFail();
}

function cfxOverallScoresCourse(?Scenario $scenario = null): Course
{
    return Course::factory()->forScenario($scenario ?? cfxOverallScoresScenario())->create([
        'name' => 'CFX Overall Scores Course',
        'state' => CourseState::ACTIVE,
        'num_quarters' => 13,
    ]);
}

function cfxOverallScoresAssignFaculty(Course $course, User $faculty): void
{
    $course->forceFill(['primary_faculty_user_id' => $faculty->id])->save();

    CourseFaculty::query()->create([
        'course_id' => $course->id,
        'user_id' => $faculty->id,
        'role' => 'primary',
        'added_at' => now(),
    ]);
}

function cfxOverallScoresQuarter(Course $course, int $quarterNumber): CourseQuarter
{
    $existing = CourseQuarter::query()
        ->where('course_id', $course->id)
        ->where('quarter_number', $quarterNumber)
        ->first();

    if ($existing !== null) {
        return $existing;
    }

    return CourseQuarter::factory()->for($course)->create([
        'quarter_number' => $quarterNumber,
    ]);
}

function cfxOverallScoresFirm(Course $course, int $firmNumber, string $name): Firm
{
    return Firm::factory()->for($course)->create([
        'firm_number' => $firmNumber,
        'name' => $name,
    ]);
}

function cfxOverallScoresEngineResult(CourseQuarter $quarter, Firm $firm, float $score): EngineResult
{
    return EngineResult::factory()
        ->forCourseQuarter($quarter)
        ->forFirm($firm)
        ->create([
            'results' => ['total_score' => $score],
        ]);
}

function cfxOverallScoresBid(Course $course, Firm $bidder, Firm $target, float $composite): AcquisitionBid
{
    $bid = AcquisitionBid::query()->create([
        'course_id' => $course->id,
        'bidding_firm_id' => $bidder->id,
        'target_firm_id' => $target->id,
        'bid_amount' => 1000.0,
        'financing_method' => 'debt',
        'reasoning_weakness_signals' => 'Weakness Signals response.',
        'reasoning_hidden_value' => 'Hidden Value response.',
        'reasoning_accounting_elections' => 'Accounting Elections response.',
        'reasoning_valuation_method' => 'Valuation Method response.',
        'submitted_at' => now(),
    ]);

    BidScore::query()->create([
        'bid_id' => $bid->id,
        'proximity_score' => 80.0,
        'reasoning_quality_score' => 70.0,
        'composite_score' => $composite,
        'proximity_weight' => 0.4,
        'reasoning_weight' => 0.6,
    ]);

    return $bid;
}

function cfxOverallScoresPostBidScore(Course $course, CourseQuarter $quarter, Firm $firm, float $composite): CfxPostBidScore
{
    return CfxPostBidScore::query()->create([
        'course_id' => $course->id,
        'course_quarter_id' => $quarter->id,
        'firm_id' => $firm->id,
        'operational_score' => 90.0,
        'capital_structure_score' => 80.0,
        'composite_score' => $composite,
        'score_inputs' => [],
        'computed_at' => now(),
    ]);
}

function cfxOverallScoresScore(Course $course, Firm $firm, ?float $build = 80.0, ?float $adversarial = 70.0, ?float $postBid = 90.0, ?float $overall = 79.0): CfxOverallScore
{
    return CfxOverallScore::query()->create([
        'course_id' => $course->id,
        'firm_id' => $firm->id,
        'build_score' => $build,
        'adversarial_score' => $adversarial,
        'post_bid_score' => $postBid,
        'overall_score' => $overall,
        'build_weight' => 0.3,
        'adversarial_weight' => 0.4,
        'post_bid_weight' => 0.3,
        'score_inputs' => [
            'missing_build_score' => $build === null,
            'missing_adversarial_score' => $adversarial === null,
            'missing_post_bid_score' => $postBid === null,
        ],
        'computed_at' => now(),
    ]);
}

function cfxOverallScoresFixture(bool $withFirms = true, ?Scenario $scenario = null): array
{
    $faculty = cfxOverallScoresFaculty();
    $course = cfxOverallScoresCourse($scenario);
    cfxOverallScoresAssignFaculty($course, $faculty);
    $firmA = $withFirms ? cfxOverallScoresFirm($course, 1, 'Atlas Components') : null;
    $firmB = $withFirms ? cfxOverallScoresFirm($course, 2, 'Beacon Systems') : null;

    return [$faculty, $course, $firmA, $firmB];
}

function cfxOverallScoresSeedSourceScores(Course $course, Firm $firm, Firm $target, float $build = 80.0, float $adversarial = 70.0, float $postBid = 90.0): void
{
    cfxOverallScoresEngineResult(cfxOverallScoresQuarter($course, 1), $firm, $build);
    cfxOverallScoresBid($course, $firm, $target, $adversarial);
    cfxOverallScoresPostBidScore($course, cfxOverallScoresQuarter($course, 11), $firm, $postBid);
}

it('shows safe unavailable state for non CFX courses', function () {
    [$faculty, $course] = cfxOverallScoresFixture(scenario: cfxOverallScoresCfScenario());

    Livewire::actingAs($faculty)
        ->test(OverallScores::class, ['course' => $course])
        ->assertOk()
        ->assertSee('Overall CFX score review is available only for CFX courses.');
});

it('shows safe empty state when a CFX course has no firms', function () {
    [$faculty, $course] = cfxOverallScoresFixture(withFirms: false);

    Livewire::actingAs($faculty)
        ->test(OverallScores::class, ['course' => $course])
        ->assertOk()
        ->assertSee('No firms are available for this course.');
});

it('shows empty score state when firms exist but no scores exist', function () {
    [$faculty, $course] = cfxOverallScoresFixture();

    Livewire::actingAs($faculty)
        ->test(OverallScores::class, ['course' => $course])
        ->assertOk()
        ->assertSee('No overall CFX scores have been calculated yet.');
});

it('serves the faculty overall scores route for assigned faculty', function () {
    [$faculty, $course] = cfxOverallScoresFixture();

    $this->actingAs($faculty)
        ->get(route('faculty.courses.cfx.overall-scores', $course))
        ->assertOk()
        ->assertSee('Overall CFX Scores');
});

it('recalculate action creates overall score rows', function () {
    [$faculty, $course, $firmA, $firmB] = cfxOverallScoresFixture();
    cfxOverallScoresSeedSourceScores($course, $firmA, $firmB);
    cfxOverallScoresSeedSourceScores($course, $firmB, $firmA, 90.0, 80.0, 70.0);

    Livewire::actingAs($faculty)
        ->test(OverallScores::class, ['course' => $course])
        ->call('recalculateScores')
        ->assertHasNoErrors()
        ->assertSee('Overall scores recalculated')
        ->assertSee('Atlas Components')
        ->assertSee('Beacon Systems');

    expect(CfxOverallScore::query()->where('course_id', $course->id)->count())->toBe(2);
});

it('lists firms and shows component and overall scores', function () {
    [$faculty, $course, $firmA] = cfxOverallScoresFixture();
    cfxOverallScoresScore($course, $firmA, 88.0, 77.0, 66.0, 77.0);

    Livewire::actingAs($faculty)
        ->test(OverallScores::class, ['course' => $course])
        ->assertSee('Atlas Components')
        ->assertSee('88.00')
        ->assertSee('77.00')
        ->assertSee('66.00');
});

it('shows Pending instead of overall score when Build component is missing', function () {
    [$faculty, $course, $firmA] = cfxOverallScoresFixture();
    cfxOverallScoresScore($course, $firmA, null, 77.0, 66.0, 12.34);

    Livewire::actingAs($faculty)
        ->test(OverallScores::class, ['course' => $course])
        ->assertSee('Pending')
        ->assertDontSee('12.34');
});

it('shows Pending instead of overall score when Adversarial component is missing', function () {
    [$faculty, $course, $firmA] = cfxOverallScoresFixture();
    cfxOverallScoresScore($course, $firmA, 88.0, null, 66.0, 12.34);

    Livewire::actingAs($faculty)
        ->test(OverallScores::class, ['course' => $course])
        ->assertSee('Pending')
        ->assertDontSee('12.34');
});

it('shows Pending instead of overall score when Post-Bid component is missing', function () {
    [$faculty, $course, $firmA] = cfxOverallScoresFixture();
    cfxOverallScoresScore($course, $firmA, 88.0, 77.0, null, 12.34);

    Livewire::actingAs($faculty)
        ->test(OverallScores::class, ['course' => $course])
        ->assertSee('Pending')
        ->assertDontSee('12.34');
});

it('shows numeric overall score only when all components are present', function () {
    [$faculty, $course, $firmA] = cfxOverallScoresFixture();
    cfxOverallScoresScore($course, $firmA, 88.0, 77.0, 66.0, 77.0);

    Livewire::actingAs($faculty)
        ->test(OverallScores::class, ['course' => $course])
        ->assertSee('77.00')
        ->assertDontSee('Pending');
});

it('does not calculate overall scores while rendering the review page', function () {
    [$faculty, $course, $firmA, $firmB] = cfxOverallScoresFixture();
    cfxOverallScoresSeedSourceScores($course, $firmA, $firmB);

    Livewire::actingAs($faculty)
        ->test(OverallScores::class, ['course' => $course])
        ->assertSee('No overall CFX scores have been calculated yet.');

    expect(CfxOverallScore::query()->where('course_id', $course->id)->count())->toBe(0);
});

it('shows overall weights used', function () {
    [$faculty, $course, $firmA] = cfxOverallScoresFixture();
    cfxOverallScoresScore($course, $firmA);

    Livewire::actingAs($faculty)
        ->test(OverallScores::class, ['course' => $course])
        ->assertSee('Build 30%')
        ->assertSee('Adversarial 40%')
        ->assertSee('Post-Bid 30%');
});

it('sorts by overall score descending and displays rank order', function () {
    [$faculty, $course, $firmA, $firmB] = cfxOverallScoresFixture();
    cfxOverallScoresScore($course, $firmA, overall: 60.0);
    cfxOverallScoresScore($course, $firmB, overall: 90.0);

    Livewire::actingAs($faculty)
        ->test(OverallScores::class, ['course' => $course])
        ->assertSeeInOrder(['#1', 'Beacon Systems', '90.00', '#2', 'Atlas Components', '60.00']);
});

it('shows safe missing indicators for missing score values', function () {
    [$faculty, $course, $firmA, $firmB] = cfxOverallScoresFixture();
    cfxOverallScoresScore($course, $firmA, null, null, null, null);

    Livewire::actingAs($faculty)
        ->test(OverallScores::class, ['course' => $course])
        ->assertSee('Atlas Components')
        ->assertSee('Beacon Systems')
        ->assertSee('Not scored')
        ->assertSee('Build missing')
        ->assertSee('Adversarial missing')
        ->assertSee('Post-Bid missing')
        ->assertSee('Overall score not calculated');
});

it('blocks student access to faculty overall scores route', function () {
    $student = cfxOverallScoresStudent();
    [, $course, $firmA] = cfxOverallScoresFixture();
    Enrollment::factory()->forCourse($course)->create([
        'user_id' => $student->id,
        'assigned_to_firm_id' => $firmA->id,
    ]);

    $this->actingAs($student)
        ->get(route('faculty.courses.cfx.overall-scores', $course))
        ->assertForbidden();
});

it('keeps faculty-only audit content out of the overall review publication path', function () {
    [$faculty, $course, $firmA] = cfxOverallScoresFixture();
    cfxOverallScoresScore($course, $firmA);

    expect(Route::has('student.cfx.final-results'))->toBeTrue();

    Livewire::actingAs($faculty)
        ->test(OverallScores::class, ['course' => $course])
        ->assertSee('Publish Final Results')
        ->assertDontSee('Certificate')
        ->assertDontSee('Transcript')
        ->assertDontSee('score_inputs')
        ->assertDontSee('raw JSON');
});
