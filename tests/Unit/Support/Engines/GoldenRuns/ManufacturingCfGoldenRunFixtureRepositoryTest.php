<?php

use App\Services\Engines\CorporateFinance\ManufacturingCFEngine;
use App\Support\Engines\GoldenRuns\ManufacturingCfGoldenRunFixtureRepository;
use App\Support\Engines\GoldenRuns\ManufacturingCfGoldenRunFixtureValidator;
use Tests\TestCase;

uses(TestCase::class);

function manufacturingCfGoldenRunRepository(string $directory): ManufacturingCfGoldenRunFixtureRepository
{
    return new ManufacturingCfGoldenRunFixtureRepository(
        $directory,
        app(ManufacturingCfGoldenRunFixtureValidator::class),
    );
}

function manufacturingCfGoldenRunRepositoryDirectory(): string
{
    $directory = sys_get_temp_dir().DIRECTORY_SEPARATOR.'golden-run-fixtures-'.bin2hex(random_bytes(6));
    mkdir($directory, 0777, true);

    return $directory;
}

function manufacturingCfGoldenRunRepositoryDeleteDirectory(string $directory): void
{
    if (! is_dir($directory)) {
        return;
    }

    foreach (array_merge(
        glob($directory.DIRECTORY_SEPARATOR.'*') ?: [],
        glob($directory.DIRECTORY_SEPARATOR.'.*') ?: [],
    ) as $path) {
        if (in_array(basename($path), ['.', '..'], true)) {
            continue;
        }

        if (is_file($path)) {
            unlink($path);
        }
    }

    rmdir($directory);
}

function manufacturingCfGoldenRunRepositoryFixture(array $overrides = []): array
{
    return array_replace_recursive([
        'name' => 'baseline',
        'type' => 'partial',
        'source' => 'apps_script',
        'version' => 'v1',
        'tolerance' => 0.01,
        'parameters' => [],
        'decisions' => [
            'forecasting' => [],
            'pricing' => [],
            'production' => [],
            'sourcing' => [],
            'quality' => [],
            'logistics' => [],
            'marketing' => [],
            'notes_elections' => [],
        ],
        'expected' => [
            ManufacturingCFEngine::FIELD_KEYS[0] => 100.0,
        ],
    ], $overrides);
}

function manufacturingCfGoldenRunRepositoryFullFixture(): array
{
    $fixture = manufacturingCfGoldenRunRepositoryFixture();
    $fixture['type'] = 'full';
    $fixture['expected'] = array_fill_keys(ManufacturingCFEngine::FIELD_KEYS, 1.0);

    return $fixture;
}

function manufacturingCfGoldenRunRepositoryWriteJson(string $directory, string $filename, array $fixture): string
{
    $path = $directory.DIRECTORY_SEPARATOR.$filename;
    file_put_contents($path, json_encode($fixture, JSON_THROW_ON_ERROR));

    return $path;
}

it('returns no fixtures for an empty fixture directory', function () {
    $directory = manufacturingCfGoldenRunRepositoryDirectory();

    try {
        $repository = manufacturingCfGoldenRunRepository($directory);

        expect($repository->hasFixtures())->toBeFalse()
            ->and($repository->validFixtures())->toBe([])
            ->and($repository->diagnostics())->toBe([]);
    } finally {
        manufacturingCfGoldenRunRepositoryDeleteDirectory($directory);
    }
});

it('returns no fixtures when the directory contains only gitkeep', function () {
    $directory = manufacturingCfGoldenRunRepositoryDirectory();

    try {
        file_put_contents($directory.DIRECTORY_SEPARATOR.'.gitkeep', '');

        $repository = manufacturingCfGoldenRunRepository($directory);

        expect($repository->hasFixtures())->toBeFalse()
            ->and($repository->all())->toBe([])
            ->and($repository->diagnostics())->toBe([]);
    } finally {
        manufacturingCfGoldenRunRepositoryDeleteDirectory($directory);
    }
});

it('ignores non-json files', function () {
    $directory = manufacturingCfGoldenRunRepositoryDirectory();

    try {
        file_put_contents($directory.DIRECTORY_SEPARATOR.'notes.txt', 'not a fixture');

        $repository = manufacturingCfGoldenRunRepository($directory);

        expect($repository->hasFixtures())->toBeFalse()
            ->and($repository->diagnostics())->toBe([]);
    } finally {
        manufacturingCfGoldenRunRepositoryDeleteDirectory($directory);
    }
});

it('loads and validates a valid partial fixture', function () {
    $directory = manufacturingCfGoldenRunRepositoryDirectory();

    try {
        $path = manufacturingCfGoldenRunRepositoryWriteJson($directory, 'baseline.json', manufacturingCfGoldenRunRepositoryFixture());

        $repository = manufacturingCfGoldenRunRepository($directory);
        $fixtures = $repository->validFixtures();
        $diagnostics = $repository->diagnostics();

        expect($repository->hasFixtures())->toBeTrue()
            ->and($fixtures)->toHaveCount(1)
            ->and(realpath($fixtures[0]['path']))->toBe(realpath($path))
            ->and($fixtures[0]['fixture']['name'])->toBe('baseline')
            ->and($diagnostics[0]['valid'])->toBeTrue()
            ->and($diagnostics[0]['fixture_name'])->toBe('baseline')
            ->and($diagnostics[0]['type'])->toBe('partial')
            ->and($diagnostics[0]['expected_key_count'])->toBe(1);
    } finally {
        manufacturingCfGoldenRunRepositoryDeleteDirectory($directory);
    }
});

it('loads and validates a valid full fixture', function () {
    $directory = manufacturingCfGoldenRunRepositoryDirectory();

    try {
        manufacturingCfGoldenRunRepositoryWriteJson($directory, 'full.json', manufacturingCfGoldenRunRepositoryFullFixture());

        $repository = manufacturingCfGoldenRunRepository($directory);
        $diagnostics = $repository->diagnostics();

        expect($repository->validFixtures())->toHaveCount(1)
            ->and($diagnostics[0]['valid'])->toBeTrue()
            ->and($diagnostics[0]['type'])->toBe('full')
            ->and($diagnostics[0]['expected_key_count'])->toBe(count(ManufacturingCFEngine::FIELD_KEYS));
    } finally {
        manufacturingCfGoldenRunRepositoryDeleteDirectory($directory);
    }
});

it('reports invalid json files in diagnostics', function () {
    $directory = manufacturingCfGoldenRunRepositoryDirectory();

    try {
        file_put_contents($directory.DIRECTORY_SEPARATOR.'broken.json', '{bad json');

        $repository = manufacturingCfGoldenRunRepository($directory);
        $diagnostics = $repository->diagnostics();

        expect($repository->hasFixtures())->toBeTrue()
            ->and($repository->validFixtures())->toBe([])
            ->and($diagnostics)->toHaveCount(1)
            ->and($diagnostics[0]['valid'])->toBeFalse()
            ->and($diagnostics[0]['errors'])->toContain('invalid_json');
    } finally {
        manufacturingCfGoldenRunRepositoryDeleteDirectory($directory);
    }
});

it('reports invalid fixture schema in diagnostics', function () {
    $directory = manufacturingCfGoldenRunRepositoryDirectory();

    try {
        manufacturingCfGoldenRunRepositoryWriteJson($directory, 'invalid.json', manufacturingCfGoldenRunRepositoryFixture([
            'source' => 'invented',
        ]));

        $repository = manufacturingCfGoldenRunRepository($directory);
        $diagnostics = $repository->diagnostics();

        expect($repository->validFixtures())->toBe([])
            ->and($diagnostics[0]['valid'])->toBeFalse()
            ->and($diagnostics[0]['fixture_name'])->toBe('baseline')
            ->and($diagnostics[0]['errors'])->toContain('invalid_source');
    } finally {
        manufacturingCfGoldenRunRepositoryDeleteDirectory($directory);
    }
});

it('returns hasFixtures false when no json fixtures exist', function () {
    $directory = manufacturingCfGoldenRunRepositoryDirectory();

    try {
        $repository = manufacturingCfGoldenRunRepository($directory);

        expect($repository->hasFixtures())->toBeFalse();
    } finally {
        manufacturingCfGoldenRunRepositoryDeleteDirectory($directory);
    }
});

it('returns hasFixtures true when at least one json fixture exists', function () {
    $directory = manufacturingCfGoldenRunRepositoryDirectory();

    try {
        manufacturingCfGoldenRunRepositoryWriteJson($directory, 'baseline.json', manufacturingCfGoldenRunRepositoryFixture());

        $repository = manufacturingCfGoldenRunRepository($directory);

        expect($repository->hasFixtures())->toBeTrue();
    } finally {
        manufacturingCfGoldenRunRepositoryDeleteDirectory($directory);
    }
});

it('does not run the manufacturing engine', function () {
    app()->instance(ManufacturingCFEngine::class, new class extends ManufacturingCFEngine
    {
        public function calculate(\App\Models\CourseQuarter $quarter): array
        {
            throw new RuntimeException('The fixture repository must not calculate engine results.');
        }
    });

    $directory = manufacturingCfGoldenRunRepositoryDirectory();

    try {
        manufacturingCfGoldenRunRepositoryWriteJson($directory, 'baseline.json', manufacturingCfGoldenRunRepositoryFixture());

        $repository = manufacturingCfGoldenRunRepository($directory);

        expect($repository->validFixtures())->toHaveCount(1)
            ->and($repository->diagnostics()[0]['valid'])->toBeTrue();
    } finally {
        manufacturingCfGoldenRunRepositoryDeleteDirectory($directory);
    }
});
