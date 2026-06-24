<?php

namespace App\Support\Engines\GoldenRuns;

use App\Services\Engines\CorporateFinance\ManufacturingCFEngine;

class ManufacturingCfGoldenRunFixtureValidator
{
    private const REQUIRED_TOP_LEVEL_KEYS = [
        'name',
        'type',
        'source',
        'tolerance',
        'decisions',
        'expected',
    ];

    private const ALLOWED_TYPES = [
        'full',
        'partial',
    ];

    private const ALLOWED_SOURCES = [
        'apps_script',
    ];

    private const DECISION_CATEGORIES = [
        'forecasting',
        'pricing',
        'production',
        'sourcing',
        'quality',
        'logistics',
        'marketing',
        'notes_elections',
    ];

    /**
     * @param  array<string, mixed>  $fixture
     * @return array{valid: bool, errors: array<int, string>, type: string|null, expected_key_count: int}
     */
    public function validate(array $fixture): array
    {
        $errors = [];

        foreach (self::REQUIRED_TOP_LEVEL_KEYS as $key) {
            if (! array_key_exists($key, $fixture)) {
                $errors[] = "missing_required_key:{$key}";
            }
        }

        $type = is_string($fixture['type'] ?? null) ? $fixture['type'] : null;
        $expected = $fixture['expected'] ?? [];
        $expectedKeyCount = is_array($expected) ? count($expected) : 0;

        if (array_key_exists('name', $fixture) && (! is_string($fixture['name']) || trim($fixture['name']) === '')) {
            $errors[] = 'name_empty';
        }

        if (array_key_exists('type', $fixture) && (! is_string($fixture['type']) || ! in_array($fixture['type'], self::ALLOWED_TYPES, true))) {
            $errors[] = 'invalid_type';
        }

        if (array_key_exists('source', $fixture) && (! is_string($fixture['source']) || ! in_array($fixture['source'], self::ALLOWED_SOURCES, true))) {
            $errors[] = 'invalid_source';
        }

        if (array_key_exists('tolerance', $fixture) && (! is_numeric($fixture['tolerance']) || (float) $fixture['tolerance'] < 0)) {
            $errors[] = 'invalid_tolerance';
        }

        if (array_key_exists('decisions', $fixture)) {
            if (! is_array($fixture['decisions'])) {
                $errors[] = 'decisions_must_be_array';
            } else {
                foreach (array_keys($fixture['decisions']) as $category) {
                    if (! is_string($category) || ! in_array($category, self::DECISION_CATEGORIES, true)) {
                        $errors[] = "unknown_decision_category:{$category}";
                    }
                }
            }
        }

        if (array_key_exists('expected', $fixture)) {
            if (! is_array($fixture['expected'])) {
                $errors[] = 'expected_must_be_array';
            } else {
                $errors = array_merge($errors, $this->validateExpectedKeys($fixture['expected'], $type));
            }
        }

        return [
            'valid' => $errors === [],
            'errors' => $errors,
            'type' => $type,
            'expected_key_count' => $expectedKeyCount,
        ];
    }

    /**
     * @return array{valid: bool, errors: array<int, string>, type: string|null, expected_key_count: int}
     */
    public function validateFile(string $path): array
    {
        if (! is_file($path)) {
            return $this->result(false, ['file_not_found'], null, 0);
        }

        $contents = file_get_contents($path);

        if ($contents === false) {
            return $this->result(false, ['file_not_readable'], null, 0);
        }

        $fixture = json_decode($contents, true);

        if (json_last_error() !== JSON_ERROR_NONE) {
            return $this->result(false, ['invalid_json'], null, 0);
        }

        if (! is_array($fixture)) {
            return $this->result(false, ['fixture_root_must_be_object'], null, 0);
        }

        return $this->validate($fixture);
    }

    /**
     * @param  array<string, mixed>  $expected
     * @return array<int, string>
     */
    private function validateExpectedKeys(array $expected, ?string $type): array
    {
        $errors = [];
        $fieldKeys = ManufacturingCFEngine::FIELD_KEYS;
        $expectedKeys = array_keys($expected);
        $unknownKeys = array_values(array_diff($expectedKeys, $fieldKeys));

        foreach ($unknownKeys as $key) {
            $errors[] = "unknown_expected_key:{$key}";
        }

        if ($type === 'full') {
            $missingKeys = array_values(array_diff($fieldKeys, $expectedKeys));

            if ($missingKeys !== [] || $unknownKeys !== [] || count($expectedKeys) !== count($fieldKeys)) {
                $errors[] = 'full_expected_key_count_mismatch';
            }

            if ($missingKeys !== []) {
                $errors[] = 'full_missing_expected_keys:'.implode(',', $missingKeys);
            }

            if ($unknownKeys !== []) {
                $errors[] = 'full_extra_expected_keys:'.implode(',', $unknownKeys);
            }
        }

        return $errors;
    }

    /**
     * @param  array<int, string>  $errors
     * @return array{valid: bool, errors: array<int, string>, type: string|null, expected_key_count: int}
     */
    private function result(bool $valid, array $errors, ?string $type, int $expectedKeyCount): array
    {
        return [
            'valid' => $valid,
            'errors' => $errors,
            'type' => $type,
            'expected_key_count' => $expectedKeyCount,
        ];
    }
}
