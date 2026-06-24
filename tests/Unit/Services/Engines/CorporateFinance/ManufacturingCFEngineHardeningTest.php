<?php

use App\Enums\ProductCode;
use App\Enums\ScenarioCode;
use App\Models\Course;
use App\Models\CourseQuarter;
use App\Models\Firm;
use App\Models\FirmQuarterDecision;
use App\Models\Scenario;
use App\Models\ScenarioParameter;
use App\Services\Engines\CorporateFinance\ManufacturingCFEngine;
use Database\Seeders\CfManufacturingScenarioSeeder;
use Database\Seeders\ProductScenarioSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(Tests\TestCase::class, RefreshDatabase::class);

function manufacturingHardeningScenario(): Scenario
{
    test()->seed(ProductScenarioSeeder::class);
    test()->seed(CfManufacturingScenarioSeeder::class);

    return Scenario::query()
        ->where('code', ScenarioCode::MANUFACTURING->value)
        ->whereHas('product', fn ($query) => $query->where('code', ProductCode::CF->value))
        ->firstOrFail();
}

function manufacturingHardeningContext(int $firmCount = 1): array
{
    $course = Course::factory()->create([
        'scenario_id' => manufacturingHardeningScenario()->id,
        'name' => 'Manufacturing Hardening Course',
    ]);
    $quarter = CourseQuarter::factory()->for($course)->quarterNumber(1)->create();
    $firms = Firm::factory()
        ->count($firmCount)
        ->sequence(...array_map(fn (int $number): array => ['firm_number' => $number], range(1, $firmCount)))
        ->for($course)
        ->create();

    return compact('course', 'quarter', 'firms');
}

function manufacturingHardeningInvoke(string $method, mixed ...$args): mixed
{
    $reflection = new ReflectionMethod(ManufacturingCFEngine::class, $method);
    $reflection->setAccessible(true);

    return $reflection->invoke(app(ManufacturingCFEngine::class), ...$args);
}

function manufacturingHardeningLoadInputs(CourseQuarter $quarter, Firm $firm): array
{
    return manufacturingHardeningInvoke('loadFirmInputs', $quarter, $firm);
}

function manufacturingHardeningSetParameter(Scenario $scenario, string $key, int|float|string|bool $value): void
{
    ScenarioParameter::query()
        ->where('scenario_id', $scenario->id)
        ->where('parameter_key', $key)
        ->firstOrFail()
        ->forceFill(['parameter_value' => ['value' => $value]])
        ->save();
}

it('throws clearly when a required scenario parameter is missing', function () {
    expect(fn () => manufacturingHardeningInvoke('requiredParameter', [], 'p1_base_price'))
        ->toThrow(InvalidArgumentException::class, 'Missing required scenario parameter: p1_base_price');
});

it('throws clearly when a numeric scenario parameter is non numeric', function () {
    expect(fn () => manufacturingHardeningInvoke('requiredNumber', ['p1_base_price' => 'not numeric'], 'p1_base_price'))
        ->toThrow(InvalidArgumentException::class, 'Scenario parameter p1_base_price must be numeric.');
});

it('returns valid numeric scenario parameters as floats', function () {
    expect(manufacturingHardeningInvoke('requiredNumber', ['p1_base_price' => '500.25'], 'p1_base_price'))
        ->toBe(500.25);
});

it('uses input field defaults when a firm has no decision row for a category', function () {
    ['quarter' => $quarter, 'firms' => $firms] = manufacturingHardeningContext();

    $inputs = manufacturingHardeningLoadInputs($quarter, $firms->first());

    expect($inputs['decisions']['forecasting']['forecast_p1_r1'])->toBe(0)
        ->and($inputs['decisions']['pricing']['price_p1_r1'])->toBe(500);
});

it('merges partial stored decision values over input field defaults', function () {
    ['quarter' => $quarter, 'firms' => $firms] = manufacturingHardeningContext();
    $firm = $firms->first();

    FirmQuarterDecision::factory()
        ->forCourseQuarter($quarter)
        ->forFirm($firm)
        ->create([
            'category' => 'pricing',
            'decisions' => ['price_p1_r1' => 650],
        ]);

    $pricing = manufacturingHardeningLoadInputs($quarter, $firm)['decisions']['pricing'];

    expect($pricing['price_p1_r1'])->toBe(650)
        ->and($pricing['price_p1_r2'])->toBe(500)
        ->and($pricing['price_p2_r1'])->toBe(850);
});

it('resolves default_from_parameter through scenario parameters', function () {
    ['course' => $course, 'quarter' => $quarter, 'firms' => $firms] = manufacturingHardeningContext();
    manufacturingHardeningSetParameter($course->scenario, 'p1_base_price', 777);

    $pricing = manufacturingHardeningLoadInputs($quarter, $firms->first())['decisions']['pricing'];

    expect($pricing['price_p1_r1'])->toBe(777);
});

it('throws clearly when a default_from_parameter key is missing', function () {
    ['course' => $course, 'quarter' => $quarter, 'firms' => $firms] = manufacturingHardeningContext();
    ScenarioParameter::query()
        ->where('scenario_id', $course->scenario_id)
        ->where('parameter_key', 'p1_base_price')
        ->delete();

    expect(fn () => manufacturingHardeningLoadInputs($quarter, $firms->first()))
        ->toThrow(InvalidArgumentException::class, 'Missing required scenario parameter: p1_base_price');
});

it('rolls forward warranty style balances', function () {
    expect(manufacturingHardeningInvoke('rollForward', 100.0, 25.0, 10.0))->toBe([
        'open' => 100.0,
        'addition' => 25.0,
        'paid' => 10.0,
        'close' => 115.0,
    ]);
});

it('rolls forward from zero opening balances', function () {
    expect(manufacturingHardeningInvoke('rollForward', 0.0, 25.0, 10.0)['close'])->toBe(15.0);
});

it('allows roll-forward payments greater than additions', function () {
    expect(manufacturingHardeningInvoke('rollForward', 100.0, 10.0, 40.0)['close'])->toBe(70.0);
});

it('normalizes results to all field keys in exact order', function () {
    $result = manufacturingHardeningInvoke('normalizeResult', [
        'is_p1_rev' => 123,
        'n6_exc_close' => 456,
    ]);

    expect(array_keys($result))->toBe(ManufacturingCFEngine::FIELD_KEYS)
        ->and($result)->toHaveCount(125)
        ->and($result['is_p1_rev'])->toBe(123.0)
        ->and($result['n6_exc_close'])->toBe(456.0);
});

it('casts normalized integer values to floats', function () {
    $result = manufacturingHardeningInvoke('normalizeResult', ['is_p1_rev' => 123]);

    expect($result['is_p1_rev'])->toBeFloat();
});

it('rejects unknown normalized result fields', function () {
    expect(fn () => manufacturingHardeningInvoke('normalizeResult', ['is_p1_rev_typo' => 123]))
        ->toThrow(InvalidArgumentException::class, 'Unknown engine result field: is_p1_rev_typo');
});

it('calculate returns exactly 125 ordered keys for each firm', function () {
    ['quarter' => $quarter, 'firms' => $firms] = manufacturingHardeningContext(2);

    $results = app(ManufacturingCFEngine::class)->calculate($quarter);

    foreach ($firms as $firm) {
        expect(array_keys($results[$firm->id]))->toBe(ManufacturingCFEngine::FIELD_KEYS)
            ->and($results[$firm->id])->toHaveCount(125);
    }
});

it('returns balance sheet totals with assets liabilities equity and difference', function () {
    $result = manufacturingHardeningInvoke('normalizeResult', [
        'bs_cash' => 100,
        'bs_ar' => 50,
        'bs_inventory' => 25,
        'bs_prepaid' => 5,
        'bs_ppe_gross' => 200,
        'bs_accum_depr' => 20,
        'bs_rou' => 10,
        'bs_tech_net' => 30,
        'bs_ap' => 40,
        'bs_wages' => 5,
        'bs_mkt' => 3,
        'bs_warranty_res' => 2,
        'bs_sl_accrual' => 1,
        'bs_excise' => 4,
        'bs_curr_ltd' => 10,
        'bs_def_rev' => 6,
        'bs_ltd' => 70,
        'bs_lease' => 8,
        'bs_dtl' => 9,
        'bs_common' => 100,
        'bs_retained' => 60,
        'bs_curr_ni' => 20,
    ]);

    expect(manufacturingHardeningInvoke('balanceSheetTotals', $result))->toBe([
        'assets' => 400.0,
        'liabilities' => 158.0,
        'equity' => 180.0,
        'liabilities_and_equity' => 338.0,
        'difference' => 62.0,
    ]);
});

it('passes balance sheet reasonableness when difference is within tolerance', function () {
    $result = manufacturingHardeningInvoke('normalizeResult', [
        'bs_cash' => 100,
        'bs_common' => 99.5,
    ]);

    manufacturingHardeningInvoke('assertBalanceSheetReasonable', $result, 1.0);

    expect(true)->toBeTrue();
});

it('fails balance sheet reasonableness when difference exceeds tolerance', function () {
    $result = manufacturingHardeningInvoke('normalizeResult', [
        'bs_cash' => 100,
        'bs_common' => 98,
    ]);

    expect(fn () => manufacturingHardeningInvoke('assertBalanceSheetReasonable', $result, 1.0))
        ->toThrow(InvalidArgumentException::class, 'exceeds tolerance');
});

it('does not enforce balance sheet reasonableness during calculate yet', function () {
    ['course' => $course, 'quarter' => $quarter, 'firms' => $firms] = manufacturingHardeningContext();
    manufacturingHardeningSetParameter($course->scenario, 'starting_equity', 1);

    $result = app(ManufacturingCFEngine::class)->calculate($quarter)[$firms->first()->id];
    $totals = manufacturingHardeningInvoke('balanceSheetTotals', $result);

    expect(abs($totals['difference']))->toBeGreaterThan(1.0)
        ->and(array_keys($result))->toBe(ManufacturingCFEngine::FIELD_KEYS);
});

