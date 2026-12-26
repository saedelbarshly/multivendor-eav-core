#!/bin/sh
set -e

# Keys come from the environment and are never generated here: a new key on
# each start would log everyone out and differ between containers.
: "${APP_KEY:?APP_KEY is not set}"
: "${JWT_SECRET:?JWT_SECRET is not set}"

# Views are left out because the containers share the storage volume.
# Migrations run in the "migrate" service of compose.prod.yaml.
php artisan optimize --except=views

exec docker-php-entrypoint "$@"
