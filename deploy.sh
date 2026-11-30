#!/usr/bin/env bash
# Production deploy for Hostinger / cPanel-style hosts.
# Invoked by .github/workflows/deploy.yml after the release ZIP is uploaded.
set -euo pipefail

APP_DIR="$(cd "$(dirname "$0")" && pwd)"
cd "$APP_DIR"

ZIP_NAME="${DEPLOY_ZIP_NAME:-serenitycaresmi.zip}"

if [[ ! -f .env ]]; then
  echo "ERROR: .env is missing in ${APP_DIR}. Aborting — deploy never creates or overwrites .env."
  exit 1
fi

if [[ -f "$ZIP_NAME" ]]; then
  echo "==> Unpacking ${ZIP_NAME}"
  unzip -o "$ZIP_NAME"
  rm -f "$ZIP_NAME"
fi

mkdir -p \
  storage/framework/cache \
  storage/framework/sessions \
  storage/framework/views \
  storage/logs \
  storage/app/public \
  bootstrap/cache

echo "==> Composer install"
composer install \
  --no-dev \
  --optimize-autoloader \
  --no-interaction \
  --prefer-dist

echo "==> Clear previous release caches"
php artisan optimize:clear

echo "==> Migrate (force, never fresh/wipe; no demo seeders)"
php artisan migrate --force

echo "==> Rebuild caches"
php artisan optimize:clear
php artisan config:cache
php artisan route:cache
php artisan view:cache

echo "==> Storage link + queue restart"
php artisan storage:link 2>/dev/null || true
php artisan queue:restart 2>/dev/null || true
php artisan reverb:restart 2>/dev/null || true

chmod -R ug+rwx storage bootstrap/cache 2>/dev/null || true

echo "==> Deploy complete in ${APP_DIR}"
