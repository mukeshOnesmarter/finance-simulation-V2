# Phase 5 Faculty Analytics Dashboard Plan

## Purpose

The app now has persisted `EngineResult` rows, statement rendering, firm comparison, and certification workflows. Faculty analytics should build on those results to support teaching, debriefing, and firm performance comparison.

This plan keeps analytics separate from formula calibration, exports, AI commentary, and student-facing analytics until the numeric dashboard layer is stable.

## Current Baseline

- Laravel Framework 11.52.0
- `C:\php83\php.exe artisan test --compact`: 1459 passed, 1 skipped, 8131 assertions, 8 deprecated
- `npm run build`: passed
- Golden-run harness exists but skips until authoritative Apps Script fixtures exist

## Guiding Principles

- Use persisted `EngineResult` rows only.
- Do not rerun `ManufacturingCFEngine` from analytics pages.
- Keep analytics read-only.
- Preserve faculty assigned-course scoping.
- Do not expose cross-firm analytics to students unless a future student-facing analytics design is approved.
- Avoid AI commentary until numeric dashboards are stable.
- Prefer transparent metrics over opaque scores.
- Golden-run validation should eventually confirm formula correctness before high-stakes analytics claims.

## Candidate Analytics Areas

### A. Financial Performance

- Net revenue
- Gross profit
- Operating income
- Net income
- Gross margin
- Operating margin
- Net margin
- Cash
- Debt
- Current ratio
- Debt-to-equity

### B. Operating Performance

- Units sold
- Production volume
- Inventory / ending inventory
- COGS composition
- Freight cost
- Inspection cost
- Warranty expense
- Service-level penalties

### C. Cash and Liquidity

- Operating cash flow
- Investing cash flow
- Financing cash flow
- Ending cash
- Auto-draw
- Debt balance
- Covenant ratios

### D. Decision-to-Outcome Review

- Pricing decisions versus revenue/margins
- Production decisions versus inventory/stockouts
- Sourcing decisions versus raw material cost/defect effects
- Logistics decisions versus freight/service-level penalties
- Quality decisions versus inspection/warranty

### E. Classroom Debrief Views

- Firm rankings
- Top/bottom performers by selected metric
- Side-by-side firm comparison
- Quarter summary
- "What drove performance" breakdowns

## Recommended Dashboard Pages

### Task 131D - Faculty Analytics Overview

- Course + quarter level summary.
- Cards for top net income, top revenue, top cash, highest debt, and best margin.
- Links to detailed dashboards.

### Task 132D - Faculty Firm Ranking Dashboard

- Sortable table of firms.
- Metric selector.
- Rankings by net income, revenue, margin, cash, operating cash flow, debt, and current ratio.

### Task 133D - Faculty Decision Impact Review

- Read-only review connecting decisions to outcomes.
- No AI commentary yet.
- Transparent metric explanations.

### Task 134D - Analytics Closeout Tests

- Route boundaries.
- No engine rerun.
- Faculty scoping.
- Read-only behavior.

## Metrics and Source Fields

| Metric | EngineResult source fields / formula |
| --- | --- |
| Gross Revenue | `is_p1_rev + is_p2_rev` |
| Net Revenue | `is_p1_rev + is_p2_rev - is_returns - is_rebates` |
| Total COGS | `is_raw_mat + is_labor + is_overhead - is_end_inv + is_lifo_adj + is_carry` |
| Gross Profit | `Net Revenue - Total COGS` |
| Total Operating Expenses | `is_marketing + is_freight + is_sl_penalties + is_excise + is_inspection + is_admin + is_warranty` |
| Operating Income | `Gross Profit - Total Operating Expenses` |
| Net Income | `Operating Income - is_interest - is_disposal - is_other - is_tax` |
| Gross Margin | `Gross Profit / Net Revenue` |
| Operating Margin | `Operating Income / Net Revenue` |
| Net Margin | `Net Income / Net Revenue` |
| Cash | `bs_cash` |
| Debt | `n5_balance` |
| Current Ratio | `n5_cov_curr` |
| Debt-to-Equity | `n5_cov_de` |
| Operating Cash Flow | `cf_net_income + cf_depr + cf_rou + cf_lifo - cf_ar_chg - cf_inv_chg - cf_prepaid_chg + cf_ap_chg + cf_accrued_chg + cf_warranty_chg + cf_def_rev_chg + cf_excise_chg` |
| Investing Cash Flow | `-cf_capex_mfg - cf_capex_tech - cf_capex_dc + cf_disposal` |
| Financing Cash Flow | `cf_borrow_proc - cf_borrow_repay - cf_lease_pmt + cf_equity` |
| Ending Cash | Cash flow convention: `cf_beg_cash + Operating Cash Flow + Investing Cash Flow + Financing Cash Flow`; compare with `bs_cash` |
| Auto-Draw | `n5_auto_draw` |
| Warranty Expense | `is_warranty` |
| Service-Level Penalties | `is_sl_penalties` |
| Freight Cost | `is_freight` |
| Inspection Cost | `is_inspection` |
| Ending Inventory | `bs_inventory` or note detail fields `n3_raw_mat + n3_wip + n3_fg + n3_in_transit` depending on dashboard purpose |

## Risk Notes

- Some formulas are still pending Apps Script golden-run validation.
- Analytics should label metrics as simulation outputs, not audited financial statements.
- Ranking metrics can be misleading if students have missing or invalid `EngineResult` rows.
- Missing or invalid result rows should show safe states.
- Avoid black-box composite scores until explicit scoring formulas are approved.
- Margin metrics must handle zero or negative net revenue safely.
- Debt and covenant metrics should be presented with clear labels because not every ratio is a "higher is better" ranking.

## Deferred Analytics Features

- AI-generated commentary.
- Student-facing analytics.
- Multi-quarter trend charts.
- Export to Excel/PDF.
- Benchmarking across courses.
- Instructor-configurable KPI weights.
- Formal grading integration.

## Recommended Next Implementation Task

### Task 131D - Faculty Analytics Overview

Recommended scope:

- Faculty-only.
- Read-only.
- Closed quarters only.
- Persisted `EngineResult` rows only.
- No AI commentary.
- No charts if not necessary; start with summary cards/table.
- No student access.

## Verification Commands

```powershell
C:\php83\php.exe artisan --version
C:\php83\php.exe artisan test --compact
npm run build
git status --short
```
