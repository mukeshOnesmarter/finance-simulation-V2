# Phase 6 Dependency and Security Audit

## 1. Title and Status

Status: Read-only audit. No dependencies changed in this task.

Current baseline:

- Laravel Framework 11.52.0
- `C:\php83\php.exe artisan test --compact`: 1544 passed, 1 skipped, 8565 assertions, 8 deprecated
- `npm run build`: passed
- `git status`: clean after Task 141

## 2. Audit Commands Run

Commands run for this audit:

- `C:\php83\php.exe artisan --version`: completed, Laravel Framework 11.52.0
- `composer --version`: completed, Composer 2.10.0 with PHP 8.4.21
- `npm --version`: completed, npm 10.8.2
- `composer audit`: completed with advisories and non-zero exit
- `composer show --direct`: completed
- `composer outdated --direct`: completed
- `npm audit`: completed with vulnerabilities and non-zero exit
- `npm outdated`: completed with outdated packages and non-zero exit
- `C:\php83\php.exe artisan test --compact`: completed
- `npm run build`: completed

No update, install, fix, or lockfile-writing commands were run.

## 3. Composer Audit Summary

`composer audit` reported 12 advisories affecting 8 packages.

Affected packages:

| Package | Direct or Transitive | Advisory / CVE | Severity | Summary |
| --- | --- | --- | --- | --- |
| `laravel/framework` | Direct | PKSA-mdq4-51ck-6kdq / CVE-2026-48019 | not listed | CRLF injection in default email rule |
| `symfony/http-foundation` | Transitive | PKSA-y6py-qpv1-h52p / CVE-2026-48736 | not listed | `IpUtils::PRIVATE_SUBNETS` SSRF bypass in private-network filtering |
| `symfony/http-kernel` | Transitive | PKSA-dw7n-x7f5-zf63 / CVE-2026-45075 | medium | HEAD request bypass for selected attribute method filters |
| `symfony/mailer` | Transitive | PKSA-28rh-rzzn-djk4 / CVE-2026-45068 | medium | Sendmail transport argument injection via dash-prefixed recipient |
| `symfony/mime` | Transitive | PKSA-wtxr-p26d-nn42 / CVE-2026-45070 | medium | email header injection via MIME parameter names |
| `symfony/mime` | Transitive | PKSA-2n2k-66v2-bwg3 / CVE-2026-45067 | high | email header / SMTP command injection via CRLF in address |
| `symfony/polyfill-intl-idn` | Transitive | PKSA-dwsq-ppd2-mb1x / CVE-2026-46644 | low | punycode insecure equivalence issue |
| `symfony/routing` | Transitive | PKSA-bf7t-jnpz-492k / CVE-2026-48784 | not listed | generated URL dot-segment encoding issue |
| `symfony/routing` | Transitive | PKSA-yc7t-91v9-99xs / CVE-2026-45065 | medium | route requirement bypass and off-site URL injection |
| `symfony/yaml` | Transitive | PKSA-v5yj-8nmz-sk2q / CVE-2026-45304 | low | YAML parser exponential memory allocation |
| `symfony/yaml` | Transitive | PKSA-ft77-7h5f-p3r6 / CVE-2026-45305 | low | YAML parser ReDoS |
| `symfony/yaml` | Transitive | PKSA-b14r-zh1d-vdrc / CVE-2026-45133 | low | YAML parser stack exhaustion |

Composer direct outdated summary:

- Patch/minor updates available: `laravel/breeze`, `laravel/horizon`, `laravel/pulse`, `laravel/sail`
- Major updates available but out of scope for immediate remediation: `laravel/framework`, `laravel/tinker`, `livewire/livewire`, `pestphp/pest`, `pestphp/pest-plugin-laravel`, `spatie/laravel-activitylog`, `spatie/laravel-backup`, `spatie/laravel-permission`

Laravel must remain 11.x for now, so remediation should target Laravel 11-compatible patch/minor releases and transitive Symfony patch releases, not a framework major upgrade.

## 4. Composer Direct Dependency Inventory

Key direct Composer packages:

- `laravel/framework` 11.52.0
- `livewire/livewire` 3.6.4
- `spatie/laravel-permission` 6.25.0
- `spatie/laravel-activitylog` 4.12.3
- `spatie/laravel-backup` 9.3.6
- `laravel/horizon` 5.46.0
- `laravel/reverb` 1.10.2
- `laravel/pulse` 1.7.3
- `barryvdh/laravel-dompdf` 3.1.2
- `laravel/telescope` 5.20.0
- `laravel/breeze` 2.4.1
- `laravel/pint` 1.29.1
- `pestphp/pest` 3.8.6
- `pestphp/pest-plugin-laravel` 3.2.0
- `mockery/mockery` 1.6.12
- `fakerphp/faker` 1.24.1

## 5. NPM Audit Summary

`npm audit` reported 2 moderate vulnerabilities:

| Package | Direct or Transitive | Severity | Summary | Fix |
| --- | --- | --- | --- | --- |
| `esbuild <=0.24.2` | Transitive through `vite` | moderate | dev server can be used by websites to send requests and read responses | `npm audit fix --force` would install Vite 8, a breaking change |
| `vite <=6.4.1` | Direct dev dependency | moderate | depends on vulnerable `esbuild` versions | safe patch path is not available through current audit recommendation |

`npm outdated` reported:

- `axios` current 1.16.1, wanted/latest 1.17.0
- `postcss` current 8.5.14, wanted/latest 8.5.15
- `tailwindcss` current 3.4.0, wanted 3.4.19, latest 4.3.0
- `laravel-vite-plugin` current/wanted 1.3.0, latest 3.1.0
- `vite` current/wanted 5.4.21, latest 8.0.16

`npm audit fix` was not run. `npm audit fix --force` would be risky because it proposes a breaking Vite major upgrade.

## 6. Risk Classification

### Immediate Production Blocker

- Composer mail-related advisories should be treated as blockers before enabling real production certificate email because this app sends certificate emails with attachments through Laravel Mail.
- `symfony/mime` CVE-2026-45067 is high severity and mail-path relevant.
- `laravel/framework` CVE-2026-48019 is email-validation related and should be remediated before production use of public or faculty-entered email flows.

### Must Fix Before Deployment

- `symfony/mailer` CVE-2026-45068
- `symfony/mime` CVE-2026-45070
- `symfony/routing` CVE-2026-45065 and CVE-2026-48784
- `symfony/http-kernel` CVE-2026-45075
- `symfony/http-foundation` CVE-2026-48736

These packages sit in runtime request, routing, response, and email paths.

### Should Fix Soon

- `symfony/polyfill-intl-idn` CVE-2026-46644
- `symfony/yaml` advisories CVE-2026-45304, CVE-2026-45305, CVE-2026-45133

These are lower-severity or less likely to be reachable in normal app use, but they should still be patched in the Composer remediation pass.

### Dev-Only Risk

- `npm audit` Vite/esbuild issue is mainly a development-server exposure concern. Production build artifacts are static and should not run the Vite dev server.
- Still, the frontend dependency set should be reviewed before deployment and dev-server exposure should be avoided on any production host.

### Monitor / Low Priority

- Major-version availability for Laravel 13, Livewire 4, Pest 4, Spatie major releases, Tailwind 4, and Vite 8 should be tracked but not mixed into security remediation unless required.

## 7. Recommended Remediation Plan

### Task 143 - Composer Security Patch Review

- Start with Composer because current advisories affect runtime Laravel/Symfony mail, routing, and HTTP components.
- Prefer patch/minor updates compatible with Laravel 11.x.
- Avoid broad major upgrades.
- Candidate first command should be reviewed before running, for example a targeted Composer update of Laravel/Symfony packages.
- Run focused certificate email/PDF/public verification tests after mail/routing-related updates.
- Run full suite and build after the dependency change.

### Task 144 - NPM Security Patch Review

- Review whether `axios`, `postcss`, and Tailwind 3.x updates are safe patch/minor updates.
- Do not run `npm audit fix --force`.
- Avoid Vite 8 until a planned frontend build-tool upgrade task exists.
- Confirm `npm run build` after any package-lock changes.

### Task 145 - PDF Package Security Check

- Specifically verify `barryvdh/laravel-dompdf` and `dompdf/dompdf` advisories.
- Confirm certificate PDF rendering uses local Blade data and no remote assets.
- Confirm no public HTML injection path feeds certificate PDFs.
- Re-run PDF generation and certificate preview tests.

### Task 146 - Production Dependency Lock and Deployment Baseline

- Commit clean dependency locks after approved remediation.
- Document final Composer and npm versions.
- Run `migrate:fresh --seed`, full suite, and build.
- Record final production-readiness baseline.

## 8. Safety Rules for Remediation

- One dependency group per task.
- No broad `composer update` without review.
- No `npm audit fix --force`.
- No major upgrades mixed with feature work.
- No framework major upgrade while Laravel must remain 11.x.
- Full test suite and build after each dependency change.
- Verify public certificate verification after routing-related updates.
- Verify certificate PDF generation after PDF-related updates.
- Verify certificate email delivery after mail/mime updates.
- Document any advisory intentionally deferred.

## 9. Known Constraints

- Laravel must remain 11.x for now.
- Composer is running with PHP 8.4.21 at `C:\php83\php.exe`.
- The app requires PHP `^8.3`.
- Local SQLite-backed Laravel tests must not run in parallel.
- One golden-run harness test is expected to skip until authoritative Apps Script fixtures exist.
- Production certificate emails are not queued yet.

## 10. Current Recommendation

It is safe to proceed to dependency remediation as a separate reviewed task, but production deployment should wait until the Composer runtime advisories are addressed or explicitly accepted.

Recommended first ecosystem: Composer.

Reason:

- Composer advisories affect runtime Laravel/Symfony components.
- Several findings touch mail, MIME, routing, and HTTP request handling.
- Certificate email is a production-facing feature path once a real mail provider is configured.

No dependency should be updated in this audit task. The next task should be a narrow Composer security patch review that keeps Laravel on 11.x and runs the full verification suite.
