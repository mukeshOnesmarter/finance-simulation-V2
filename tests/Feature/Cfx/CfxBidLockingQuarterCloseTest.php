<?php

use App\Enums\CourseQuarterState;
use App\Enums\CourseState;
use App\Enums\EnrollmentState;
use App\Enums\ProductCode;
use App\Enums\RoleName;
use App\Livewire\Faculty\Courses\QuarterManagement;
use App\Livewire\Student\Cfx\BidSubmission;
use App\Models\AcquisitionBid;
use App\Models\Course;
use App\Models\CourseFaculty;
use App\Models\CourseQuarter;
use App\Models\Enrollment;
use App\Models\Firm;
use App\Models\Product;
use App\Models\Scenario;
use App\Models\User;
use App\Services\Cfx\CfxBidSubmissionService;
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

function cfxBidLockFaculty(): User
{
    $faculty = User::factory()->create();
    $faculty->assignRole(RoleName::FACULTY->value);

    return $faculty;
}

function cfxBidLockStudent(): User
{
    $student = User::factory()->create();
    $student->assignRole(RoleName::STUDENT->value);

    return $student;
}

function cfxBidLockScenario(): Scenario
{
    return Scenario::query()
        ->where('code', CfxManufacturingScenarioSeeder::SCENARIO_CODE)
        ->firstOrFail();
}

function cfxBidLockCfScenario(): Scenario
{
    $product = Product::where('code', ProductCode::CF->value)->firstOrFail();

    return Scenario::query()
        ->where('product_id', $product->id)
        ->where('code', 'MANUFACTURING')
        ->firstOrFail();
}

function cfxBidLockCourse(?Scenario $scenario = null): Course
{
    return Course::factory()->forScenario($scenario ?? cfxBidLockScenario())->create([
        'name' => 'CFX Bid Locking Course',
        'state' => CourseState::ACTIVE,
        'num_quarters' => 13,
    ]);
}

function cfxBidLockAssignFaculty(Course $course, User $faculty): void
{
    $course->forceFill(['primary_faculty_user_id' => $faculty->id])->save();

    CourseFaculty::query()->create([
        'course_id' => $course->id,
        'user_id' => $faculty->id,
        'role' => 'primary',
        'added_at' => now(),
    ]);
}

function cfxBidLockFirm(Course $course, int $firmNumber, string $name): Firm
{
    return Firm::factory()->for($course)->create([
        'firm_number' => $firmNumber,
        'name' => $name,
    ]);
}

function cfxBidLockEnroll(User $student, Course $course, Firm $firm): Enrollment
{
    return Enrollment::factory()->forCourse($course)->create([
        'user_id' => $student->id,
        'state' => EnrollmentState::ASSIGNED,
        'assigned_to_firm_id' => $firm->id,
        'assigned_at' => now(),
        'registered_at' => now(),
    ]);
}

function cfxBidLockOpenQuarter(Course $course, int $quarterNumber): CourseQuarter
{
    return CourseQuarter::factory()->for($course)->create([
        'quarter_number' => $quarterNumber,
        'state' => CourseQuarterState::OPEN,
        'opened_at' => now(),
    ]);
}

function cfxBidLockCloseQuarter(Course $course, User $faculty): \Livewire\Features\SupportTesting\Testable
{
    return Livewire::actingAs($faculty)
        ->test(QuarterManagement::class, ['course' => $course])
        ->call('closeCurrentQuarter');
}

function cfxBidLockPayload(array $overrides = []): array
{
    return array_merge([
        'bid_amount' => 1250000,
        'financing_method' => 'debt',
        'weakness_signals' => 'Weakness reasoning.',
        'hidden_value' => 'Hidden value reasoning.',
        'accounting_elections' => 'Accounting reasoning.',
        'valuation_method_assumptions' => 'Valuation reasoning.',
    ], $overrides);
}

function cfxBidLockSeedSubmittedBid(Course $course, Firm $biddingFirm, Firm $targetFirm): AcquisitionBid
{
    return app(CfxBidSubmissionService::class)->submitBid($course->refresh(), $biddingFirm, $targetFirm, cfxBidLockPayload());
}

function cfxBidLockFixture(?Scenario $scenario = null, int $quarterNumber = 10, bool $disclosed = true): array
{
    $faculty = cfxBidLockFaculty();
    $student = cfxBidLockStudent();
    $course = cfxBidLockCourse($scenario);
    cfxBidLockAssignFaculty($course, $faculty);
    $biddingFirm = cfxBidLockFirm($course, 1, 'Bidder Firm');
    $targetFirm = cfxBidLockFirm($course, 2, 'Target Firm');
    cfxBidLockEnroll($student, $course, $biddingFirm);

    if ($disclosed) {
        app(CfxTransitionService::class)->triggerBuildDisclosure($course, $faculty);
    }

    $quarter = cfxBidLockOpenQuarter($course, $quarterNumber);

    return [$faculty, $student, $course->refresh(), $biddingFirm, $targetFirm, $quarter];
}

function cfxBidLockDirectBid(Course $course, Firm $biddingFirm, Firm $targetFirm): AcquisitionBid
{
    return AcquisitionBid::query()->create([
        'course_id' => $course->id,
        'bidding_firm_id' => $biddingFirm->id,
        'target_firm_id' => $targetFirm->id,
        'bid_amount' => 1000000,
        'financing_method' => 'debt',
        'reasoning_weakness_signals' => 'Direct weakness.',
        'reasoning_hidden_value' => 'Direct hidden value.',
        'reasoning_accounting_elections' => 'Direct accounting.',
        'reasoning_valuation_method' => 'Direct valuation.',
        'submitted_at' => now(),
    ]);
}

it('does not lock bids when closing a non CFX final adversarial equivalent quarter', function () {
    [$faculty, , $course, $biddingFirm, $targetFirm] = cfxBidLockFixture(cfxBidLockCfScenario());
    $bid = cfxBidLockDirectBid($course, $biddingFirm, $targetFirm);

    cfxBidLockCloseQuarter($course, $faculty)->assertHasNoErrors();

    expect($bid->refresh()->locked_at)->toBeNull();
});

it('does not lock bids when closing a CFX build quarter', function () {
    [$faculty, , $course, $biddingFirm, $targetFirm] = cfxBidLockFixture(quarterNumber: 6);
    $bid = cfxBidLockDirectBid($course, $biddingFirm, $targetFirm);

    cfxBidLockCloseQuarter($course, $faculty)->assertHasNoErrors();

    expect($bid->refresh()->locked_at)->toBeNull();
});

it('does not lock bids when closing a non-final CFX adversarial quarter', function () {
    [$faculty, , $course, $biddingFirm, $targetFirm] = cfxBidLockFixture(quarterNumber: 9);
    $bid = cfxBidLockDirectBid($course, $biddingFirm, $targetFirm);

    cfxBidLockCloseQuarter($course, $faculty)->assertHasNoErrors();

    expect($bid->refresh()->locked_at)->toBeNull();
});

it('locks submitted bids when closing the final CFX adversarial quarter', function () {
    [$faculty, , $course, $biddingFirm, $targetFirm] = cfxBidLockFixture();
    $bid = cfxBidLockSeedSubmittedBid($course, $biddingFirm, $targetFirm);

    cfxBidLockCloseQuarter($course, $faculty)->assertHasNoErrors();

    expect($bid->refresh()->locked_at)->not->toBeNull();
});

it('prevents locked bids from being resubmitted through the bid service', function () {
    [$faculty, , $course, $biddingFirm, $targetFirm] = cfxBidLockFixture();
    cfxBidLockSeedSubmittedBid($course, $biddingFirm, $targetFirm);

    cfxBidLockCloseQuarter($course, $faculty)->assertHasNoErrors();

    expect(fn () => app(CfxBidSubmissionService::class)->submitBid($course->refresh(), $biddingFirm, $targetFirm, cfxBidLockPayload([
        'bid_amount' => 2000000,
    ])))->toThrow(DomainException::class, 'CFX bid cannot be changed after it is locked.');
});

it('renders locked bids read only in the student bid submission UI after close', function () {
    [$faculty, $student, $course, $biddingFirm, $targetFirm] = cfxBidLockFixture();
    cfxBidLockSeedSubmittedBid($course, $biddingFirm, $targetFirm);

    cfxBidLockCloseQuarter($course, $faculty)->assertHasNoErrors();

    Livewire::actingAs($student)
        ->test(BidSubmission::class)
        ->assertSee('This bid was locked')
        ->assertSee('Weakness reasoning.')
        ->set('bidAmount', '9999999')
        ->call('submitBid')
        ->assertHasErrors(['submission'])
        ->assertSee('CFX bid cannot be changed after it is locked.');

    expect(AcquisitionBid::query()->firstOrFail()->refresh()->bid_amount)->toBe('1250000.00');
});

it('keeps locked_at stable when close is attempted again', function () {
    [$faculty, , $course, $biddingFirm, $targetFirm] = cfxBidLockFixture();
    $bid = cfxBidLockSeedSubmittedBid($course, $biddingFirm, $targetFirm);

    cfxBidLockCloseQuarter($course, $faculty)->assertHasNoErrors();
    $lockedAt = $bid->refresh()->locked_at?->toISOString();

    $this->travel(5)->minutes();

    cfxBidLockCloseQuarter($course->refresh(), $faculty)->assertHasErrors(['quarter']);

    expect($bid->refresh()->locked_at?->toISOString())->toBe($lockedAt);
});

it('does not relock or rewrite bid timestamp when closing a post bid quarter', function () {
    [$faculty, , $course, $biddingFirm, $targetFirm] = cfxBidLockFixture();
    $bid = cfxBidLockSeedSubmittedBid($course, $biddingFirm, $targetFirm);
    app(CfxBidSubmissionService::class)->lockBid($bid);
    $lockedAt = $bid->refresh()->locked_at?->toISOString();
    $course->quarters()->delete();
    cfxBidLockOpenQuarter($course, 11);

    $this->travel(5)->minutes();

    cfxBidLockCloseQuarter($course->refresh(), $faculty)->assertHasNoErrors();

    expect($bid->refresh()->locked_at?->toISOString())->toBe($lockedAt);
});
