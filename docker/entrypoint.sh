#!/bin/sh
set -e

# Cached at start, not at build, because the environment variables only exist at runtime.
php artisan config:cache
php artisan route:cache
chown -R www-data:www-data storage bootstrap/cache

exec apache2ctl -D FOREGROUND
