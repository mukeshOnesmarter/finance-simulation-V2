# Phase 5 Golden-Run Fixture Intake

## Status

This scaffold defines how authoritative Apps Script golden-run fixtures should be added and validated later. No golden expected values are committed in this task.

Golden-run validation remains blocked until authoritative Apps Script outputs are available. Expected values must come from the source Apps Script workbook/export, not from Laravel, ManufacturingCFEngine, or hand-entered guesses.

## Fixture Location

Future fixtures belong in:

```text
tests/Fixtures/engines/corporate_finance/manufacturing_cf
```

The directory currently contains only `.gitkeep`.

## Fixture Shape

Each fixture JSON file should use this structure:

```json
{
  "name": "baseline",
  "type": "full",
  "source": "apps_script",
  "version": "v1",
  "tolerance": 0.01,
  "parameters": {},
  "decisions": {
    "forecasting": {},
    "pricing": {},
    "production": {},
    "sourcing": {},
    "quality": {},
    "logistics": {},
    "marketing": {},
    "notes_elections": {}
  },
  "expected": {}
}
```

Required top-level keys:

- `name`
- `type`
- `source`
- `tolerance`
- `decisions`
- `expected`

Allowed `type` values:

- `full`
- `partial`

Allowed `source` values:

- `apps_script`

## Full vs Partial Fixtures

A `full` fixture must include expected values for exactly every key in `ManufacturingCFEngine::FIELD_KEYS`. The current engine contract contains 125 fields.

A `partial` fixture may include a subset of `ManufacturingCFEngine::FIELD_KEYS`. Partial fixtures are useful for focused comparisons while a complete Apps Script export is still being prepared.

Both full and partial fixtures reject unknown expected keys. Unknown keys usually mean either the fixture was exported from the wrong version or the engine contract changed and needs an explicit review.

## Decisions

The fixture validator accepts these decision categories:

- `forecasting`
- `pricing`
- `production`
- `sourcing`
- `quality`
- `logistics`
- `marketing`
- `notes_elections`

Decision fields inside each category may be omitted because future comparison tests can apply application defaults. Unknown decision categories are rejected.

## Apps Script Export Guidance

When authoritative Apps Script outputs are ready:

1. Export the scenario inputs and expected output fields from Apps Script.
2. Preserve the Apps Script scenario name and source version in the fixture.
3. Copy the expected output values directly into `expected`.
4. Use `type: "full"` only when all 125 engine field values are present.
5. Use `type: "partial"` for source-approved subsets.
6. Do not fill missing values with Laravel output or inferred numbers.

## Recommended Scenarios

Start with these scenarios when Apps Script fixtures become available:

- Baseline/default scenario.
- Supply-constrained scenario including LIFO, FOB Shipping Point, and postponed production.
- Distressed scenario including auto-draw behavior.

These scenarios should be exported from the authoritative Apps Script source before they become golden fixtures.

## No Fake Expected Values

Golden values must not be invented. A fixture is only golden when its expected values come from an authoritative Apps Script output. Empty placeholders and `.gitkeep` are acceptable; synthetic expected values are not.

## Future Task 128A

Future Task 128A should consume this scaffold by:

1. Loading fixture JSON files from the fixture directory.
2. Validating each fixture with `ManufacturingCfGoldenRunFixtureValidator`.
3. Applying fixture decisions to a controlled course/quarter/firm setup.
4. Running `ManufacturingCFEngine` only inside explicit comparison tests.
5. Comparing engine output to fixture `expected` values within each fixture tolerance.
6. Reporting formula differences without recalibrating formulas unless the fixture evidence supports the change.

## Harness Behavior

The golden-run harness discovers `*.json` files in the fixture directory automatically. If the directory contains only `.gitkeep` or no valid JSON fixtures, the comparison test skips with:

```text
No authoritative Apps Script golden-run fixtures are available.
```

When authoritative fixture JSON files are added later, the harness validates them before comparison, applies fixture decisions to a controlled course/quarter/firm setup, runs `ManufacturingCFEngine::calculate()`, and compares only the expected keys provided by each fixture.

Do not commit non-authoritative fixtures. The harness exists so real Apps Script outputs can be introduced safely when they are available.
