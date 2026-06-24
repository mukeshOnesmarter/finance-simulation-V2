# Phase 6 Certificate Mail and Queue Hardening Plan

## 1. Title and Status

Status: Planning/audit only. No mail behavior changed in this task.

Current baseline:

- Laravel Framework 11.52.0
- `C:\php83\php.exe artisan test --compact`: 1536 passed, 1 skipped, 8503 assertions, 8 deprecated
- `npm run build`: passed
- `git status`: clean after Task 138 and the separate Livewire balance sheet test cleanup

## 2. Current Certificate Email Flow

The current certificate email flow is:

faculty preview page
-> `sendEmail` Livewire action
-> `CertificateEmailSender`
-> `CertificateGeneratedMail`
-> existing generated PDF attached from the configured certificate storage disk
-> mail sent through Laravel Mail
-> certificate metadata updated

Current metadata written after a successful send:

- `email_sent_at`
- `email_sent_by_user_id`
- `email_sent_to`

The email path attaches an existing generated PDF. It does not generate PDFs.

## 3. Production Mail Provider Decisions

Production deployment needs an explicit mail provider decision before certificate email can be considered production-ready.

Required decisions:

- SMTP vs a provider such as SES, Postmark, Mailgun, or another approved mail service
- verified sender domain
- production `MAIL_FROM_ADDRESS`
- production `MAIL_FROM_NAME`
- SPF, DKIM, and DMARC setup
- bounce and failure monitoring
- test recipient strategy for pre-launch smoke tests
- certificate email subject and content review

The development `.env.example` keeps `MAIL_MAILER=log`, which is appropriate for local development only.

## 4. Queue Strategy

### Option A: Synchronous Mail for Low Volume

Synchronous mail is the current behavior.

Benefits:

- simplest operational model
- faculty receives immediate success or failure feedback
- no queue worker required

Risks:

- request can be slow if the provider is slow
- provider timeout can surface during the faculty action
- not ideal for high-volume or bulk delivery

### Option B: Queued Certificate Email

Queued mail is better for production scale once queue infrastructure is ready.

Requirements:

- queue worker or Horizon configured
- failed job monitoring
- retry policy
- alerting for exhausted retries
- clear metadata semantics for queued vs actually sent mail

Recommendation:

Keep current synchronous behavior until queue worker or Horizon production setup is confirmed. A future task can add queued certificate email after queue infrastructure and monitoring are ready.

## 5. Future Queued Email Design

If certificate email is queued later, use one of these approaches:

- make `CertificateGeneratedMail` implement `ShouldQueue`; or
- dispatch a dedicated certificate email job.

Future metadata keys should be added only if needed:

- `email_queued_at`
- `email_last_attempt_at`
- `email_failed_at`
- `email_failure_reason`

Future queued email rules:

- do not mark `email_sent_at` until the provider send succeeds
- preserve idempotency
- do not send revoked certificates
- re-check certificate status at job execution time
- re-check that the PDF path exists at job execution time
- re-check that the PDF file exists on the configured certificate storage disk
- attach the existing PDF only
- do not generate PDFs from the email path
- do not create duplicate certificates

## 6. Failure Handling

Failure cases to handle before production hardening is complete:

- missing PDF path
- missing PDF file
- revoked certificate
- missing recipient email
- provider failure
- attachment read failure
- mail timeout
- queue retry exhaustion
- duplicate-send risk

Recommended behavior:

- do not mutate certificate status on email failure
- do not regenerate the PDF from the email path
- do not create a duplicate certificate
- do not expose provider-level errors to students
- show faculty a safe failure message
- log detailed failures for operations
- preserve detailed error context in logs or activity records if future audit logging is added

## 7. Observability / Audit

Current observability:

- successful certificate email metadata records `email_sent_at`
- successful certificate email metadata records `email_sent_by_user_id`
- successful certificate email metadata records `email_sent_to`

Possible future activity log events:

- `certificate_email_sent`
- `certificate_email_failed`

Production monitoring should include:

- `failed_jobs`
- queue depth
- queue worker health
- mail provider bounces
- mail provider rejects
- attachment read failures
- certificate email action exceptions

## 8. Security and Privacy

Certificate email must remain narrow and privacy-aware:

- email attaches the PDF to the certificate student only
- no public URL is included in the email
- no download link is included in the email currently
- no student email control exists
- no bulk email exists yet
- no public verification link is included yet
- revoked certificates cannot be emailed
- email sending must remain behind authenticated assigned-faculty course scope
- email must use the configured private certificate storage disk

## 9. Recommended Future Implementation Tasks

Recommended next hardening tasks:

- Task 140 - Activity log/audit hardening for certificate output actions
- Task 141 - Queue infrastructure readiness check
- Task 142 - Optional queued certificate email implementation
- Task 143 - Mail delivery monitoring and failure reporting

## 10. Acceptance Criteria for Future Queued Mail

Future queued certificate email should:

- pass the full test suite
- use queue infrastructure safely
- re-check revocation before sending
- attach the existing PDF only
- avoid duplicate sends unless explicitly requested
- expose safe faculty messages
- record appropriate metadata or audit logs
- not alter certificate issuance rules
- not alter certificate revocation rules
- not alter PDF generation behavior
- not expose public, signed, or download URLs

## 11. Verification Commands

Use these commands after mail or queue hardening changes:

```powershell
C:\php83\php.exe artisan --version
C:\php83\php.exe artisan test --compact
npm run build
git status --short
```
