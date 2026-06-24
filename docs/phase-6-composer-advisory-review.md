# Phase 6 Composer Advisory Review and Ignore-Policy Decision

## 1. Title and Status

Status: Review only. No dependency changes and no advisory ignores were applied in this task.

Current baseline:

- Laravel Framework 11.52.0
- Composer version 2.10.0
- PHP version 8.4.21 via `C:\php83\php.exe`
- Task 143-B baseline: clean working tree after documenting the Composer security remediation blocker
- `C:\php83\php.exe artisan test --compact`: 1544 passed, 1 skipped, 8565 assertions, 8 deprecated
- `npm run build`: passed

Task 144A reviews the active Composer advisories and documents policy options for human approval. It does not add advisory ignores, update packages, change Composer files, or upgrade Laravel.

## 2. Advisory Inventory

`composer audit --format=json` currently reports 12 advisories across 8 packages.

| Package | Installed | Direct? | Advisory / CVE | Severity | Short description | Affected constraint | Runtime relevance |
| --- | ---: | --- | --- | --- | --- | --- | --- |
| `laravel/framework` | 11.52.0 | Direct | `PKSA-mdq4-51ck-6kdq` / `CVE-2026-48019` | Not listed | Laravel CRLF injection in default email rule | `>=11.0.0,<12.0.0` | High |
| `symfony/http-foundation` | 7.4.8 | Transitive | `PKSA-y6py-qpv1-h52p` / `CVE-2026-48736` | Not listed | `IpUtils::PRIVATE_SUBNETS` omits IPv6 transition forms, allowing SSRF bypass in `NoPrivateNetworkHttpClient` | `>=7.4.0,<7.4.13` | Medium / unknown |
| `symfony/http-kernel` | 7.4.11 | Transitive | `PKSA-dw7n-x7f5-zf63` / `CVE-2026-45075` | Medium | HEAD request bypasses method filters in selected Symfony attributes | `>=7.4.0,<7.4.12` | Medium |
| `symfony/mailer` | 7.4.8 | Transitive | `PKSA-28rh-rzzn-djk4` / `CVE-2026-45068` | Medium | Argument injection in `SendmailTransport` via dash-prefixed recipient address | `>=7.4.0,<7.4.12` | High |
| `symfony/mime` | 7.4.9 | Transitive | `PKSA-wtxr-p26d-nn42` / `CVE-2026-45070` | Medium | Email header injection via non-token characters in MIME parameter names | `>=7.4.0,<7.4.12` | High |
| `symfony/mime` | 7.4.9 | Transitive | `PKSA-2n2k-66v2-bwg3` / `CVE-2026-45067` | High | Email header / SMTP command injection via CRLF in `Symfony\Component\Mime\Address` | `>=7.4.0,<7.4.12` | High |
| `symfony/polyfill-intl-idn` | 1.37.0 | Transitive | `PKSA-dwsq-ppd2-mb1x` / `CVE-2026-46644` | Low | Punycode `xn--` labels can decode to ASCII-only insecure equivalence | `>=1.17.1,<1.38.1` | Low / medium |
| `symfony/routing` | 7.4.9 | Transitive | `PKSA-bf7t-jnpz-492k` / `CVE-2026-48784` | Not listed | Dot-segment encoding in generated URLs can collapse off-route under RFC 3986 normalization | `>=7.4.0,<7.4.13` | High / medium |
| `symfony/routing` | 7.4.9 | Transitive | `PKSA-yc7t-91v9-99xs` / `CVE-2026-45065` | Medium | Route requirement bypass via unanchored regex alternation can produce off-site `//host` URLs | `>=7.4.0,<7.4.12` | High / medium |
| `symfony/yaml` | 7.4.11 | Transitive | `PKSA-v5yj-8nmz-sk2q` / `CVE-2026-45304` | Low | YAML parser exponential memory allocation via recursive collection-alias expansion | `>=7.4.0,<7.4.12` | Low |
| `symfony/yaml` | 7.4.11 | Transitive | `PKSA-ft77-7h5f-p3r6` / `CVE-2026-45305` | Low | YAML parser ReDoS via catastrophic backtracking in `Parser::cleanup()` regex | `>=7.4.0,<7.4.12` | Low |
| `symfony/yaml` | 7.4.11 | Transitive | `PKSA-b14r-zh1d-vdrc` / `CVE-2026-45133` | Low | YAML parser stack exhaustion via unbounded recursion in nested structures | `>=7.4.0,<7.4.12` | Low |

Composer audit did not report fixed package versions in the JSON output. Task 143 attempted a narrow update, but Composer refused available Laravel 11 candidates because active advisories still apply to those candidates.

Key direct dependencies in the current project include:

- `laravel/framework` 11.52.0
- `livewire/livewire` 3.6.4
- `barryvdh/laravel-dompdf` 3.1.2
- `laravel/horizon` 5.46.0
- `laravel/reverb` 1.10.2
- `laravel/pulse` 1.7.3
- `laravel/telescope` 5.20.0
- `spatie/laravel-activitylog` 4.12.3
- `spatie/laravel-backup` 9.3.6
- `spatie/laravel-permission` 6.25.0
- Pest, Mockery, Faker, Sail, Pint, Collision, Ignition, and related dev tooling

## 3. Reachability Review

### High Runtime Relevance

- `laravel/framework` / `CVE-2026-48019`: Laravel validation and email handling are central to the app. The app has auth flows, invitation-related configuration, student email fields, and certificate email delivery.
- `symfony/mailer` / `CVE-2026-45068`: Certificate email delivery uses Laravel Mail and attaches generated PDFs. Risk depends on production mail transport, but mail is a runtime feature.
- `symfony/mime` / `CVE-2026-45070` and `CVE-2026-45067`: Certificate mail uses MIME messages, recipient addresses, and attachments. The high-severity CRLF advisory should be treated conservatively before production email is enabled.
- `symfony/routing` / `CVE-2026-48784` and `CVE-2026-45065`: Laravel route generation is runtime-critical. The app has public certificate verification, authenticated student certificate download, and faculty certificate/analytics routes.

### Medium Runtime Relevance

- `symfony/http-kernel` / `CVE-2026-45075`: Laravel request handling uses Symfony HTTP kernel internals. The specific Symfony attributes described by the advisory are not known to be used directly in this app, but request method handling is runtime-relevant.
- `symfony/http-foundation` / `CVE-2026-48736`: Laravel request/response handling uses HttpFoundation. The specific `NoPrivateNetworkHttpClient` scenario is not known to be used by the app, but the package is runtime-loaded.
- `symfony/polyfill-intl-idn` / `CVE-2026-46644`: IDN handling may matter for email domains, URLs, or validation. The direct runtime path is less obvious than mail/routing, but the package is in the runtime dependency graph.

### Low Runtime Relevance

- `symfony/yaml` / `CVE-2026-45304`, `CVE-2026-45305`, and `CVE-2026-45133`: The app does not appear to parse untrusted YAML in normal certificate, analytics, auth, or financial-result workflows. These should still be patched when a safe dependency path exists, but they are lower reachability than mail, routing, and framework advisories.

### Not Likely Dev-Only

None of the reported advisories should be dismissed as purely dev-only without deeper evidence. Several packages are transitive runtime dependencies. The YAML advisories look lower exposure, but the package itself is not merely a dev package.

## 4. Policy Options

| Advisory | Recommended policy option | Rationale |
| --- | --- | --- |
| `laravel/framework` `CVE-2026-48019` | E. Production blocker until fixed, with A. wait for upstream Laravel 11 patch as the preferred path | Direct framework advisory affecting Laravel 11. Do not ignore or upgrade major versions without approval. |
| `symfony/mailer` `CVE-2026-45068` | E. Production blocker until fixed, with A. wait for upstream Laravel 11-compatible patch | Runtime certificate email uses Laravel Mail. Production mail should not be enabled casually while active mail transport advisories remain. |
| `symfony/mime` `CVE-2026-45067` | E. Production blocker until fixed | High severity and directly relevant to email address handling. Temporary ignore would require explicit review and compensating controls. |
| `symfony/mime` `CVE-2026-45070` | E. Production blocker until fixed | Runtime mail/MIME relevance because certificate emails include an attached PDF. |
| `symfony/routing` `CVE-2026-48784` | E. Production blocker until fixed or explicitly accepted | Routing and URL generation touch public and authenticated routes. |
| `symfony/routing` `CVE-2026-45065` | E. Production blocker until fixed or explicitly accepted | URL generation has broad runtime relevance. |
| `symfony/http-kernel` `CVE-2026-45075` | A. Wait for upstream patch; E if production exposure cannot be bounded | Medium severity and runtime request handling relevance. Direct attribute reachability is uncertain. |
| `symfony/http-foundation` `CVE-2026-48736` | A. Wait for upstream patch; B only with explicit SSRF reachability review | App use of `NoPrivateNetworkHttpClient` is not known, but package is runtime-loaded. |
| `symfony/polyfill-intl-idn` `CVE-2026-46644` | A. Wait for patch; D. monitor only if mail/domain exposure is bounded | Low severity, but mail/domain validation may touch IDN behavior. |
| `symfony/yaml` advisories | D. Monitor / A. patch when safe | Low runtime reachability unless untrusted YAML parsing is introduced. |

No advisory ignores are approved by this document. If production deployment must proceed before upstream fixes are available, advisory ignores must be handled in a separate approved task.

## 5. Advisory Ignore Policy Template

Advisory ignores must be explicit, temporary, documented, and reviewed. Any future ignore should use this template:

- advisory ID:
- package:
- reason for temporary ignore:
- reachability assessment:
- compensating controls:
- expiry/review date:
- owner:
- approval:
- removal trigger:

Minimum expectations:

- One ignore decision per advisory or tightly related advisory group.
- No broad ignore list without risk classification.
- A named owner and review date are required.
- The removal trigger should normally be "safe upstream patch available and verified."
- Production deployment notes must identify every ignored advisory.

## 6. Recommendation

Do not force Composer updates now, do not add advisory ignores in this task, and do not upgrade Laravel to 12 inside a narrow security patch task.

Current recommendation:

- Treat the Laravel, Symfony Mailer, Symfony Mime, Symfony Routing, and selected HTTP advisories as production blockers unless an explicit risk-acceptance policy is approved.
- Wait for a safe Laravel 11-compatible patch path where possible.
- Start a Laravel 12 feasibility audit in parallel so the team understands the cost of moving if Laravel 11 fixes lag.
- Consider temporary advisory ignores only after human security review, with documented reachability, compensating controls, owner, and expiry date.
- Keep npm security remediation separate until the Composer path is decided, because Composer currently contains runtime-relevant advisories in framework, routing, and mail layers.

## 7. Next Tasks

- Task 144B — Laravel 12 Upgrade Feasibility Audit
- Task 144C — Retry Laravel 11 Security Patch When Available
- Task 144D — Advisory Ignore Policy Implementation, only if approved
- Task 145 — NPM Security Patch Review

## 8. Verification

Commands for this task:

```powershell
C:\php83\php.exe artisan --version
composer --version
git status --short
composer audit --format=json
composer show --direct
C:\php83\php.exe artisan test --compact
npm run build
git status --short
```

Expected task constraints:

- No Composer files changed.
- No npm files changed.
- No application code changed.
- No tests changed.
- No advisory ignores added.
- Laravel remains 11.x.
