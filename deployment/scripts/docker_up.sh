#!/bin/bash

# PARAMETERS:
# - CI_PROJECT_NAME

set -e

APP_CONTAINER="laravelkit26_app"

cd /home/administrator/${CI_PROJECT_NAME} || exit 1

echo "\n Rebuilding containers..."
sudo docker compose build
# --remove-orphans: services dropped from docker-compose.yml (the old nginx `web`
# container) would otherwise keep running and hold APP_PORT, so the app could not bind it.
sudo docker compose up -d --remove-orphans

bash deployment/scripts/postgres_container.sh

docker exec ${APP_CONTAINER} git config --global --add safe.directory /var/www/html
