#!/bin/sh
set -e

# Only the app container prepares the project. The queue, scheduler and
# workspace containers share its vendor volume and start after it is healthy.
if [ "$1" = "php-fpm" ]; then
    if [ ! -f .env ]; then
        echo "No .env file. Copy .env.example to .env first." >&2
        exit 1
    fi

    composer install --no-interaction --no-progress

    # Keep keys that are already there: a new APP_KEY breaks existing sessions
    grep -q '^APP_KEY=.' .env || php artisan key:generate
    grep -q '^JWT_SECRET=.' .env || php artisan jwt:secret --force --quiet

    # Cached config would hide later changes to .env and the routes
    php artisan optimize:clear --except=cache
    php artisan migrate --force
fi

exec docker-php-entrypoint "$@"
