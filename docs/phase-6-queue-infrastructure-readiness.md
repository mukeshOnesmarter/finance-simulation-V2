# Phase 6 Queue Infrastructure Readiness Check

## 1. Title and Status

Status: Read-only audit. No queue behavior changed.

Current baseline:

- Laravel Framework 11.52.0
- `C:\php83\php.exe artisan test --compact`: 1544 passed, 1 skipped, 8565 assertions, 8 deprecated
- `npm run build`: passed
- `git status`: clean after Task 140

## 2. Current Queue Configuration

The application currently has queue infrastructure configuration in place, but no certificate email or certificate PDF job has been queued yet.

Observed configuration:

- `.env.example` sets `QUEUE_CONNECTION=redis`.
- `config/queue.php` defaults to `env('QUEUE_CONNECTION', 'redis')`.
- `sync` queue connection exists for local/dev or explicit synchronous operation.
- `database` queue connection exists and uses `jobs` by default.
- `redis` queue connection exists and uses:
  - `REDIS_QUEUE_CONNECTION`, defaulting to `default`;
  - `REDIS_QUEUE`, defaulting to `default`;
  - `REDIS_QUEUE_RETRY_AFTER`, defaulting to `90`.
- `sqs` and `beanstalkd` connection stubs are present through Laravel defaults.
- failed jobs use `QUEUE_FAILED_DRIVER`, defaulting to `database-uuids`.
- failed jobs are stored in the `failed_jobs` table by default.
- job batches are configured for the `job_batches` table.
- the jobs and failed jobs tables are created by the base jobs migration.

Redis is available in configuration:

- `config/database.php` defines `default` and `cache` Redis connections.
- `.env.example` includes `REDIS_CLIENT=phpredis`, `REDIS_HOST`, `REDIS_PORT`, `REDIS_DB`, `REDIS_CACHE_DB`, `REDIS_QUEUE_CONNECTION`, and `REDIS_QUEUE`.

This audit does not verify that a Redis server is running in production. That remains an infrastructure decision.

## 3. Horizon Readiness

Horizon is installed and configured:

- `composer.json` requires `laravel/horizon`.
- `config/horizon.php` exists.
- Horizon uses the `default` Redis connection for Horizon metadata.
- Horizon path defaults to `horizon`.
- Horizon middleware is currently `web`.
- Horizon supervisors default to Redis queue connection `redis` and queue `default`.
- production supervisor configuration currently raises `maxProcesses` to `10`.
- local supervisor configuration uses `maxProcesses` of `3`.

Horizon access:

- `app/Providers/HorizonServiceProvider.php` defines a `viewHorizon` gate.
- The non-local allow-list is currently empty.
- Production access must be explicitly restricted to approved operators before Horizon is exposed.

Production decisions still needed:

- whether Horizon will be used instead of a plain `queue:work` supervisor;
- supervisor/process manager configuration;
- worker memory limits;
- worker timeout;
- retry count;
- queue balancing strategy;
- queue names if certificate workloads get their own queue;
- Horizon dashboard host/path exposure;
- alerting for failed jobs and long waits.

## 4. Certificate Workloads That Could Be Queued Later

Future queue candidates:

- certificate email delivery;
- certificate PDF generation;
- bulk certificate generation;
- bulk certificate email;
- public verification audit logging, if it becomes heavy;
- analytics/export jobs, if those are added later.

For all certificate jobs:

- re-check certificate status at execution time;
- re-check revocation at execution time;
- re-check PDF path and file existence before email;
- preserve deterministic PDF paths;
- avoid duplicate sends and duplicate generation where possible;
- avoid public URLs, signed URLs, and storage path exposure;
- avoid secrets in logs, metadata, and activity records.

## 5. Readiness Requirements Before Queuing Certificate Email

Before certificate email can safely move to queued jobs:

- production `QUEUE_CONNECTION` decision is made;
- Redis or database queue backend is provisioned;
- queue worker or Horizon process supervisor is configured;
- failed job table/configuration is verified;
- retry and failure policy is defined;
- logging and alerting for failures are enabled;
- mail provider is configured;
- certificate email idempotency policy is defined;
- revoked certificates are re-checked at job execution time;
- PDF path and file existence are re-checked at job execution time;
- `email_sent_at` is written only after the provider send succeeds.

## 6. Readiness Requirements Before Queuing PDF Generation

Before certificate PDF generation can safely move to queued jobs:

- certificate storage disk is stable;
- storage is shared if more than one web or worker node is used;
- PDF generation memory and timeout behavior is reviewed;
- deterministic storage path remains `certificates/{certificate_id}/certificate.pdf` unless explicitly changed;
- certificate status is re-checked at job execution time;
- revoked certificates are blocked at job execution time;
- certificate status changes to `generated` only after successful PDF storage;
- failure handling and cleanup policy is defined;
- activity logging remains safe and does not expose absolute paths or URLs.

## 7. Recommended Future Implementation Sequence

Recommended next queue-hardening tasks:

- Task 142 - Queue configuration smoke tests and Horizon access audit
- Task 143 - Optional queued certificate email job
- Task 144 - Optional queued certificate PDF generation job
- Task 145 - Failed job and mail failure monitoring
- Task 146 - Production queue deployment checklist

## 8. Operational Notes

- Do not enable queued mail without a running worker.
- `sync` queue is acceptable for local/dev.
- Production queue jobs need process supervision.
- Do not run queue workers against the SQLite local test database.
- Avoid parallel SQLite-backed test commands.
- Horizon requires Redis.
- Horizon dashboard access must be protected.
- Queue workers should be restarted during deployment after code changes.
- Failed jobs should be monitored and reviewed.

## 9. Acceptance Criteria for Future Queue Implementation

Future queued certificate email or PDF tasks should:

- pass the full test suite;
- preserve current synchronous behavior unless explicitly migrated;
- re-check revocation before work;
- re-check file path before email;
- not mark `email_sent_at` before a successful send;
- not mark a certificate `generated` before successful PDF storage;
- avoid duplicate jobs causing duplicate sends where possible;
- record audit logs safely;
- not expose public URLs;
- not expose signed URLs;
- not expose certificate PDF paths publicly;
- not alter certificate issuance rules;
- not alter certificate revocation rules.
