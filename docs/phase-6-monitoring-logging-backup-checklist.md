# Phase 6 Monitoring, Logging, and Backup Checklist

## 1. Title and Status

Status: Checklist only. No monitoring, logging, backup, or config behavior changed.

Current baseline:

- Laravel Framework 11.52.0
- `C:\php83\php.exe artisan test --compact`: 1551 passed, 1 skipped, 8730 assertions, 8 deprecated
- `npm run build`: passed
- Git status clean after Task 153

This checklist converts the Phase 6 observability and backup planning into concrete pre-deployment checks. It does not configure any provider, credentials, queues, storage disks, or backup destinations.

## 2. Purpose

This checklist identifies what must be configured and verified before production launch for:

- application logging;
- error monitoring;
- queue and job monitoring;
- mail monitoring;
- public verification monitoring;
- certificate storage backups;
- database backups;
- restore readiness.

All provider keys, DSNs, credentials, bucket names, webhook URLs, passwords, and alert destinations must be supplied through production environment or infrastructure configuration only. Do not commit secrets.

## 3. Application Logging Checklist

- Decide production `LOG_CHANNEL`.
- Decide daily, stack, or centralized logging posture.
- Define log retention.
- Verify log file permissions.
- Confirm logs are not web-public.
- Avoid logging secrets, tokens, passwords, API keys, or mail credentials.
- Avoid logging certificate PDF absolute filesystem paths.
- Avoid logging certificate attachment binary content.
- Confirm certificate action activity logs already exist for:
  - certificate issuance;
  - certificate PDF generation;
  - certificate email delivery;
  - certificate revocation.
- Decide whether public verification abuse logs are needed later.
- Decide whether logs should be forwarded to hosted log aggregation.

## 4. Error Monitoring Checklist

Provider options:

- Sentry
- Bugsnag
- Flare
- Other provider

Checklist:

- Provider selected.
- DSN/key stored in environment only.
- Environment name tagged.
- Release/version or git commit tagged.
- PII filtering reviewed.
- Student email and certificate metadata redaction reviewed.
- Public verification errors monitored.
- Certificate PDF generation errors monitored.
- Certificate email errors monitored.
- Engine close-quarter errors monitored.
- Faculty analytics errors monitored.
- Backup and queue failures connected to alerting if supported.

Do not install or configure a provider until the provider decision is approved.

## 5. Queue and Job Monitoring Checklist

- Queue connection selected.
- Worker or Horizon process supervision configured if queueing is enabled.
- Failed job storage/config verified.
- Failed job alerts configured.
- Retry policy defined.
- Timeout policy defined.
- Queue depth monitoring configured.
- Horizon dashboard access restricted if Horizon is enabled.
- Worker memory limits defined.
- Worker restart/deploy procedure documented.
- Certificate email queueing remains deferred unless explicitly implemented later.
- Certificate PDF queueing remains deferred unless explicitly implemented later.

Queue cautions:

- Do not enable queued mail without a running worker.
- Do not run production queue workers against SQLite.
- Queued certificate work must re-check revocation and file existence at execution time if implemented later.

## 6. Mail Monitoring Checklist

- Mail provider selected.
- Production sender domain verified.
- `MAIL_FROM_ADDRESS` approved.
- `MAIL_FROM_NAME` approved.
- SPF configured if applicable.
- DKIM configured if applicable.
- DMARC configured if applicable.
- Bounce monitoring configured.
- Reject/failure monitoring configured.
- Test recipient strategy defined.
- Test certificate email sent in staging or production smoke window.
- Certificate email attaches existing generated PDF.
- Certificate email does not generate PDF from the email path.
- Certificate email does not include a public URL.
- Certificate email does not include a signed URL.
- Provider failure messages are not exposed to students.

Current behavior remains synchronous until a queue strategy is approved and implemented.

## 7. Certificate Storage Backup Checklist

- Certificate storage disk selected.
- `CERTIFICATE_STORAGE_DISK` decision recorded.
- `CERTIFICATE_STORAGE_PATH_PREFIX` decision recorded.
- Default deterministic path retained:
  `certificates/{certificate_id}/certificate.pdf`
- If using local private disk:
  - durable disk provisioned;
  - disk included in backup plan;
  - file permissions verified;
  - restore process tested.
- If using private object storage:
  - bucket/container is private;
  - lifecycle/retention policy reviewed;
  - credentials stored in environment only;
  - restore/download test completed through the app.
- Verify backups include certificate PDFs.
- Verify restore can recover certificate PDFs.
- Confirm no public disk exposure.
- Confirm no `storage:link` exposure for private certificate PDFs.
- Confirm public verification does not expose PDF paths or URLs.

## 8. Database Backup Checklist

- PostgreSQL backup method selected.
- Backup schedule defined.
- Retention policy defined.
- Backup encryption/password defined.
- Offsite storage selected.
- Restore test completed.
- Backup before migrations required.
- Backup failure notifications configured.
- Role and permission data included.
- Scenario/course/quarter data included.
- Firm and enrollment data included.
- `EngineResult` data included.
- Certificate and certificate metadata included.
- Activity log data included if audit retention requires it.

Do not deploy migrations to production without a current backup and an understood rollback plan.

## 9. Public Verification Monitoring Checklist

- Confirm `throttle:10,1` remains in place.
- Monitor rate-limit behavior after public use begins.
- Monitor unusual `not_found` volume if useful.
- Monitor repeated lookup patterns if future audit logging is added.
- Confirm there are no wildcard search endpoints.
- Confirm there are no listing endpoints.
- Confirm there are no autocomplete endpoints.
- Confirm there is no public PDF/download route.
- Confirm there is no public email action.
- Consider future audit logging if public use grows.
- Consider CAPTCHA or stronger abuse controls only after real usage patterns justify it.

## 10. Engine / Quarter Close Monitoring Checklist

- Confirm `engine_run` activity logs exist.
- Close-quarter errors are logged.
- EngineResult count checked after quarter close.
- Failed close-quarter process alerting considered for future implementation.
- No automatic rerun without explicit governance.
- No formula recalibration without golden-run fixture evidence.
- Manual smoke checklist verifies EngineResult creation after close.

Golden-run caveat:

- Golden-run harness exists.
- One harness test skips until authoritative Apps Script fixtures exist.
- Formula validation against Apps Script remains deferred until those fixtures are supplied.

## 11. Smoke Test and Restore Test Checklist

Production or staging smoke checks:

- Run production smoke test suite or manual smoke checklist.
- Verify faculty login.
- Verify student login.
- Verify course access.
- Verify student decision submission.
- Verify quarter close.
- Verify EngineResult rows exist.
- Verify faculty statements.
- Verify student statements.
- Verify faculty analytics pages.
- Verify certificate issuance.
- Verify certificate PDF generation.
- Verify student certificate download.
- Verify certificate email.
- Verify public certificate verification.
- Verify certificate revocation.
- Verify revoked download is blocked.
- Verify revoked public verification shows revoked.

Restore checks:

- Verify database restore in staging.
- Verify certificate PDF restore in staging.
- Verify restored certificate PDF can be downloaded through app authorization.
- Verify restored public verification still does not expose PDF paths or URLs.

## 12. Operational Ownership Template

| Area | Owner | Tool/provider | Alert destination | Review frequency | Runbook link |
| --- | --- | --- | --- | --- | --- |
| App logs |  |  |  |  |  |
| Error monitoring |  |  |  |  |  |
| Queue jobs |  |  |  |  |  |
| Mail delivery |  |  |  |  |  |
| Database backups |  |  |  |  |  |
| Certificate file backups |  |  |  |  |  |
| Public verification abuse/rate limit |  |  |  |  |  |
| Certificate output actions |  |  |  |  |  |

Complete this table before production launch. Every critical operational signal should have an owner and alert destination.

## 13. Known Deferred Implementation

- Real error monitoring provider setup.
- Centralized logging.
- Queue/Horizon production enablement.
- Mail provider bounce webhook handling.
- Backup automation verification.
- Public verification audit logging.
- Restore drill automation.
- Slow request and slow query monitoring.
- Certificate generation/email failure dashboards.

## 14. Recommended Next Tasks

- Task 155 - Production smoke runbook.
- Task 156 - Final deployment package.
- Task 157 - Monitoring provider implementation, once provider is chosen.
- Task 158 - Backup/restore drill documentation.

## 15. Verification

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
- No monitoring, logging, queue, mail, storage, or backup behavior changed.
