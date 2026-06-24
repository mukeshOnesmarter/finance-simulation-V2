# Phase 6 Composer Advisory Decision Record

## 1. Title and Status

Status: Decision record only. No Composer changes were made in this task.

Current baseline:

- Laravel Framework 11.52.0
- Composer version 2.10.0
- PHP version 8.4.21 via `C:\php83\php.exe`
- `C:\php83\php.exe artisan test --compact`: 1551 passed, 1 skipped, 8730 assertions, 8 deprecated
- `npm run build`: passed
- Git status clean after Task 151

This document records the decision path for unresolved Composer security advisories. It does not update dependencies, add advisory ignores, or upgrade Laravel.

## 2. Problem Statement

Composer audit reports active advisories affecting Laravel and Symfony packages in the current Laravel 11 dependency graph.

Task 143 attempted a narrow Laravel 11 remediation command. Composer found Laravel 11 candidates, but refused them because the available Laravel 11 candidates were still affected by active security advisories. The task stopped without file changes.

This is now a production go/no-go decision rather than a routine package update. Before production deployment, the team must choose whether to wait for a safe Laravel 11 patch, approve a documented temporary advisory ignore policy, or pursue a Laravel 12 upgrade path.

## 3. Advisory Summary

The unresolved advisory set affects these packages:

- `laravel/framework`
- `symfony/http-foundation`
- `symfony/http-kernel`
- `symfony/mailer`
- `symfony/mime`
- `symfony/routing`
- `symfony/yaml`
- `symfony/polyfill-intl-idn`

Runtime-relevant advisories affect request handling, routing, URL generation, HTTP behavior, validation, email, and MIME handling. These areas are touched by public certificate verification, authenticated student downloads, faculty routes, certificate email delivery, and general Laravel request processing.

Lower-reachability advisories, such as the current Symfony YAML findings, still require explicit handling. They should not be ignored silently just because they appear less likely to be reached in normal application workflows.

## 4. Options Considered

### Option A - Wait for Laravel 11.x Security Patch

Pros:

- Lowest code risk.
- Preserves Laravel 11.
- Avoids advisory-ignore policy.
- Keeps remediation as a narrow dependency patch once an upstream release is available.

Cons:

- Timeline is uncertain.
- Production deployment remains blocked or conditional until a safe patch path exists.

### Option B - Temporary Advisory Ignore Policy

Pros:

- Allows deployment without a major framework upgrade.
- Can be time-boxed.
- Allows different treatment for high-reachability and lower-reachability advisories.

Cons:

- Requires explicit security and product-owner risk acceptance.
- Must document advisory IDs, rationale, reachability, compensating controls, expiry, and owner.
- Risky if advisories affect runtime-relevant framework, routing, or mail paths.

### Option C - Laravel 12 Upgrade Plan

Pros:

- Likely long-term resolution path.
- Aligns with the future Laravel package ecosystem.
- May clear advisory blockers if patched Laravel 11 releases lag.

Cons:

- Larger change than a security patch.
- Requires a separate branch and full regression.
- May reveal compatibility issues across Livewire, Horizon, Reverb, Pulse, Telescope, Spatie packages, DomPDF, Pest, deployment config, and existing Livewire-heavy tests.

## 5. Recommended Decision

Recommended path:

1. Do not add advisory ignores automatically.
2. Do not force Composer updates.
3. Do not upgrade Laravel inside a patch task.
4. Wait briefly for a safe Laravel 11.x patched release if deployment timing allows.
5. If deployment pressure is high, run a Laravel 12 dry-run branch.
6. Use temporary advisory ignores only with documented human approval, an expiry date, and a named owner.

This keeps production readiness honest: unresolved runtime-relevant advisories remain a blocker unless the team deliberately patches, upgrades, or accepts the risk.

## 6. Decision Record Template

Decision:

- Selected option:
- Date:
- Decision owner:
- Security reviewer:
- Deployment target:
- Accepted advisories, if any:
- Rationale:
- Expiry/review date:
- Required compensating controls:
- Follow-up task:
- Rollback/escalation plan:

Any accepted advisory should include the exact advisory ID, package, reachability assessment, and removal trigger. The normal removal trigger should be a safe upstream patch or completed Laravel upgrade with full verification.

## 7. Conditions for Go

Production may proceed only if one of these is true:

- Composer audit is clean.
- Advisory ignores are explicitly approved, documented, owned, time-boxed, and reflected in the deployment decision record.
- Laravel 12 upgrade is completed, the full suite passes, build passes, and the advisory state is resolved or explicitly documented.

## 8. Conditions for No-Go

Production should not proceed if any of these are true:

- An unreviewed runtime advisory remains.
- No owner accepts the residual risk.
- Laravel 12 dry-run fails without mitigation.
- An advisory ignore has no expiry or review owner.
- Production deployment lacks a rollback plan.
- Mail/routing/framework advisories are accepted informally without a written decision.

## 9. Next Recommended Tasks

- Task 153A - Retry Laravel 11 security patch if upstream release appears.
- Task 153B - Laravel 12 dry-run branch.
- Task 153C - Advisory ignore implementation only after approval.
- Task 154 - Production deployment decision record update.

## 10. Verification Commands

Use the standard verification commands after this documentation-only task:

```powershell
C:\php83\php.exe artisan --version
C:\php83\php.exe artisan test --compact
npm run build
git status --short
```

Expected task constraints:

- No Composer files changed.
- No npm files changed.
- No application code changed.
- No tests changed.
- No advisory ignores added.
- Laravel remains 11.x.
