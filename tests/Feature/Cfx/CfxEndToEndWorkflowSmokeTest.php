<?php

use App\Enums\CourseQuarterState;
use App\Enums\CourseState;
use App\Enums\EnrollmentState;
use App\Enums\ProductCode;
use App\Enums\RoleName;
use App\Enums\ScenarioCode;
use App\Livewire\Faculty\Courses\CourseShow;
use App\Livewire\Student\Cfx\FinalResults;
use App\Livewire\Student\Dashboard as StudentDashboard;
use App\Models\AcquisitionBid;
use App\Models\BidScore;
use App\Models\Course;
use App\Models\CourseFaculty;
use App\Models\CourseQuarter;
use App\Models\CfxFinancingImpact;
use App\Models\CfxOverallScore;
use App\Models\CfxPostBidScore;
use App\Models\EngineResult;
use App\Models\Enrollment;
use App\Models\Firm;
use App\Models\IntrinsicValuation;
use App\Models\Product;
use App\Models\Scenario;
use App\Models\User;
use App\Services\Cfx\CfxBidScoringService;
use App\Services\Cfx\CfxBidSubmissionService;
use App\Services\Cfx\CfxDcfValuationService;
use App\Services\Cfx\CfxFinalResultsPublicationService;
use App\Services\Cfx\CfxFinancingImpactService;
use App\Services\Cfx\CfxGroundTruthAdjustmentService;
use App\Services\Cfx\CfxOverallScoringService;
use App\Services\Cfx\CfxPostBidScoringService;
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

function cfxSmokeFaculty(): User
{
    $faculty = User::factory()->create(['name' => 'CFX Smoke Faculty']);
    $faculty->assignRole(RoleName::FACULTY->value);

    return $faculty;
}

function cfxSmokeStudent(): User
{
    $student = User::factory()->create(['name' => 'CFX Smoke Student']);
    $student->assignRole(RoleName::STUDENT->value);

    return $student;
}

function cfxSmokeScenario(): Scenario
{
    return Scenario::query()
        ->where('code', CfxManufacturingScenarioSeeder::SCENARIO_CODE)
        ->firstOrFail();
}

function cfxSmokeCfScenario(): Scenario
{
    $product = Product::where('code', ProductCode::CF->value)->firstOrFail();

    return Scenario::query()
        ->where('product_id', $product->id)
        ->where('code', ScenarioCode::MANUFACTURING->value)
        ->firstOrFail();
}

function cfxSmokeCourse(?Scenario $scenario = null): Course
{
    return Course::factory()->forScenario($scenario ?? cfxSmokeScenario())->create([
        'name' => 'CFX Smoke Course',
        'state' => CourseState::ACTIVE,
        'num_quarters' => 13,
    ]);
}

function cfxSmokeAssignFaculty(Course $course, User $faculty): void
{
    $course->forceFill(['primary_faculty_user_id' => $faculty->id])->save();

    CourseFaculty::query()->create([
        'course_id' => $course->id,
        'user_id' => $faculty->id,
        'role' => 'primary',
        'added_at' => now(),
    ]);
}

function cfxSmokeQuarter(Course $course, int $quarterNumber, CourseQuarterState $state = CourseQuarterState::PENDING): CourseQuarter
{
    return CourseQuarter::factory()->for($course)->create([
        'quarter_number' => $quarterNumber,
        'state' => $state,
        'opened_at' => $state === CourseQuarterState::OPEN ? now() : null,
    ]);
}

function cfxSmokeFirm(Course $course, int $firmNumber, string $name): Firm
{
    return Firm::factory()->for($course)->create([
        'firm_number' => $firmNumber,
        'name' => $name,
    ]);
}

function cfxSmokeEnroll(Course $course, User $student, Firm $firm): Enrollment
{
    return Enrollment::factory()->forCourse($course)->create([
        'user_id' => $student->id,
        'assigned_to_firm_id' => $firm->id,
        'assigned_at' => now(),
        'state' => EnrollmentState::ASSIGNED,
    ]);
}

function cfxSmokePayload(array $overrides = []): array
{
    return array_merge([
        'total_score' => 82.0,
        'cf_net_income' => 3000000.0,
        'cf_depr' => 250000.0,
        'cf_rou' => 0.0,
        'cf_lifo' => 0.0,
        'cf_ar_chg' => 0.0,
        'cf_inv_chg' => 0.0,
        'cf_prepaid_chg' => 0.0,
        'cf_ap_chg' => 0.0,
        'cf_accrued_chg' => 0.0,
        'cf_warranty_chg' => 0.0,
        'cf_def_rev_chg' => 0.0,
        'cf_excise_chg' => 0.0,
        'current_ratio' => 2.0,
        'debt_to_equity' => 0.5,
        'interest_coverage' => 10.0,
        'operating_margin' => 0.20,
        'net_margin' => 0.20,
        'revenue_growth' => 0.12,
        'roa' => 0.18,
        'net_revenue' => 50000000.0,
        'operating_income' => 10000000.0,
        'net_income' => 10000000.0,
        'bs_cash' => 10000000.0,
        'bs_ar' => 5000000.0,
        'bs_inventory' => 4000000.0,
        'bs_prepaid' => 1000000.0,
        'bs_ap' => 3000000.0,
        'bs_wages' => 1000000.0,
        'bs_curr_ltd' => 1000000.0,
        'bs_ltd' => 4000000.0,
        'bs_common' => 10000000.0,
        'bs_retained' => 0.0,
        'bs_curr_ni' => 1000000.0,
        'bs_ppe_gross' => 25000000.0,
        'bs_accum_depr' => 5000000.0,
    ], $overrides);
}

function cfxSmokeEngineResult(CourseQuarter $quarter, Firm $firm, array $payload = []): EngineResult
{
    return EngineResult::factory()
        ->forCourseQuarter($quarter)
        ->forFirm($firm)
        ->create(['results' => cfxSmokePayload($payload)]);
}

function cfxSmokeBidPayload(): array
{
    return [
        'bid_amount' => 10000000.0,
        'financing_method' => 'debt',
        'weakness_signals' => 'Margins and working capital show acquisition pressure.',
        'hidden_value' => 'Channel reach and retained customers suggest value.',
        'accounting_elections' => 'Inventory and depreciation elections affect comparability.',
        'valuation_method_assumptions' => 'DCF cross-check with conservative synergy assumptions.',
    ];
}

function cfxSmokeFixture(?Scenario $scenario = null): array
{
    $faculty = cfxSmokeFaculty();
    $student = cfxSmokeStudent();
    $course = cfxSmokeCourse($scenario);
    cfxSmokeAssignFaculty($course, $faculty);
    $bidder = cfxSmokeFirm($course, 1, 'Atlas Components');
    $target = cfxSmokeFirm($course, 2, 'Beacon Systems');
    cfxSmokeEnroll($course, $student, $bidder);

    return [$faculty, $student, $course, $bidder, $target];
}

it('runs the connected CFX faculty and student workflow through final results publication', function () {
    [$faculty, $student, $course, $bidder, $target] = cfxSmokeFixture();
    $buildQuarter = cfxSmokeQuarter($course, 6, CourseQuarterState::CLOSED);
    $adversarialQuarter = cfxSmokeQuarter($course, 10, CourseQuarterState::OPEN);
    $postBidQuarter = cfxSmokeQuarter($course, 11, CourseQuarterState::OPEN);

    cfxSmokeEngineResult($buildQuarter, $bidder, ['total_score' => 84.0, 'cf_net_income' => 3200000.0]);
    cfxSmokeEngineResult($buildQuarter, $target, ['total_score' => 78.0, 'cf_net_income' => 3000000.0]);

    Livewire::actingAs($student)
        ->test(StudentDashboard::class)
        ->assertSee('Build disclosure pending')
        ->assertDontSee('Rival Statements')
        ->assertDontSee(route('student.cfx.final-results'), false);

    app(CfxTransitionService::class)->triggerBuildDisclosure($course, $faculty);

    Livewire::actingAs($student)
        ->test(StudentDashboard::class)
        ->assertSee('Adversarial access open')
        ->assertSee('Rival Statements')
        ->assertSee('Target Analysis')
        ->assertSee('Bid Submission')
        ->assertDontSee(route('student.cfx.final-results'), false);

    $bid = app(CfxBidSubmissionService::class)->submitBid(
        $course,
        $bidder,
        $target,
        cfxSmokeBidPayload(),
        $student,
    );

    expect($bid)->toBeInstanceOf(AcquisitionBid::class)
        ->and($bid->locked_at)->toBeNull();

    $adversarialQuarter->forceFill(['state' => CourseQuarterState::CLOSED])->save();
    expect(app(CfxBidSubmissionService::class)->shouldLockBidsOnQuarterClose($course, $adversarialQuarter))->toBeTrue();
    expect(app(CfxBidSubmissionService::class)->lockAllBidsForCourse($course, $faculty))->toBe(1);
    expect($bid->refresh()->locked_at)->not->toBeNull();

    $valuations = app(CfxDcfValuationService::class)->computeAllBaselinesForCourse($course->refresh());
    expect($valuations)->toHaveCount(2)
        ->and(IntrinsicValuation::query()->where('course_id', $course->id)->count())->toBe(2);

    $targetValuation = IntrinsicValuation::query()
        ->where('course_id', $course->id)
        ->where('target_firm_id', $target->id)
        ->firstOrFail();

    app(CfxGroundTruthAdjustmentService::class)->applyAdjustment(
        $targetValuation,
        100000.0,
        'Faculty reviewed the DCF baseline and adjusted for durable channel synergies.',
        $faculty,
    );

    $bidScore = app(CfxBidScoringService::class)->scoreBidProximity($bid);
    $bidScore = app(CfxBidScoringService::class)->gradeBidReasoning($bid, [
        'weakness_signals' => 85,
        'hidden_value' => 80,
        'accounting_elections' => 90,
        'valuation_method' => 88,
    ], $faculty);
    $bidScore = app(CfxBidScoringService::class)->scoreBidComposite($bid);

    expect($bidScore)->toBeInstanceOf(BidScore::class)
        ->and($bidScore->proximity_score)->not->toBeNull()
        ->and($bidScore->reasoning_quality_score)->not->toBeNull()
        ->and($bidScore->composite_score)->not->toBeNull();

    $impacts = app(CfxFinancingImpactService::class)->applyAllForCourse($course, $postBidQuarter, $faculty);
    expect($impacts)->toHaveCount(1)
        ->and(CfxFinancingImpact::query()->where('course_id', $course->id)->count())->toBe(1);

    cfxSmokeEngineResult($postBidQuarter, $bidder, ['total_score' => 90.0]);
    cfxSmokeEngineResult($postBidQuarter, $target, ['total_score' => 76.0]);

    $postBidScores = app(CfxPostBidScoringService::class)->scoreAllPostBidCompositesForQuarter($course, $postBidQuarter);
    expect($postBidScores)->toHaveCount(2)
        ->and(CfxPostBidScore::query()->where('course_id', $course->id)->count())->toBe(2);

    $overallScores = app(CfxOverallScoringService::class)->scoreAllFirmsForCourse($course);
    expect($overallScores)->toHaveCount(2)
        ->and(CfxOverallScore::query()->where('course_id', $course->id)->count())->toBe(2);

    Livewire::actingAs($faculty)
        ->test(CourseShow::class, ['course' => $course->refresh()])
        ->assertSee('CFX Faculty Workflow')
        ->assertSee('Ground Truth')
        ->assertSee('Reasoning Grading')
        ->assertSee('Adversarial Rankings')
        ->assertSee('Post-Bid Scores')
        ->assertSee('Overall Scores')
        ->assertSee('Final results not published');

    Livewire::actingAs($student)
        ->test(FinalResults::class)
        ->assertSee('Final CFX results are not yet published.')
        ->assertDontSee('score_inputs')
        ->assertDontSee('source_engine_result_ids');

    app(CfxFinalResultsPublicationService::class)->publish($course->refresh(), $faculty);

    Livewire::actingAs($student)
        ->test(StudentDashboard::class)
        ->assertSee('Final results published')
        ->assertSee('Final Results')
        ->assertSee(route('student.cfx.final-results'), false)
        ->assertDontSee('Ground Truth')
        ->assertDontSee('Reasoning Grading')
        ->assertDontSee('Overall Scores');

    Livewire::actingAs($student)
        ->test(FinalResults::class)
        ->assertSee('Atlas Components Final Result')
        ->assertSee('Rank')
        ->assertSee('Build')
        ->assertSee('Adversarial')
        ->assertSee('Post-Bid')
        ->assertSee('Overall score')
        ->assertDontSee('Beacon Systems')
        ->assertDontSee('score_inputs')
        ->assertDontSee('source_engine_result_ids');
});

it('keeps non CFX workflow panels hidden during closeout audit', function () {
    [$faculty, $student, $course] = cfxSmokeFixture(cfxSmokeCfScenario());

    Livewire::actingAs($faculty)
        ->test(CourseShow::class, ['course' => $course])
        ->assertDontSee('CFX Faculty Workflow')
        ->assertDontSee('Ground Truth')
        ->assertDontSee('Overall Scores');

    Livewire::actingAs($student)
        ->test(StudentDashboard::class)
        ->assertDontSee('CFX Student Workflow')
        ->assertDontSee('Rival Statements')
        ->assertDontSee('Final Results');
});
