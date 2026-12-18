#!/bin/bash

# PARAMETERS:
# - CI_PROJECT_NAME
# - FLUX_USERNAME, FLUX_LICENSE_KEY (composer.fluxui.dev http-basic auth for
#   livewire/flux-pro; optional when the project root has an auth.json)

set -e

APP_CONTAINER="simpro26_app"

echo "==================================================================="
echo "                            MIGRATE                                "
echo "==================================================================="

cd /home/administrator/${CI_PROJECT_NAME} || exit 1

if [ -z "$(docker ps --format '{{.Names}}' | grep "^${APP_CONTAINER}")" ]; then
    echo "||   Docker container ${APP_CONTAINER} is not running   ||"
    echo "==================================================================="
    exit 1
fi

if ! docker exec ${APP_CONTAINER} test -f /var/www/html/artisan; then
    echo "|| Artisan file missing, maybe there is no code in /var/www/html ||"
    echo "==================================================================="
    exit 1
fi

echo "==================================================================="
echo "||                        SYSTEM CHECK                           ||"
echo "==================================================================="

docker exec ${APP_CONTAINER} php -v
docker exec ${APP_CONTAINER} node -v
docker exec ${APP_CONTAINER} npm -v

echo "\n install vendor (production, strict lock file)"
# livewire/flux-pro is a paid package served from composer.fluxui.dev behind
# http-basic auth, and auth.json is gitignored — the server checkout never has
# one. Credentials arrive as the FLUX_USERNAME / FLUX_LICENSE_KEY CI/CD
# variables and are handed to composer through COMPOSER_AUTH, so nothing is
# written to disk. A manually placed auth.json in the project root (bind-mounted
# to /var/www/html) still works for hand-run deploys.
# The credential requirement only applies when composer.json actually pulls a
# fluxui package — this project does not depend on livewire/flux-pro.
if docker exec ${APP_CONTAINER} grep -q 'composer\.fluxui\.dev\|livewire/flux' /var/www/html/composer.json; then
    if [ -n "${FLUX_USERNAME:-}" ] && [ -n "${FLUX_LICENSE_KEY:-}" ]; then
        COMPOSER_AUTH_JSON=$(printf '{"http-basic":{"composer.fluxui.dev":{"username":"%s","password":"%s"}}}' "${FLUX_USERNAME}" "${FLUX_LICENSE_KEY}")
        docker exec -e COMPOSER_AUTH="${COMPOSER_AUTH_JSON}" ${APP_CONTAINER} composer install --no-interaction --prefer-dist --no-dev --optimize-autoloader
    elif docker exec ${APP_CONTAINER} test -f /var/www/html/auth.json; then
        echo "FLUX_USERNAME/FLUX_LICENSE_KEY are unset — using the auth.json found in the project root"
        docker exec ${APP_CONTAINER} composer install --no-interaction --prefer-dist --no-dev --optimize-autoloader
    else
        echo "ERROR: no credentials for composer.fluxui.dev, so livewire/flux-pro cannot be installed."
        echo "       Set FLUX_USERNAME and FLUX_LICENSE_KEY as masked CI/CD variables"
        echo "       (GitLab > Settings > CI/CD > Variables), or drop an auth.json into"
        echo "       /home/administrator/${CI_PROJECT_NAME} on the staging host."
        exit 1
    fi
else
    docker exec ${APP_CONTAINER} composer install --no-interaction --prefer-dist --no-dev --optimize-autoloader
fi

# Lock files only: never `composer update` / `npm update` here. They ignore the
# locks, install versions CI never tested, and rewrite the lock files in this
# checkout. composer.json pins config.platform to the server's PHP, so a lock
# generated on Windows still resolves for this Alpine image.

# NOTE: no --omit=dev here on purpose. laravel-echo and pusher-js sit under
# `devDependencies` in package.json but are imported by resources/js/app.js,
# so `npm ci --omit=dev` would break `npm run build` further down.
echo "\n install node dependencies"
docker exec ${APP_CONTAINER} npm ci --no-audit --no-fund

echo "\n set permissions"
# php-fpm runs as `app` (uid 1000), see deployment/docker/php/Dockerfile.
docker exec ${APP_CONTAINER} mkdir -p /var/www/html/storage/app /var/www/html/storage/framework /var/www/html/storage/logs /var/www/html/bootstrap/cache
docker exec ${APP_CONTAINER} sh -lc 'touch /var/www/html/storage/logs/laravel.log || true'
# Only the directories Laravel itself writes. NOT /var/www/html/storage as a whole:
# that would recurse into storage/docker, which is the postgres/redis/minio data
# bind mount — chowning it to uid 1000 mid-deploy is what made every query fail
# with `could not open file "global/pg_filenode.map": Permission denied`.
LARAVEL_WRITABLE="/var/www/html/storage /var/www/html/bootstrap/cache"
docker exec ${APP_CONTAINER} chown app:app /var/www/html/storage
docker exec ${APP_CONTAINER} chown -R app:app ${LARAVEL_WRITABLE}
docker exec ${APP_CONTAINER} sh -lc "find ${LARAVEL_WRITABLE} -type d -exec chmod 775 {} +"

echo "\n prepare laravel"
# APP_KEY is provisioned with the environment file. It is generated here only on
# a first-time deploy — regenerating it would invalidate every session, signed
# URL, and encrypted column.
if docker exec ${APP_CONTAINER} sh -lc 'grep -qE "^APP_KEY=base64:.+" /var/www/html/.env'; then
    echo "APP_KEY already set — skipping key:generate"
else
    echo "APP_KEY missing — generating one (first provisioning only)"
    docker exec ${APP_CONTAINER} php artisan key:generate --force
fi

docker exec ${APP_CONTAINER} php artisan storage:link || true

echo "\n build frontend assets"
docker exec ${APP_CONTAINER} npm run build

if docker exec ${APP_CONTAINER} test -f /var/www/html/public/build/manifest.json; then
    echo "Vite manifest.json found OK"
else
    echo "ERROR: Vite manifest.json NOT FOUND after build — aborting deploy."
    exit 1
fi

# Postgres container readiness + PGDATA ownership repair.
bash deployment/scripts/postgres_container.sh

echo "\n verify the application can reach the database"
# The check that matters: it runs from inside the app container, through
# the same .env the application itself reads.
if ! docker exec ${APP_CONTAINER} php artisan db:show --json > /dev/null 2>&1; then
    echo "==================================================================="
    echo "||     ERROR: the app container cannot reach the database        ||"
    echo "==================================================================="
    docker exec ${APP_CONTAINER} php artisan db:show 2>&1 | head -12 || true
    exit 1
fi
echo "Database reachable from ${APP_CONTAINER}."

echo "\n migrate database"
docker exec ${APP_CONTAINER} php artisan migrate --force

# docker exec ${APP_CONTAINER} php artisan db:seed --class=SeederClass --force

echo "\n rebuild caches"
# JANGAN regenerate APP_KEY di sini — key:generate di blok "prepare laravel" di
# atas hanya untuk provisioning pertama. Regenerate tiap deploy membuat session,
# signed URL, dan kolom terenkripsi (CCTV, dsb.) tidak terbaca.
docker exec ${APP_CONTAINER} php artisan optimize:clear
docker exec ${APP_CONTAINER} php artisan config:cache
docker exec ${APP_CONTAINER} php artisan event:cache
docker exec ${APP_CONTAINER} php artisan view:cache
# route:cache is deliberately NOT run: routes/web.php and routes/settings.php
# register closure routes, which cannot be serialised.

# No server reload: php-fpm boots Laravel per request and
# opcache.validate_timestamps = 1 (prod.ini) picks up the new files on its own.
# Queue workers keep the old code in memory, so tell them to restart.
echo "\n restart queue workers"
docker exec ${APP_CONTAINER} php artisan queue:restart
