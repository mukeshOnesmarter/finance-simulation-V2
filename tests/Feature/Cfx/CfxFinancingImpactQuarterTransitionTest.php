<?php

use App\Enums\CourseQuarterState;
use App\Enums\CourseState;
use App\Enums\ProductCode;
use App\Enums\RoleName;
use App\Livewire\Faculty\Courses\QuarterManagement;
use App\Models\AcquisitionBid;
use App\Models\Course;
use App\Models\CourseFaculty;
use App\Models\CourseQuarter;
use App\Models\CfxFinancingImpact;
use App\Models\Firm;
use App\Models\Product;
use App\Models\Scenario;
use App\Models\User;
use App\Services\Cfx\CfxFinancingImpactService;
use App\Services\Cfx\CfxTransitionService;
use App\Services\Engines\CorporateFinance\ManufacturingCFEngine;
use Database\Seeders\CfManufacturingScenarioSeeder;
use Database\Seeders\CfxManufacturingScenarioSeeder;
use Database\Seeders\ProductScenarioSeeder;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Support\Collection;
use Livewire\Livewire;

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
            return collect();
        }
    });
});

function cfxFinanceTransitionService(): CfxFinancingImpactService
{
    return app(CfxFinancingImpactService::class);
}

function cfxFinanceTransitionFaculty(): User
{
    $faculty = User::factory()->create();
    $faculty->assignRole(RoleName::FACULTY->value);

    return $faculty;
}

function cfxFinanceTransitionScenario(): Scenario
{
    return Scenario::query()
        ->where('code', CfxManufacturingScenarioSeeder::SCENARIO_CODE)
        ->firstOrFail();
}

function cfxFinanceTransitionCfScenario(): Scenario
{
    $product = Product::where('code', ProductCode::CF->value)->firstOrFail();

    return Scenario::query()
        ->where('product_id', $product->id)
        ->where('code', 'MANUFACTURING')
        ->firstOrFail();
}

function cfxFinanceTransitionCourse(?Scenario $scenario = null): Course
{
    return Course::factory()->forScenario($scenario ?? cfxFinanceTransitionScenario())->create([
        'name' => 'CFX Financing Transition Course',
        'state' => CourseState::ACTIVE,
        'num_quarters' => 13,
    ]);
}

function cfxFinanceTransitionAssignFaculty(Course $course, User $faculty): void
{
    $course->forceFill(['primary_faculty_user_id' => $faculty->id])->save();

    CourseFaculty::query()->create([
        'course_id' => $course->id,
        'user_id' => $faculty->id,
        'role' => 'primary',
        'added_at' => now(),
    ]);
}

function cfxFinanceTransitionQuarter(Course $course, int $quarterNumber, CourseQuarterState $state = CourseQuarterState::LOCKED): CourseQuarter
{
    return CourseQuarter::factory()->for($course)->create([
        'quarter_number' => $quarterNumber,
        'state' => $state,
        'opened_at' => $state === CourseQuarterState::OPEN ? now() : null,
    ]);
}

function cfxFinanceTransitionFirm(Course $course, int $firmNumber, string $name): Firm
{
    return Firm::factory()->for($course)->create([
        'firm_number' => $firmNumber,
        'name' => $name,
    ]);
}

function cfxFinanceTransitionBid(
    Course $course,
    Firm $bidder,
    ?Firm $target,
    ?string $method = 'debt',
    ?float $amount = 10000000.0,
    bool $locked = true,
): AcquisitionBid {
    return AcquisitionBid::query()->create([
        'course_id' => $course->id,
        'bidding_firm_id' => $bidder->id,
        'target_firm_id' => $target?->id,
        'bid_amount' => $amount,
        'financing_method' => $method,
        'reasoning_weakness_signals' => $amount === null ? null : 'Weakness Signals response text.',
        'reasoning_hidden_value' => $amount === null ? null : 'Hidden Value response text.',
        'reasoning_accounting_elections' => $amount === null ? null : 'Accounting Elections response text.',
        'reasoning_valuation_method' => $amount === null ? null : 'Valuation Method and Assumptions response text.',
        'submitted_at' => now(),
        'locked_at' => $locked ? now() : null,
    ]);
}

function cfxFinanceTransitionFixture(?Scenario $scenario = null, int $quarterNumber = 11, CourseQuarterState $quarterState = CourseQuarterState::LOCKED, bool $disclosed = true): array
{
    $faculty = cfxFinanceTransitionFaculty();
    $course = cfxFinanceTransitionCourse($scenario);
    cfxFinanceTransitionAssignFaculty($course, $faculty);
    $bidder = cfxFinanceTransitionFirm($course, 1, 'Atlas Components');
    $target = cfxFinanceTransitionFirm($course, 2, 'Beacon Systems');
    $quarter = cfxFinanceTransitionQuarter($course, $quarterNumber, $quarterState);

    if ($disclosed) {
        app(CfxTransitionService::class)->triggerBuildDisclosure($course, $faculty);
    }

    return [$faculty, $course->refresh(), $bidder, $target, $quarter];
}

function cfxFinanceTransitionOpenNext(Course $course, User $faculty): \Livewire\Features\SupportTesting\Testable
{
    return Livewire::actingAs($faculty)
        ->test(QuarterManagement::class, ['course' => $course])
        ->call('openNextQuarter');
}

function cfxFinanceTransitionCloseCurrent(Course $course, User $faculty): \Livewire\Features\SupportTesting\Testable
{
    return Livewire::actingAs($faculty)
        ->test(QuarterManagement::class, ['course' => $course])
        ->call('closeCurrentQuarter');
}

it('non CFX course does not apply financing impact', function () {
    [$faculty, $course, $bidder, $target, $quarter] = cfxFinanceTransitionFixture(cfxFinanceTransitionCfScenario());
    cfxFinanceTransitionBid($course, $bidder, $target, locked: true);

    expect(cfxFinanceTransitionService()->shouldApplyOnQuarterTransition($course, $quarter))->toBeFalse();

    cfxFinanceTransitionOpenNext($course, $faculty)->assertHasNoErrors();

    expect(CfxFinancingImpact::query()->count())->toBe(0);
});

it('build quarter does not apply financing impact', function () {
    [, $course, $bidder, $target, $quarter] = cfxFinanceTransitionFixture(quarterNumber: 6);
    cfxFinanceTransitionBid($course, $bidder, $target, locked: true);

    expect(cfxFinanceTransitionService()->shouldApplyOnQuarterTransition($course, $quarter))->toBeFalse();
});

it('adversarial quarter does not apply financing impact', function () {
    [, $course, $bidder, $target, $quarter] = cfxFinanceTransitionFixture(quarterNumber: 10);
    cfxFinanceTransitionBid($course, $bidder, $target, locked: true);

    expect(cfxFinanceTransitionService()->shouldApplyOnQuarterTransition($course, $quarter))->toBeFalse();
});

it('final adversarial quarter close does not itself apply financing impact', function () {
    [$faculty, $course, $bidder, $target] = cfxFinanceTransitionFixture(quarterNumber: 10, quarterState: CourseQuarterState::OPEN);
    $bid = cfxFinanceTransitionBid($course, $bidder, $target, locked: false);

    cfxFinanceTransitionCloseCurrent($course, $faculty)->assertHasNoErrors();

    expect($bid->refresh()->locked_at)->not->toBeNull()
        ->and(CfxFinancingImpact::query()->count())->toBe(0);
});

it('first Post-Bid quarter transition applies financing impact', function () {
    [$faculty, $course, $bidder, $target, $quarter] = cfxFinanceTransitionFixture();
    cfxFinanceTransitionBid($course, $bidder, $target, 'debt', 10000000.0, locked: true);

    expect(cfxFinanceTransitionService()->shouldApplyOnQuarterTransition($course, $quarter))->toBeTrue();

    cfxFinanceTransitionOpenNext($course, $faculty)->assertHasNoErrors();

    $impact = CfxFinancingImpact::query()->firstOrFail();

    expect($impact->course_quarter_id)->toBe($quarter->id)
        ->and($impact->firm_id)->toBe($bidder->id)
        ->and((float) $impact->current_debt_after)->toBe(1000000.0)
        ->and((float) $impact->long_term_debt_after)->toBe(9000000.0);
});

it('later Post-Bid quarter transition does not reapply financing impact', function () {
    [$faculty, $course, $bidder, $target] = cfxFinanceTransitionFixture(quarterNumber: 12);
    cfxFinanceTransitionBid($course, $bidder, $target, locked: true);

    cfxFinanceTransitionOpenNext($course, $faculty)->assertHasNoErrors();

    expect(CfxFinancingImpact::query()->count())->toBe(0);
});

it('financing impact requires locked bids', function () {
    [$faculty, $course, $bidder, $target, $quarter] = cfxFinanceTransitionFixture();
    cfxFinanceTransitionBid($course, $bidder, $target, locked: false);

    expect(cfxFinanceTransitionService()->shouldApplyOnQuarterTransition($course, $quarter))->toBeFalse();

    cfxFinanceTransitionOpenNext($course, $faculty)->assertHasNoErrors();

    expect(CfxFinancingImpact::query()->count())->toBe(0);
});

it('financing impact is idempotent on repeated transition', function () {
    [$faculty, $course, $bidder, $target, $quarter] = cfxFinanceTransitionFixture();
    $bid = cfxFinanceTransitionBid($course, $bidder, $target, 'debt', 10000000.0, locked: true);

    cfxFinanceTransitionOpenNext($course, $faculty)->assertHasNoErrors();
    $firstImpact = CfxFinancingImpact::query()->firstOrFail();

    expect(cfxFinanceTransitionService()->shouldApplyOnQuarterTransition($course->refresh(), $quarter->refresh()))->toBeFalse();

    cfxFinanceTransitionService()->applyAllForCourse($course->refresh(), $quarter->refresh(), $faculty);

    expect(CfxFinancingImpact::query()->count())->toBe(1)
        ->and(CfxFinancingImpact::query()->firstOrFail()->id)->toBe($firstImpact->id)
        ->and(CfxFinancingImpact::query()->firstOrFail()->acquisition_bid_id)->toBe($bid->id);
});

it('debt financed bid creates expected financing impact audit row', function () {
    [$faculty, $course, $bidder, $target] = cfxFinanceTransitionFixture();
    cfxFinanceTransitionBid($course, $bidder, $target, 'debt', 10000000.0, locked: true);

    cfxFinanceTransitionOpenNext($course, $faculty)->assertHasNoErrors();

    $impact = CfxFinancingImpact::query()->firstOrFail();

    expect($impact->financing_method)->toBe('debt')
        ->and((float) $impact->bid_amount)->toBe(10000000.0)
        ->and((float) $impact->current_debt_after)->toBe(1000000.0)
        ->and((float) $impact->long_term_debt_after)->toBe(9000000.0);
});

it('equity financed bid creates expected financing impact audit row', function () {
    [$faculty, $course, $bidder, $target] = cfxFinanceTransitionFixture();
    cfxFinanceTransitionBid($course, $bidder, $target, 'equity', 10000000.0, locked: true);

    cfxFinanceTransitionOpenNext($course, $faculty)->assertHasNoErrors();

    $impact = CfxFinancingImpact::query()->firstOrFail();

    expect($impact->financing_method)->toBe('equity')
        ->and((float) $impact->common_equity_after)->toBe(10000000.0)
        ->and((float) $impact->current_debt_after)->toBe(0.0);
});

it('cash financed bid creates expected financing impact audit row', function () {
    [$faculty, $course, $bidder, $target] = cfxFinanceTransitionFixture();
    cfxFinanceTransitionBid($course, $bidder, $target, 'cash', 10000000.0, locked: true);

    cfxFinanceTransitionOpenNext($course, $faculty)->assertHasNoErrors();

    $impact = CfxFinancingImpact::query()->firstOrFail();

    expect($impact->financing_method)->toBe('cash')
        ->and((float) $impact->cash_after)->toBe(1000000.0)
        ->and((float) $impact->auto_draw_amount)->toBe(11000000.0)
        ->and($impact->distress_mode)->toBeFalse();
});

it('no-bid record creates safe zero-impact audit row', function () {
    [$faculty, $course, $bidder] = cfxFinanceTransitionFixture();
    cfxFinanceTransitionBid($course, $bidder, null, null, null, locked: true);

    cfxFinanceTransitionOpenNext($course, $faculty)->assertHasNoErrors();

    $impact = CfxFinancingImpact::query()->firstOrFail();

    expect($impact->financing_method)->toBeNull()
        ->and((float) $impact->bid_amount)->toBe(0.0)
        ->and((float) $impact->cash_after)->toBe(0.0)
        ->and((float) $impact->auto_draw_amount)->toBe(0.0);
});

it('target firm is not affected by financing impact transition', function () {
    [$faculty, $course, $bidder, $target] = cfxFinanceTransitionFixture();
    cfxFinanceTransitionBid($course, $bidder, $target, 'debt', 10000000.0, locked: true);

    cfxFinanceTransitionOpenNext($course, $faculty)->assertHasNoErrors();

    expect(CfxFinancingImpact::query()->where('firm_id', $bidder->id)->exists())->toBeTrue()
        ->and(CfxFinancingImpact::query()->where('firm_id', $target->id)->exists())->toBeFalse();
});

it('does not apply before build disclosure even for first Post-Bid quarter', function () {
    [$faculty, $course, $bidder, $target, $quarter] = cfxFinanceTransitionFixture(disclosed: false);
    cfxFinanceTransitionBid($course, $bidder, $target, locked: true);

    expect(cfxFinanceTransitionService()->shouldApplyOnQuarterTransition($course, $quarter))->toBeFalse();

    cfxFinanceTransitionOpenNext($course, $faculty)->assertHasNoErrors();

    expect(CfxFinancingImpact::query()->count())->toBe(0);
});
