#!/bin/sh
set -e

# With arguments (e.g. "php artisan migrate", "composer install"), run that command instead of the server.
if [ "$#" -gt 0 ]; then
    exec "$@"
fi

# Development only: the code is bind-mounted and artisan runs as root, so make sure PHP-FPM
# (www-data) can write logs and cache files. In production these folders are owned by www-data.
if [ "${APP_ENV:-production}" != "production" ]; then
    chmod -R a+rwX storage bootstrap/cache 2>/dev/null || true
fi

# Default: Nginx in the background, PHP-FPM in the foreground (PID 1 receives the stop signal).
nginx -g 'daemon off;' &
exec php-fpm -F
