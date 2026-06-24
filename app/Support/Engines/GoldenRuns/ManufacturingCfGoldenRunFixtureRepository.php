<?php

namespace App\Support\Engines\GoldenRuns;

class ManufacturingCfGoldenRunFixtureRepository
{
    private ?array $diagnostics = null;

    /**
     * @param  non-empty-string  $fixtureDirectory
     */
    public function __construct(
        private readonly string $fixtureDirectory,
        private readonly ManufacturingCfGoldenRunFixtureValidator $validator,
    ) {}

    /**
     * @return array<int, array{path: string, fixture: array<string, mixed>, diagnostic: array<string, mixed>}>
     */
    public function all(): array
    {
        return $this->validFixtures();
    }

    /**
     * @return array<int, array{path: string, fixture: array<string, mixed>, diagnostic: array<string, mixed>}>
     */
    public function validFixtures(): array
    {
        $fixtures = [];

        foreach ($this->jsonPaths() as $path) {
            $diagnostic = $this->diagnosticForPath($path);

            if (! $diagnostic['valid']) {
                continue;
            }

            $fixture = $this->readJsonArray($path);

            if ($fixture === null) {
                continue;
            }

            $fixtures[] = [
                'path' => $path,
                'fixture' => $fixture,
                'diagnostic' => $diagnostic,
            ];
        }

        return $fixtures;
    }

    /**
     * @return array<int, array{path: string, valid: bool, errors: array<int, string>, fixture_name: string|null, type: string|null, expected_key_count: int}>
     */
    public function diagnostics(): array
    {
        if ($this->diagnostics !== null) {
            return $this->diagnostics;
        }

        $this->diagnostics = [];

        foreach ($this->jsonPaths() as $path) {
            $this->diagnostics[] = $this->diagnosticForPath($path);
        }

        return $this->diagnostics;
    }

    public function hasFixtures(): bool
    {
        return $this->jsonPaths() !== [];
    }

    /**
     * @return array<int, string>
     */
    private function jsonPaths(): array
    {
        if (! is_dir($this->fixtureDirectory)) {
            return [];
        }

        $paths = glob(rtrim($this->fixtureDirectory, DIRECTORY_SEPARATOR).'/*.json') ?: [];
        $paths = array_map(fn (string $path): string => realpath($path) ?: $path, $paths);
        sort($paths);

        return array_values($paths);
    }

    /**
     * @return array{path: string, valid: bool, errors: array<int, string>, fixture_name: string|null, type: string|null, expected_key_count: int}
     */
    private function diagnosticForPath(string $path): array
    {
        $result = $this->validator->validateFile($path);
        $fixture = $this->readJsonArray($path);

        return [
            'path' => $path,
            'valid' => $result['valid'],
            'errors' => $result['errors'],
            'fixture_name' => is_string($fixture['name'] ?? null) ? $fixture['name'] : null,
            'type' => $result['type'],
            'expected_key_count' => $result['expected_key_count'],
        ];
    }

    /**
     * @return array<string, mixed>|null
     */
    private function readJsonArray(string $path): ?array
    {
        $contents = is_file($path) ? file_get_contents($path) : false;

        if ($contents === false) {
            return null;
        }

        $decoded = json_decode($contents, true);

        return is_array($decoded) ? $decoded : null;
    }
}
