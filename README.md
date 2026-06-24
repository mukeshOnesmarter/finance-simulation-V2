# Flexee CF

Flexee CF is a Laravel 11 application foundation. This phase is infrastructure only: no Breeze/auth scaffolding, roles, permissions, product context, master data, courses, firms, engine logic, certification, student workflows, faculty workflows, or product-specific business workflows are implemented yet.

## Runtime Assumptions

- PHP 8.3
- PostgreSQL 16 as the default database assumption
- Redis 7 for cache, sessions, queues, and broadcasting support
- Livewire 3
- Alpine.js
- Tailwind CSS 3
- Laravel Reverb
- Laravel Horizon
- Laravel Pulse
- Spatie Laravel Permission installed, not implemented
- Spatie Laravel Activitylog installed, not implemented
- Spatie Laravel Backup
- Laravel Telescope for local/development only

## Local Domains

Preferred local tools are Laravel Herd or Laravel Valet. Configure the project so these domains resolve to the Laravel app:

- `cf.flexee.test`
- `scm.flexee.test`
- `admin.flexee.test`

Developers not using Herd or Valet can use a hosts-file fallback. Add entries like these, adjusting the IP if your local web server differs:

```text
127.0.0.1 cf.flexee.test
127.0.0.1 scm.flexee.test
127.0.0.1 admin.flexee.test
```

Then point your local web server document root at `public/`.

## Services

The default configuration expects PostgreSQL and Redis:

- PostgreSQL via `DB_CONNECTION=pgsql`
- Redis cache via `CACHE_STORE=redis`
- Redis sessions via `SESSION_DRIVER=redis`
- Redis queues via `QUEUE_CONNECTION=redis`
- Reverb broadcasting via `BROADCAST_CONNECTION=reverb`

## Published Package Configs

These package configs are published and should remain in source control:

- Reverb: `config/reverb.php`
- Horizon: `config/horizon.php`
- Pulse: `config/pulse.php`
- Backup: `config/backup.php`
- Telescope: `config/telescope.php`

Telescope is installed as a dev dependency and registered only for the local environment when the package is available. Keep Telescope local/development only.

## Setup Checks

```bash
composer install
npm install
npm run build
php artisan test
php artisan --version
```

On Windows, Composer operations involving Horizon may need to ignore Unix-only extension checks for `ext-pcntl` and `ext-posix`.