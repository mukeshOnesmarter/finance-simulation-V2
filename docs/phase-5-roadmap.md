# Phase 5 Roadmap and Decision Log

## 1. Phase 5 Purpose

Phase 4 delivered the full Corporate Finance Manufacturing workflow:

student decisions
-> faculty quarter close
-> `ManufacturingCFEngine`
-> persisted 125-field results
-> faculty and student financial statements
-> certification readiness
-> certificate records
-> certificate status and revocation

Phase 5 should focus on validation, durable outputs, and teaching analytics. The highest-value next work depends on whether authoritative Apps Script golden-run fixtures are available.

## 2. Current Verified Baseline

- Laravel Framework: 11.52.0
- Git status after Task 112: clean
- `C:\php83\php.exe artisan migrate:fresh --seed`: passed
- `C:\php83\php.exe artisan test --compact`: 1310 passed, 7379 assertions, 8 deprecated
- `npm run build`: passed

## 3. Phase 5 Priority Logic

Risk first:

- Golden-run validation de-risks engine formulas and statement outputs.
- Any formula calibration should be evidence-based and traceable to authoritative fixture output.

User-visible value second:

- Certificate PDF/download/email creates visible completion value after certificate records exist.
- This should build on the current certificate persistence and revocation foundation.

Operational polish third:

- Exports and print improvements improve teaching and administrative workflows.
- These should remain read-only and should not rerun the engine.

Teaching insight fourth:

- Faculty analytics dashboards are valuable, especially for classroom discussion and firm comparison.
- They should follow engine validation so insights are built on trusted numbers.

## 4. Recommended Phase 5 Branching Plan

### If Apps Script Fixtures Are Available

Batch 1: Golden-run validation

- Define fixture intake format.
- Add baseline scenario validation.
- Add supply-constrained scenario validation.
- Add distressed/auto-draw scenario validation.
- Record formula calibration notes and reconciliation decisions.

This path should be preferred if authoritative reference outputs are ready or close to ready.

### If Apps Script Fixtures Are Not Available

Batch 1: Certificate template/PDF foundation

- Start with certificate HTML template and data builder.
- Add generated status transition.
- Add faculty preview.
- Add student download later.
- Add email delivery later.

This path provides visible value while keeping golden-run calibration blocked until real reference data exists.

## 5. Proposed Task Sequence

### Golden-Run Path

- Task 114A - Golden-run fixture intake and validation harness
- Task 115A - Baseline Apps Script golden-run comparison
- Task 116A - Supply-constrained/LIFO/postponed golden-run comparison
- Task 117A - Distressed/auto-draw golden-run comparison
- Task 118A - Formula calibration / reconciliation notes

### Certificate Path If No Fixtures

- Task 114B - Certificate template data builder
- Task 115B - Certificate HTML preview
- Task 116B - Certificate PDF generation
- Task 117B - Student certificate download
- Task 118B - Certificate email delivery
- Task 119B - Public certificate verification

## 6. Deferred Items From Phase 4

- Golden-run Apps Script validation
- Formula calibration
- Balance-sheet invariant enforcement
- Certificate PDF/download/email/templates
- Certificate public verification
- Exports: PDF/CSV/Excel
- Faculty analytics dashboard
- Multi-quarter trend dashboards
- Quarter reopen/rerun governance
- Real-time/Reverb updates

## 7. Immediate Decision Needed

Before Task 114, decide whether authoritative Apps Script golden-run fixtures are available.

If yes, proceed with Task 114A.

If no, proceed with Task 114B.

This decision should be made explicitly before implementation starts so Phase 5 does not mix validation work with output-generation work.

## 8. Safety Rules for Phase 5

- Do not invent golden expected values.
- Do not recalibrate formulas without fixture evidence.
- Keep PDF, email, and download as separate tasks.
- Keep public certificate verification separate from student download.
- Keep export features read-only.
- Preserve student own-firm scoping.
- Preserve faculty assigned-course scoping.
- Do not rerun the engine from statement, export, certificate, or analytics pages unless a future explicit rerun workflow is designed and approved.

