# Phase 6 Vite Major Upgrade Feasibility Audit

## 1. Title and Status

Status: Feasibility audit only. No npm packages were changed.

Current baseline:

- npm version 10.8.2
- Node version 20.19.5
- Laravel Framework 11.52.0
- Vite version 5.4.21
- Laravel Vite plugin version 1.3.0
- Tailwind CSS version 3.4.19
- PostCSS version 8.5.15
- Autoprefixer version 10.5.0
- Task 146 verification baseline: `C:\php83\php.exe artisan test --compact` reported 1544 passed, 1 skipped, 8565 assertions, 8 deprecated
- `npm run build`: passed

This audit does not update Vite, npm packages, package files, Vite config, Tailwind config, Composer files, application code, tests, routes, or schema.

## 2. Why This Audit Exists

`npm audit` still reports 2 moderate vulnerabilities through Vite and esbuild after Task 146 patch/minor updates.

The remaining advisory path is:

- `vite <=6.4.1`
- vulnerable transitive `esbuild <=0.24.2`

npm recommends:

```text
npm audit fix --force
```

That would install `vite@8.0.16`, a breaking major jump from the current Vite 5 line. A Vite major upgrade should be evaluated separately before changing build tooling.

## 3. Current Frontend Stack

Installed package summary:

| Package | Installed | Notes |
| --- | ---: | --- |
| `vite` | 5.4.21 | Direct dev dependency |
| `laravel-vite-plugin` | 1.3.0 | Direct dev dependency; depends on Vite 5 in current install |
| `tailwindcss` | 3.4.19 | Direct dev dependency |
| `postcss` | 8.5.15 | Direct dev dependency |
| `autoprefixer` | 10.5.0 | Direct dev dependency |
| `axios` | 1.17.0 | Direct dev dependency used by `resources/js/bootstrap.js` |
| `alpinejs` | 3.x | Direct dev dependency used by `resources/js/app.js` |
| `@tailwindcss/forms` | 0.5.11 | Tailwind plugin |

Vue/React plugins:

- `@vitejs/plugin-vue`: not installed
- `@vitejs/plugin-react`: not installed

Frontend entry files:

- `resources/css/app.css`
- `resources/js/app.js`
- `resources/js/bootstrap.js`

Blade `@vite` usage:

- `resources/views/layouts/guest.blade.php`
- `resources/views/layouts/app.blade.php`
- `resources/views/layouts/faculty.blade.php`
- `resources/views/layouts/admin.blade.php`

Each layout loads:

```blade
@vite(['resources/css/app.css', 'resources/js/app.js'])
```

## 4. Compatibility Considerations

### Vite 8 and Node

`npm view vite@8.0.16 engines` reports:

```text
node: ^20.19.0 || >=22.12.0
```

The local Node version is 20.19.5, so the current local runtime appears to meet Vite 8's Node engine requirement. Production and CI environments would need the same check before any upgrade.

### Laravel Vite Plugin

`npm view laravel-vite-plugin@3.1.0` reports:

```text
peerDependencies: vite ^8.0.0
engines: node ^20.19.0 || >=22.12.0
```

That means a Vite 8 upgrade likely also requires a Laravel Vite plugin major upgrade from 1.x to 3.x. This should be handled intentionally in a branch, not through `npm audit fix --force`.

### Tailwind and PostCSS

The app currently uses Tailwind 3.4.19 and PostCSS 8.5.15. Tailwind 3's Node engine is permissive (`>=14.0.0`) and should be compatible with Node 20. The Vite 8 upgrade should not require Tailwind 4 unless another package constraint forces it.

Tailwind 4 is a separate major upgrade and should not be mixed into a Vite 8 security remediation task.

### CSS and JS Build Behavior

The frontend is a simple Laravel/Livewire/Alpine stack rather than a heavy SPA:

- `resources/js/app.js` imports `bootstrap.js`, registers Alpine, and starts Alpine.
- `resources/js/bootstrap.js` imports axios and sets `X-Requested-With`.
- `resources/css/app.css` contains Tailwind directives only.
- No Vue or React plugin is installed.

This lowers the likely Vite upgrade complexity, but it does not remove the need to verify manifest generation, CSS output, Livewire page rendering, and Blade `@vite` behavior.

### Asset Manifest and Blade Integration

The app depends on Laravel's `@vite` directive and `public/build/manifest.json`. Any Vite major upgrade must verify:

- `npm run build` writes a valid manifest.
- CSS and JS asset names resolve correctly.
- Laravel layouts continue to load both entries.
- Production-built assets render on guest, app, faculty, and admin layouts.

### Dev Server and HMR

The current advisory is most relevant to the Vite development server. If the dev server is never exposed beyond localhost, production runtime risk is lower. HMR behavior should still be smoke-tested in a future upgrade branch for developer workflow stability.

## 5. Current Build Surface

`package.json` scripts:

```json
{
  "dev": "vite",
  "build": "vite build"
}
```

`vite.config.js`:

- Uses `defineConfig`.
- Uses `laravel-vite-plugin`.
- Inputs are `resources/css/app.css` and `resources/js/app.js`.
- `refresh: true` is enabled.

`tailwind.config.js`:

- Content paths include Laravel pagination views, compiled Blade views, and `resources/views/**/*.blade.php`.
- Extends the default sans font with Figtree.
- Uses `@tailwindcss/forms`.

`postcss.config.js`:

- Uses `tailwindcss`.
- Uses `autoprefixer`.

Likely upgrade risk: moderate. The asset setup is simple, but Vite 8 plus Laravel Vite plugin 3.x is still a major build-tool upgrade that can affect manifest output, dev server behavior, plugin APIs, and CSS processing.

## 6. Possible Upgrade Paths

### Option A — Defer Vite Major Upgrade

This is acceptable if:

- The Vite dev server is never exposed publicly.
- Production deploys only built static assets.
- Composer runtime advisories remain the higher production blocker.
- The team documents the remaining npm audit issue as a development/build-time risk.

### Option B — Vite 6/7 Intermediate Path If Available

Only consider this if npm or upstream advisories identify a non-Vite-8 path that reduces or removes the esbuild risk. Current npm audit output recommends Vite 8.0.16 via `npm audit fix --force`, so an intermediate path is not currently the obvious remediation.

### Option C — Vite 8 Upgrade Branch

If the team wants to eliminate the npm audit finding, use a separate branch:

- Upgrade Vite intentionally.
- Upgrade `laravel-vite-plugin` intentionally if required.
- Keep Tailwind on 3.x unless a separate Tailwind 4 task is approved.
- Run `npm run build`.
- Run the full Laravel test suite.
- Smoke-test the major pages in a browser.
- Inspect `public/build/manifest.json`.

## 7. Risk Classification

Current npm advisory classification:

- Production runtime risk: low, assuming production serves built assets and does not run Vite dev server.
- Build-time risk: medium, because CI/deployment runs npm packages to produce assets.
- Local dev-server risk: medium, especially if Vite dev server is exposed beyond localhost or used in shared/remote environments.
- Unknown: whether future CI/deployment environments expose Vite dev-server ports or run builds in untrusted contexts.

The vulnerability should remain documented, but it is not the same risk class as the Composer advisories affecting Laravel, routing, mail, and MIME runtime behavior.

## 8. Recommended Future Task

Recommendation: Task 148B — Defer Vite major upgrade and document deployment control, unless the team requires zero npm audit findings before production.

Rationale:

- The app has a simple frontend stack, so a Vite 8 upgrade is feasible.
- The upgrade still requires a coordinated Vite plus Laravel Vite plugin major change.
- The advisory is centered on the development server, while the current production-readiness blocker remains Composer runtime advisories.
- A branch-first Vite 8 dry run is reasonable later, but it should not interrupt the Composer security decision path.

If security policy requires clearing npm audit immediately, then choose Task 148A — Vite 8 upgrade dry-run branch instead.

## 9. Safety Rules for Any Future Upgrade

Any future Vite major upgrade should follow these rules:

- Do not run `npm audit fix --force` directly on `master`.
- Create a branch first.
- Update Vite and Laravel Vite plugin intentionally.
- Keep Tailwind 4 out of scope unless separately approved.
- Inspect `package.json` and `package-lock.json` diffs.
- Run `npm run build`.
- Run `C:\php83\php.exe artisan test --compact`.
- Verify `public/build/manifest.json`.
- Smoke-test Livewire pages.
- Smoke-test public certificate verification.
- Smoke-test student certificate status/download pages.
- Smoke-test faculty dashboards and analytics pages.
- Do not mix the frontend build-tool upgrade with backend code changes.

## 10. Verification

Commands for this task:

```powershell
C:\php83\php.exe artisan --version
npm --version
node --version
git status --short
npm audit
npm outdated
npm list vite
npm list laravel-vite-plugin
npm list tailwindcss
npm list postcss
npm list autoprefixer
npm list @vitejs/plugin-vue
npm list @vitejs/plugin-react
C:\php83\php.exe artisan test --compact
npm run build
git status --short
```

Expected task constraints:

- No npm files changed.
- No Composer files changed.
- No application code changed.
- No tests changed.
- No Vite config changed.
- No Tailwind config changed.
- No package installation or upgrade performed.
