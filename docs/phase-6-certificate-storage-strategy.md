# Phase 6 Certificate Storage Strategy

## 1. Purpose

This document records the production storage strategy for generated certificate PDFs. Task 138 keeps the current local/private behavior by default while adding a central configuration point for a future private storage disk.

## 2. Current Behavior

- Certificate PDFs are stored through Laravel Storage.
- The default disk remains `local`.
- The default deterministic path remains `certificates/{certificate_id}/certificate.pdf`.
- Student downloads remain authenticated and own-enrollment scoped.
- Faculty email delivery attaches an existing generated PDF.
- Public certificate verification does not expose certificate PDFs.

## 3. Configuration

Certificate PDF storage is controlled by:

```env
CERTIFICATE_STORAGE_DISK=local
CERTIFICATE_STORAGE_PATH_PREFIX=certificates
```

The application reads:

- `config('certificates.disk')`
- `config('certificates.path_prefix')`

The default disk resolves to `local`, and the default path prefix resolves to `certificates`.

## 4. Why Public Storage Is Not Appropriate

Certificate PDFs contain student completion records and should not be exposed through a public disk, `storage:link`, public URLs, or signed URLs unless a future design explicitly approves that model.

The current design keeps certificate access mediated by application authorization:

- students download only their own generated, non-revoked certificate;
- faculty can generate and email certificates only within assigned course scope;
- public verification exposes privacy-safe fields only, not files.

## 5. Production Options

### Option A: Local Private Durable Disk

Use a private durable disk attached to the application server.

Requirements:

- persistent storage across deployments;
- backups include certificate PDFs;
- application user can write to the configured path;
- web server does not expose the private storage directory.

This is the simplest option for a single-server deployment.

### Option B: Private S3/Object Storage

Use a private object storage bucket through a Laravel filesystem disk.

Requirements:

- private bucket policy;
- no public object ACLs;
- application-mediated downloads only;
- credentials managed through production secrets;
- backup, retention, and restore expectations documented.

This is preferred if the app will run on multiple servers or containers.

## 6. Backups and Retention

Certificate PDFs should be included in the same operational backup plan as other durable application data. Backups should be restore-tested before production use.

Retention decisions should answer:

- how long certificate PDFs are retained;
- whether revoked certificate PDFs remain stored;
- how deleted storage objects are audited or restored;
- how certificate PDFs move if the storage disk changes later.

## 7. Horizontal Scaling Notes

If more than one web server or worker can generate, email, or download certificates, local per-server storage is risky because one node may not see files written by another node.

For horizontal scaling, use shared private storage such as a network volume or private object storage disk.

## 8. Future Cloud Disk Task

A future task can switch `CERTIFICATE_STORAGE_DISK` to a private cloud disk after:

- the disk is configured in `config/filesystems.php`;
- bucket policy is private;
- tests cover the selected disk behavior;
- backups and retention are documented;
- deployment secrets are available;
- no public URL or signed URL behavior is introduced without explicit approval.
