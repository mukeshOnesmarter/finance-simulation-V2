# Apps Script Golden-Run Export Guide

## Purpose

This guide tells the Apps Script owner how to export authoritative golden-run fixtures for Laravel comparison.

Laravel output must not be used as golden expected values. Hand-entered expected values are not acceptable. Expected values must come directly from the Apps Script source output.

## Target Fixture Directory

Future fixture JSON files belong in:

```text
tests/Fixtures/engines/corporate_finance/manufacturing_cf/
```

Use one JSON file per scenario. Recommended filenames:

- `baseline-default.json`
- `supply-constrained-lifo-postponed.json`
- `distressed-auto-draw.json`

## Required JSON Shape

```json
{
  "name": "baseline-default",
  "type": "full",
  "source": "apps_script",
  "version": "apps-script-export-date-or-version",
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

Field meanings:

- `name`: Stable scenario name used in diagnostics.
- `type`: `full` or `partial`.
- `source`: Must be `apps_script`.
- `version`: Apps Script source version, workbook version, or export date.
- `tolerance`: Numeric comparison tolerance, such as `0.01`.
- `parameters`: Scenario parameters used by the Apps Script run.
- `decisions`: Firm decision inputs grouped by Laravel decision category.
- `expected`: Apps Script output map keyed by Laravel engine field keys.

## Full vs Partial Fixtures

Full fixtures must include all 125 `ManufacturingCFEngine::FIELD_KEYS` in `expected`. Full fixtures are preferred for final validation.

Partial fixtures may include only an authoritative subset of `FIELD_KEYS`. Partial fixtures are acceptable for early formula reconciliation, but they do not replace full golden-run coverage.

## Required Decision Categories

Decision categories should match Laravel category keys:

- `forecasting`
- `pricing`
- `production`
- `sourcing`
- `quality`
- `logistics`
- `marketing`
- `notes_elections`

Missing decision fields may fall back to Laravel defaults in the comparison harness. For best golden-run quality, include every Apps Script input actually used in the source run.

## Expected Output Field Keys

`expected` must use Laravel's 125 `FIELD_KEYS` exactly.

Rules:

- No extra keys.
- No renamed keys.
- Unknown expected keys fail validation.
- Full fixtures must include every field key.

The authoritative list is in:

```text
app/Services/Engines/CorporateFinance/ManufacturingCFEngine.php
```

## Recommended Scenarios

### A. Baseline/default scenario

Purpose:

- Validates the default path.
- Covers basic revenue, COGS, operating expense, balance sheet, and cash flow behavior.

### B. Supply-constrained / LIFO / postponed scenario

Purpose:

- Validates production constraint behavior.
- Validates LIFO reserve behavior.
- Validates FOB Shipping Point behavior.
- Validates postponed duty savings.
- Validates inventory and carrying cost behavior.

### C. Distressed / auto-draw scenario

Purpose:

- Validates negative profitability edge cases.
- Validates credit tiering.
- Validates auto-draw behavior.
- Validates cash flow, debt, and covenant behavior.

## Apps Script Export Procedure

1. Open the authoritative Apps Script workbook/source.
2. Select the scenario.
3. Record scenario parameters used in the Apps Script run.
4. Record firm decision inputs by category.
5. Run the Apps Script engine.
6. Export the final output map keyed by Laravel `FIELD_KEYS`.
7. Copy output values directly into `expected`.
8. Set `source` to `apps_script`.
9. Set `version` to the Apps Script source version or export date.
10. Save JSON in the fixture directory.
11. Run the Laravel fixture validator and harness.

## Laravel Validation Commands

```powershell
C:\php83\php.exe artisan test --filter=ManufacturingCfGoldenRunFixtureValidatorTest
C:\php83\php.exe artisan test --filter=ManufacturingCfGoldenRunFixtureRepositoryTest
C:\php83\php.exe artisan test --filter=ManufacturingCFEngineGoldenRunHarnessTest
C:\php83\php.exe artisan test --compact
```

The harness currently skips if no valid fixtures exist. Once JSON fixtures are added, the harness compares Laravel engine output to Apps Script expected values.

## Common Failure Causes

- Typo in an expected key.
- Missing `FIELD_KEYS` for a full fixture.
- Extra or unknown expected key.
- Invalid `source` value other than `apps_script`.
- Non-numeric tolerance.
- Decision category typo.
- Apps Script output from the wrong version.
- Values copied from Laravel instead of Apps Script.
- Hand-entered placeholder expected values.

## Non-Negotiable Rules

- Do not invent expected values.
- Do not use Laravel output as expected.
- Do not use guessed values.
- Do not silently round values unless Apps Script output is already rounded.
- Do not recalibrate formulas without fixture evidence.
- Do not mix multiple Apps Script versions in one fixture set without documenting version.

## Next Step After Fixtures Exist

Once fixtures are committed:

1. Run the golden harness.
2. Inspect diffs.
3. Classify differences as:
   - Laravel bug.
   - Apps Script/Laravel scope mismatch.
   - Rounding/tolerance issue.
   - Intentional model divergence.
4. Document reconciliation before changing formulas.
