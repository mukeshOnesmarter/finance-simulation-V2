# CFX Closeout Handoff

## Purpose

FLEXEE CFX extends the Corporate Finance Manufacturing simulation into a three-level CFX workflow:

- Level 1 Build Phase
- Level 2 Acquire / Adversarial Phase
- Level 3 Finance / Post-Bid Phase

The completed implementation adds private student analysis, acquisition bids, faculty valuation and scoring review, Post-Bid financing/scoring, overall scoring, controlled publication, and workflow navigation while preserving the existing CF behavior path.

## Completed Scope

- L2-01 phase tracking: Added CFX phase fields on course quarters and `CfxPhaseService`.
- L2-02 CFX scenario config: Added CFX scenario configuration defaults, validation, persistence, and seeder integration.
- L2-03 Build disclosure transition: Added one-way Build disclosure state and quarter-close integration.
- L2-04 rival statement viewer: Added read-only cross-team statement service and student viewer/drill-down summaries.
- L2-05 target analysis workspace: Added private per-team, per-target analysis drafts and student workspace UI.
- L2-06 bid submission and locking: Added acquisition bids, student bid UI, and final Adversarial quarter locking.
- L2-07 DCF valuation baseline: Added DCF valuation service, intrinsic valuation persistence, and all-firm baseline run.
- L2-08 ground truth adjustment: Added faculty ground-truth adjustment service and faculty UI shell.
- L2-09 proximity scoring: Added bid proximity scoring and persisted bid score records.
- L2-10 reasoning grading: Added faculty reasoning grading service and faculty UI shell.
- L2-11 adversarial composite scoring and faculty review: Added adversarial composite scoring and rankings review UI.
- L3-12 financing impact and first Post-Bid transition hook: Added financing impact records/service and first Post-Bid application hook.
- L3-13 Post-Bid scoring and faculty review: Added capital structure, operational, composite Post-Bid scoring, and faculty review UI.
- L3-14 overall scoring and publication: Added overall CFX scoring, faculty review UI, and student final-results publication gate.
- L3-15 workflow navigation and smoke verification: Added faculty/student entry points and an end-to-end CFX smoke test.

## Key Services

- `CfxScenarioConfigService`: Normalizes, validates, reads, and persists CFX scenario configuration.
- `CfxPhaseService`: Resolves Build, Adversarial, and Post-Bid phase boundaries.
- `CfxTransitionService`: Stores and checks Build disclosure state.
- `CfxStatementViewerService`: Provides gated rival statement data after disclosure.
- `CfxTargetAnalysisWorkspaceService`: Manages private per-team target-analysis drafts.
- `CfxBidSubmissionService`: Validates, persists, retrieves, resubmits, and locks acquisition bids.
- `CfxDcfValuationService`: Computes and persists DCF baseline intrinsic valuations.
- `CfxGroundTruthAdjustmentService`: Applies faculty adjustments to intrinsic valuations.
- `CfxBidScoringService`: Computes proximity, reasoning, and adversarial composite scores.
- `CfxFinancingImpactService`: Applies acquisition financing impacts in the first Post-Bid quarter.
- `CfxPostBidScoringService`: Computes Post-Bid capital structure, operational, and composite scores.
- `CfxOverallScoringService`: Aggregates Build, Adversarial, and Post-Bid scores into overall CFX scores.
- `CfxFinalResultsPublicationService`: Publishes/unpublishes final CFX results to students.

## Key Persistence

Major CFX records:

- `acquisition_bids`
- `bid_scores`
- `intrinsic_valuations`
- `cfx_target_analysis_drafts`
- `cfx_financing_impacts`
- `cfx_post_bid_scores`
- `cfx_overall_scores`

Course-level state:

- `course.industry_config.cfx_state.build_disclosure_occurred`
- `course.industry_config.cfx_state.build_disclosure_at`
- `course.industry_config.cfx_state.build_disclosure_triggered_by_user_id`
- `course.industry_config.cfx_state.final_results_published`
- `course.industry_config.cfx_state.final_results_published_at`
- `course.industry_config.cfx_state.final_results_published_by_user_id`
- `course.industry_config.cfx_state.final_results_unpublished_at`
- `course.industry_config.cfx_state.final_results_unpublished_by_user_id`

## Faculty Workflow

Faculty can manage the CFX flow from the normal course and quarter management surfaces:

- Open and close quarters through the existing faculty quarter lifecycle.
- Build disclosure is triggered when the final Build quarter closes and all active firms have submitted or closed at least one decision for that quarter.
- Ground Truth Adjustments lets faculty review DCF baselines and adjust intrinsic valuations.
- Reasoning Grading lets faculty grade the four bid reasoning sections.
- Adversarial Rankings shows bid, ground truth, proximity, reasoning, and composite scores.
- Post-Bid Scores shows capital structure, operational, and composite Post-Bid results.
- Overall Scores shows Build, Adversarial, Post-Bid, and overall CFX scores.
- Overall Scores also includes final results publish/unpublish controls.

The faculty course page includes a CFX workflow panel for CFX courses only. Non-CFX courses do not show this panel.

## Student Workflow

Student CFX entry points are available from the student dashboard:

- Non-CFX students do not see the CFX workflow panel.
- Before Build disclosure, adversarial links remain locked.
- After Build disclosure, students can access Rival Statements, Target Analysis, and Bid Submission.
- Before final publication, Final Results remains locked.
- After final publication, students can see their own firm's final result and rank.

The student final-results page intentionally shows only the student's own firm result. It does not expose other firms' detailed audit data, raw `score_inputs`, or faculty-only controls.

## Scoring Summary

- DCF baseline valuation: Uses historical operating cash flows from persisted `EngineResult` payloads, configured projection horizon, WACC, and terminal growth.
- Ground truth adjustment: Faculty can apply positive, negative, or zero adjustments to intrinsic valuations. Adjusted value becomes the ground truth for bid scoring.
- Bid proximity score: Scores bid amount against adjusted ground truth using the exponential proximity formula.
- Reasoning score: Averages faculty grades across Weakness Signals, Hidden Value, Accounting Elections, and Valuation Method.
- Adversarial composite score: Combines proximity and reasoning using scenario-configured adversarial weights.
- Financing impact mechanics: Applies debt, equity, cash, auto-draw, or distress-mode financing impact to the bidding firm in the first Post-Bid quarter.
- Post-Bid capital structure score: Averages current ratio, debt-to-equity, interest coverage, operating margin, and cash coverage components.
- Post-Bid operational score: Combines revenue growth (30%), net margin (30%), current ratio (20%), and cash position (20%).
- Post-Bid composite score: Combines operational and capital structure scores using scenario-configured Post-Bid weights.
- Overall CFX score: Combines Build, Adversarial, and Post-Bid scores using scenario-configured overall weights.

## Verification

Final passing verification after L3-15B:

- `CfxEndToEndWorkflowSmokeTest`: 2 passed, 56 assertions
- `CfxWorkflowNavigationTest`: 8 passed, 56 assertions
- `CfxFinalResultsPublicationTest`: 11 passed, 42 assertions
- `CfxOverallScoringServiceTest`: 14 passed, 32 assertions
- `tests/Feature/Cfx --compact`: 368 passed, 1224 assertions
- `npm run build`: passed
- `git status --short`: clean after commit

Known caveat:

The all-at-once full suite may time out at 5 minutes in smaller local environments. Deployment readiness still requires a full PostgreSQL suite run on the intended database driver.

Verification 2 cleanup:

- Verification 2 observed 31 failing checks in the narrative summary; the detailed cleanup table covered 28 categorized failures plus 3 skipped/other items.
- Remediated the `CourseModelTest / industry_config` baseline issue by pointing the migration assertion at the current course creation migration and defaulting new course `industry_config` values to an empty array.
- Updated stale session-code, cash-buffer, route approval-list, and temporary-path assertions without changing verified CFX business behavior.
- Replaced the PostgreSQL-incompatible `HAVING` alias assertion with `havingRaw('count(*) > 1')`.
- Completed a raw SQL portability audit for `app`, `database`, and `routes`: no MySQL-only functions were found. The remaining application `whereRaw` usages are portable `lower(...)` uniqueness checks.
- Local cleanup verification passed for the focused failure groups, the CFX feature suite, and `npm run build`. PostgreSQL full-suite confirmation remains the deploy-readiness gate for a PHP runtime with `pdo_pgsql`.

Final Verification 2 seeded-readiness cleanup:

- Completed seeded CFX scenario readiness so `FLEXEE CFX Manufacturing` inherits the nine CF manufacturing decision categories and the full 118-parameter CF manufacturing set alongside its `cfx_config`.
- Added regression coverage that creates a seeded CFX course through the admin wizard, confirms 13 quarters and 117 decision enablement rows, deploys faculty firms, opens Q1, and closes Q1 without manual database intervention.
- Updated the decision enablement wizard to hide `Save and continue` when required quarters or scenario decision categories are missing.
- Re-ran the SQL portability audit against the changed seeders; no raw SQL or MySQL-specific constructs were introduced.

## Explicit Deferrals

The following were intentionally not included:

- Certificate integration
- LMS export
- Gradebook integration
- Public leaderboard beyond own final results
- Raw score audit visibility to students
- Target-company merger accounting
- Full production deployment hardening
- Broad engine rewrite

## Suggested Next Steps

- Run a QA/UAT walkthrough using a seeded or manually configured CFX scenario.
- Perform a faculty click-through review of all CFX workflow panels and faculty review pages.
- Perform a student click-through review of disclosure, analysis, bid, and final-results gates.
- Add optional production hardening around monitoring, observability, and operational recovery.
- Add optional certificate or gradebook integration if CFX scores should feed formal completion records.
- Add optional final-results export if faculty need offline reporting.
