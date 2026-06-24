# Phase 5 Certificate Output Closeout

## 1. Title and Status

Status: Certificate output path implemented through Task 119B.

Current verification baseline:

- Laravel Framework 11.52.0
- `C:\php83\php.exe artisan migrate:fresh --seed`: passed
- `C:\php83\php.exe artisan test --compact`: 1402 passed, 7775 assertions, 8 deprecated
- `npm run build`: passed
- Git status clean after Task 119B

## 2. Completed Certificate Workflow

The current certificate output workflow is:

faculty certification readiness
-> faculty issues certificate records
-> faculty previews certificate HTML
-> faculty generates certificate PDF
-> PDF stored locally
-> certificate status becomes generated
-> student downloads own generated non-revoked certificate
-> faculty emails existing generated PDF
-> faculty can revoke certificate
-> revoked certificate blocks download, email, and generation
-> student sees revoked status

## 3. Key Classes and Responsibilities

- `CertificateTemplateDataBuilder`: Builds a structured, presentation-safe data array for certificate rendering without exposing arbitrary metadata.
- `CertificatePdfGenerator`: Renders the certificate PDF with DomPDF, stores it on the local disk, and records generation metadata.
- `CertificateEmailSender`: Emails an existing generated certificate PDF to the certificate student and records email metadata.
- `CertificateIssuer`: Creates certificate records for certification-ready enrollments while preserving one certificate per enrollment.
- `CertificateRevoker`: Marks certificates as revoked without deleting or replacing the certificate record.
- `CertificateGeneratedMail`: Defines the certificate-ready email and attaches the stored generated PDF.
- `Certificate` model: Persists certificate status, audit fields, relationships, and metadata for generation/email artifacts.

## 4. Routes and Access

Faculty routes:

- `faculty.courses.certification-readiness`
- `faculty.courses.certificates`
- `faculty.courses.certificates.preview`

Student routes:

- `student.certificate.status`
- `student.certificate.download`

The faculty certificate preview page includes Livewire actions for generating the PDF and emailing the generated PDF. The student download route serves only the authenticated student's own generated, non-revoked certificate when the stored file is present.

No public certificate verification route exists yet.

## 5. Storage and Metadata

Certificate PDFs are stored on the local Laravel storage disk at the deterministic path:

```text
certificates/{certificate_id}/certificate.pdf
```

Certificate metadata keys used by the output workflow:

- `pdf_path`
- `pdf_generated_at`
- `pdf_generated_by_user_id`
- `email_sent_at`
- `email_sent_by_user_id`
- `email_sent_to`

The workflow does not expose absolute filesystem paths. It does not generate public URLs or signed URLs.

## 6. Safety and Authorization Rules

- Certificate issuance is limited to one certificate per enrollment.
- PDF generation is blocked for revoked certificates.
- Student download is allowed only for the authenticated student's own generated, non-revoked certificate with a stored file present.
- Email delivery is allowed only for generated, non-revoked certificates with a stored file and recipient email.
- Revocation is non-destructive: certificate records remain in the database.
- Faculty certificate actions are scoped to assigned faculty and co-faculty for the course.
- Student certificate views and downloads are scoped to the authenticated user's enrollment.
- Certificate pages and actions do not run `ManufacturingCFEngine`.

## 7. Testing Coverage

Current coverage includes:

- Unit tests for `CertificateTemplateDataBuilder`, `CertificatePdfGenerator`, `CertificateEmailSender`, `CertificateIssuer`, and `CertificateRevoker`.
- Faculty feature tests for readiness, issuance, management, preview, PDF generation, email delivery, and revocation.
- Student feature tests for certificate status and download.
- Phase 5 certificate output workflow integration tests covering issue, preview, PDF generation, student download, email, revocation, and blocked output after revocation.
- Route boundary tests preventing public verification, bulk generation, bulk email, reissue, and template-management routes.

## 8. Known Deferred Work

- Public certificate verification
- Bulk certificate generation
- Bulk certificate email
- Certificate reissue/versioning
- Certificate template customization
- Certificate storage disk decision for production/cloud
- Certificate audit/activity log enhancement
- Email queueing/delivery monitoring
- Styling polish for PDF template
- Golden-run engine validation remains separate

## 9. Operational Notes

- Do not run multiple SQLite-backed Laravel test processes in parallel; it has repeatedly corrupted the local SQLite file.
- Use `C:\php83\php.exe` explicitly for Laravel commands.
- Composer and DomPDF are installed.
- DomPDF dependency was added in Task 116B-P.

## 10. Suggested Next Tasks

- Task 121B — Certificate output closeout audit tests, if desired.
- Task 121A — Golden-run fixture intake, if Apps Script fixtures become available.
- Task 121C — Public certificate verification planning.
