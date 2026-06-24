# Phase 4 Batch 2 Golden-Run Requirements

Task 88 cannot add ManufacturingCFEngine golden-run validation yet because the repository does not contain authoritative Apps Script reference outputs.

## Missing Reference Artifacts

Golden-run validation needs at least one complete authoritative reference scenario with:

- Scenario parameters used by the Apps Script run.
- Firm decisions for all engine-consumed categories:
  - forecasting
  - pricing
  - production
  - sourcing
  - quality
  - logistics
  - marketing
  - notes_elections
- Expected ManufacturingCFEngine output from Apps Script.
- Either all 125 `ManufacturingCFEngine::FIELD_KEYS` values, or a clearly labeled partial subset with authoritative expected values.
- Numeric tolerance to use for comparison, such as `0.01`.
- Metadata naming whether the fixture is a full golden fixture or a partial golden fixture.

No fake expected values should be created. Laravel-generated values are not golden reference values.

## Required Fixture Shape

Recommended JSON shape:

```json
{
  "name": "baseline",
  "type": "full",
  "source": "apps_script",
  "tolerance": 0.01,
  "parameters": {
    "p1_base_price": 500
  },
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
  "expected": {
    "is_p1_rev": 0
  }
}
```

### For a Full Fixture

- `type` should be `full`.
- `expected` must contain exactly all 125 `ManufacturingCFEngine::FIELD_KEYS`.
- The golden-run test should compare every field within the fixture tolerance.

### For a Partial Fixture

- `type` should be `partial`.
- `expected` may contain only authoritative keys.
- The golden-run test name and fixture metadata must clearly state that only listed keys are being validated.
- The test must not claim full engine parity.

## Apps Script Export Guidance

Export one JSON file per scenario from the Apps Script reference implementation:

1. Capture the scenario parameter map used by Apps Script.
2. Capture the firm decision payloads by category before the Apps Script engine runs.
3. Run the Apps Script engine for the target firm and quarter.
4. Export the resulting engine output as a flat map keyed by the same 125 field names used by `ManufacturingCFEngine::FIELD_KEYS`.
5. Include tolerance and metadata showing whether the fixture is full or partial.
6. Save the JSON under `tests/Fixtures/engines/corporate_finance/manufacturing_cf/`.

The export should preserve positive-magnitude sign conventions used by the current Laravel engine fields.

## Recommended Golden Scenarios

Baseline/default scenario:

- Default seeded scenario parameters.
- Default or minimal firm decisions.
- Expected output from Apps Script for all 125 fields if available.

Supply-constrained scenario:

- Demand above production capacity.
- LIFO inventory election.
- FOB Shipping Point procurement terms.
- Postponed production enabled.
- Supplier mix that exercises sourcing and inventory composition logic.

Distressed/auto-draw scenario:

- Loss-making or low-margin decisions.
- Cash shortfall below the minimum cash buffer.
- Auto-draw behavior exercised.
- Debt covenant and cash-flow fields included in the expected output.

## Balance Sheet Reconciliation

Task 87 added private helpers for balance-sheet diagnostics:

- `balanceSheetTotals()`
- `assertBalanceSheetReasonable()`

Golden-run tests should use these helpers diagnostically. If current simplified model assumptions do not reconcile the balance sheet within tolerance, the test should report the difference but not fail unless the Apps Script fixture explicitly expects reconciliation.

## Next Step To Unblock Task 88

Provide at least one authoritative Apps Script golden fixture using the JSON shape above. Once available, Task 88 can add:

- `tests/Feature/Engines/CorporateFinance/ManufacturingCFEngineGoldenRunTest.php`
- JSON fixtures under `tests/Fixtures/engines/corporate_finance/manufacturing_cf/`
- Full or partial field comparisons using tolerance
- Assertions that `calculate()` does not persist `EngineResult` rows
- Optional idempotent `persistEngineResults()` validation
