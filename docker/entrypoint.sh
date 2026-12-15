#!/bin/sh
set -eu

DB_SERVER="${DB_SERVER:-db}"
DB_USER="${DB_USER:-app_cloudsms}"
DB_PASS="${DB_PASS:-cloudsms}"
DB_NAME="${DB_NAME:-app_cloudsms}"
TIMEZONE="${TIMEZONE:-Asia/Dhaka}"
APP_SESSION_NAME="${APP_SESSION_NAME:-SMS_GATEWAY}"
PURCHASE_CODE="${PURCHASE_CODE:-}"

# MimSMS pending fallback (optional)
MIM_FALLBACK_ENABLED="${MIM_FALLBACK_ENABLED:-0}"
MIM_FALLBACK_AFTER_SECONDS="${MIM_FALLBACK_AFTER_SECONDS:-60}"
MIM_FAILED_RETRY_ENABLED="${MIM_FAILED_RETRY_ENABLED:-0}"
MIM_USER_NAME="${MIM_USER_NAME:-}"
MIM_API_KEY="${MIM_API_KEY:-}"
MIM_SENDER_ID="${MIM_SENDER_ID:-}"
MIM_TRANSACTION_TYPE="${MIM_TRANSACTION_TYPE:-T}"
MIM_API_URL="${MIM_API_URL:-https://api.mimsms.com/api/V2/SMS}"
MIM_CAMPAIGN_NAME="${MIM_CAMPAIGN_NAME:-SMSGateway}"

export TZ="${TIMEZONE}"

# Refuse to start with a missing, published or weak session-signing key:
# anyone who knows it can forge an admin session cookie.
case "${APP_SECRET_KEY:-}" in
    ""|change-me*|ci-secret-key*)
        if [ "${ALLOW_INSECURE_SECRETS:-0}" != "1" ]; then
            echo "FATAL: APP_SECRET_KEY is empty or a default value. Set it in .env (openssl rand -hex 32)." >&2
            exit 1
        fi
        ;;
esac
if [ "${#APP_SECRET_KEY}" -lt 32 ] && [ "${ALLOW_INSECURE_SECRETS:-0}" != "1" ]; then
    echo "FATAL: APP_SECRET_KEY must be at least 32 characters (openssl rand -hex 32)." >&2
    exit 1
fi
case "$DB_PASS" in
    ""|cloudsms|Password|password)
        if [ "${ALLOW_INSECURE_SECRETS:-0}" != "1" ]; then
            echo "FATAL: DB_PASS is empty or a default value. Set it in .env (openssl rand -hex 24)." >&2
            exit 1
        fi
        ;;
esac

escape_php() {
    printf '%s' "$1" | sed -e 's/\\/\\\\/g' -e "s/'/\\\\'/g"
}

# PHP bool for define()
mim_enabled_php="false"
if [ "$MIM_FALLBACK_ENABLED" = "1" ] || [ "$MIM_FALLBACK_ENABLED" = "true" ] || [ "$MIM_FALLBACK_ENABLED" = "yes" ]; then
    mim_enabled_php="true"
fi

mim_failed_retry_php="false"
if [ "$MIM_FAILED_RETRY_ENABLED" = "1" ] || [ "$MIM_FAILED_RETRY_ENABLED" = "true" ] || [ "$MIM_FAILED_RETRY_ENABLED" = "yes" ]; then
    mim_failed_retry_php="true"
fi

cat > /var/www/html/config.php <<EOF
<?php
define('DB_SERVER', '$(escape_php "$DB_SERVER")');
define('DB_USER', '$(escape_php "$DB_USER")');
define('DB_PASS', '$(escape_php "$DB_PASS")');
define('DB_NAME', '$(escape_php "$DB_NAME")');
define('TIMEZONE', '$(escape_php "$TIMEZONE")');
define('APP_SECRET_KEY', '$(escape_php "$APP_SECRET_KEY")');
define('APP_SESSION_NAME', '$(escape_php "$APP_SESSION_NAME")');
define('PURCHASE_CODE', '$(escape_php "$PURCHASE_CODE")');
define('MIM_FALLBACK_ENABLED', ${mim_enabled_php});
define('MIM_FALLBACK_AFTER_SECONDS', $((MIM_FALLBACK_AFTER_SECONDS + 0)));
define('MIM_FAILED_RETRY_ENABLED', ${mim_failed_retry_php});
define('MIM_USER_NAME', '$(escape_php "$MIM_USER_NAME")');
define('MIM_API_KEY', '$(escape_php "$MIM_API_KEY")');
define('MIM_SENDER_ID', '$(escape_php "$MIM_SENDER_ID")');
define('MIM_TRANSACTION_TYPE', '$(escape_php "$MIM_TRANSACTION_TYPE")');
define('MIM_API_URL', '$(escape_php "$MIM_API_URL")');
define('MIM_CAMPAIGN_NAME', '$(escape_php "$MIM_CAMPAIGN_NAME")');
EOF

chmod 640 /var/www/html/config.php

mkdir -p /var/www/html/uploads /var/www/html/backups /run/apache2
chmod 775 /var/www/html/backups 2>/dev/null || true

db_ready() {
    php -r "
        mysqli_report(MYSQLI_REPORT_OFF);
        \$m = @new mysqli(
            getenv('DB_SERVER') ?: '${DB_SERVER}',
            getenv('DB_USER') ?: '${DB_USER}',
            getenv('DB_PASS') ?: '${DB_PASS}',
            getenv('DB_NAME') ?: '${DB_NAME}'
        );
        if (\$m->connect_errno) {
            exit(1);
        }
        exit(0);
    "
}

schema_ready() {
    php -r "
        mysqli_report(MYSQLI_REPORT_OFF);
        \$m = @new mysqli(
            getenv('DB_SERVER') ?: '${DB_SERVER}',
            getenv('DB_USER') ?: '${DB_USER}',
            getenv('DB_PASS') ?: '${DB_PASS}',
            getenv('DB_NAME') ?: '${DB_NAME}'
        );
        if (\$m->connect_errno) {
            exit(1);
        }
        \$required = ['Setting', 'Message', 'User'];
        foreach (\$required as \$table) {
            \$result = \$m->query('SHOW TABLES LIKE \"' . \$m->real_escape_string(\$table) . '\"');
            if (!\$result || \$result->num_rows < 1) {
                exit(1);
            }
        }
        exit(0);
    "
}

if [ "${WAIT_FOR_DB:-1}" = "1" ]; then
    echo "Waiting for database at ${DB_SERVER}..."
    i=0
    until db_ready; do
        i=$((i + 1))
        if [ "$i" -ge 60 ]; then
            echo "Database is still unavailable after 60s; continuing anyway."
            break
        fi
        sleep 1
    done
fi

if [ "${WAIT_FOR_SCHEMA:-0}" = "1" ]; then
    echo "Waiting for application schema (Setting/Message/User)..."
    # Keep cron healthcheck green while waiting for DB import.
    touch /tmp/sms-cron-heartbeat
    i=0
    until schema_ready; do
        i=$((i + 1))
        touch /tmp/sms-cron-heartbeat
        if [ "$i" -ge 300 ]; then
            echo "Schema is still missing after 300s; continuing anyway."
            break
        fi
        if [ $((i % 15)) -eq 0 ]; then
            echo "Still waiting for database import/schema... (${i}s)"
        fi
        sleep 1
    done
fi

# Lightweight idempotent migrations (safe if schema not ready yet).
if db_ready && schema_ready; then
    if ! php /var/www/html/docker/migrate.php; then
        echo "migrate.php exited with an error; continuing startup."
    fi
fi

exec "$@"
