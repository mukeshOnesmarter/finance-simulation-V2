# Phase 5 Certificate and Public Verification Handoff

## 1. Title and Status

Status: Certificate output and public verification track complete through Task 125C.

Current verification baseline:

- Laravel Framework 11.52.0
- `C:\php83\php.exe artisan migrate:fresh --seed`: passed
- `C:\php83\php.exe artisan test --compact`: 1432 passed, 8060 assertions, 8 deprecated
- `npm run build`: passed
- Git status clean after Task 125C

## 2. Completed Workflow Summary

The completed workflow is:

faculty verifies readiness
-> faculty issues certificate records
-> faculty previews certificate HTML
-> faculty generates PDF
-> PDF stored locally
-> student downloads own generated non-revoked certificate
-> faculty emails existing generated PDF
-> faculty can revoke certificate
-> revoked certificate blocks generation, email, and student download
-> public users can verify exact certificate number
-> public verification exposes only privacy-safe fields

## 3. Key Classes and Responsibilities

- `Certificate`: Persists certificate numbers, status, audit fields, relationships, and metadata.
- `CertificateIssuer`: Issues one certificate record per ready enrollment and prevents duplicate issuance.
- `CertificateRevoker`: Marks a certificate as revoked without deleting or replacing it.
- `CertificateTemplateDataBuilder`: Prepares full certificate template data for HTML/PDF rendering.
- `CertificatePdfGenerator`: Renders and stores a certificate PDF for a non-revoked certificate.
- `CertificateEmailSender`: Sends an existing generated certificate PDF to the certificate student.
- `CertificateGeneratedMail`: Defines the certificate email and attaches the stored PDF.
- `PublicCertificateVerificationDataBuilder`: Builds the privacy-filtered public verification response.
- `CertificatePreview`: Faculty Livewire page for HTML preview, PDF generation, and email actions.
- `CertificateStatus`: Student Livewire page for own certificate status and download availability.
- `CertificateDownloadController`: Serves authenticated student downloads for own generated non-revoked certificate PDFs.
- `CertificateVerification`: Public Livewire page for exact certificate-number verification.

## 4. Route Inventory

Faculty:

- `faculty.courses.certification-readiness`
- `faculty.courses.certificates`
- `faculty.courses.certificates.preview`

Student:

- `student.certificate.status`
- `student.certificate.download`

Public:

- `public.certificates.verify`

Explicitly not present:

- Public certificate download route
- Public certificate PDF route
- Public certificate email route
- Bulk generation/email route
- Certificate reissue route
- Certificate template management route
- Student certificate list route
- Student certificate preview route

## 5. Storage and Metadata

Certificate PDFs are stored on the local Laravel storage disk.

Deterministic PDF path:

```text
certificates/{certificate_id}/certificate.pdf
```

Certificate metadata keys used by the current workflow:

- `source`
- `course_name`
- `firm_name`
- `quarter_number`
- `pdf_path`
- `pdf_generated_at`
- `pdf_generated_by_user_id`
- `email_sent_at`
- `email_sent_by_user_id`
- `email_sent_to`

Safety:

- No absolute file system path is exposed.
- No public URL is generated.
- No signed URL is generated.
- Public verification does not expose certificate metadata.

## 6. Public Verification Privacy Contract

Public verification may show:

- Certificate number
- Verification status
- Certificate status
- Issued date
- Revoked date if revoked
- Program title
- Student display name
- Course display name

Public verification must not show:

- Student email
- User id
- Enrollment id
- Course id
- Firm id
- Certificate id
- Firm name
- Issuer/revoker information
- Revocation reason
- Metadata
- `pdf_path`
- Download URL
- Public URL
- Signed URL
- Storage path
- EngineResult data
- Financial statement data

## 7. Security and Abuse Controls

- Exact certificate-number lookup only.
- Whitespace trimming only.
- No fuzzy matching.
- No wildcard search.
- No autocomplete.
- No listing endpoint.
- Route throttle: `throttle:10,1`.
- No public PDF/download.
- No public email action.

## 8. Testing Coverage

Current coverage includes:

- `CertificateTemplateDataBuilder` tests
- `CertificatePdfGenerator` tests
- `CertificateEmailSender` tests
- Student download tests
- Public verification data builder tests
- Public verification page tests
- Certificate output workflow integration tests
- Certificate output closeout audit tests
- Public verification closeout audit tests

## 9. Known Deferred Work

- Bulk certificate generation
- Bulk certificate email
- Certificate reissue/versioning
- Certificate template customization
- Production/cloud storage decision
- Signed/private download strategy if needed later
- Email queueing/delivery monitoring
- Public verification audit logging
- CAPTCHA or enhanced abuse prevention if needed
- Golden-run engine validation
- Faculty analytics dashboards

## 10. Operational Notes

- Use `C:\php83\php.exe` for PHP commands.
- Composer is installed and the DomPDF dependency is present.
- Avoid running multiple SQLite-backed Laravel test commands in parallel.
- Public verification is privacy-filtered and should stay minimal unless explicitly approved.
- Certificate download remains authenticated student-only.

## 11. Suggested Next Phase 5 Work

- Golden-run fixture intake if Apps Script outputs are available.
- Faculty analytics dashboard planning if fixtures are still unavailable.
- Bulk certificate operations only after the current single-certificate workflow remains stable.
- Public verification audit logging and rate-limit hardening if external use increases.
