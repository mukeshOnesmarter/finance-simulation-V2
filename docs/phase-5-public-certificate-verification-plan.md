# Phase 5 Public Certificate Verification Plan

## 1. Purpose

Public certificate verification would let employers or other external parties confirm whether a FLEXEE Corporate Finance Manufacturing certificate number is valid.

The feature must expose only a minimal, safe verification response. It must not expose private student, enrollment, course operations, certificate artifact, engine, or financial result data.

## 2. Proposed Future Public Route

Potential future route, not implemented in this task:

```text
GET /verify-certificate
```

Possible future flow:

1. User enters an exact certificate number.
2. System looks up that exact certificate number.
3. System returns one of:
   - `valid`
   - `revoked`
   - `not_found`
   - `not_publicly_verifiable`, if a future opt-in field is added

No public verification route, controller, Livewire page, or endpoint is implemented yet.

## 3. Data Exposure Rules

Publicly safe fields, subject to final approval:

- `certificate_number`
- Verification status: `valid`, `revoked`, or `not_found`
- Certificate status
- Issued date
- Revoked date if revoked
- Program title
- Student display name, if approved
- Course display name, if approved

Private fields that should not be public:

- Student email
- Enrollment id
- User id
- Firm id
- Faculty issuer email
- Internal metadata
- PDF path
- Storage path
- Download links
- EngineResult data
- Financial statement data

The first public version should prefer a sparse response. Student and course display names should be treated as product/privacy decisions, not automatic inclusions.

## 4. Revocation Behavior

Revoked certificates should verify as revoked. They should not be hidden as `not_found`, because that would make revocation indistinguishable from an invalid number and could weaken trust in the verification flow.

Safe revoked-state response:

- Show verification status: `revoked`
- Show certificate number
- Show revoked date if approved
- Do not show revocation reason by default

Revocation reason should remain private unless explicitly approved later.

## 5. Security and Abuse Prevention

Future public verification should include:

- Rate limiting
- Exact certificate number lookup only
- No wildcard search
- No autocomplete
- No listing endpoint
- No public download
- No public PDF access
- No student email exposure
- Optional audit logging
- Optional CAPTCHA if abuse appears

The public page should not reveal whether similar certificate numbers exist, and it should not provide hints for valid-number discovery.

## 6. Schema Decision

The current unique `certificate_number` field is enough for an initial public verification lookup.

No schema change is needed for the first public verification route if every certificate number is eligible for lookup by default.

Potential future fields, not added now:

- `public_verification_enabled` boolean
- `public_verification_token`
- `certificate_public_verification_events` or another audit log table

A future opt-in model would allow the system to return `not_publicly_verifiable` for certificates that exist but are not approved for public lookup.

## 7. Recommended Implementation Sequence

Recommended future tasks:

- Task 123C — Internal public verification data builder
- Task 124C — Public certificate verification route/page
- Task 125C — Rate limit and abuse controls
- Task 126C — Public verification audit logging, if desired

If an internal public verification data builder is created before Task 123C, then Task 123C can be skipped or converted into route/page implementation.

## 8. Acceptance Criteria for Future Route

The future public route should:

- Find certificates only by exact `certificate_number`
- Return `not_found` without leaking nearby or partial matches
- Show revoked status for revoked certificates
- Never expose metadata
- Never expose `pdf_path`
- Never expose download links
- Never expose student email
- Never expose raw database ids
- Never expose EngineResult or financial statement data
- Not require authentication for lookup
- Be rate-limited

## Optional Internal Builder Shape

If a future task creates `PublicCertificateVerificationDataBuilder`, it should be internal-only until the public route is explicitly implemented.

Suggested input:

- `?Certificate`

Suggested output for a missing certificate:

```php
[
    'status' => 'not_found',
    'certificate_number' => $searchedNumber,
]
```

Suggested output for an existing certificate:

```php
[
    'status' => 'valid', // or 'revoked'
    'certificate_number' => $certificate->certificate_number,
    'certificate_status' => $certificate->status,
    'issued_date_display' => $issuedDateDisplay,
    'revoked_date_display' => $revokedDateDisplay,
    'program_title' => 'FLEXEE Corporate Finance Manufacturing Simulation',
    'student_display_name' => $studentDisplayName,
    'course_display_name' => $courseDisplayName,
]
```

Builder rules:

- Do not include email.
- Do not include database ids.
- Do not include firm name unless explicitly approved.
- Do not include issuer details.
- Do not include metadata.
- Do not include PDF path or URL.
- Do not include download link.
- Revoked certificates return `revoked`, not `not_found`.

Pending certificates can initially return `valid` if the business meaning is "certificate record exists and is not revoked." If public wording needs to distinguish generated output from issued records, introduce a documented status such as `pending_public_display` in the builder task.

## Current Task Boundary

Task 122C is documentation-only.

It does not add:

- Public verification route
- Public verification controller or Livewire page
- Public certificate lookup UI
- Schema changes
- Certificate behavior changes
- PDF, download, or email behavior changes
- Engine or financial result behavior changes
