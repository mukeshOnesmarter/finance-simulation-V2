# Phase 6 Production Deployment Checklist

## 1. Title and Scope

This is an operational checklist for preparing the Laravel app for production deployment. It does not contain secrets and does not change application behavior.

Use this checklist after production infrastructure decisions are made and before a real deployment window.

## 2. Pre-deployment Requirements

- PHP 8.4 is acceptable for local/deployment environments, and the app requires PHP `>= 8.3` through Composer.
- Composer installed.
- Node/npm installed.
- PostgreSQL available and provisioned.
- Redis decision made for cache, sessions, queues, Horizon, and Reverb scaling.
- Mail provider selected.
- Certificate PDF storage disk decision made.
- Backup strategy defined.
- Production domain and HTTPS certificate available.
- Deployment user has correct filesystem permissions.

## 3. Environment Checklist

- `APP_ENV=production`
- `APP_DEBUG=false`
- `APP_KEY` generated and stored securely.
- `APP_URL` set to the production URL.
- `APP_TIMEZONE` confirmed.
- PostgreSQL `DB_*` values configured.
- Redis/cache/session/queue values configured, if Redis is used.
- Mail provider credentials and sender values configured.
- `FILESYSTEM_DISK` decision made.
- `SESSION_SECURE_COOKIE=true` when HTTPS is enforced.
- `SESSION_DOMAIN` matches the production domain/subdomain plan.
- `AUTH_REGISTRATION_ENABLED=false` unless an approved onboarding policy says otherwise.
- Reverb secrets set if broadcasting is enabled.
- Horizon/Pulse/Telescope enablement and access controls decided.
- Backup password and notification recipients configured if backups are enabled.
- No real secrets committed to source control.

## 4. Build and Install Commands

Typical production commands, shown as examples only. Do not run these as part of Task 137.

```bash
composer install --no-dev --optimize-autoloader
npm ci
npm run build
php artisan key:generate --force
php artisan migrate --force
php artisan config:cache
php artisan route:cache
php artisan view:cache
```

Notes:

- Run `php artisan key:generate --force` only if `APP_KEY` is not already set through the production environment.
- Run `php artisan migrate --force` only after backup and deployment approval.
- Clear/rebuild caches as part of the deployment process if configuration changes.

## 5. Storage and Permissions

- `storage/` writable by the application user.
- `bootstrap/cache/` writable by the application user.
- Certificate PDF storage remains private.
- `php artisan storage:link` only if needed for public assets.
- Do not use `storage:link` to expose private certificate PDFs unless a future design explicitly approves public certificate file access.
- Backup destination writable by the backup process.
- Backup files protected from public web access.
- If cloud/private storage is selected later, verify credentials, bucket policy, retention, and restore process.

## 6. Queue and Scheduler

- Configure a queue worker or Horizon if `QUEUE_CONNECTION` is not `sync`.
- Configure process supervision for queue workers/Horizon.
- Configure scheduler/cron to run:

```bash
php artisan schedule:run
```

- Monitor failed jobs.
- Decide in a future task whether certificate email should be queued.
- If certificate email is queued later, define retry and failure notification behavior.

## 7. Mail

- Production sender address verified.
- Mail domain configured with SPF, DKIM, and DMARC if applicable.
- Test email delivery before go-live.
- Monitor bounces and failures.
- Certificate emails currently attach an existing generated PDF.
- Certificate email must not generate PDFs as part of delivery.

## 8. Security Checklist

- `APP_DEBUG=false`
- HTTPS enforced.
- Secure session cookies enabled.
- Public registration disabled unless approved.
- Horizon/Pulse/Telescope access restricted or disabled.
- Reverb origins restricted if enabled.
- No public certificate PDF access.
- Public certificate verification remains exact lookup and throttled.
- No secrets committed.
- Raw `EngineResult` diagnostics remain faculty-only.
- Student certificate download remains authenticated and own-enrollment scoped.
- Public certificate verification remains privacy-filtered.

## 9. Smoke Test Checklist

- Faculty login.
- Student login.
- Faculty course access.
- Quarter open.
- Student decision submit.
- Faculty quarter close.
- Engine result generation.
- Faculty statements.
- Student statements.
- Certificate issuance.
- Faculty certificate preview.
- Certificate PDF generation.
- Student certificate download.
- Certificate email delivery.
- Public certificate verification.
- Certificate revocation.
- Revoked certificate blocks student download.
- Public verification shows revoked as revoked.

## 10. Rollback / Backup Checklist

- Database backup completed before deployment.
- Certificate PDF storage backup completed if PDFs exist.
- Backup restore process verified.
- Rollback plan documented.
- Migration rollback risk reviewed.
- Avoid destructive rollback steps unless specifically approved.
- Confirm deployment artifact/version that can be redeployed.

## 11. Post-deployment Monitoring

- Application logs monitored.
- Queue failures monitored.
- Mail failures monitored.
- Backup freshness monitored.
- Failed jobs reviewed.
- Slow requests monitored.
- Slow queries monitored.
- Certificate generation errors monitored.
- Certificate email errors monitored.
- Public verification rate-limit behavior watched after external use begins.

## 12. Known Deferred Production Hardening

- Storage disk strategy for certificate PDFs.
- Queue/mail hardening for certificate email.
- Activity log/audit hardening for certificate output actions.
- Dependency/security audit.
- Performance/N+1 audit.
- Production smoke test suite.
- Final deployment handoff.
