# Serenity Cares LLC — Production Release & Operations Runbook

**Document Version:** 1.0.0 (Phase 4 Operational Readiness)  
**Target Environment:** Production Host (PHP 8.2+, MySQL 8.0+, Nginx/Apache, Supervisor)  
**Security Notice:** Never commit server passwords, encryption keys, or API tokens to this repository. All sensitive parameters must be configured directly in the server environment vault (`/var/www/serenity/.env`).

---

## 1. Pre-Deployment Infrastructure Checklist

Before initiating deployment on the production host, verify the following prerequisites:

| Requirement | Specification | Verification Command |
|---|---|---|
| **PHP Version** | PHP 8.2 or PHP 8.3 | `php -v` |
| **PHP Extensions** | `pdo_mysql`, `mbstring`, `xml`, `bcmath`, `curl`, `zip`, `gd`, `fileinfo` | `php -m \| grep -E "(pdo_mysql\|bcmath\|curl\|gd\|zip)"` |
| **MySQL Engine** | MySQL 8.0+ or MariaDB 10.6+ | `mysql -V` |
| **Web Server** | Nginx or Apache with URL rewriting enabled | `nginx -t` or `apache2ctl -t` |
| **Composer** | Composer 2.7+ | `composer --version` |
| **Process Manager** | Supervisor or systemd for queues & Reverb | `systemctl status supervisor` |
| **File Permissions** | Web server user owns `storage/` and `bootstrap/cache/` | `chown -R www-data:www-data storage bootstrap/cache` |

---

## 2. Server Environment Configuration (`.env`)

Verify that `/var/www/serenity/.env` exists on the server with production-grade values:

```ini
APP_NAME="Serenity Cares"
APP_ENV=production
APP_DEBUG=false
APP_URL=https://app.serenitycaresmi.com

# Database Connection (MySQL)
DB_CONNECTION=mysql
DB_HOST=127.0.0.1
DB_PORT=3306
DB_DATABASE=serenity_production
DB_USERNAME=serenity_db_user
DB_PASSWORD="<STRONG_RANDOMLY_GENERATED_PASSWORD>"

# Caching & Session
CACHE_STORE=database
SESSION_DRIVER=database
QUEUE_CONNECTION=database

# Outbound Mail
MAIL_MAILER=smtp
MAIL_HOST=smtp.mailgun.org
MAIL_PORT=587
MAIL_USERNAME=postmaster@serenitycaresmi.com
MAIL_PASSWORD="<MAILGUN_PASSWORD>"
MAIL_ENCRYPTION=tls
MAIL_FROM_ADDRESS="noreply@serenitycaresmi.com"
MAIL_FROM_NAME="Serenity Cares LLC"

# Third-Party Gates (Default Safe / Pending until client confirmation)
HHA_ATTESTATION_STATUS=pending
HHA_LIVE_SYNC=false
BILLING_MONTHLY_AUTOMATION_ENABLED=false
```

> [!CRITICAL]
> **DO NOT** run `php artisan key:generate` on an existing database! Encrypted credentials in the Credential Vault and chart fields are encrypted using the original `APP_KEY`. Rotating `APP_KEY` renders existing encrypted values unrecoverable.

---

## 3. Step-by-Step Production Deployment Procedure

Execute deployment via the hardened `deploy.sh` script:

```bash
cd /var/www/serenity

# Step 1: Verify .env exists and is readable
if [ ! -f .env ]; then
    echo "FATAL: /var/www/serenity/.env not found. Deployment aborted."
    exit 1
fi

# Step 2: Put application in maintenance mode (optional, for major releases)
php artisan down --secret="serenity-deploy-bypass" --render="errors::503"

# Step 3: Run deployment script
bash deploy.sh

# Step 4: Bring application back online
php artisan up
```

### What `deploy.sh` Does:
1. Validates that `.env` is present; aborts immediately if absent.
2. Clears previous runtime caches: `php artisan optimize:clear`.
3. Installs production Composer dependencies: `composer install --no-dev --optimize-autoloader --no-interaction`.
4. Executes forward database migrations safely: `php artisan migrate --force`.
5. Rebuilds configuration, route, and view caches: `php artisan config:cache`, `php artisan route:cache`, `php artisan view:cache`.
6. Signals queue workers to restart cleanly on the new release: `php artisan queue:restart`.

---

## 4. Supervisor Configuration (Queue Workers & Reverb)

To ensure high-availability asynchronous processing for HHAX polling, document generation, and notifications:

Create `/etc/supervisor/conf.d/serenity-worker.conf`:
```ini
[program:serenity-worker]
process_name=%(program_name)s_%(process_num)02d
command=php /var/www/serenity/artisan queue:work database --sleep=3 --tries=3 --max-time=3600 --timeout=120
autostart=true
autorestart=true
user=www-data
numprocs=2
redirect_stderr=true
stdout_logfile=/var/www/serenity/storage/logs/worker.log
stopwaitsecs=3600
```

Create `/etc/supervisor/conf.d/serenity-reverb.conf`:
```ini
[program:serenity-reverb]
command=php /var/www/serenity/artisan reverb:start --host=0.0.0.0 --port=8080
autostart=true
autorestart=true
user=www-data
redirect_stderr=true
stdout_logfile=/var/www/serenity/storage/logs/reverb.log
```

Update supervisor:
```bash
sudo supervisorctl reread
sudo supervisorctl update
sudo supervisorctl start all
```

---

## 5. Cron Configuration (Scheduler)

Add the single Laravel cron entry to the `www-data` user's crontab:
```bash
sudo crontab -u www-data -e
```

Entry:
```cron
* * * * * cd /var/www/serenity && php artisan schedule:run >> /dev/null 2>&1
```

All scheduled jobs defined in `routes/console.php` will be automatically dispatched at their designated intervals with overlap prevention (`withoutOverlapping()`).

---

## 6. Pre-Release & Nightly Backup Strategy

### Daily Database Backup:
```bash
#!/bin/bash
BACKUP_DIR="/var/backups/serenity"
TIMESTAMP=$(date +"%Y%m%d_%H%M%S")
mkdir -p "$BACKUP_DIR"

# Dump database
mysqldump -u serenity_db_user -p"<DB_PASSWORD>" serenity_production \
    --single-transaction \
    --quick \
    --routines \
    | gzip > "$BACKUP_DIR/serenity_db_${TIMESTAMP}.sql.gz"

# Retain backups for 30 days
find "$BACKUP_DIR" -type f -name "serenity_db_*.sql.gz" -mtime +30 -delete
```

### Storage / Uploads Backup:
```bash
rsync -a /var/www/serenity/storage/app/ "$BACKUP_DIR/storage_app_${TIMESTAMP}/"
```

---

## 7. Emergency Rollback Procedure

If a critical defect is discovered immediately following deployment:

### Fast Code Rollback:
```bash
cd /var/www/serenity

# Step 1: Maintenance mode
php artisan down --secret="serenity-emergency"

# Step 2: Roll back git commit to previous verified release tag
git checkout <PREVIOUS_RELEASE_TAG_OR_COMMIT>

# Step 3: Refresh caches & dependencies
composer install --no-dev --optimize-autoloader --no-interaction
php artisan optimize:clear
php artisan config:cache
php artisan route:cache
php artisan view:cache
php artisan queue:restart

# Step 4: Bring back online
php artisan up
```

### Full Database Restore (if disaster recovery is required):
```bash
# Decompress and restore database dump
gunzip < /var/backups/serenity/serenity_db_<TIMESTAMP>.sql.gz | mysql -u serenity_db_user -p"<DB_PASSWORD>" serenity_production

# Clear application cache
php /var/www/serenity/artisan cache:clear
php /var/www/serenity/artisan queue:restart
```

---

## 8. Post-Deployment Verification Health Check

1. **System Health Endpoint:**
   ```bash
   curl -I https://app.serenitycaresmi.com/up
   # Expected: HTTP/1.1 200 OK
   ```
2. **Web Entrypoint:**
   ```bash
   curl -I https://app.serenitycaresmi.com/signin
   # Expected: HTTP/1.1 200 OK
   ```
3. **Queue Health Check:**
   ```bash
   php artisan queue:monitor database
   ```
4. **Log Audit:**
   ```bash
   tail -n 100 /var/www/serenity/storage/logs/laravel.log
   ```
