<?php

use App\Enums\CourseQuarterState;
use App\Enums\CourseState;
use App\Enums\ProductCode;
use App\Enums\ScenarioCode;
use App\Models\AcquisitionBid;
use App\Models\Course;
use App\Models\CourseQuarter;
use App\Models\Firm;
use App\Models\Product;
use App\Models\Scenario;
use App\Models\User;
use App\Services\Cfx\CfxBidSubmissionService;
use App\Services\Cfx\CfxTransitionService;
use Database\Seeders\CfManufacturingScenarioSeeder;
use Database\Seeders\CfxManufacturingScenarioSeeder;
use Database\Seeders\ProductScenarioSeeder;
use Illuminate\Support\Facades\Schema;

beforeEach(function () {
    $this->seed(ProductScenarioSeeder::class);
    $this->seed(CfManufacturingScenarioSeeder::class);
    $this->seed(CfxManufacturingScenarioSeeder::class);
});

function cfxBidSubmissionService(): CfxBidSubmissionService
{
    return app(CfxBidSubmissionService::class);
}

function cfxBidSubmissionScenario(): Scenario
{
    return Scenario::query()
        ->where('code', CfxManufacturingScenarioSeeder::SCENARIO_CODE)
        ->firstOrFail();
}

function cfxBidSubmissionCfScenario(): Scenario
{
    $product = Product::where('code', ProductCode::CF->value)->firstOrFail();

    return Scenario::query()
        ->where('product_id', $product->id)
        ->where('code', ScenarioCode::MANUFACTURING->value)
        ->firstOrFail();
}

function cfxBidSubmissionCourse(?Scenario $scenario = null): Course
{
    return Course::factory()->forScenario($scenario ?? cfxBidSubmissionScenario())->create([
        'state' => CourseState::ACTIVE,
        'num_quarters' => 13,
    ]);
}

function cfxBidSubmissionFirm(Course $course, int $firmNumber, ?string $name = null): Firm
{
    return Firm::factory()->for($course)->create([
        'firm_number' => $firmNumber,
        'name' => $name ?? "Firm {$firmNumber}",
    ]);
}

function cfxBidSubmissionQuarter(Course $course, int $quarterNumber, CourseQuarterState $state = CourseQuarterState::OPEN): CourseQuarter
{
    return CourseQuarter::factory()->for($course)->create([
        'quarter_number' => $quarterNumber,
        'state' => $state,
        'opened_at' => $state === CourseQuarterState::OPEN ? now() : null,
    ]);
}

function cfxBidSubmissionDisclose(Course $course): void
{
    app(CfxTransitionService::class)->triggerBuildDisclosure($course);
}

function cfxBidSubmissionPayload(array $overrides = []): array
{
    return array_merge([
        'bid_amount' => 1250000,
        'financing_method' => 'debt',
        'weakness_signals' => 'Service-level penalties reveal margin fragility.',
        'hidden_value' => 'Distribution footprint can absorb more demand.',
        'accounting_elections' => 'LIFO reserve suppresses reported inventory.',
        'valuation_method_assumptions' => 'Use conservative EBITDA multiple with low synergy case.',
    ], $overrides);
}

function cfxBidSubmissionFixture(bool $disclosed = true, ?Scenario $scenario = null, int $quarterNumber = 10, CourseQuarterState $quarterState = CourseQuarterState::OPEN): array
{
    $course = cfxBidSubmissionCourse($scenario);
    $biddingFirm = cfxBidSubmissionFirm($course, 1, 'Bidder Firm');
    $targetFirm = cfxBidSubmissionFirm($course, 2, 'Target Firm');
    $alternateTarget = cfxBidSubmissionFirm($course, 3, 'Alternate Target');
    $quarter = cfxBidSubmissionQuarter($course, $quarterNumber, $quarterState);

    if ($disclosed) {
        cfxBidSubmissionDisclose($course);
    }

    return [$course->refresh(), $biddingFirm, $targetFirm, $alternateTarget, $quarter];
}

it('creates the acquisition bids schema', function () {
    expect(Schema::hasTable('acquisition_bids'))->toBeTrue();

    foreach ([
        'id',
        'course_id',
        'bidding_firm_id',
        'target_firm_id',
        'bid_amount',
        'financing_method',
        'reasoning_weakness_signals',
        'reasoning_hidden_value',
        'reasoning_accounting_elections',
        'reasoning_valuation_method',
        'submitted_at',
        'submitted_by_user_id',
        'locked_at',
        'created_at',
        'updated_at',
    ] as $column) {
        expect(Schema::hasColumn('acquisition_bids', $column))->toBeTrue();
    }
});

it('blocks bid submission for non CFX courses', function () {
    [$course, $biddingFirm, $targetFirm] = cfxBidSubmissionFixture(scenario: cfxBidSubmissionCfScenario());

    expect(fn () => cfxBidSubmissionService()->submitBid($course, $biddingFirm, $targetFirm, cfxBidSubmissionPayload()))
        ->toThrow(DomainException::class, 'CFX bid submission is available only for CFX courses.');
});

it('blocks bid submission before build disclosure', function () {
    [$course, $biddingFirm, $targetFirm] = cfxBidSubmissionFixture(disclosed: false);

    expect(fn () => cfxBidSubmissionService()->submitBid($course, $biddingFirm, $targetFirm, cfxBidSubmissionPayload()))
        ->toThrow(DomainException::class, 'CFX bid submission is available only after Build Phase disclosure.');
});

it('allows bid submission in the final adversarial quarter', function () {
    [$course, $biddingFirm, $targetFirm, , $quarter] = cfxBidSubmissionFixture();

    cfxBidSubmissionService()->assertBidSubmissionAvailable($course, $quarter);

    $bid = cfxBidSubmissionService()->submitBid($course, $biddingFirm, $targetFirm, cfxBidSubmissionPayload());

    expect($bid)->toBeInstanceOf(AcquisitionBid::class)
        ->and($bid->target_firm_id)->toBe($targetFirm->id);
});

it('blocks bid submission before the final adversarial quarter', function () {
    [$course, $biddingFirm, $targetFirm, , $quarter] = cfxBidSubmissionFixture(quarterNumber: 9);

    expect(fn () => cfxBidSubmissionService()->assertBidSubmissionAvailable($course, $quarter))
        ->toThrow(DomainException::class, 'CFX bid submission is available only in the final Adversarial Phase quarter.');

    expect(fn () => cfxBidSubmissionService()->submitBid($course, $biddingFirm, $targetFirm, cfxBidSubmissionPayload()))
        ->toThrow(DomainException::class, 'CFX bid submission is available only during the open final Adversarial Phase quarter.');
});

it('blocks bid submission when the final adversarial quarter is closed', function () {
    [$course, $biddingFirm, $targetFirm] = cfxBidSubmissionFixture(quarterState: CourseQuarterState::CLOSED);

    expect(fn () => cfxBidSubmissionService()->submitBid($course, $biddingFirm, $targetFirm, cfxBidSubmissionPayload()))
        ->toThrow(DomainException::class, 'CFX bid submission requires the final Adversarial Phase quarter to be open.');
});

it('rejects self targets and targets from another course', function () {
    [$course, $biddingFirm] = cfxBidSubmissionFixture();
    $otherCourseFirm = cfxBidSubmissionFirm(cfxBidSubmissionCourse(), 9, 'Outside Firm');

    expect(fn () => cfxBidSubmissionService()->submitBid($course, $biddingFirm, $biddingFirm, cfxBidSubmissionPayload()))
        ->toThrow(DomainException::class, 'CFX bid target must be a rival firm.');

    expect(fn () => cfxBidSubmissionService()->submitBid($course, $biddingFirm, $otherCourseFirm, cfxBidSubmissionPayload()))
        ->toThrow(DomainException::class, 'CFX bid target must belong to the same course.');
});

it('rejects negative and zero bid amounts', function (int $amount) {
    [$course, $biddingFirm, $targetFirm] = cfxBidSubmissionFixture();

    expect(fn () => cfxBidSubmissionService()->submitBid($course, $biddingFirm, $targetFirm, cfxBidSubmissionPayload([
        'bid_amount' => $amount,
    ])))->toThrow(InvalidArgumentException::class, 'Bid amount must be numeric and greater than zero.');
})->with([-1, 0]);

it('rejects invalid financing method', function () {
    [$course, $biddingFirm, $targetFirm] = cfxBidSubmissionFixture();

    expect(fn () => cfxBidSubmissionService()->submitBid($course, $biddingFirm, $targetFirm, cfxBidSubmissionPayload([
        'financing_method' => 'crypto',
    ])))->toThrow(InvalidArgumentException::class, 'Financing method must be debt, equity, or cash.');
});

it('rejects missing blank overlong and unknown reasoning payload values', function () {
    [$course, $biddingFirm, $targetFirm] = cfxBidSubmissionFixture();
    $missingPayload = cfxBidSubmissionPayload();
    unset($missingPayload['hidden_value']);

    expect(fn () => cfxBidSubmissionService()->submitBid($course, $biddingFirm, $targetFirm, $missingPayload))
        ->toThrow(InvalidArgumentException::class, 'Hidden Value is required.');

    expect(fn () => cfxBidSubmissionService()->submitBid($course, $biddingFirm, $targetFirm, cfxBidSubmissionPayload([
        'hidden_value' => '   ',
    ])))->toThrow(InvalidArgumentException::class, 'Hidden Value is required.');

    expect(fn () => cfxBidSubmissionService()->submitBid($course, $biddingFirm, $targetFirm, cfxBidSubmissionPayload([
        'hidden_value' => str_repeat('x', 5001),
    ])))->toThrow(InvalidArgumentException::class, 'Hidden Value must be 5000 characters or fewer.');

    expect(fn () => cfxBidSubmissionService()->submitBid($course, $biddingFirm, $targetFirm, cfxBidSubmissionPayload([
        'unexpected_key' => 'not allowed',
    ])))->toThrow(InvalidArgumentException::class, 'Unknown CFX bid payload key: unexpected_key.');
});

it('persists all valid bid fields', function () {
    [$course, $biddingFirm, $targetFirm] = cfxBidSubmissionFixture();
    $actor = User::factory()->create();

    $bid = cfxBidSubmissionService()->submitBid($course, $biddingFirm, $targetFirm, cfxBidSubmissionPayload([
        'bid_amount' => '987654.32',
        'financing_method' => 'Equity',
        'weakness_signals' => '  Trimmed weakness  ',
    ]), $actor);

    expect($bid->course_id)->toBe($course->id)
        ->and($bid->bidding_firm_id)->toBe($biddingFirm->id)
        ->and($bid->target_firm_id)->toBe($targetFirm->id)
        ->and($bid->bid_amount)->toBe('987654.32')
        ->and($bid->financing_method)->toBe('equity')
        ->and($bid->reasoning_weakness_signals)->toBe('Trimmed weakness')
        ->and($bid->reasoning_hidden_value)->toBe('Distribution footprint can absorb more demand.')
        ->and($bid->reasoning_accounting_elections)->toBe('LIFO reserve suppresses reported inventory.')
        ->and($bid->reasoning_valuation_method)->toBe('Use conservative EBITDA multiple with low synergy case.')
        ->and($bid->submitted_by_user_id)->toBe($actor->id)
        ->and($bid->submitted_at)->not->toBeNull()
        ->and($bid->locked_at)->toBeNull();
});

it('resubmits before lock by overwriting the existing firm bid', function () {
    [$course, $biddingFirm, $targetFirm, $alternateTarget] = cfxBidSubmissionFixture();

    $first = cfxBidSubmissionService()->submitBid($course, $biddingFirm, $targetFirm, cfxBidSubmissionPayload([
        'bid_amount' => 1000000,
        'financing_method' => 'debt',
    ]));
    $second = cfxBidSubmissionService()->submitBid($course, $biddingFirm, $alternateTarget, cfxBidSubmissionPayload([
        'bid_amount' => 1500000,
        'financing_method' => 'cash',
        'weakness_signals' => 'Updated weakness.',
    ]));

    expect($second->id)->toBe($first->id)
        ->and($second->target_firm_id)->toBe($alternateTarget->id)
        ->and($second->bid_amount)->toBe('1500000.00')
        ->and($second->financing_method)->toBe('cash')
        ->and($second->reasoning_weakness_signals)->toBe('Updated weakness.')
        ->and(AcquisitionBid::query()->count())->toBe(1);
});

it('returns the latest persisted bid for a firm', function () {
    [$course, $biddingFirm, $targetFirm] = cfxBidSubmissionFixture();
    $bid = cfxBidSubmissionService()->submitBid($course, $biddingFirm, $targetFirm, cfxBidSubmissionPayload());

    expect(cfxBidSubmissionService()->getBidForFirm($course, $biddingFirm)?->id)->toBe($bid->id)
        ->and(cfxBidSubmissionService()->hasSubmittedBid($course, $biddingFirm))->toBeTrue();
});

it('locks a bid and prevents further changes', function () {
    [$course, $biddingFirm, $targetFirm] = cfxBidSubmissionFixture();
    $bid = cfxBidSubmissionService()->submitBid($course, $biddingFirm, $targetFirm, cfxBidSubmissionPayload());

    $locked = cfxBidSubmissionService()->lockBid($bid);

    expect($locked->locked_at)->not->toBeNull();

    expect(fn () => cfxBidSubmissionService()->submitBid($course, $biddingFirm, $targetFirm, cfxBidSubmissionPayload([
        'bid_amount' => 2000000,
    ])))->toThrow(DomainException::class, 'CFX bid cannot be changed after it is locked.');
});

it('locks all existing bids for a course', function () {
    [$course, $firmA, $firmB, $firmC] = cfxBidSubmissionFixture();
    cfxBidSubmissionService()->submitBid($course, $firmA, $firmC, cfxBidSubmissionPayload());
    cfxBidSubmissionService()->submitBid($course, $firmB, $firmC, cfxBidSubmissionPayload([
        'bid_amount' => 1400000,
    ]));

    $lockedCount = cfxBidSubmissionService()->lockAllBidsForCourse($course);

    expect($lockedCount)->toBe(2)
        ->and(AcquisitionBid::query()->whereNull('locked_at')->count())->toBe(0);
});

it('creates a no bid record with nullable target and bid fields', function () {
    [$course, $biddingFirm] = cfxBidSubmissionFixture();
    $actor = User::factory()->create();

    $bid = cfxBidSubmissionService()->createNoBidRecord($course, $biddingFirm, $actor);

    expect($bid->target_firm_id)->toBeNull()
        ->and($bid->bid_amount)->toBeNull()
        ->and($bid->financing_method)->toBeNull()
        ->and($bid->reasoning_weakness_signals)->toBeNull()
        ->and($bid->submitted_by_user_id)->toBe($actor->id)
        ->and($bid->submitted_at)->not->toBeNull()
        ->and(cfxBidSubmissionService()->hasSubmittedBid($course, $biddingFirm))->toBeTrue();
});

it('allows the same target to receive independent bids from multiple firms', function () {
    [$course, $firmA, $firmB, $firmC] = cfxBidSubmissionFixture();

    $aBid = cfxBidSubmissionService()->submitBid($course, $firmA, $firmC, cfxBidSubmissionPayload([
        'bid_amount' => 1000000,
        'weakness_signals' => 'A sees C weakness.',
    ]));
    $bBid = cfxBidSubmissionService()->submitBid($course, $firmB, $firmC, cfxBidSubmissionPayload([
        'bid_amount' => 1100000,
        'weakness_signals' => 'B sees C weakness.',
    ]));

    expect($aBid->id)->not->toBe($bBid->id)
        ->and($aBid->target_firm_id)->toBe($firmC->id)
        ->and($bBid->target_firm_id)->toBe($firmC->id)
        ->and($aBid->reasoning_weakness_signals)->toBe('A sees C weakness.')
        ->and($bBid->reasoning_weakness_signals)->toBe('B sees C weakness.');
});
