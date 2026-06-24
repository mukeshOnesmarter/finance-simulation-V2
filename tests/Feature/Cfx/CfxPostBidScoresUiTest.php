<?php

use App\Enums\CourseState;
use App\Enums\ProductCode;
use App\Enums\RoleName;
use App\Enums\ScenarioCode;
use App\Livewire\Faculty\Courses\Cfx\PostBidScores;
use App\Models\Course;
use App\Models\CourseFaculty;
use App\Models\CourseQuarter;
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

function cfxPostBidScoresFaculty(): User
{
    $faculty = User::factory()->create(['name' => 'Post-Bid Scores Faculty']);
    $faculty->assignRole(RoleName::FACULTY->value);

    return $faculty;
}

function cfxPostBidScoresStudent(): User
{
    $student = User::factory()->create();
    $student->assignRole(RoleName::STUDENT->value);

    return $student;
}

function cfxPostBidScoresScenario(): Scenario
{
    return Scenario::query()
        ->where('code', CfxManufacturingScenarioSeeder::SCENARIO_CODE)
        ->firstOrFail();
}

function cfxPostBidScoresCfScenario(): Scenario
{
    $product = Product::where('code', ProductCode::CF->value)->firstOrFail();

    return Scenario::query()
        ->where('product_id', $product->id)
        ->where('code', ScenarioCode::MANUFACTURING->value)
        ->firstOrFail();
}

function cfxPostBidScoresCourse(?Scenario $scenario = null): Course
{
    return Course::factory()->forScenario($scenario ?? cfxPostBidScoresScenario())->create([
        'name' => 'CFX Post-Bid Scores Course',
        'state' => CourseState::ACTIVE,
        'num_quarters' => 13,
    ]);
}

function cfxPostBidScoresAssignFaculty(Course $course, User $faculty): void
{
    $course->forceFill(['primary_faculty_user_id' => $faculty->id])->save();

    CourseFaculty::query()->create([
        'course_id' => $course->id,
        'user_id' => $faculty->id,
        'role' => 'primary',
        'added_at' => now(),
    ]);
}

function cfxPostBidScoresQuarter(Course $course, int $quarterNumber = 11): CourseQuarter
{
    return CourseQuarter::factory()->for($course)->create([
        'quarter_number' => $quarterNumber,
    ]);
}

function cfxPostBidScoresFirm(Course $course, int $firmNumber, string $name): Firm
{
    return Firm::factory()->for($course)->create([
        'firm_number' => $firmNumber,
        'name' => $name,
    ]);
}

function cfxPostBidScoresPayload(array $overrides = []): array
{
    return array_merge([
        'current_ratio' => 2.0,
        'debt_to_equity' => 0.5,
        'interest_coverage' => 10.0,
        'operating_margin' => 0.20,
        'net_margin' => 0.20,
        'revenue_growth' => 0.20,
        'roa' => 0.20,
        'net_revenue' => 50000000.0,
        'operating_income' => 10000000.0,
        'net_income' => 10000000.0,
        'bs_cash' => 10000000.0,
    ], $overrides);
}

function cfxPostBidScoresEngineResult(CourseQuarter $quarter, Firm $firm, array $payload = []): EngineResult
{
    return EngineResult::factory()
        ->forCourseQuarter($quarter)
        ->forFirm($firm)
        ->create([
            'results' => cfxPostBidScoresPayload($payload),
        ]);
}

function cfxPostBidScoresScore(Course $course, CourseQuarter $quarter, Firm $firm, ?float $operational = 80.0, ?float $capital = 70.0, ?float $composite = 76.0): CfxPostBidScore
{
    return CfxPostBidScore::query()->create([
        'course_id' => $course->id,
        'course_quarter_id' => $quarter->id,
        'firm_id' => $firm->id,
        'operational_score' => $operational,
        'capital_structure_score' => $capital,
        'composite_score' => $composite,
        'current_ratio_score' => 90.0,
        'debt_to_equity_score' => 75.0,
        'interest_coverage_score' => 65.0,
        'operating_margin_score' => 85.0,
        'cash_coverage_score' => 55.0,
        'score_inputs' => [
            'operational_components' => [
                'net_margin_score' => 70.0,
                'revenue_growth_score' => 60.0,
                'current_ratio_score' => 50.0,
                'cash_stability_score' => 40.0,
            ],
            'components' => [
                'current_ratio_score' => 90.0,
                'debt_to_equity_score' => 75.0,
                'interest_coverage_score' => 65.0,
                'cash_coverage_score' => 55.0,
            ],
        ],
        'computed_at' => now(),
    ]);
}

function cfxPostBidScoresFixture(bool $withQuarter = true, bool $withFirms = true, ?Scenario $scenario = null): array
{
    $faculty = cfxPostBidScoresFaculty();
    $course = cfxPostBidScoresCourse($scenario);
    cfxPostBidScoresAssignFaculty($course, $faculty);
    $quarter = $withQuarter ? cfxPostBidScoresQuarter($course) : null;
    $firmA = $withFirms ? cfxPostBidScoresFirm($course, 1, 'Atlas Components') : null;
    $firmB = $withFirms ? cfxPostBidScoresFirm($course, 2, 'Beacon Systems') : null;

    return [$faculty, $course, $quarter, $firmA, $firmB];
}

it('shows safe unavailable state for non CFX courses', function () {
    [$faculty, $course] = cfxPostBidScoresFixture(scenario: cfxPostBidScoresCfScenario());

    Livewire::actingAs($faculty)
        ->test(PostBidScores::class, ['course' => $course])
        ->assertOk()
        ->assertSee('CFX Post-Bid scoring review is available only for CFX courses.');
});

it('shows safe empty state when a CFX course has no Post-Bid quarter', function () {
    [$faculty, $course] = cfxPostBidScoresFixture(withQuarter: false);

    Livewire::actingAs($faculty)
        ->test(PostBidScores::class, ['course' => $course])
        ->assertOk()
        ->assertSee('No Post-Bid quarters are available.');
});

it('shows empty score state when no Post-Bid scores exist', function () {
    [$faculty, $course] = cfxPostBidScoresFixture();

    Livewire::actingAs($faculty)
        ->test(PostBidScores::class, ['course' => $course])
        ->assertOk()
        ->assertSee('No Post-Bid scores have been calculated yet.');
});

it('serves the faculty Post-Bid scores route for assigned faculty', function () {
    [$faculty, $course] = cfxPostBidScoresFixture();

    $this->actingAs($faculty)
        ->get(route('faculty.courses.cfx.post-bid-scores', $course))
        ->assertOk()
        ->assertSee('Post-Bid Scores');
});

it('recalculate action creates Post-Bid score rows', function () {
    [$faculty, $course, $quarter, $firmA, $firmB] = cfxPostBidScoresFixture();
    cfxPostBidScoresEngineResult($quarter, $firmA);
    cfxPostBidScoresEngineResult($quarter, $firmB, ['operating_margin' => 0.10]);

    Livewire::actingAs($faculty)
        ->test(PostBidScores::class, ['course' => $course])
        ->call('recalculateScores')
        ->assertHasNoErrors()
        ->assertSee('Scores recalculated')
        ->assertSee('Atlas Components')
        ->assertSee('Beacon Systems');

    expect(CfxPostBidScore::query()->where('course_id', $course->id)->count())->toBe(2);
});

it('lists firms and shows top-level scores', function () {
    [$faculty, $course, $quarter, $firmA] = cfxPostBidScoresFixture();
    cfxPostBidScoresScore($course, $quarter, $firmA, 88.0, 77.0, 83.6);

    Livewire::actingAs($faculty)
        ->test(PostBidScores::class, ['course' => $course])
        ->assertSee('Atlas Components')
        ->assertSee('88.00')
        ->assertSee('77.00')
        ->assertSee('83.60');
});

it('sorts by composite score descending and displays rank order', function () {
    [$faculty, $course, $quarter, $firmA, $firmB] = cfxPostBidScoresFixture();
    cfxPostBidScoresScore($course, $quarter, $firmA, 60.0, 60.0, 60.0);
    cfxPostBidScoresScore($course, $quarter, $firmB, 90.0, 90.0, 90.0);

    Livewire::actingAs($faculty)
        ->test(PostBidScores::class, ['course' => $course])
        ->assertSeeInOrder(['#1', 'Beacon Systems', '90.00', '#2', 'Atlas Components', '60.00']);
});

it('shows operational component scores where available', function () {
    [$faculty, $course, $quarter, $firmA] = cfxPostBidScoresFixture();
    cfxPostBidScoresScore($course, $quarter, $firmA);

    Livewire::actingAs($faculty)
        ->test(PostBidScores::class, ['course' => $course])
        ->assertSee('Net margin 70.00')
        ->assertSee('Revenue growth 60.00')
        ->assertSee('Current ratio 50.00')
        ->assertSee('Cash stability 40.00');
});

it('shows capital structure component scores where available', function () {
    [$faculty, $course, $quarter, $firmA] = cfxPostBidScoresFixture();
    cfxPostBidScoresScore($course, $quarter, $firmA);

    Livewire::actingAs($faculty)
        ->test(PostBidScores::class, ['course' => $course])
        ->assertSee('Current ratio 90.00')
        ->assertSee('Debt-to-equity 75.00')
        ->assertSee('Interest coverage 65.00')
        ->assertSee('Cash coverage 55.00');
});

it('shows safe missing indicators for missing score values', function () {
    [$faculty, $course, $quarter, $firmA, $firmB] = cfxPostBidScoresFixture();
    cfxPostBidScoresScore($course, $quarter, $firmA, null, null, null);

    Livewire::actingAs($faculty)
        ->test(PostBidScores::class, ['course' => $course])
        ->assertSee('Atlas Components')
        ->assertSee('Beacon Systems')
        ->assertSee('Not scored');
});

it('blocks student access to faculty Post-Bid scores route', function () {
    $student = cfxPostBidScoresStudent();
    [, $course, , $firmA] = cfxPostBidScoresFixture();
    Enrollment::factory()->forCourse($course)->create([
        'user_id' => $student->id,
        'assigned_to_firm_id' => $firmA->id,
    ]);

    $this->actingAs($student)
        ->get(route('faculty.courses.cfx.post-bid-scores', $course))
        ->assertForbidden();
});

it('does not add student publication route or content', function () {
    [$faculty, $course, $quarter, $firmA] = cfxPostBidScoresFixture();
    cfxPostBidScoresScore($course, $quarter, $firmA);

    expect(Route::has('student.cfx.post-bid-scores'))->toBeFalse();

    Livewire::actingAs($faculty)
        ->test(PostBidScores::class, ['course' => $course])
        ->assertDontSee('Publish Scores')
        ->assertDontSee('Final CFX Score')
        ->assertDontSee('score_inputs')
        ->assertDontSee('raw JSON');
});
