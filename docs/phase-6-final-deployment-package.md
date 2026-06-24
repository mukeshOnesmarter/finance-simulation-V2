# Phase 6 Final Deployment Package

## 1. Title and Status

Status: Deployment handoff package. No implementation changes in this task.

Current baseline:

- Laravel Framework 11.52.0
- `C:\php83\php.exe artisan test --compact`: 1551 passed, 1 skipped, 8730 assertions, 8 deprecated
- `npm run build`: passed
- Git status clean after Task 154

This package is intended for the developer or deployment owner preparing a production deployment.

## 2. Purpose

This document consolidates the production hardening roadmap, deployment checklist, go/no-go checklist, infrastructure decisions, security and dependency blockers, smoke tests, rollback notes, monitoring checklist, and backup checklist.

It is a handoff package only. It does not contain secrets, change configuration, run deployment commands, update dependencies, or change application behavior.

## 3. Current Application Readiness

Completed readiness:

- Phase 4 full decision to engine to statements to certification-record workflow is complete.
- Phase 5 certificate output and public verification are complete.
- Phase 5 faculty analytics are complete.
- Phase 6 production-readiness documentation and audits are complete.
- Production smoke test suite exists.
- Performance/N+1 audit exists with broad query-count guard tests.

Major covered workflows:

- Student decisions.
- Faculty quarter close.
- EngineResult persistence.
- Faculty and student financial statements.
- Faculty analytics overview, firm rankings, and decision impact review.
- Certificate issue, preview, PDF generation, student download, email, revocation, and public verification.

Remaining work is primarily production decision-making, dependency/security policy, infrastructure configuration, and deployment operation.

## 4. Current Verification Baseline

Latest known verification commands:

```powershell
C:\php83\php.exe artisan --version
C:\php83\php.exe artisan test --compact
npm run build
git status
```

Latest known outputs:

- `C:\php83\php.exe artisan --version`: Laravel Framework 11.52.0
- `C:\php83\php.exe artisan test --compact`: 1551 passed, 1 skipped, 8730 assertions, 8 deprecated
- `npm run build`: passed
- `git status`: clean after Task 154

Expected skip:

- One golden-run harness test is expected to skip until authoritative Apps Script fixtures exist.

## 5. Deployment Blockers

### A. Composer Security Advisories

Unresolved Laravel/Symfony advisories remain.

Current state:

- Composer audit reports active advisories in Laravel/Symfony packages.
- A narrow Laravel 11 patch attempt was blocked.
- No Composer advisory ignores are applied.
- Laravel 12 feasibility has been audited, but no upgrade has been performed.

Decision required:

- Wait for a safe Laravel 11 patch.
- Or approve temporary advisory ignores with documented owner, rationale, expiry, and compensating controls.
- Or approve and execute a Laravel 12 upgrade path with full regression.

This is the primary production go/no-go blocker.

### B. NPM Vite/esbuild Advisory

Current state:

- A Vite/esbuild moderate advisory remains.
- Safe patch/minor npm updates were applied.
- Vite 8 major upgrade was intentionally not applied.

Decision required:

- Defer with deployment controls if Vite dev server is not exposed and build environment risk is accepted.
- Or run a Vite major upgrade dry-run branch.

Do not run `npm audit fix --force` on the main branch.

### C. Infrastructure Decisions

Production decisions still required:

- Production database.
- Redis/cache/session/queue.
- Mail provider.
- Certificate storage disk.
- Backups.
- Monitoring.
- Optional service access for Horizon, Pulse, Telescope, and Reverb.

### D. Golden-Run Caveat

Current state:

- Golden-run validator, repository, and comparison harness exist.
- No authoritative Apps Script fixture JSON is committed.
- One golden-run harness test skips as expected.

Caveat:

- ManufacturingCFEngine formulas are internally tested but not externally golden-validated against Apps Script output.
- Product owner must accept this caveat if deploying before authoritative fixtures are supplied and reconciled.

## 6. Deployment Prerequisites

Before production deployment:

- Production domain ready.
- HTTPS ready.
- PostgreSQL provisioned.
- Redis decision made.
- Mail provider configured.
- Certificate storage disk decision made.
- Database backups configured.
- Certificate storage backups configured.
- Queue/Horizon decision made.
- Monitoring/logging provider selected.
- Production `.env` completed outside source control.
- `APP_KEY` set.
- `APP_ENV=production`.
- `APP_DEBUG=false`.
- `AUTH_REGISTRATION_ENABLED=false` unless explicitly approved otherwise.
- Horizon/Pulse/Telescope/Reverb access disabled or restricted.
- Composer advisory decision recorded.
- Vite/esbuild advisory decision recorded.
- Golden-run caveat accepted or fixtures supplied.

## 7. Build and Release Commands

Example production commands only. Do not run them from this document without deployment approval.

```bash
composer install --no-dev --optimize-autoloader
npm ci
npm run build
php artisan migrate --force
php artisan config:cache
php artisan route:cache
php artisan view:cache
php artisan queue:restart
```

Notes:

- Run `php artisan key:generate --force` only if `APP_KEY` is not already set through the production environment.
- Use `C:\php83\php.exe` for local Windows verification in this workspace.
- Production PHP command paths may differ.
- Run migrations only after backup and deployment approval.
- Run `php artisan queue:restart` only if queues/workers are used.
- Do not expose certificate PDFs through public storage during release.

## 8. Environment Variables Checklist

Reference `.env.example` for template guidance. Do not commit real values.

Production-required groups:

- App:
  - `APP_NAME`
  - `APP_ENV`
  - `APP_KEY`
  - `APP_DEBUG`
  - `APP_URL`
  - `APP_TIMEZONE`
- Auth and registration:
  - `AUTH_REGISTRATION_ENABLED`
  - invitation domain/scheme values if invitations are used
- Database:
  - `DB_CONNECTION`
  - `DB_HOST`
  - `DB_PORT`
  - `DB_DATABASE`
  - `DB_USERNAME`
  - `DB_PASSWORD`
- Cache/session/queue:
  - `CACHE_STORE`
  - `SESSION_DRIVER`
  - `SESSION_DOMAIN`
  - `SESSION_SECURE_COOKIE`
  - Redis values if Redis is used
  - `QUEUE_CONNECTION`
- Mail:
  - `MAIL_MAILER`
  - provider host/port/credentials if applicable
  - `MAIL_FROM_ADDRESS`
  - `MAIL_FROM_NAME`
- Filesystem and certificate storage:
  - `FILESYSTEM_DISK`
  - `CERTIFICATE_STORAGE_DISK`
  - `CERTIFICATE_STORAGE_PATH_PREFIX`
  - cloud/private disk credentials if selected
- Reverb:
  - `REVERB_*` values if enabled
  - restricted production origins
- Horizon/Pulse/Telescope:
  - enablement and access-policy values if used
- Backup:
  - backup disk, password, notification recipient, and provider values if enabled
- Monitoring provider:
  - DSN/key/token values if selected

## 9. Smoke Test Checklist

Manual smoke tests:

- Faculty login.
- Student login.
- Faculty course access.
- Student course/dashboard access.
- Quarter open/close.
- Student decision submit.
- EngineResult creation.
- Faculty statements.
- Student statements.
- Analytics overview.
- Firm rankings.
- Decision impact review.
- Certificate issue.
- Certificate preview.
- PDF generation.
- Student download.
- Certificate email delivery.
- Public verification.
- Revocation.
- Revoked download blocked.
- Revoked public verification shows revoked.

Run these in staging before production. Run them again in production after deployment if the deployment owner approves live smoke checks.

## 10. Automated Verification

Automated suites and coverage areas:

- Production smoke test suite:
  - financial workflow;
  - certificate workflow;
  - public/privacy boundaries;
  - representative no-side-effect checks.
- Performance/N+1 audit tests:
  - large-course analytics;
  - certificate management;
  - student dashboard query-count guard.
- Certificate output closeout tests.
- Public verification closeout tests.
- Faculty analytics closeout tests.
- Phase 4 final acceptance tests.
- Full suite:
  - `C:\php83\php.exe artisan test --compact`

Run automated tests sequentially for SQLite-backed local verification.

## 11. Rollback Plan

Before deployment:

- Take database backup.
- Take certificate PDF storage backup if PDFs exist.
- Record deployment artifact/version.
- Record current git commit.
- Confirm rollback owner.
- Confirm migration rollback risk.
- Confirm queue worker restart/rollback procedure.
- Confirm cache/config rollback procedure.

Rollback cautions:

- Database migration rollback can be riskier than restoring a backup.
- Certificate PDFs must remain aligned with restored certificate metadata.
- Queue workers should be restarted after rollback if queues are used.
- Cached config/routes/views may need clearing and rebuilding.
- Rollback decision owner must be named before deployment.

## 12. Monitoring and Backup

Pre-launch monitoring/backups:

- Application logs configured and monitored.
- Error monitoring provider selected.
- Queue and failed jobs monitored if queues are enabled.
- Mail failures monitored.
- Public verification rate-limit behavior watched.
- Certificate generation errors monitored.
- Certificate email errors monitored.
- Database backups configured.
- Certificate file backups configured.
- Backup restore drill completed in staging.

Do not treat backup existence as sufficient. Restore must be tested.

## 13. Ownership Checklist

| Area | Owner | Status | Notes |
| --- | --- | --- | --- |
| Deployment owner |  | Pending | Owns release window and final execution |
| Database owner |  | Pending | Owns PostgreSQL, migrations, backups, restore |
| Storage owner |  | Pending | Owns certificate PDF storage and file backups |
| Mail owner |  | Pending | Owns provider, sender domain, bounces, failures |
| Queue owner |  | Pending | Owns workers/Horizon if queues are enabled |
| Monitoring owner |  | Pending | Owns logs, errors, alerts, dashboards |
| Security/advisory owner |  | Pending | Owns Composer/Vite advisory decisions |
| Product go/no-go owner |  | Pending | Owns golden-run caveat and accepted product risks |
| Rollback owner |  | Pending | Owns rollback decision and execution |

Complete this table before production go/no-go approval.

## 14. Final Go/No-Go Record

Final Deployment Decision:

- Go / No-Go:
- Date:
- Git commit:
- Environment:
- Test baseline:
- Accepted risks:
- Security advisory decision:
- Golden-run caveat accepted:
- Infrastructure decisions approved:
- Rollback owner:
- Monitoring owner:
- Required follow-up tasks:

Do not treat informal approval as sufficient for dependency advisory acceptance. Composer advisory handling must be explicit.

## 15. Suggested Immediate Next Tasks

- Resolve Composer advisory decision.
- Decide Vite/esbuild path.
- Approve production infrastructure configuration.
- Run deployment dry run in staging.
- Execute manual smoke test in staging.
- Complete final go/no-go record.

## 16. Verification

Use the standard verification commands after this documentation-only task:

```powershell
C:\php83\php.exe artisan --version
C:\php83\php.exe artisan test --compact
npm run build
git status --short
```

Expected task constraints:

- No application code changed.
- No tests changed.
- No config or dependency changes.
- No `.env` or secrets changed.
- No queue, mail, storage, certificate, financial results, or deployment behavior changed.
