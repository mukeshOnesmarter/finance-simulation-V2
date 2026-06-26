<?php

use App\Enums\CourseQuarterState;
use App\Enums\CourseState;
use App\Enums\EnrollmentState;
use App\Enums\RoleName;
use App\Livewire\Faculty\Courses\Cfx\AdversarialRankings;
use App\Livewire\Faculty\Courses\QuarterManagement;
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
use App\Models\FirmQuarterDecision;
use App\Models\IntrinsicValuation;
use App\Models\Scenario;
use App\Models\User;
use App\Services\Cfx\CfxBidSubmissionService;
use App\Services\Cfx\CfxFinalResultsPublicationService;
use App\Services\Cfx\CfxTransitionService;
use App\Services\Engines\CorporateFinance\ManufacturingCFEngine;
use Database\Seeders\CfManufacturingScenarioSeeder;
use Database\Seeders\CfxManufacturingScenarioSeeder;
use Database\Seeders\ProductScenarioSeeder;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Support\Collection;
use Livewire\Livewire;

function cfxAutoEnginePayload(array $overrides = []): array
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
        'revenue_growth' => 0.10,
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

beforeEach(function () {
    $this->seed(RolePermissionSeeder::class);
    $this->seed(ProductScenarioSeeder::class);
    $this->seed(CfManufacturingScenarioSeeder::class);
    $this->seed(CfxManufacturingScenarioSeeder::class);

    app()->instance(ManufacturingCFEngine::class, new class extends ManufacturingCFEngine
    {
        public function calculate(CourseQuarter $quarter): array
        {
            return [];
        }

        public function persistEngineResults(CourseQuarter $quarter, array $results, ?User $generatedBy = null): Collection
        {
            return Firm::query()
                ->where('course_id', $quarter->course_id)
                ->orderBy('firm_number')
                ->get()
                ->map(fn (Firm $firm): EngineResult => EngineResult::factory()
                    ->forCourseQuarter($quarter)
                    ->forFirm($firm)
                    ->generatedBy($generatedBy)
                    ->create([
                        'results' => cfxAutoEnginePayload([
                            'total_score' => 80.0 + $firm->firm_number,
                            'cf_net_income' => 3000000.0 + ($firm->firm_number * 100000.0),
                        ]),
                    ]));
        }
    });
});

function cfxAutoScenario(): Scenario
{
    return Scenario::query()
        ->where('code', CfxManufacturingScenarioSeeder::SCENARIO_CODE)
        ->firstOrFail();
}

function cfxAutoFaculty(): User
{
    $faculty = User::factory()->create();
    $faculty->assignRole(RoleName::FACULTY->value);

    return $faculty;
}

function cfxAutoStudent(): User
{
    $student = User::factory()->create();
    $student->assignRole(RoleName::STUDENT->value);

    return $student;
}

function cfxAutoCourse(): Course
{
    return Course::factory()->forScenario(cfxAutoScenario())->create([
        'name' => 'CFX Automatic Scoring Course',
        'state' => CourseState::ACTIVE,
        'num_quarters' => 13,
    ]);
}

function cfxAutoAssignFaculty(Course $course, User $faculty): void
{
    $course->forceFill(['primary_faculty_user_id' => $faculty->id])->save();

    CourseFaculty::query()->create([
        'course_id' => $course->id,
        'user_id' => $faculty->id,
        'role' => 'primary',
        'added_at' => now(),
    ]);
}

function cfxAutoFirm(Course $course, int $firmNumber, string $name): Firm
{
    return Firm::factory()->for($course)->create([
        'firm_number' => $firmNumber,
        'name' => $name,
    ]);
}

function cfxAutoEnroll(Course $course, User $student, Firm $firm): Enrollment
{
    return Enrollment::factory()->forCourse($course)->create([
        'user_id' => $student->id,
        'state' => EnrollmentState::ASSIGNED,
        'assigned_to_firm_id' => $firm->id,
        'assigned_at' => now(),
        'registered_at' => now(),
    ]);
}

function cfxAutoQuarter(Course $course, int $quarterNumber, CourseQuarterState $state = CourseQuarterState::OPEN): CourseQuarter
{
    return CourseQuarter::factory()->for($course)->create([
        'quarter_number' => $quarterNumber,
        'state' => $state,
        'opened_at' => $state === CourseQuarterState::OPEN ? now() : null,
    ]);
}

function cfxAutoReadyDecision(CourseQuarter $quarter, Firm $firm): FirmQuarterDecision
{
    return FirmQuarterDecision::factory()
        ->forCourseQuarter($quarter)
        ->forFirm($firm)
        ->submitted()
        ->create(['category' => 'forecasting']);
}

function cfxAutoClose(Course $course, User $faculty): \Livewire\Features\SupportTesting\Testable
{
    return Livewire::actingAs($faculty)
        ->test(QuarterManagement::class, ['course' => $course->refresh()])
        ->call('closeCurrentQuarter');
}

function cfxAutoFixture(): array
{
    $faculty = cfxAutoFaculty();
    $course = cfxAutoCourse();
    cfxAutoAssignFaculty($course, $faculty);
    $bidder = cfxAutoFirm($course, 1, 'Atlas Components');
    $target = cfxAutoFirm($course, 2, 'Beacon Systems');
    cfxAutoEnroll($course, cfxAutoStudent(), $bidder);

    return [$faculty, $course, $bidder, $target];
}

function cfxAutoDisclosedFixture(): array
{
    [$faculty, $course, $bidder, $target] = cfxAutoFixture();
    app(CfxTransitionService::class)->triggerBuildDisclosure($course, $faculty);

    IntrinsicValuation::query()->updateOrCreate(
        ['course_id' => $course->id, 'target_firm_id' => $target->id],
        [
            'baseline_value' => 1000000.0,
            'adjusted_value' => 1000000.0,
            'faculty_adjustment_amount' => 0.0,
            'faculty_adjustment_rationale' => 'No adjustment',
            'dcf_inputs_snapshot' => ['test_ground_truth' => true],
            'computed_at' => now(),
        ],
    );

    return [$faculty, $course->refresh(), $bidder, $target];
}

function cfxAutoBid(Course $course, Firm $bidder, Firm $target): AcquisitionBid
{
    return app(CfxBidSubmissionService::class)->submitBid($course->refresh(), $bidder, $target, [
        'bid_amount' => 950000.0,
        'financing_method' => 'debt',
        'weakness_signals' => 'Weakness reasoning.',
        'hidden_value' => 'Hidden value reasoning.',
        'accounting_elections' => 'Accounting reasoning.',
        'valuation_method_assumptions' => 'Valuation reasoning.',
    ]);
}

it('automatically creates intrinsic valuations after Build disclosure during quarter close', function () {
    [$faculty, $course, $bidder, $target] = cfxAutoFixture();
    $quarter = cfxAutoQuarter($course, 6);
    cfxAutoReadyDecision($quarter, $bidder);
    cfxAutoReadyDecision($quarter, $target);

    cfxAutoClose($course, $faculty)->assertHasNoErrors();

    expect(app(CfxTransitionService::class)->hasBuildDisclosureOccurred($course->refresh()))->toBeTrue()
        ->and(IntrinsicValuation::query()->where('course_id', $course->id)->count())->toBe(2);
});

it('keeps intrinsic valuation orchestration idempotent', function () {
    [$faculty, $course, $bidder, $target] = cfxAutoFixture();
    $quarter = cfxAutoQuarter($course, 6);
    cfxAutoReadyDecision($quarter, $bidder);
    cfxAutoReadyDecision($quarter, $target);

    cfxAutoClose($course, $faculty)->assertHasNoErrors();
    app(\App\Services\Cfx\CfxDcfValuationService::class)->computeAllBaselinesForCourse($course->refresh());

    expect(IntrinsicValuation::query()->where('course_id', $course->id)->count())->toBe(2);
});

it('automatically creates bid scores when final Adversarial close locks bids', function () {
    [$faculty, $course, $bidder, $target] = cfxAutoDisclosedFixture();
    cfxAutoQuarter($course, 10);
    $bid = cfxAutoBid($course, $bidder, $target);

    cfxAutoClose($course, $faculty)->assertHasNoErrors();

    expect($bid->refresh()->locked_at)->not->toBeNull()
        ->and(BidScore::query()->where('bid_id', $bid->id)->exists())->toBeTrue()
        ->and(BidScore::query()->where('bid_id', $bid->id)->first()?->proximity_score)->not->toBeNull();
});

it('keeps bid scoring orchestration idempotent', function () {
    [$faculty, $course, $bidder, $target] = cfxAutoDisclosedFixture();
    cfxAutoQuarter($course, 10);
    $bid = cfxAutoBid($course, $bidder, $target);

    cfxAutoClose($course, $faculty)->assertHasNoErrors();
    app(\App\Services\Cfx\CfxBidScoringService::class)->scoreAllBidProximitiesForCourse($course->refresh());
    app(\App\Services\Cfx\CfxBidScoringService::class)->scoreAllBidCompositesForCourse($course->refresh());

    expect(BidScore::query()->where('bid_id', $bid->id)->count())->toBe(1);
});

it('preserves existing faculty reasoning grades during automatic bid scoring', function () {
    [$faculty, $course, $bidder, $target] = cfxAutoDisclosedFixture();
    cfxAutoQuarter($course, 10);
    $bid = cfxAutoBid($course, $bidder, $target);
    $grades = [
        'weakness_signals' => 82.0,
        'hidden_value' => 84.0,
        'accounting_elections' => 86.0,
        'valuation_method' => 88.0,
    ];
    BidScore::query()->create([
        'bid_id' => $bid->id,
        'reasoning_grades_by_section' => $grades,
        'reasoning_quality_score' => 85.0,
        'graded_at' => now(),
        'graded_by_user_id' => $faculty->id,
    ]);

    cfxAutoClose($course, $faculty)->assertHasNoErrors();

    $score = BidScore::query()->where('bid_id', $bid->id)->firstOrFail();
    expect($score->reasoning_grades_by_section)->toEqual($grades)
        ->and((float) $score->reasoning_quality_score)->toBe(85.0);
});

it('generates adversarial composite score when proximity and reasoning inputs exist', function () {
    [$faculty, $course, $bidder, $target] = cfxAutoDisclosedFixture();
    cfxAutoQuarter($course, 10);
    $bid = cfxAutoBid($course, $bidder, $target);
    BidScore::query()->create([
        'bid_id' => $bid->id,
        'reasoning_grades_by_section' => [
            'weakness_signals' => 80.0,
            'hidden_value' => 80.0,
            'accounting_elections' => 80.0,
            'valuation_method' => 80.0,
        ],
        'reasoning_quality_score' => 80.0,
    ]);

    cfxAutoClose($course, $faculty)->assertHasNoErrors();

    expect(BidScore::query()->where('bid_id', $bid->id)->firstOrFail()->composite_score)->not->toBeNull();
});

it('automatically creates overall CFX scores after Post-Bid quarter close computes Post-Bid scores', function () {
    [$faculty, $course, $bidder, $target] = cfxAutoDisclosedFixture();
    cfxAutoQuarter($course, 11);

    cfxAutoClose($course, $faculty)->assertHasNoErrors();

    expect(CfxPostBidScore::query()->where('course_id', $course->id)->count())->toBe(2)
        ->and(CfxOverallScore::query()->where('course_id', $course->id)->count())->toBe(2);
});

it('keeps overall scoring orchestration idempotent', function () {
    [$faculty, $course] = cfxAutoDisclosedFixture();
    cfxAutoQuarter($course, 11);

    cfxAutoClose($course, $faculty)->assertHasNoErrors();
    app(\App\Services\Cfx\CfxOverallScoringService::class)->scoreAllFirmsForCourse($course->refresh());

    expect(CfxOverallScore::query()->where('course_id', $course->id)->count())->toBe(2);
});

it('does not publish final results when automatic overall scores are generated', function () {
    [$faculty, $course] = cfxAutoDisclosedFixture();
    cfxAutoQuarter($course, 11);

    cfxAutoClose($course, $faculty)->assertHasNoErrors();

    expect(CfxOverallScore::query()->where('course_id', $course->id)->exists())->toBeTrue()
        ->and(app(CfxFinalResultsPublicationService::class)->isPublished($course->refresh()))->toBeFalse();
});

it('does not calculate adversarial scores while rendering the review page', function () {
    [$faculty, $course, $bidder, $target] = cfxAutoDisclosedFixture();
    cfxAutoQuarter($course, 10);
    cfxAutoBid($course, $bidder, $target);

    Livewire::actingAs($faculty)
        ->test(AdversarialRankings::class, ['course' => $course])
        ->assertOk();

    expect(BidScore::query()->count())->toBe(0);
});
