#!/usr/bin/env bash
set -euo pipefail

mkdir -p \
    storage/framework/sessions \
    storage/framework/views \
    storage/framework/cache/data \
    storage/logs \
    storage/app/public \
    bootstrap/cache

chown -R www-data:www-data storage bootstrap/cache

php artisan storage:link >/dev/null 2>&1 || true

PORT="${PORT:-80}"
if [ "${PORT}" != "80" ]; then
    sed -ri "s/^Listen 80$/Listen ${PORT}/" /etc/apache2/ports.conf
    sed -ri "s/<VirtualHost \*:80>/<VirtualHost *:${PORT}>/" /etc/apache2/sites-available/*.conf
fi

# Không chạy route:cache vì routes/web.php có chứa Closure route
php artisan config:cache || true
php artisan view:cache || true

if [ "${AUTO_MIGRATE:-false}" = "true" ]; then
    echo "Running database migrations..."
    php artisan migrate --force
fi

if [ "${AUTO_SEED:-false}" = "true" ]; then
    echo "Seeding demo data..."
    php artisan db:seed --force
fi

exec apache2-foreground
