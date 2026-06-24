# Phase 6 Production Go/No-Go Checklist

## 1. Title and Status

Status: Deployment decision checklist. No implementation changes in this task.

Current baseline:

- Laravel Framework 11.52.0
- `C:\php83\php.exe artisan test --compact`: 1551 passed, 1 skipped, 8730 assertions, 8 deprecated
- `npm run build`: passed
- Git status clean after Task 150

Use this checklist before any production deployment decision.

## 2. Go/No-Go Summary

| Area | Current Status | Go/No-Go | Required Decision |
| --- | --- | --- | --- |
| Application workflow | Production smoke suite covers login-adjacent role flows, decisions, quarter close, statements, certificates, public verification, and no-side-effect checks | GO from app perspective | Confirm smoke baseline is current at deployment commit |
| Financial results workflow | Statements, notes, result hubs, route boundaries, and smoke path are covered | GO with golden-run caveat | Product owner must accept formula-validation caveat until Apps Script fixtures exist |
| Certificate workflow | Issue, PDF generation, student download, email, revocation, public verification, and activity logs are covered | GO from app perspective | Confirm production storage/mail decisions |
| Public verification | Exact lookup, throttling, revoked status, and privacy filtering are covered | GO from privacy/scoping perspective | Keep exact lookup and no public PDF/download policy |
| Production environment | `.env.example` and deployment checklist exist | PENDING | Complete production `.env` without committing secrets |
| Database | PostgreSQL target documented | PENDING | Provision PostgreSQL and run migrations |
| Cache/session | Redis/database decision documented | PENDING | Choose and configure production cache/session drivers |
| Queue/mail | Queue/mail readiness and certificate mail plan documented | PENDING | Choose queue mode, workers/Horizon, and mail provider |
| Certificate storage | Config centralized with private local default | PENDING | Choose durable private storage disk and backup plan |
| Backups | Backup expectations documented | PENDING | Configure and restore-test database/file backups |
| Dependency security | Composer advisories remain unresolved | NO-GO | Decide Laravel 11 patch, advisory ignore policy, or Laravel 12 plan |
| Frontend build security | Vite/esbuild moderate advisory remains | CONDITIONAL | Decide defer-with-control or Vite major dry-run |
| Golden-run validation | Harness exists but skips until authoritative fixtures exist | CONDITIONAL | Product owner accepts caveat or delays deployment for fixtures |
| Monitoring/logging | Activity logs exist for certificate output; broader monitoring is planned | PENDING | Configure logs, errors, queues, mail, backups, and alerting |
| Performance/N+1 | Smoke/performance guard tests exist; no immediate blocker found | GO for current course sizes | Revisit pagination/optimization for larger cohorts |

## 3. Required Go Decisions

Before production, explicitly decide:

- Composer advisory policy:
  - wait for Laravel 11 patch, or
  - approve temporary advisory ignores, or
  - approve Laravel 12 upgrade plan.
- npm/Vite advisory policy:
  - defer with documented deployment control, or
  - run Vite major upgrade branch.
- Production database selection and credentials.
- Redis/cache/session/queue decision.
- Mail provider and verified sender domain.
- Certificate storage disk.
- Backup strategy.
- Horizon/Pulse/Telescope/Reverb access policy.
- Monitoring and error reporting.
- Golden-run validation acceptance caveat.

## 4. Application Readiness

Completed and covered workflows:

- Student decision submission.
- Faculty quarter close.
- EngineResult persistence.
- Faculty and student statements/notes.
- Faculty analytics overview, rankings, and decision impact review.
- Certificate issue, PDF generation, student download, email, and revocation.
- Public certificate verification.
- Production smoke tests across financial workflow, certificate workflow, privacy boundaries, and read-only no-side-effect pages.

Application workflows are in a strong test-covered state. Remaining blockers are dependency/security and infrastructure decisions.

## 5. Security Readiness

Production checklist:

- `APP_DEBUG=false`.
- Registration disabled unless explicitly approved.
- Secure cookies under HTTPS.
- Public verification throttled.
- Public verification privacy-filtered.
- Student downloads authenticated only.
- Raw EngineResult diagnostics faculty-only.
- Certificate PDFs private and app-mediated.
- Activity logs for certificate issuance, PDF generation, email delivery, and revocation.

Do not expose certificate PDFs through public storage or direct URLs without an approved redesign.

## 6. Dependency Security Decision

Composer advisories remain the primary production blocker.

Current state:

- Laravel/Symfony advisories remain unresolved.
- Narrow Laravel 11 patch attempt was blocked by active advisories.
- Laravel 12 feasibility is documented.
- No Composer advisory ignores are applied.

Decision required before production:

- Wait for safe Laravel 11 security release, or
- approve documented temporary advisory ignores, or
- approve Laravel 12 upgrade path and full regression verification.

NPM:

- Vite/esbuild moderate advisory remains.
- Patch/minor npm updates were applied.
- Vite major upgrade feasibility is documented.
- Decision required: defer with deployment controls or upgrade in a branch.

## 7. Golden-Run Validation Caveat

Current state:

- Golden-run fixture validator exists.
- Golden-run fixture repository exists.
- Golden-run comparison harness exists.
- No authoritative Apps Script fixtures are committed.
- One harness test skips as expected until fixtures exist.

Caveat:

- Formulas are simulation-tested by Laravel tests but not externally golden-validated against Apps Script output.
- Product owner must explicitly accept this caveat if deploying before authoritative Apps Script fixtures are supplied and reconciled.

## 8. Infrastructure Readiness Checklist

Before deployment:

- Production `.env` complete.
- `APP_KEY` set.
- `APP_ENV=production`.
- `APP_DEBUG=false`.
- `APP_URL` correct.
- HTTPS/domain configured.
- PostgreSQL provisioned.
- Database credentials configured.
- Migrations run.
- Redis provisioned if selected.
- Cache/session drivers configured.
- Queue connection selected.
- Queue workers/Horizon configured if queues are enabled.
- Scheduler/cron configured.
- Mail provider configured.
- Sender domain verified.
- Certificate storage disk configured.
- Certificate PDF storage remains private.
- Database backups configured and restore-tested.
- Certificate PDF storage backups configured if PDFs exist.
- Logs and monitoring configured.
- Error reporting configured.
- Horizon/Pulse/Telescope/Reverb access restricted or disabled in production.

## 9. Final Manual Smoke Checklist

Manually verify:

- Faculty login.
- Student login.
- Course access.
- Student decision submit.
- Quarter close.
- EngineResult creation.
- Faculty statements.
- Student statements.
- Analytics overview.
- Firm rankings.
- Decision impact review.
- Certificate issuance.
- PDF generation.
- Student download.
- Certificate email.
- Public verification.
- Revocation.
- Revoked download blocked.
- Revoked public verification shows revoked.

## 10. Deployment Decision Record Template

Deployment Decision:

- Go / No-Go:
- Date:
- Decision owner:
- Environment:
- Git commit:
- Test baseline:
- Known accepted risks:
- Required follow-up tasks:
- Rollback owner:
- Monitoring owner:

Use this section as the deployment decision record. Do not treat an informal chat approval as sufficient for dependency advisory acceptance.

## 11. Suggested Immediate Next Tasks

- Task 152 — Composer advisory decision record.
- Task 153 — Production infrastructure configuration checklist.
- Task 154 — Monitoring/logging implementation checklist.
- Task 155 — Final deployment package.

## 12. Verification

Commands for this task:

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
