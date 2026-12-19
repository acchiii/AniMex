#!/bin/sh
set -e

APP_DIR="/var/www/html"
PORT="${PORT:-8080}"

echo "==> Starting AniMex on port ${PORT}"

cd "${APP_DIR}"

# --- 1. Apache must listen on the port Render assigns ----------------------
if [ -f /etc/apache2/ports.conf ]; then
    sed -E -i "s/^Listen [0-9]+$/Listen ${PORT}/" /etc/apache2/ports.conf
fi

# --- 2. Make sure writable directories exist and are owned correctly --------
mkdir -p \
    storage/framework/cache/data \
    storage/framework/sessions \
    storage/framework/views \
    storage/logs \
    bootstrap/cache

chown -R www-data:www-data storage bootstrap/cache 2>/dev/null || true
chmod -R ug+rwX storage bootstrap/cache 2>/dev/null || true

# --- 3. Rebuild Laravel caches using the runtime environment ----------------
# Refresh package manifest (needed because bootstrap/cache/*.php is not baked in)
php artisan package:discover --ansi || true

# Public symlink for storage/app/public (images, subtitles)
php artisan storage:link || true

php artisan config:clear || true
php artisan config:cache
php artisan route:cache || true
php artisan view:cache || true

# --- 4. Run database migrations (Neon Postgres) -----------------------------
if [ "${RUN_MIGRATIONS:-true}" = "true" ]; then
    echo "==> Running migrations"
    php artisan migrate --force || echo "WARN: migrations failed, continuing startup"
else
    echo "==> RUN_MIGRATIONS is not 'true', skipping migrations"
fi

# Caches written above are compiled as root; let Apache read/refresh them
chown -R www-data:www-data storage bootstrap/cache 2>/dev/null || true

# --- 5. Optionally run the database queue worker alongside Apache ------------
if [ "${QUEUE_WORKER_IN_WEB_SERVICE:-false}" = "true" ]; then
    if [ "${QUEUE_CONNECTION:-sync}" != "database" ]; then
        echo "ERROR: QUEUE_WORKER_IN_WEB_SERVICE requires QUEUE_CONNECTION=database"
        exit 1
    fi

    (
        while true; do
            if php artisan queue:work database --sleep=3 --tries=2 --timeout=1320 --max-time=3600; then
                echo "Queue worker exited; restarting in 5 seconds"
            else
                worker_status=$?
                echo "Queue worker exited with status ${worker_status}; restarting in 5 seconds"
            fi
            sleep 5
        done
    ) &
    echo "==> Started the database queue worker"
fi

# --- 6. Start Apache in the foreground --------------------------------------
echo "==> Launching Apache"
exec apache2-foreground
