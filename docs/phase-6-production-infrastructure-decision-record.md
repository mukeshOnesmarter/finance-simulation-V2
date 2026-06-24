# Phase 6 Production Infrastructure Configuration Decision Record

## 1. Title and Status

Status: Decision record only. No infrastructure behavior changed in this task.

Current baseline:

- Laravel Framework 11.52.0
- `C:\php83\php.exe artisan test --compact`: 1551 passed, 1 skipped, 8730 assertions, 8 deprecated
- `npm run build`: passed
- Git status clean after Task 152

This document records recommended production infrastructure choices before any real deployment configuration is implemented.

## 2. Purpose

This decision record captures the production infrastructure choices that must be reviewed and approved before changing `.env`, configuration, storage disks, queue workers, mail delivery, monitoring, or backup behavior.

It does not contain secrets and does not change runtime behavior. All credentials, hosts, tokens, passwords, sender identities, bucket names, and service-specific secrets must be supplied through the production environment only.

## 3. Database Decision

Recommended production database: PostgreSQL.

Recommended environment shape:

- `DB_CONNECTION=pgsql`
- `DB_HOST` supplied by production infrastructure.
- `DB_PORT` supplied by production infrastructure, commonly `5432`.
- `DB_DATABASE` supplied by production infrastructure.
- `DB_USERNAME` supplied by production infrastructure.
- `DB_PASSWORD` supplied by production infrastructure.

Operational requirements:

- Run migrations with `php artisan migrate --force`.
- Take a database backup before migrations.
- Confirm restore procedure before go-live.
- Do not use SQLite in production.
- Do not commit production database credentials.

Decision status: Recommended / Pending approval.

## 4. Cache Decision

Recommended production cache: Redis if available.

Fallback: database cache is acceptable for a smaller or simpler deployment if Redis is not provisioned.

Recommended environment shape:

- `CACHE_STORE=redis` when Redis is provisioned.
- Redis host, port, password, database, and TLS settings supplied through environment values.

Operational requirements:

- Define cache clear behavior for deploys.
- Confirm Redis persistence/eviction policy with infrastructure owner.
- Avoid sharing production cache namespaces with non-production environments.

Decision status: Recommended / Pending approval.

## 5. Session Decision

Recommended production sessions: Redis sessions if Redis is provisioned.

Recommended environment shape:

- `SESSION_DRIVER=redis`
- `SESSION_SECURE_COOKIE=true`
- `SESSION_DOMAIN` set to the approved production domain or subdomain plan.
- `SESSION_HTTP_ONLY=true`

Operational requirements:

- HTTPS must be enforced before secure cookies are required.
- Session configuration should be validated during manual smoke tests for faculty and student login.
- Session storage should not share keys with non-production environments.

Decision status: Recommended / Pending approval.

## 6. Queue Decision

Recommended production queue: Redis queue with Horizon if queueing is enabled and supervised worker infrastructure is available.

Development/local default: `sync` remains acceptable for local and very low-volume environments.

Recommended production posture:

- `QUEUE_CONNECTION=redis` only when workers or Horizon are configured.
- Horizon supervisor required if Horizon is used.
- Failed job monitoring required before queued certificate email or PDF generation is enabled.
- Scheduler/cron required if scheduled tasks are used.
- Do not queue certificate email until worker/Horizon supervision, retry policy, and failure monitoring are confirmed.

Certificate-related cautions:

- Queued certificate email must re-check revocation before sending.
- Queued certificate email must re-check PDF existence before attaching.
- Do not mark `email_sent_at` before successful delivery.
- Queued PDF generation must not mark generated status before successful storage.

Decision status: Pending approval.

## 7. Mail Provider Decision

Provider options:

- SMTP
- Amazon SES
- Postmark
- Mailgun
- Other transactional provider

Recommended production posture:

- Choose a transactional mail provider with a verified sender domain.
- Configure `MAIL_MAILER` according to the selected provider.
- Configure `MAIL_FROM_ADDRESS`.
- Configure `MAIL_FROM_NAME`.
- Configure SPF, DKIM, and DMARC where applicable.
- Monitor bounces, rejects, and provider failures.
- Review certificate email subject and content before go-live.

Current app behavior:

- Certificate email is synchronous.
- Certificate email attaches an existing generated PDF.
- Certificate email should remain synchronous until the queue strategy is approved and supervised workers exist.

Decision status: Pending provider choice.

## 8. Certificate PDF Storage Decision

Current behavior:

- Certificate PDFs default to the private local disk.
- Default path prefix is `certificates`.
- Default path shape is `certificates/{certificate_id}/certificate.pdf`.
- Downloads are app-mediated and authorization-scoped.
- Public verification does not expose PDFs.

Recommended production options:

### Option A - Durable Private Local Disk

Appropriate for a single-server deployment when the disk is durable and backed up.

Requirements:

- Storage directory is writable by the application user.
- Certificate PDF storage is not web-public.
- Backups include certificate PDFs.
- Restore procedure is tested.

### Option B - Private S3/Object Storage

Preferred if app servers are ephemeral or multiple app instances are expected.

Requirements:

- Private bucket or object store.
- App-mediated downloads only.
- No public bucket policy.
- No public or signed URL behavior without future design approval.
- Storage credentials supplied through environment only.

Required environment values:

- `CERTIFICATE_STORAGE_DISK`
- `CERTIFICATE_STORAGE_PATH_PREFIX`

Rules:

- Do not use the public disk for certificates.
- Do not expose certificate PDFs through `storage:link`.
- Do not add public or signed URLs unless a future privacy/security design approves it.

Decision status: Pending infrastructure choice.

## 9. Backup Decision

Production backup requirements:

- Database backups.
- Certificate PDF storage backups.
- Backup retention policy.
- Restore testing.
- Backup encryption/password.
- Backup notification recipient.
- Backup failure alerting.

Recommended posture:

- Database and certificate storage backups must be configured before production.
- Backup restore must be tested before production approval.
- Backups must not be stored in publicly accessible web paths.
- Backup credentials must not be committed.

Decision status: Pending approval.

## 10. Observability / Monitoring Decision

Recommended production observability:

- Application logs monitored.
- Error monitoring provider selected.
- Queue failures monitored.
- Mail failures monitored.
- Backup freshness monitored.
- Public verification rate limiting watched after external use begins.
- Certificate PDF generation and email errors monitored.
- Slow requests and slow queries watched after launch.

Provider options:

- Sentry
- Bugsnag
- Flare
- Hosted log aggregation
- Infrastructure monitoring provider

Existing app audit posture:

- Certificate issuance, PDF generation, email delivery, and revocation write activity logs.
- Broader production alerting still needs infrastructure/provider selection.

Decision status: Pending provider choice.

## 11. Horizon / Pulse / Telescope / Reverb Decision

Horizon:

- Requires Redis.
- Should be enabled only if queues are enabled.
- Dashboard access must be secured.
- Worker memory, timeout, retry, and balance strategy must be approved.

Pulse and Telescope:

- Should be disabled or access-restricted in production.
- If enabled, access must be restricted to approved admin/operator users.
- Sensitive request/user data exposure must be reviewed.

Reverb:

- Should remain disabled unless real-time features require it.
- Production origins must be restricted if enabled.
- Reverb secrets must be production-only environment values.

Recommended posture:

- Horizon only if queues are enabled and access is secured.
- Telescope disabled or tightly restricted in production.
- Pulse restricted if enabled.
- Reverb disabled unless a real-time production feature requires it.

Decision status: Pending approval.

## 12. Security Decisions

Required production security posture:

- `APP_ENV=production`
- `APP_DEBUG=false`
- `APP_KEY` set securely.
- HTTPS enforced.
- Secure cookies enabled under HTTPS.
- Registration disabled unless explicitly approved.
- No secrets committed.
- Public certificate verification remains throttled exact lookup.
- Raw EngineResult diagnostics remain faculty-only.
- Student certificate downloads remain authenticated and own-enrollment scoped.
- Certificate PDFs remain private and app-mediated.
- Horizon, Pulse, Telescope, and Reverb access is disabled or restricted before production.

These decisions should be verified during the final deployment go/no-go review.

## 13. Deployment Configuration Matrix

| Area | Recommended Value | Required Env Vars | Status | Notes |
| --- | --- | --- | --- | --- |
| Database | PostgreSQL | `DB_CONNECTION`, `DB_HOST`, `DB_PORT`, `DB_DATABASE`, `DB_USERNAME`, `DB_PASSWORD` | Recommended / Pending approval | No SQLite in production |
| Cache | Redis preferred | `CACHE_STORE`, Redis connection values | Recommended / Pending approval | Database cache acceptable for small/simple deployments |
| Sessions | Redis preferred | `SESSION_DRIVER`, `SESSION_DOMAIN`, `SESSION_SECURE_COOKIE`, `SESSION_HTTP_ONLY` | Recommended / Pending approval | Requires HTTPS for secure cookies |
| Queue | Redis + Horizon if queueing enabled | `QUEUE_CONNECTION`, Redis values, Horizon settings | Pending approval | Keep sync unless workers are supervised |
| Mail | Transactional provider | `MAIL_MAILER`, `MAIL_HOST`, `MAIL_PORT`, `MAIL_USERNAME`, `MAIL_PASSWORD`, `MAIL_FROM_ADDRESS`, `MAIL_FROM_NAME` | Pending provider choice | Verify sender domain and bounces |
| Certificate Storage | Private local disk or private object storage | `CERTIFICATE_STORAGE_DISK`, `CERTIFICATE_STORAGE_PATH_PREFIX`, provider credentials if cloud | Pending infrastructure choice | No public disk or `storage:link` exposure |
| Backups | Database and certificate storage backups | Backup disk/password/notification env values if used | Pending approval | Restore testing required |
| Logs/Monitoring | Error monitoring and log aggregation | Provider-specific DSNs/tokens through env | Pending provider choice | Monitor app, queue, mail, backup, rate limits |
| Horizon | Enabled only with Redis queues and secured dashboard | Redis and Horizon env values | Pending approval | Requires process supervision |
| Pulse/Telescope | Disabled or access-restricted | Package-specific env/access config values | Pending approval | Avoid production data exposure |
| Reverb | Disabled unless needed | `REVERB_*`, restricted origins | Pending approval | Secrets and origins must be production-only |

## 14. Go/No-Go Decision Template

Infrastructure Decision:

- Approved / Not Approved:
- Date:
- Decision owner:
- Deployment environment:
- Database:
- Cache:
- Sessions:
- Queue:
- Mail provider:
- Certificate storage:
- Backup plan:
- Monitoring:
- Optional services:
- Accepted risks:
- Required follow-up tasks:

This template should be completed before changing production environment values or deployment behavior.

## 15. Recommended Next Tasks

- Task 154 - Production infrastructure checklist implementation plan.
- Task 155 - Monitoring/logging/backup implementation checklist.
- Task 156 - Queue/mail production configuration implementation, only after provider decision.
- Task 157 - Certificate storage production disk implementation, only after storage decision.
- Task 158 - Final deployment package.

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
- No config behavior changed.
- No `.env` or secrets changed.
- No dependencies changed.
