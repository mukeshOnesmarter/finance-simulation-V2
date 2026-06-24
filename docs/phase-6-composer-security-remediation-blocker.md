# Phase 6 Composer Security Remediation Blocker

## 1. Status

Task 143 attempted narrow Composer security remediation, but no package changes were made.

Current repo status before this blocker note:

- `git status`: clean
- Laravel Framework 11.52.0
- `C:\php83\php.exe artisan test --compact`: 1544 passed, 1 skipped, 8565 assertions, 8 deprecated
- `npm run build`: passed

## 2. Command Attempted

The attempted narrow remediation command was:

```powershell
composer update laravel/framework symfony/mailer symfony/mime symfony/routing symfony/http-kernel symfony/http-foundation symfony/yaml symfony/polyfill-intl-idn --with-dependencies
```

## 3. Blocker Summary

Composer did not update any packages.

Observed blocker:

- the root project requires `laravel/framework ^11.0`;
- Composer found Laravel 11 candidates through `v11.54.0`;
- Composer refused those Laravel 11 candidates because they are affected by active security advisories;
- Composer also reported locked packages such as `laravel/telescope` and `pestphp/pest-plugin-laravel` depend on Laravel framework ranges that still resolve to advisory-blocked Laravel candidates;
- Composer suggested `--with-all-dependencies`;
- the team did not use `--with-all-dependencies` because the blocker is advisory policy, not simply dependency resolution;
- no files were changed.

This means Task 143 should not continue as a normal patch update until a package-policy decision is made.

## 4. Policy Choices

### Option A - Wait for Laravel 11.x Security Release

This is the safest option.

Benefits:

- preserves Laravel 11;
- avoids advisory-ignore policy;
- keeps Task 143 as a narrow security patch task;
- allows retrying the same narrow update later.

Tradeoff:

- production deployment remains blocked or explicitly risk-accepted until a safe Laravel 11 release is available.

### Option B - Explicitly Ignore Selected Advisory IDs

This requires human security review.

Rules if this option is ever approved:

- ignore only specific advisory IDs;
- document why each advisory is not reachable or is temporarily accepted;
- include an expiry or review date;
- keep the ignore policy narrow;
- rerun `composer audit`;
- document remaining risk in the deployment handoff.

This option is not approved yet.

### Option C - Plan Laravel 12 Upgrade

This is a larger upgrade task and is out of scope for Task 143.

A Laravel 12 upgrade would require compatibility review across:

- Laravel framework and first-party packages;
- Livewire;
- Horizon;
- Reverb;
- Pulse;
- Telescope;
- Spatie packages;
- DomPDF integration;
- test suite;
- deployment configuration.

This option should be planned as its own upgrade feasibility and implementation track.

## 5. Recommendation

Do not force update now.

Do not add Composer advisory ignores now.

Do not upgrade to Laravel 12 inside a security patch task.

Treat this as a production deployment blocker until one of these happens:

- a safe Laravel 11 patch release is available;
- an advisory-ignore policy is explicitly approved with rationale and review date;
- a Laravel 12 upgrade plan is approved.

## 6. Next Suggested Tasks

- Task 144A - Composer advisory review and ignore-policy decision
- Task 144B - Laravel 12 upgrade feasibility audit
- Task 144C - Retry Laravel 11 security patch after upstream release

## 7. Verification

Use the standard verification commands after this documentation-only task:

```powershell
C:\php83\php.exe artisan --version
C:\php83\php.exe artisan test --compact
npm run build
git status --short
```
