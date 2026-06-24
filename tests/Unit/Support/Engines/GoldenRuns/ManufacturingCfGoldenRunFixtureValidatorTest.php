<?php

use App\Services\Engines\CorporateFinance\ManufacturingCFEngine;
use App\Support\Engines\GoldenRuns\ManufacturingCfGoldenRunFixtureValidator;
use Tests\TestCase;

uses(TestCase::class);

function manufacturingCfGoldenRunValidator(): ManufacturingCfGoldenRunFixtureValidator
{
    return app(ManufacturingCfGoldenRunFixtureValidator::class);
}

function manufacturingCfGoldenRunFixture(array $overrides = []): array
{
    return array_replace_recursive([
        'name' => 'baseline',
        'type' => 'partial',
        'source' => 'apps_script',
        'version' => 'v1',
        'tolerance' => 0.01,
        'parameters' => [],
        'decisions' => manufacturingCfGoldenRunDecisionCategories(),
        'expected' => [
            ManufacturingCFEngine::FIELD_KEYS[0] => 100.0,
        ],
    ], $overrides);
}

function manufacturingCfGoldenRunDecisionCategories(): array
{
    return [
        'forecasting' => [],
        'pricing' => [],
        'production' => [],
        'sourcing' => [],
        'quality' => [],
        'logistics' => [],
        'marketing' => [],
        'notes_elections' => [],
    ];
}

function manufacturingCfGoldenRunFullExpected(): array
{
    return array_fill_keys(ManufacturingCFEngine::FIELD_KEYS, 1.0);
}

it('passes a valid partial fixture', function () {
    $result = manufacturingCfGoldenRunValidator()->validate(manufacturingCfGoldenRunFixture());

    expect($result['valid'])->toBeTrue()
        ->and($result['type'])->toBe('partial')
        ->and($result['expected_key_count'])->toBe(1)
        ->and($result['errors'])->toBe([]);
});

it('passes a valid full fixture when expected has all engine field keys', function () {
    $result = manufacturingCfGoldenRunValidator()->validate(manufacturingCfGoldenRunFixture([
        'type' => 'full',
        'expected' => manufacturingCfGoldenRunFullExpected(),
    ]));

    expect($result['valid'])->toBeTrue()
        ->and($result['type'])->toBe('full')
        ->and($result['expected_key_count'])->toBe(count(ManufacturingCFEngine::FIELD_KEYS));
});

it('fails when required top-level keys are missing', function () {
    $fixture = manufacturingCfGoldenRunFixture();
    unset($fixture['name'], $fixture['expected']);

    $result = manufacturingCfGoldenRunValidator()->validate($fixture);

    expect($result['valid'])->toBeFalse()
        ->and($result['errors'])->toContain('missing_required_key:name', 'missing_required_key:expected');
});

it('fails invalid type values', function () {
    $result = manufacturingCfGoldenRunValidator()->validate(manufacturingCfGoldenRunFixture([
        'type' => 'baseline',
    ]));

    expect($result['valid'])->toBeFalse()
        ->and($result['errors'])->toContain('invalid_type');
});

it('fails invalid source values', function () {
    $result = manufacturingCfGoldenRunValidator()->validate(manufacturingCfGoldenRunFixture([
        'source' => 'spreadsheet_guess',
    ]));

    expect($result['valid'])->toBeFalse()
        ->and($result['errors'])->toContain('invalid_source');
});

it('fails negative tolerance values', function () {
    $result = manufacturingCfGoldenRunValidator()->validate(manufacturingCfGoldenRunFixture([
        'tolerance' => -0.01,
    ]));

    expect($result['valid'])->toBeFalse()
        ->and($result['errors'])->toContain('invalid_tolerance');
});

it('fails non-numeric tolerance values', function () {
    $result = manufacturingCfGoldenRunValidator()->validate(manufacturingCfGoldenRunFixture([
        'tolerance' => 'tight',
    ]));

    expect($result['valid'])->toBeFalse()
        ->and($result['errors'])->toContain('invalid_tolerance');
});

it('fails unknown expected keys', function () {
    $result = manufacturingCfGoldenRunValidator()->validate(manufacturingCfGoldenRunFixture([
        'expected' => [
            'not_a_field_key' => 1.0,
        ],
    ]));

    expect($result['valid'])->toBeFalse()
        ->and($result['errors'])->toContain('unknown_expected_key:not_a_field_key');
});

it('fails a full fixture with missing expected keys', function () {
    $expected = manufacturingCfGoldenRunFullExpected();
    unset($expected[ManufacturingCFEngine::FIELD_KEYS[0]]);

    $fixture = manufacturingCfGoldenRunFixture();
    $fixture['type'] = 'full';
    $fixture['expected'] = $expected;

    $result = manufacturingCfGoldenRunValidator()->validate($fixture);

    expect($result['valid'])->toBeFalse()
        ->and($result['errors'])->toContain('full_expected_key_count_mismatch')
        ->and(implode('|', $result['errors']))->toContain('full_missing_expected_keys:');
});

it('fails a full fixture with an extra expected key', function () {
    $expected = manufacturingCfGoldenRunFullExpected();
    $expected['not_a_field_key'] = 1.0;

    $result = manufacturingCfGoldenRunValidator()->validate(manufacturingCfGoldenRunFixture([
        'type' => 'full',
        'expected' => $expected,
    ]));

    expect($result['valid'])->toBeFalse()
        ->and($result['errors'])->toContain('unknown_expected_key:not_a_field_key')
        ->and($result['errors'])->toContain('full_expected_key_count_mismatch')
        ->and($result['errors'])->toContain('full_extra_expected_keys:not_a_field_key');
});

it('passes a partial fixture with a known expected subset', function () {
    $result = manufacturingCfGoldenRunValidator()->validate(manufacturingCfGoldenRunFixture([
        'expected' => [
            ManufacturingCFEngine::FIELD_KEYS[0] => 1.0,
            ManufacturingCFEngine::FIELD_KEYS[1] => 2.0,
        ],
    ]));

    expect($result['valid'])->toBeTrue()
        ->and($result['expected_key_count'])->toBe(2);
});

it('fails unknown decision categories', function () {
    $result = manufacturingCfGoldenRunValidator()->validate(manufacturingCfGoldenRunFixture([
        'decisions' => array_merge(manufacturingCfGoldenRunDecisionCategories(), [
            'research_and_development' => [],
        ]),
    ]));

    expect($result['valid'])->toBeFalse()
        ->and($result['errors'])->toContain('unknown_decision_category:research_and_development');
});

it('passes known decision categories', function () {
    $result = manufacturingCfGoldenRunValidator()->validate(manufacturingCfGoldenRunFixture([
        'decisions' => manufacturingCfGoldenRunDecisionCategories(),
    ]));

    expect($result['valid'])->toBeTrue();
});

it('fails empty names', function () {
    $result = manufacturingCfGoldenRunValidator()->validate(manufacturingCfGoldenRunFixture([
        'name' => '   ',
    ]));

    expect($result['valid'])->toBeFalse()
        ->and($result['errors'])->toContain('name_empty');
});

it('reads a valid JSON fixture from disk', function () {
    $path = tempnam(sys_get_temp_dir(), 'golden-fixture-');

    try {
        file_put_contents($path, json_encode(manufacturingCfGoldenRunFixture(), JSON_THROW_ON_ERROR));

        $result = manufacturingCfGoldenRunValidator()->validateFile($path);

        expect($result['valid'])->toBeTrue();
    } finally {
        if (is_string($path) && is_file($path)) {
            unlink($path);
        }
    }
});

it('fails invalid JSON files safely', function () {
    $path = tempnam(sys_get_temp_dir(), 'golden-fixture-');

    try {
        file_put_contents($path, '{not valid json');

        $result = manufacturingCfGoldenRunValidator()->validateFile($path);

        expect($result['valid'])->toBeFalse()
            ->and($result['errors'])->toContain('invalid_json');
    } finally {
        if (is_string($path) && is_file($path)) {
            unlink($path);
        }
    }
});

it('does not run the manufacturing engine', function () {
    app()->instance(ManufacturingCFEngine::class, new class extends ManufacturingCFEngine
    {
        public function calculate(\App\Models\CourseQuarter $quarter): array
        {
            throw new RuntimeException('The fixture validator must not calculate engine results.');
        }
    });

    $result = manufacturingCfGoldenRunValidator()->validate(manufacturingCfGoldenRunFixture());

    expect($result['valid'])->toBeTrue();
});
