<?php

use App\Enums\ProductCode;
use App\Enums\ScenarioCode;
use App\Models\Course;
use App\Models\CourseQuarter;
use App\Models\EngineResult;
use App\Models\Firm;
use App\Models\Scenario;
use App\Models\User;
use App\Services\Engines\CorporateFinance\ManufacturingCFEngine;
use Database\Seeders\CfManufacturingScenarioSeeder;
use Database\Seeders\ProductScenarioSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;

uses(Tests\TestCase::class, RefreshDatabase::class);

function manufacturingEngineSectionKeys(string $prefix): array
{
    return array_values(array_filter(
        ManufacturingCFEngine::FIELD_KEYS,
        fn (string $key): bool => str_starts_with($key, $prefix),
    ));
}

function manufacturingEngineScenario(): Scenario
{
    test()->seed(ProductScenarioSeeder::class);
    test()->seed(CfManufacturingScenarioSeeder::class);

    return Scenario::query()
        ->where('code', ScenarioCode::MANUFACTURING->value)
        ->whereHas('product', fn ($query) => $query->where('code', ProductCode::CF->value))
        ->firstOrFail();
}

function manufacturingEngineCourse(): Course
{
    return Course::factory()->create([
        'scenario_id' => manufacturingEngineScenario()->id,
    ]);
}

it('defines the locked 125 field output contract by section', function () {
    $sectionCounts = [
        'is_' => 21,
        'bs_' => 22,
        'cf_' => 23,
        'n2_' => 9,
        'n3_' => 7,
        'n4_' => 14,
        'n5_' => 14,
        'n6_' => 15,
    ];

    expect(ManufacturingCFEngine::FIELD_KEYS)->toHaveCount(125)
        ->and(array_unique(ManufacturingCFEngine::FIELD_KEYS))->toHaveCount(125);

    foreach ($sectionCounts as $prefix => $expectedCount) {
        expect(manufacturingEngineSectionKeys($prefix))->toHaveCount($expectedCount);
    }

    $recognizedPrefixes = array_keys($sectionCounts);
    $keysWithRecognizedPrefixes = array_filter(
        ManufacturingCFEngine::FIELD_KEYS,
        fn (string $key): bool => collect($recognizedPrefixes)->contains(
            fn (string $prefix): bool => str_starts_with($key, $prefix),
        ),
    );

    expect(array_sum($sectionCounts))->toBe(125)
        ->and($keysWithRecognizedPrefixes)->toHaveCount(125);
});

it('calculates results for each firm in the quarter course without writing rows', function () {
    $course = manufacturingEngineCourse();
    $quarter = CourseQuarter::factory()->for($course)->create();
    $firms = Firm::factory()
        ->count(2)
        ->sequence(['firm_number' => 1], ['firm_number' => 2])
        ->for($course)
        ->create();

    $beforeCount = EngineResult::query()->count();

    $results = app(ManufacturingCFEngine::class)->calculate($quarter);

    expect($results)->toHaveCount(2)
        ->and(array_keys($results))->toEqualCanonicalizing($firms->pluck('id')->all())
        ->and(EngineResult::query()->count())->toBe($beforeCount);

    foreach ($results as $firmResult) {
        expect(array_keys($firmResult))->toBe(ManufacturingCFEngine::FIELD_KEYS)
            ->and($firmResult)->toHaveCount(125);
    }
});

it('returns an empty result map when the course has no firms', function () {
    $course = manufacturingEngineCourse();
    $quarter = CourseQuarter::factory()->for($course)->create();

    expect(app(ManufacturingCFEngine::class)->calculate($quarter))->toBe([]);
});

it('persists one engine result per calculated firm result', function () {
    $course = Course::factory()->create();
    $quarter = CourseQuarter::factory()->for($course)->create();
    $firmA = Firm::factory()->for($course)->firmNumber(1)->create();
    $firmB = Firm::factory()->for($course)->firmNumber(2)->create();
    $generatedBy = User::factory()->create();
    $generatedAt = now()->startOfSecond();
    Carbon::setTestNow($generatedAt);

    try {
        $resultA = array_fill_keys(ManufacturingCFEngine::FIELD_KEYS, 0.0);
        $resultB = array_fill_keys(ManufacturingCFEngine::FIELD_KEYS, 0.0);
        $resultA['is_p1_rev'] = 125.5;
        $resultB['bs_cash'] = 88.25;

        $persisted = app(ManufacturingCFEngine::class)->persistEngineResults($quarter, [
            $firmA->id => $resultA,
            $firmB->id => $resultB,
        ], $generatedBy);
    } finally {
        Carbon::setTestNow();
    }

    expect($persisted)->toHaveCount(2)
        ->and(EngineResult::query()->count())->toBe(2);

    $engineResultA = EngineResult::query()
        ->where('course_quarter_id', $quarter->id)
        ->where('firm_id', $firmA->id)
        ->firstOrFail();

    $engineResultB = EngineResult::query()
        ->where('course_quarter_id', $quarter->id)
        ->where('firm_id', $firmB->id)
        ->firstOrFail();

    expect($engineResultA->results)->toEqual($resultA)
        ->and($engineResultB->results)->toEqual($resultB)
        ->and($engineResultA->generated_at?->diffInSeconds($generatedAt))->toBeLessThanOrEqual(3.0)
        ->and($engineResultB->generated_at?->diffInSeconds($generatedAt))->toBeLessThanOrEqual(3.0)
        ->and($engineResultA->generated_by_user_id)->toBe($generatedBy->id)
        ->and($engineResultB->generated_by_user_id)->toBe($generatedBy->id);
});

it('persists null generated by user when no generator is provided', function () {
    $course = Course::factory()->create();
    $quarter = CourseQuarter::factory()->for($course)->create();
    $firm = Firm::factory()->for($course)->create();
    $result = array_fill_keys(ManufacturingCFEngine::FIELD_KEYS, 0.0);

    app(ManufacturingCFEngine::class)->persistEngineResults($quarter, [
        $firm->id => $result,
    ]);

    expect(EngineResult::query()->firstOrFail()->generated_by_user_id)->toBeNull();
});

it('persists idempotently and updates existing rows on rerun', function () {
    $course = Course::factory()->create();
    $quarter = CourseQuarter::factory()->for($course)->create();
    $firm = Firm::factory()->for($course)->create();
    $firstResult = array_fill_keys(ManufacturingCFEngine::FIELD_KEYS, 0.0);
    $secondResult = $firstResult;
    $secondResult['is_p1_rev'] = 999.0;

    $engine = app(ManufacturingCFEngine::class);
    $engine->persistEngineResults($quarter, [$firm->id => $firstResult]);
    $firstRow = EngineResult::query()->firstOrFail();

    $engine->persistEngineResults($quarter, [$firm->id => $secondResult]);

    $updatedRow = EngineResult::query()->firstOrFail();

    expect(EngineResult::query()->count())->toBe(1)
        ->and($updatedRow->id)->toBe($firstRow->id)
        ->and($updatedRow->results)->toEqual($secondResult)
        ->and($updatedRow->results['is_p1_rev'])->toEqual(999.0);
});

it('accepts an empty result set without creating rows', function () {
    $quarter = CourseQuarter::factory()->create();

    $persisted = app(ManufacturingCFEngine::class)->persistEngineResults($quarter, []);

    expect($persisted)->toHaveCount(0)
        ->and(EngineResult::query()->count())->toBe(0);
});

it('uses update or create semantics to respect the firm quarter unique constraint', function () {
    $course = Course::factory()->create();
    $quarter = CourseQuarter::factory()->for($course)->create();
    $firm = Firm::factory()->for($course)->create();
    $result = array_fill_keys(ManufacturingCFEngine::FIELD_KEYS, 0.0);

    $engine = app(ManufacturingCFEngine::class);

    $firstPersist = $engine->persistEngineResults($quarter, [$firm->id => $result]);
    $secondPersist = $engine->persistEngineResults($quarter, [$firm->id => $result]);

    expect($firstPersist->first()->id)->toBe($secondPersist->first()->id)
        ->and(EngineResult::query()
            ->where('course_quarter_id', $quarter->id)
            ->where('firm_id', $firm->id)
            ->count())->toBe(1);
});
