# Phase 6 Production Hardening Roadmap and Readiness Audit

## Status

Phase 6 Option B starts with production hardening and deployment readiness. This document is a read-only planning and audit checkpoint. It does not change application code, configuration behavior, routes, tests, secrets, dependencies, storage behavior, queue behavior, mail behavior, engine formulas, financial pages, or certificate behavior.

Current baseline at Task 136 start:

- Laravel Framework 11.52.0
- Git status clean after Task 135
- Phase 5 verification baseline: `1530 passed, 1 skipped, 8485 assertions, 8 deprecated`
- `npm run build`: passed

## 1. Environment and Configuration Audit

Reviewed files:

- `.env.example`
- `config/app.php`
- `config/database.php`
- `config/cache.php`
- `config/session.php`
- `config/queue.php`
- `config/mail.php`
- `config/filesystems.php`
- `config/logging.php`
- `config/broadcasting.php`
- `config/horizon.php`
- `config/reverb.php`
- `config/backup.php`
- `config/pulse.php`
- `config/telescope.php`

Required production environment variables and decisions:

- `APP_NAME`
- `APP_ENV=production`
- `APP_KEY`
- `APP_DEBUG=false`
- `APP_URL`
- `APP_TIMEZONE`
- `AUTH_REGISTRATION_ENABLED=false`, unless a future production onboarding policy changes
- `FLEXEE_INVITATION_BASE_DOMAIN`
- `FLEXEE_INVITATION_SCHEME=https`
- `DB_CONNECTION=pgsql`
- `DB_HOST`
- `DB_PORT`
- `DB_DATABASE`
- `DB_USERNAME`
- `DB_PASSWORD`
- `CACHE_STORE`
- `SESSION_DRIVER`
- `SESSION_DOMAIN`
- `SESSION_SECURE_COOKIE=true`
- `QUEUE_CONNECTION`
- `MAIL_MAILER`
- `MAIL_FROM_ADDRESS`
- `MAIL_FROM_NAME`
- `FILESYSTEM_DISK`
- Redis settings if Redis is used
- Reverb settings if broadcasting is enabled
- Horizon settings if queue workers are managed through Horizon
- Backup archive password and notification address if backups are enabled
- Telescope/Pulse enablement and access policy

Notable `.env.example` observations:

- `APP_ENV=local`, `APP_DEBUG=true`, local domains, and `APP_URL=http://cf.flexee.test` are development defaults and must be changed for production.
- `APP_KEY` is blank, as expected for a template.
- Database defaults target PostgreSQL, which is the right production direction, but credentials are placeholders.
- Redis is the current template default for cache/session/queue.
- `MAIL_MAILER=log` is development-safe but not production delivery.
- `FILESYSTEM_DISK=local` means certificate PDFs remain private local files unless a cloud/private disk strategy is approved.
- Reverb keys/secrets are blank and `REVERB_HOST=cf.flexee.test` is local.
- `TELESCOPE_ENABLED=true` and `PULSE_ENABLED=true` need production decisions.
- Backup notification has local/test-style values and `BACKUP_ARCHIVE_PASSWORD` is blank.

Secret handling:

- Do not commit real `APP_KEY`, database passwords, Redis passwords, mail credentials, Reverb secrets, AWS credentials, backup passwords, or webhook URLs.
- `.env.example` should remain a template, not a credential store.

## 2. Runtime Services Decisions

Database:

- Production target should be PostgreSQL.
- SQLite remains local/test-only and should not be used for production.
- Migration strategy needs a deployment checklist and rollback policy.

Cache:

- Current config defaults to Redis.
- Production should decide between Redis and database cache. Redis is preferred if infrastructure is available.

Queue:

- Current config defaults to Redis.
- Certificate email currently uses Laravel mail sending through the app flow; production should decide whether to queue mail jobs and how failures are monitored.
- If Horizon is used, configure supervisor process counts, memory, retries, timeouts, and dashboard access.

Mail:

- Current `.env.example` uses `MAIL_MAILER=log`.
- Production needs SMTP, SES, Postmark, Mailgun, or another provider.
- From address/domain should be verified before live certificate emails.

Filesystem:

- Current default is local.
- Certificate PDFs are stored privately under `certificates/{certificate_id}/certificate.pdf` on the local disk.
- Production needs a disk decision: local private disk with backups, S3/private cloud storage, or another private object store.
- Do not expose certificate PDFs through public storage unless a new design explicitly approves public access.

Logs:

- Current logging can use stack/single/daily and supports external channels.
- Production should use at least daily logs or centralized logging/error monitoring.

Scheduler and workers:

- Production needs cron/scheduler configuration for Laravel scheduled tasks.
- Production needs queue worker or Horizon process supervision.

Reverb:

- Broadcasting defaults to Reverb.
- `allowed_origins` currently allows `*` in `config/reverb.php`; production should restrict origins if Reverb is enabled.
- Reverb keys and secrets need production values.

Horizon:

- Horizon config exists.
- Production needs dashboard access policy, worker process sizing, memory/retry/timeout choices, and supervisor management.

Pulse and Telescope:

- Both are present.
- Production should decide whether to enable them, restrict access, trim storage, or disable them to reduce overhead and data retention risk.

Backup:

- Backup config exists and stores backups on local disk by default.
- Production should choose backup disk, retention, encryption password, notification recipients, and database dump tooling.

## 3. Security Posture

Production expectations:

- `APP_ENV=production`
- `APP_DEBUG=false`
- HTTPS enforced at the web/proxy layer.
- `SESSION_SECURE_COOKIE=true`
- Appropriate `SESSION_DOMAIN` for production domain/subdomains.
- `SESSION_HTTP_ONLY=true` remains enabled.
- CSRF/session middleware remains active.
- `AUTH_REGISTRATION_ENABLED=false` remains the current intended posture unless onboarding policy changes.

Already covered by tests:

- Faculty assigned-course scoping.
- Student own-enrollment and own-firm scoping.
- Raw `EngineResult` diagnostics are faculty-only.
- Student certificate download is authenticated-only and own-enrollment scoped.
- Public certificate verification exposes privacy-filtered fields only.
- Public certificate verification uses exact certificate-number lookup and `throttle:10,1`.
- Faculty analytics are faculty-only and assigned-course scoped.
- Certificate generation/email/revocation are faculty-scoped.

Production security items to harden:

- Confirm auth route exposure and registration disabled status in production smoke tests.
- Confirm Horizon/Pulse/Telescope access controls.
- Restrict Reverb origins if enabled.
- Confirm no public access to local/private certificate PDFs.
- Decide whether public verification needs audit logging, stronger rate limits, or CAPTCHA after real external use.

## 4. Data and Storage

Database strategy:

- Migrations should run during deployment with a clear production backup and rollback plan.
- Seeders are useful locally and in test; production should identify which seeders are required versus unsafe.
- Role/permission and scenario seeders may be required, but production should avoid wiping or reseeding real user/course data.

Certificate PDF storage:

- Current storage is local/private.
- Production local storage requires durable disk, backup, retention, and restore policy.
- Cloud/private storage is recommended if app servers are ephemeral or horizontally scaled.
- No public storage exposure should be added for certificate PDFs unless separately designed.

Backups and retention:

- Database backups are mandatory before production migration.
- Certificate PDF backups must match the chosen storage disk.
- File retention policy is not yet defined.

## 5. Background Jobs and Mail

Current state:

- Certificate email uses the Laravel mail system.
- `.env.example` defaults to `MAIL_MAILER=log`, so production delivery requires a provider.
- No production queue/email monitoring has been configured in this task.

Production decisions:

- Decide whether certificate email should be queued.
- Configure queue workers/Horizon before queued mail is enabled.
- Configure retry/failure handling and failed job alerts.
- Use a verified sender/domain.
- Add mail delivery logging or provider-level monitoring.

## 6. Observability

Existing signals:

- Activity logs are already used for several course, quarter, invitation, firm, decision, and engine run events.
- `engine_run` activity logging exists around quarter close.
- Pulse, Telescope, Horizon, and backup config files are present.

Gaps and recommendations:

- Certificate generation/email/revocation actions may need richer activity logs before production.
- Public verification audit logging is deferred.
- Add error monitoring such as Sentry, Bugsnag, Flare, or another provider.
- Decide centralized log destination and retention.
- Monitor queue depth, failed jobs, mail failures, backup freshness, slow requests, and slow queries.

## 7. Performance

Current test posture:

- Full suite baseline is large: 1530 passed, 1 skipped, 8485 assertions, 8 deprecated.
- Suite duration is long, so production-hardening tasks should avoid broad, brittle test duplication.
- SQLite-backed local tests must not run in parallel; repeated local corruption has occurred when parallel Laravel test commands were launched.

Production performance considerations:

- Faculty results, analytics, and certificate pages should be audited for N+1 behavior on large courses.
- Large courses with many firms may require pagination or query optimization for analytics tables.
- Certificate PDF generation is synchronous today and may need queuing if volume increases.
- Certificate email delivery may need queues and retry monitoring.
- Reverb/Pulse/Telescope can add overhead if enabled without careful sampling and retention.

## 8. Deployment Checklist

High-level checklist for future deployment tasks:

- Production `.env` completed.
- `APP_KEY` set.
- `APP_ENV=production`.
- `APP_DEBUG=false`.
- `APP_URL` set to production URL.
- HTTPS/proxy/session cookie settings verified.
- PostgreSQL database configured.
- Redis configured if cache/session/queue use Redis.
- Mail provider configured and sender verified.
- File storage configured.
- Certificate PDF storage disk decision made.
- Backups configured and tested.
- Queue workers configured.
- Scheduler/cron configured.
- Horizon/Pulse/Telescope access decisions made.
- Reverb decision made and origins restricted if enabled.
- Logs monitored.
- Composer install completed with production flags.
- `npm run build` artifacts created.
- Migrations run.
- Storage link created only if needed.
- Permissions verified.
- Smoke tests run.

## 9. Smoke Test Checklist

Recommended manual smoke tests:

- Log in as faculty.
- Open assigned course.
- Open quarter.
- Log in as student.
- Submit student decisions.
- Return as faculty and close quarter.
- Verify `EngineResult` rows exist.
- View faculty results verification.
- View faculty raw result detail.
- View faculty comparison and analytics pages.
- View faculty/student income statement, balance sheet, cash flow, and notes.
- Issue certificate.
- Preview certificate.
- Generate certificate PDF.
- Student downloads own generated certificate.
- Faculty emails generated certificate PDF.
- Public verification validates exact certificate number.
- Faculty revokes certificate.
- Student sees revoked status and download is blocked.
- Public verification shows revoked as revoked.

## 10. Recommended Phase 6 Task Sequence

Recommended next batches:

- Task 137 - Production `.env.example` and deployment checklist cleanup.
- Task 138 - Storage disk strategy for certificate PDFs.
- Task 139 - Queue/mail hardening for certificate email.
- Task 140 - Activity log/audit hardening for certificate output actions.
- Task 141 - Production smoke test suite.
- Task 142 - Dependency/security audit and remediation plan.
- Task 143 - Performance/N+1 audit for results and analytics pages.
- Task 144 - Final deployment handoff.

Task 136 does not implement these items. It only documents the roadmap and readiness audit.

## Verification Commands

Use these commands for Task 136 and future production-hardening checkpoints:

```text
C:\php83\php.exe artisan --version
C:\php83\php.exe artisan test --compact
npm run build
git status --short
```
