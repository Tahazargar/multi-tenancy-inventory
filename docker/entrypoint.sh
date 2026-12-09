#!/bin/sh
set -e

cd /var/www/html

# Make sure a .env exists and an application key is set.
if [ ! -f .env ]; then
    cp .env.example .env
fi
if ! grep -q '^APP_KEY=base64:' .env; then
    php artisan key:generate --force
fi

# The MySQL container is already healthy (see depends_on/healthcheck),
# so migrations can run straight away. This is idempotent.
php artisan migrate --force

exec "$@"
