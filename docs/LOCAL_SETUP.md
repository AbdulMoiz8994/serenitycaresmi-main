# Isolated local setup

Use a fresh local database. Do not point this setup at production or run the deployment script locally. Current application: Laravel 12 / PHP 8.2+, Blade, Tailwind 4, Alpine, Vite. Production is documented as MySQL; SQLite is available for local development and tests.

## First run

1. Install PHP with PDO SQLite, mbstring, XML/DOM, GD, zip, fileinfo and the other Composer-required extensions; Node/npm are needed for the frontend.
2. Copy `.env.example` to `.env` only if `.env` does not exist. Preserve existing configuration.
3. For a fresh SQLite database, create `database/database.sqlite` and set `DB_CONNECTION=sqlite`, `DB_DATABASE` to its absolute path, `APP_URL=http://127.0.0.1:8000`, `CACHE_STORE=file`, `QUEUE_CONNECTION=sync`, `SESSION_DRIVER=file`, `MAIL_MAILER=log`, `BROADCAST_CONNECTION=log`.
4. Leave inbox live-send/email/Gmail-write and EVV live reminders false; communication drivers fake; HHAX attestation pending. Do not copy live credentials into a demo setup.
5. Run the commands below in order. This repository bundles Composer as `composer.phar` if `composer` is unavailable.

```sh
php composer.phar install --no-interaction --prefer-dist
npm ci
php artisan key:generate --no-interaction
php artisan migrate --seed --no-interaction
npm run build
php artisan storage:link
php -S 127.0.0.1:8000 -t public server.php
```

`key:generate` is for this fresh disposable DB only. Existing encrypted databases require their original key. `migrate --seed` is a local/demo operation; normal production deploys must not seed demo accounts. Demo accounts are defined by `UserSeeder`; never use them for production.

The local seed dataset retains historical example organization/provider data. It is **demo data**, not Serenity's verified NPI/tax/payer configuration. Do not export it to a real integration.

## Verification

```sh
php artisan test --testsuite=Unit,Feature --compact
php artisan route:list --except-vendor
php artisan view:cache
npx playwright install chromium
npx playwright test --project=chromium playwright/auth/login.spec.ts playwright/dashboard/dashboard.spec.ts playwright/clients/clients.spec.ts
```

Browser tests need the running local server, seeded accounts and log email delivery. Keep 2FA enabled; the authenticator helper must support the current sign-in flow. Test reports/traces/auth sessions are ignored and may contain demo identity/session data.

For a local MySQL run, create an empty dedicated database and change `DB_*` before migrations. SQLite verification does not prove MySQL-specific behavior or live integrations.
