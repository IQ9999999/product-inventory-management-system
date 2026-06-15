#!/bin/sh
# Production entrypoint for the php-fpm "app" container.
# Prepares the application (package discovery, schema, docs, caches) before
# handing control to the main process (php-fpm).
set -e

# Only run the boot sequence when starting the long-running php-fpm process.
# Ad-hoc commands (e.g. `docker compose run app php artisan ...`) skip it.
if [ "$1" = "php-fpm" ]; then
    echo "[entrypoint] Discovering packages..."
    php artisan package:discover --ansi || true

    # Wait for the database to accept connections before migrating.
    DB_HOST="${DB_HOST:-mysql}"
    DB_PORT="${DB_PORT:-3306}"
    echo "[entrypoint] Waiting for database at ${DB_HOST}:${DB_PORT}..."
    until php -r "exit(@fsockopen(getenv('DB_HOST') ?: 'mysql', (int)(getenv('DB_PORT') ?: 3306)) ? 0 : 1);"; do
        echo "[entrypoint] Database not ready yet, retrying in 2s..."
        sleep 2
    done

    echo "[entrypoint] Running migrations..."
    php artisan migrate --force --no-interaction

    echo "[entrypoint] Generating OpenAPI documentation..."
    php artisan l5-swagger:generate || true

    # Clear any stale cache, then build production caches for performance.
    echo "[entrypoint] Caching configuration, routes, and views..."
    php artisan optimize:clear
    php artisan config:cache
    php artisan route:cache
    php artisan view:cache

    echo "[entrypoint] Application ready."
fi

# Hand off to the base image's entrypoint so php-fpm starts correctly.
exec docker-php-entrypoint "$@"
