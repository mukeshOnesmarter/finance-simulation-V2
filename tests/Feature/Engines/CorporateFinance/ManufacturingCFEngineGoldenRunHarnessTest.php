<?php

use App\Enums\CourseQuarterState;
use App\Enums\CourseState;
use App\Models\Course;
use App\Models\CourseQuarter;
use App\Models\EngineResult;
use App\Models\Firm;
use App\Models\FirmQuarterDecision;
use App\Models\Scenario;
use App\Services\Engines\CorporateFinance\ManufacturingCFEngine;
use App\Support\Engines\GoldenRuns\ManufacturingCfGoldenRunFixtureRepository;
use App\Support\Engines\GoldenRuns\ManufacturingCfGoldenRunFixtureValidator;
use Database\Seeders\CfManufacturingScenarioSeeder;
use Database\Seeders\ProductScenarioSeeder;

beforeEach(function () {
    $this->seed(ProductScenarioSeeder::class);
    $this->seed(CfManufacturingScenarioSeeder::class);
});

function manufacturingCfGoldenRunHarnessRepository(): ManufacturingCfGoldenRunFixtureRepository
{
    return new ManufacturingCfGoldenRunFixtureRepository(
        base_path('tests/Fixtures/engines/corporate_finance/manufacturing_cf'),
        app(ManufacturingCfGoldenRunFixtureValidator::class),
    );
}

function manufacturingCfGoldenRunHarnessScenario(): Scenario
{
    return Scenario::query()
        ->where('code', 'MANUFACTURING')
        ->whereHas('product', fn ($query) => $query->where('code', 'CF'))
        ->firstOrFail();
}

function manufacturingCfGoldenRunHarnessCourse(): Course
{
    return Course::factory()->create([
        'scenario_id' => manufacturingCfGoldenRunHarnessScenario()->id,
        'name' => 'Golden Run Harness Course',
        'state' => CourseState::ACTIVE,
    ]);
}

function manufacturingCfGoldenRunHarnessQuarter(Course $course): CourseQuarter
{
    return CourseQuarter::factory()->for($course)->create([
        'quarter_number' => 1,
        'state' => CourseQuarterState::CLOSED,
        'opened_at' => now()->subDays(2),
        'closed_at' => now()->subDay(),
    ]);
}

function manufacturingCfGoldenRunHarnessFirm(Course $course): Firm
{
    return Firm::factory()->for($course)->create([
        'firm_number' => 1,
        'name' => 'Golden Fixture Firm',
    ]);
}

function manufacturingCfGoldenRunHarnessApplyDecisions(CourseQuarter $quarter, Firm $firm, array $fixture): void
{
    foreach (($fixture['decisions'] ?? []) as $category => $decisions) {
        FirmQuarterDecision::factory()
            ->forCourseQuarter($quarter)
            ->forFirm($firm)
            ->create([
                'category' => $category,
                'decisions' => is_array($decisions) ? $decisions : [],
                'submitted_at' => now(),
            ]);
    }
}

function manufacturingCfGoldenRunHarnessCompareResults(array $actual, array $expected, float $tolerance): array
{
    $differences = [];

    foreach ($expected as $key => $expectedValue) {
        $actualValue = $actual[$key] ?? null;
        $difference = is_numeric($actualValue) && is_numeric($expectedValue)
            ? abs((float) $actualValue - (float) $expectedValue)
            : null;

        if ($difference === null || $difference > $tolerance) {
            $differences[] = [
                'key' => $key,
                'expected' => $expectedValue,
                'actual' => $actualValue,
                'difference' => $difference,
                'tolerance' => $tolerance,
            ];
        }
    }

    return $differences;
}

it('compares authoritative Apps Script golden-run fixtures when they are available', function () {
    $repository = manufacturingCfGoldenRunHarnessRepository();
    $fixtures = $repository->validFixtures();

    if ($fixtures === []) {
        $this->markTestSkipped('No authoritative Apps Script golden-run fixtures are available.');
    }

    foreach ($fixtures as $fixtureRecord) {
        $fixture = $fixtureRecord['fixture'];
        $course = manufacturingCfGoldenRunHarnessCourse();
        $quarter = manufacturingCfGoldenRunHarnessQuarter($course);
        $firm = manufacturingCfGoldenRunHarnessFirm($course);
        $engineResultCountBefore = EngineResult::query()->count();

        manufacturingCfGoldenRunHarnessApplyDecisions($quarter, $firm, $fixture);

        $results = app(ManufacturingCFEngine::class)->calculate($quarter);
        $actual = $results[$firm->id] ?? [];
        $expected = $fixture['expected'];
        $tolerance = (float) $fixture['tolerance'];
        $differences = manufacturingCfGoldenRunHarnessCompareResults($actual, $expected, $tolerance);

        expect($results)->toHaveKey($firm->id)
            ->and($actual)->toHaveCount(count(ManufacturingCFEngine::FIELD_KEYS))
            ->and(EngineResult::query()->count())->toBe($engineResultCountBefore);

        if ($fixture['type'] === 'full') {
            expect(array_keys($expected))->toBe(ManufacturingCFEngine::FIELD_KEYS);
        }

        $this->assertSame(
            [],
            $differences,
            json_encode([
                'fixture_name' => $fixture['name'] ?? null,
                'differences' => $differences,
            ], JSON_PRETTY_PRINT)
        );
    }
});
