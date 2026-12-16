#!/bin/bash

# PARAMETERS:
# - CI_PROJECT_NAME

APP_CONTAINER="laravelkit26_app"

echo "==================================================================="
echo "                        BUGSINK / SENTRY TEST                      "
echo "==================================================================="

if [ -z "$(docker ps --format '{{.Names}}' | grep "^${APP_CONTAINER}")" ]; then
    echo "||   Docker container ${APP_CONTAINER} is not running   ||"
    exit 1
fi

echo "\n --- Test event --- \n"
# No -it here: the GitLab runner has no TTY and `docker exec -it` dies with
# "the input device is not a TTY". sentry:test needs no stdin.
# It reports "DSN not set" and exits non-zero when SENTRY_LARAVEL_DSN is missing.
docker exec ${APP_CONTAINER} php artisan sentry:test
