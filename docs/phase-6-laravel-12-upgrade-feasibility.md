# Phase 6 Laravel 12 Upgrade Feasibility Audit

## 1. Title and Status

Status: Feasibility audit only. No Laravel upgrade was performed.

Current baseline:

- Laravel Framework 11.52.0
- Composer version 2.10.0
- PHP version 8.4.21 via `C:\php83\php.exe`
- Git status was clean before this audit
- Task 144A baseline: `C:\php83\php.exe artisan test --compact` reported 1544 passed, 1 skipped, 8565 assertions, 8 deprecated
- `npm run build`: passed

This document reviews the likely blast radius of a future Laravel 12 upgrade. It does not change `composer.json`, `composer.lock`, npm files, application code, tests, config, routes, or advisory-ignore policy.

## 2. Why This Audit Exists

Composer security remediation for Laravel 11 is currently blocked. Task 143 attempted a narrow Composer security update, but Composer refused available Laravel 11 candidates because they remain affected by active advisories.

The available policy paths are:

- Wait for a Laravel 11-compatible security patch.
- Temporarily ignore selected advisories after explicit security approval.
- Plan and execute a Laravel 12 upgrade in a separate, controlled task sequence.

Task 144B evaluates Laravel 12 feasibility without changing dependencies.

## 3. Current Direct Dependency Inventory

`composer show --direct` currently reports these direct packages:

| Package | Current version | Notes |
| --- | ---: | --- |
| `barryvdh/laravel-dompdf` | 3.1.2 | Certificate PDF rendering |
| `fakerphp/faker` | 1.24.1 | Development/testing |
| `laravel/breeze` | 2.4.1 | Auth scaffolding, dev dependency |
| `laravel/framework` | 11.52.0 | Current framework |
| `laravel/horizon` | 5.46.0 | Queue dashboard/config |
| `laravel/pint` | 1.29.1 | Development formatting |
| `laravel/pulse` | 1.7.3 | Observability package |
| `laravel/reverb` | 1.10.2 | WebSocket server |
| `laravel/sail` | 1.59.0 | Development environment |
| `laravel/telescope` | 5.20.0 | Development/debug assistant |
| `laravel/tinker` | 2.11.1 | REPL |
| `livewire/livewire` | 3.6.4 | Livewire UI components |
| `mockery/mockery` | 1.6.12 | Testing |
| `nunomaduro/collision` | 8.9.4 | Console/test error handling |
| `pestphp/pest` | 3.8.6 | Test framework |
| `pestphp/pest-plugin-laravel` | 3.2.0 | Laravel test integration |
| `spatie/laravel-activitylog` | 4.12.3 | Activity/audit logging |
| `spatie/laravel-backup` | 9.3.6 | Backup package |
| `spatie/laravel-ignition` | 2.12.0 | Development error page |
| `spatie/laravel-permission` | 6.25.0 | Roles/permissions |

Current root constraints that would need review in an actual Laravel 12 upgrade include:

- `laravel/framework`: `^11.0`
- `livewire/livewire`: pinned to `3.6.4`
- `laravel/horizon`: `^5.46`
- `laravel/pulse`: `^1.7`
- `laravel/reverb`: `^1.10`
- `laravel/telescope`: `^5.20`
- `pestphp/pest-plugin-laravel`: `^3.0`
- `spatie/laravel-activitylog`: `^4.12`
- `spatie/laravel-backup`: `^9.3`
- `spatie/laravel-permission`: `^6.25`

## 4. Laravel 12 Compatibility Signals

The `composer show <package> --all` inspection suggests that most current major package lines advertise Laravel 12-compatible constraints. This is only a signal, not proof that the app will work without changes.

| Package | Compatibility signal from Composer metadata | Likely action in Laravel 12 dry-run |
| --- | --- | --- |
| `laravel/framework` | Laravel 12 versions are available, including current 12.x releases | Root constraint must be changed from `^11.0` to an approved Laravel 12 constraint in a future branch |
| `laravel/horizon` | Current 5.x line allows Illuminate `^12.0` and also has newer 5.x/6.x lines | May work on current major; verify Horizon config, dashboard access, and worker behavior |
| `laravel/pulse` | Current 1.x line allows Illuminate `^12.0` and `^13.0` | Likely compatible, but Pulse dashboard/config should be smoke-tested |
| `laravel/reverb` | Current 1.x line allows Illuminate `^12.0` and `^13.0` | Likely compatible, but Reverb config/origin/security decisions remain separate production work |
| `laravel/telescope` | Current 5.x line allows `laravel/framework ^12.0` | Likely compatible, but Telescope access should remain restricted in production |
| `livewire/livewire` | Current 3.x line allows Illuminate `^12.0`; Livewire 4.x also exists | Current pinned `3.6.4` may be Composer-compatible, but a Livewire patch/minor update may be prudent before or during the upgrade |
| `spatie/laravel-permission` | Current 6.x line allows Illuminate `^12.0`; newer 7.x/8.x lines exist | Likely compatible, but authorization tests are high priority |
| `spatie/laravel-activitylog` | Current 4.x line allows Illuminate `^12.0`; 5.x exists | Likely compatible, but certificate audit-log tests are high priority |
| `spatie/laravel-backup` | Current 9.x line allows Illuminate `^12.0`; 10.x exists | Likely compatible, but backup config should be smoke-tested separately |
| `barryvdh/laravel-dompdf` | Current 3.1.x line allows Illuminate support `^12` and `^13.0` | Likely compatible, but certificate PDF generation must be fully regression-tested |
| `pestphp/pest-plugin-laravel` | Current 3.2.0 allows `laravel/framework ^11.39.1|^12.9.2` | Laravel 12 path likely requires Laravel `12.9.2` or newer; Pest 4/5 may be optional but not required by metadata |

Initial feasibility signal: Laravel 12 appears plausible without obvious mandatory package replacement, but the root framework constraint and possibly some pinned/minor package versions must be evaluated in a separate branch with Composer allowed to solve the dependency graph.

## 5. Application Surface Area Affected

A Laravel major upgrade could affect these areas:

- Auth / Breeze: login, registration-disabled posture, password flows, middleware, and generated Blade conventions.
- Livewire pages and tests: the app has many Livewire components and tests, including known brittle metadata assertion patterns that have needed cleanup before.
- Route model binding: course, quarter, certificate, and public verification route boundaries must remain stable.
- Middleware and policies: faculty assignment, co-faculty access, student ownership checks, admin-only denial behavior, and throttling.
- Spatie permissions: role/permission behavior is central to faculty/student/admin boundaries.
- Spatie activity logs: certificate issuance, PDF generation, email, revocation, and engine run audit logs must continue to record safe properties.
- Horizon: queue dashboard and worker assumptions must be verified if queue hardening proceeds.
- Reverb: broadcasting configuration and production origin restrictions need separate review.
- Pulse: observability config and dashboard access need separate review.
- Telescope: development/debug access must remain controlled and should not be exposed in production.
- Backup: backup config and filesystem/database dump behavior should be checked after dependency changes.
- DomPDF integration: certificate PDF generation, local/private storage, student download, and email attachment flows must be regression-tested.
- Pest tests: framework test helpers, Livewire test helpers, database refresh behavior, and assertion APIs may shift.
- Factories and migrations: factory states, UUID model behavior, and migration ordering should be verified.
- Queue/mail/storage config: production hardening docs currently assume current Laravel 11 behavior.
- Public certificate verification throttle: `throttle:10,1` must remain attached and effective.
- Financial results, certification, and analytics pages: these are the largest functional surfaces and must be fully covered by regression tests.

## 6. Test Suite Risk

Current test suite risk profile:

- The suite has 1544+ passing tests and one expected golden-run harness skip while no authoritative Apps Script fixtures exist.
- The suite contains many Livewire tests across faculty, student, certificate, statement, analytics, and public verification flows.
- Several previous cleanups fixed brittle Livewire-generated metadata assertions. More similar issues may appear after framework or Livewire changes.
- Local SQLite-backed Laravel tests should not be run in parallel because previous parallel runs have corrupted the local SQLite file.
- Current full-suite runtime is several minutes.
- During any upgrade, run tests sequentially and expect repeated focused-test passes before full-suite confirmation.

## 7. Upgrade Strategy Options

### Option A — Wait for Laravel 11 Patch

- Least risky application path.
- Preserves current framework behavior and avoids major-upgrade churn.
- May delay production readiness if advisories remain active.

### Option B — Laravel 12 Compatibility Dry-Run in Separate Branch

- Best next technical step if security pressure is high.
- Create a branch, change constraints there only, run Composer dependency solving, and inspect the plan before committing.
- Do not merge until migrate, full suite, build, and focused certificate/financial/analytics regression tests pass.
- Keep fixes narrow and do not mix feature work with the upgrade.

### Option C — Advisory Ignore with Time-Box

- Only acceptable after explicit security approval.
- Must document advisory IDs, rationale, reachability, compensating controls, owner, expiry/review date, and removal trigger.
- Not preferred unless deployment timeline requires accepting specific advisories temporarily.

## 8. Proposed Laravel 12 Upgrade Plan, If Approved

Recommended future tasks:

- Task 145A — Create Laravel 12 upgrade branch and dry-run Composer dependency plan
- Task 146A — Resolve Composer dependency constraints
- Task 147A — Run migration/build/test baseline on Laravel 12
- Task 148A — Fix Laravel 12 compatibility issues
- Task 149A — Full regression audit for financial results/certificates/analytics
- Task 150A — Laravel 12 upgrade handoff and security audit closeout

Suggested focused verification during the upgrade:

- Auth and registration-disabled tests
- Faculty/student route boundary tests
- Public certificate verification tests
- Student certificate status/download tests
- Certificate PDF generation/email/revocation/activity-log tests
- Faculty analytics overview/ranking/decision-impact tests
- Financial statement and firm comparison tests
- Golden-run harness skip behavior

## 9. Go / No-Go Criteria

Go criteria:

- Composer dependency plan keeps all critical packages compatible.
- Laravel remains within an approved 12.x target.
- Full suite passes.
- `npm run build` passes.
- No broad feature changes are mixed in.
- Public, certificate, financial, and analytics routes remain stable.
- Performance, queue, mail, and storage behavior remain unchanged unless explicitly approved.

No-go criteria:

- Upgrade requires a major Livewire rewrite.
- Upgrade breaks Spatie authorization or activity logging in unresolved ways.
- Upgrade breaks Horizon, Reverb, Pulse, Telescope, or Backup in unresolved ways.
- Upgrade breaks certificate PDF/email/download/public verification flows.
- Upgrade breaks financial result route boundaries or statement rendering.
- Upgrade requires large refactors beyond the security scope.
- Composer requires unrelated major package upgrades that cannot be reviewed safely in the same task.

## 10. Recommendation

Recommended posture:

- Keep waiting for a Laravel 11 security patch as the lowest-risk path if production timing allows.
- Start a Laravel 12 dry-run branch if security pressure remains high or if no Laravel 11 patch appears quickly.
- Keep advisory-ignore policy as a last resort and require explicit human approval before any ignore is added.
- NPM security patching can proceed independently only if it remains narrow and does not distract from the Composer production blocker. If deployment readiness is the priority, finish the Composer policy decision first.

Laravel 12 appears feasible enough to justify a dry-run branch, but not safe enough to perform directly on `master` without an approved upgrade task and full regression plan.

## 11. Verification

Commands for this task:

```powershell
C:\php83\php.exe artisan --version
composer --version
git status --short
composer show --direct
composer show laravel/framework --all
composer show laravel/horizon --all
composer show laravel/pulse --all
composer show laravel/reverb --all
composer show laravel/telescope --all
composer show livewire/livewire --all
composer show spatie/laravel-permission --all
composer show spatie/laravel-activitylog --all
composer show spatie/laravel-backup --all
composer show barryvdh/laravel-dompdf --all
composer show pestphp/pest-plugin-laravel --all
C:\php83\php.exe artisan test --compact
npm run build
git status --short
```

Expected task constraints:

- No dependency files changed.
- No app code changed.
- No tests changed.
- No advisory ignores added.
- Laravel remains 11.x during the audit.
