#!/usr/bin/env bash
# One-time Hostinger bootstrap. Run over SSH after SSH Access is enabled in hPanel:
#   bash hostinger-bootstrap.sh
# Infrastructure skeleton only: never installs demo accounts or starts automation.
# Replace database/SMTP placeholders before first deploy. Restore the original
# APP_KEY when restoring an existing database; generate one only for a NEW install.
set -euo pipefail

APP_ROOT="/home/u300047865/domains/serenitycaresmi.com/public_html/app"
PUBLIC_DIR="${APP_ROOT}/public"
DEPLOY_PUBKEY="${1:-}"

mkdir -p "${APP_ROOT}" "${PUBLIC_DIR}" \
  "${APP_ROOT}/storage/framework/cache" \
  "${APP_ROOT}/storage/framework/sessions" \
  "${APP_ROOT}/storage/framework/views" \
  "${APP_ROOT}/storage/logs" \
  "${APP_ROOT}/storage/app/public" \
  "${APP_ROOT}/bootstrap/cache" \
  "${HOME}/.ssh"

chmod 700 "${HOME}/.ssh"
touch "${HOME}/.ssh/authorized_keys"
chmod 600 "${HOME}/.ssh/authorized_keys"

if [[ -n "${DEPLOY_PUBKEY}" ]]; then
  if ! grep -qF "${DEPLOY_PUBKEY}" "${HOME}/.ssh/authorized_keys"; then
    echo "${DEPLOY_PUBKEY}" >> "${HOME}/.ssh/authorized_keys"
    echo "Added deploy public key to ~/.ssh/authorized_keys"
  else
    echo "Deploy public key already present"
  fi
fi

if [[ ! -f "${APP_ROOT}/.env" ]]; then
  cat > "${APP_ROOT}/.env" <<'EOF'
APP_NAME=SerenitycaresMi
APP_ENV=production
APP_KEY=
APP_DEBUG=false
APP_URL=https://serenitycaresmi.com

ALLOW_PUBLIC_REGISTRATION=false
DEMO_ROUTES_ENABLED=false
TWO_FACTOR_ENFORCED=true

LOG_CHANNEL=stack
LOG_LEVEL=error

DB_CONNECTION=mysql
DB_HOST=127.0.0.1
DB_PORT=3306
DB_DATABASE=u300047865_app_db
DB_USERNAME=u300047865_app_user
DB_PASSWORD=REPLACE_WITH_DB_PASSWORD

BROADCAST_CONNECTION=log
CACHE_DRIVER=file
CACHE_STORE=file
FILESYSTEM_DISK=local
QUEUE_CONNECTION=database
SESSION_DRIVER=file
SESSION_LIFETIME=120

MAIL_MAILER=smtp
MAIL_HOST=
MAIL_PORT=587
MAIL_USERNAME=
MAIL_PASSWORD=
MAIL_ENCRYPTION=tls
MAIL_FROM_ADDRESS="noreply@serenitycaresmi.com"
MAIL_FROM_NAME="${APP_NAME}"
EOF
  echo "Created ${APP_ROOT}/.env — replace DB/SMTP placeholders before first deploy."
  echo "For an existing database: restore its original APP_KEY before running the app."
  echo "For a NEW database only: generate APP_KEY after first code deploy:"
  echo "  cd ${APP_ROOT} && php artisan key:generate --force"
else
  echo ".env already exists — left untouched"
fi

echo
echo "Bootstrap done."
echo "Document root in Hostinger must point at: ${PUBLIC_DIR}"
echo "GitHub Actions secrets to set:"
echo "  SERVER_HOST=88.223.85.191"
echo "  SERVER_USER=u300047865"
echo "  SERVER_PORT=65002"
echo "  SERVER_APP_PATH=${APP_ROOT}"
echo "  SERVER_SSH_KEY=<contents of serenity_hostinger_deploy private key>"
echo "  SERVER_KEY_PASSPHRASE=   (empty)"
