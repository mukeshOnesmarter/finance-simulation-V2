# Phase 6 NPM Security Review

## 1. Title and Status

Status: Review only. No npm package changes were made in this task.

Current baseline:

- npm version 10.8.2
- Laravel Framework 11.52.0
- Task 144B baseline: `C:\php83\php.exe artisan test --compact` reported 1544 passed, 1 skipped, 8565 assertions, 8 deprecated
- `npm run build`: passed
- Git status was clean after Task 144B

Task 145 reviews npm audit and outdated output only. It does not run `npm audit fix`, does not run `npm audit fix --force`, does not update package files, and does not change Vite/Tailwind/JS build behavior.

## 2. NPM Audit Summary

`npm audit` reports 2 moderate vulnerabilities:

| Package | Dependency type | Severity | Summary | Fix recommendation |
| --- | --- | --- | --- | --- |
| `esbuild` `<=0.24.2` | Transitive via `vite` | Moderate | Development server exposure: websites can send requests to the dev server and read responses | `npm audit fix --force` |
| `vite` `<=6.4.1` | Direct dev dependency | Moderate | Depends on vulnerable `esbuild` versions | `npm audit fix --force` |

npm recommends:

```text
npm audit fix --force
```

That would install `vite@8.0.16`, which is a breaking major upgrade from the current Vite 5 line. This task does not apply that fix.

## 3. NPM Outdated Summary

`npm outdated` reports:

| Package | Current | Wanted | Latest | Assessment |
| --- | ---: | ---: | ---: | --- |
| `axios` | 1.16.1 | 1.17.0 | 1.17.0 | Safe-looking minor update candidate |
| `postcss` | 8.5.14 | 8.5.15 | 8.5.15 | Safe-looking patch update candidate |
| `tailwindcss` | 3.4.0 | 3.4.19 | 4.3.0 | Tailwind 3 patch/minor candidate; Tailwind 4 is a separate major upgrade |
| `laravel-vite-plugin` | 1.3.0 | 1.3.0 | 3.1.0 | Major upgrade available; do not mix with Vite review casually |
| `vite` | 5.4.21 | 5.4.21 | 8.0.16 | Major upgrade required for npm audit fix according to npm |

Current direct frontend dependencies from `package.json`:

- `@tailwindcss/forms` `^0.5.2`
- `alpinejs` `^3.4.2`
- `autoprefixer` `^10.4.2`
- `axios` `^1.6.4`
- `laravel-vite-plugin` `^1.0`
- `postcss` `^8.4.31`
- `tailwindcss` `^3.1.0`
- `vite` `^5.0`

## 4. Risk Classification

### Build-Time / Development-Server Risk

The reported vulnerability is centered on the Vite development server through `esbuild`. The app's production server runtime is Laravel/PHP, and `vite build` outputs static assets under `public/build`.

This does not mean the issue can be ignored, but it means the risk is different from a production PHP runtime advisory:

- It is most relevant to local/dev environments running `vite`.
- It may matter for any shared, remote, or publicly reachable development server.
- It is not directly exercised by public certificate verification, student certificate download, faculty analytics, or Laravel routes in production.

### Public Route Exposure Risk

No evidence from this audit suggests the vulnerability is directly reachable through Laravel public routes. Public certificate verification remains a server-rendered/public Livewire route backed by Laravel authorization/privacy rules and built frontend assets.

### Requires Major Upgrade

The npm-recommended remediation requires Vite 8. That is a major tooling jump and should be handled separately with Laravel Vite plugin compatibility review and frontend smoke testing.

### Low / Monitor

Patch/minor candidates such as `postcss`, `axios`, and Tailwind 3.x updates appear lower risk, but they do not resolve the reported Vite/esbuild audit finding by themselves.

## 5. Remediation Options

### Option A — Safe Patch/Minor Updates Only

Potentially update direct packages within the current major line:

- `axios` 1.16.1 to 1.17.0
- `postcss` 8.5.14 to 8.5.15
- `tailwindcss` 3.4.0 to 3.4.19

This would require:

- No `npm audit fix --force`
- Review of package-lock changes
- `npm run build`
- Full PHP test suite

This option may improve dependency freshness but is not expected to clear the Vite/esbuild audit finding.

### Option B — Vite Major Upgrade Task

Handle Vite 8 as a separate task:

- Review Laravel Vite plugin compatibility
- Review Tailwind/PostCSS compatibility
- Consider whether `laravel-vite-plugin` must move from 1.x to a newer major
- Run `npm run build`
- Run browser/manual smoke checks for auth, faculty pages, student pages, certificates, public verification, and analytics
- Run the full PHP test suite

This is the only currently identified path npm suggests to clear the audit issue, but it carries higher build-tooling risk.

### Option C — Monitor Until Safe Non-Major Fix Exists

If production deployment does not expose a Vite dev server and Composer security advisories remain the higher blocker, it may be reasonable to monitor this npm finding until a non-major remediation path exists.

This should be revisited if:

- Vite 5 receives a safe patch path
- The app's development server is exposed beyond localhost
- Deployment process uses Vite in a way that exposes the dev server
- Security policy requires zero npm audit findings before production

## 6. Recommendation

Do not run `npm audit fix --force`.

Recommended posture:

- Treat the Vite/esbuild issue as a development/build-tool risk, not the top production runtime blocker.
- Composer advisories in Laravel, routing, mail, and MIME remain higher priority for production readiness.
- Consider a narrow npm patch/minor task for `axios`, `postcss`, and Tailwind 3.x only if dependency freshness is desired.
- Treat Vite 8 as a separate feasibility/upgrade task, not a quick audit fix.
- Keep npm work separate from Composer remediation so build-tool churn does not obscure the framework security decision.

No npm issue in this review appears to immediately override the Composer production blocker, assuming the Vite dev server is not exposed publicly.

## 7. Proposed Next Tasks

- Task 146 — NPM patch/minor dependency update, if safe
- Task 147 — Vite major upgrade feasibility, if required
- Task 148 — Frontend build smoke test checklist
- Task 149 — Dependency/security closeout plan

## 8. Verification

Commands for this task:

```powershell
C:\php83\php.exe artisan --version
npm --version
git status --short
npm audit
npm outdated
C:\php83\php.exe artisan test --compact
npm run build
git status --short
```

Expected task constraints:

- No npm files changed.
- No Composer files changed.
- No application code changed.
- No tests changed.
- No package updates installed.
- No `npm audit fix` or `npm audit fix --force` executed.

## 9. NPM Patch/Minor Remediation — Task 146

Status: Narrow patch/minor remediation completed. No major frontend tooling updates were applied.

Command used:

```powershell
npm install axios@^1.17.0 postcss@^8.5.15 tailwindcss@^3.4.19
```

Packages updated:

| Package | Before | After | Scope |
| --- | ---: | ---: | --- |
| `axios` | 1.16.1 | 1.17.0 | Minor update within 1.x |
| `postcss` | 8.5.14 | 8.5.15 | Patch update within 8.x |
| `tailwindcss` | 3.4.0 | 3.4.19 | Patch/minor update within 3.x |

`package.json` was updated only for these three approved ranges:

- `axios`: `^1.6.4` to `^1.17.0`
- `postcss`: `^8.4.31` to `^8.5.15`
- `tailwindcss`: `^3.1.0` to `^3.4.19`

`package-lock.json` was regenerated by npm for the approved updates.

Audit result after Task 146:

- `npm audit` still reports 2 moderate vulnerabilities.
- Remaining advisory path is unchanged: `vite <=6.4.1` depends on vulnerable `esbuild <=0.24.2`.
- npm still recommends `npm audit fix --force`, which would install `vite@8.0.16`.

Intentional deferrals:

- Vite remains on 5.4.21.
- Tailwind remains on 3.x.
- `laravel-vite-plugin` remains on 1.3.0.
- `npm audit fix` and `npm audit fix --force` were not run.
- Vite 8 remains a separate major-upgrade feasibility task.

Verification for Task 146:

```powershell
npm audit
npm run build
C:\php83\php.exe artisan test --compact
git status --short
```

Expected remaining risk:

- The Vite/esbuild moderate development-server advisory remains until either a safe non-major Vite path appears or a separate Vite major-upgrade task is approved.
