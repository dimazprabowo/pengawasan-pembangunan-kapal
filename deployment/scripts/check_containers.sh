#!/bin/bash

# PARAMETERS:
# - CI_PROJECT_NAME

APP_DIR="/home/administrator/${CI_PROJECT_NAME}"
APP_CONTAINER="laravelkit26_app"
DB_CONTAINER="laravelkit26_postgres"

echo "==================================================================="
echo "                        CONTAINER CHECK                            "
echo "==================================================================="

echo "\n --- Project containers --- \n"
docker ps -a --filter "name=laravelkit26_"

echo "\n --- Postgres logs (last 50) --- \n"
docker logs ${DB_CONTAINER} 2>&1 | tail -50 || echo "${DB_CONTAINER} not found"

echo "\n --- App logs (last 20) --- \n"
docker logs ${APP_CONTAINER} 2>&1 | tail -20 || echo "${APP_CONTAINER} not found"

echo "\n --- Networks --- \n"
docker network ls | grep laravelkit26 || echo "No laravelkit26 network found"

echo "\n --- Compose services --- \n"
cd ${APP_DIR} || exit 1
# --services only. A plain `docker compose config` prints the fully resolved file,
# i.e. DB_PASSWORD, APP_KEY and REVERB_APP_SECRET straight into the CI job log,
# which every Developer on the project can read.
docker compose config --services 2>&1 || echo "Docker compose config failed"

echo "\n --- App server (nginx + php-fpm) --- \n"
# Through the real server, from inside the container: /up is Laravel's health route.
docker exec ${APP_CONTAINER} curl -s -o /dev/null -w "GET /up -> HTTP %{http_code} in %{time_total}s\n" http://127.0.0.1:8000/up \
    || echo "nginx/php-fpm did not answer on :8000"

echo "\n --- Memory (watch for steady growth between checks: a leak) --- \n"
docker stats --no-stream --format "table {{.Name}}\t{{.MemUsage}}\t{{.CPUPerc}}" ${APP_CONTAINER} laravelkit26_queue laravelkit26_reverb 2>&1 \
    || echo "docker stats unavailable"

echo "\n --- Database connectivity --- \n"
docker exec ${DB_CONTAINER} pg_isready -U postgres || echo "Postgres not accepting connections"
docker exec ${APP_CONTAINER} php artisan db:show || echo "Laravel cannot reach the database"
