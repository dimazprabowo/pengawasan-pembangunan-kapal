#!/bin/bash

# Readiness check + PGDATA ownership repair for the postgres container of this
# stack (service `postgres`, container simpro26_postgres). The container is always
# part of the stack -- there is no compose profile switching it off.
#
# PARAMETERS:
# - CI_PROJECT_NAME

set -e

DB_CONTAINER="simpro26_postgres"

cd /home/administrator/${CI_PROJECT_NAME} || exit 1

if [ ! -f .env ]; then
    echo "ERROR: .env is missing."
    exit 1
fi

read_env() {
    grep -E "^[[:space:]]*$1=" .env | tail -1 | cut -d= -f2- | tr -d "\"'\r"
}

DB_USER_NAME=$(read_env DB_USERNAME)
DB_NAME=$(read_env DB_DATABASE)
DB_USER_NAME=${DB_USER_NAME:-postgres}
DB_NAME=${DB_NAME:-postgres}

echo "==================================================================="
echo "||                     POSTGRES CONTAINER                        ||"
echo "==================================================================="

if [ -z "$(docker ps --format '{{.Names}}' | grep "^${DB_CONTAINER}$")" ]; then
    echo "ERROR: ${DB_CONTAINER} is not running."
    docker compose ps 2>&1 || true
    docker logs --tail 50 ${DB_CONTAINER} 2>&1 || true
    exit 1
fi

serves_queries() {
    docker exec ${DB_CONTAINER} psql -U "${DB_USER_NAME}" -d "${DB_NAME}" -tAc 'select 1' > /dev/null 2>&1
}

echo "\n waiting for ${DB_CONTAINER} to accept connections..."
i=1
while [ "$i" -le 30 ]; do
    if docker exec ${DB_CONTAINER} pg_isready -U "${DB_USER_NAME}" > /dev/null 2>&1; then
        break
    fi
    echo "Waiting... ($i/30)"
    i=$((i + 1))
    sleep 2
done

# pg_isready is not enough on its own: the postmaster keeps answering the socket
# while every new backend dies at startup, which is what a clobbered PGDATA looks
# like. Only a real query separates the two.
if ! serves_queries; then
    echo "${DB_CONTAINER} accepts connections but cannot serve a query:"
    docker exec ${DB_CONTAINER} psql -U "${DB_USER_NAME}" -d "${DB_NAME}" -tAc 'select 1' 2>&1 | head -5 || true
    echo "-- PGDATA ownership before repair (postgres runs as uid 70) --"
    docker exec ${DB_CONTAINER} sh -lc 'ls -ldn /var/lib/postgresql/*/docker' 2>&1 || true

    # Hand PGDATA back to postgres — the same thing the image's own entrypoint
    # does on start, so it is safe whenever the check fails. This clears the
    # damage older deploys left behind by chowning storage/ recursively.
    echo "\n repairing PGDATA ownership and restarting ${DB_CONTAINER}..."
    docker exec -u root ${DB_CONTAINER} sh -lc \
        'chown -R postgres:postgres /var/lib/postgresql && chmod 700 /var/lib/postgresql/*/docker' || true
    docker restart ${DB_CONTAINER} > /dev/null

    i=1
    while [ "$i" -le 30 ]; do
        if docker exec ${DB_CONTAINER} pg_isready -U "${DB_USER_NAME}" > /dev/null 2>&1; then
            break
        fi
        i=$((i + 1))
        sleep 2
    done

    if ! serves_queries; then
        echo "==================================================================="
        echo "||   ERROR: the database still cannot serve queries after repair ||"
        echo "==================================================================="
        docker exec ${DB_CONTAINER} psql -U "${DB_USER_NAME}" -d "${DB_NAME}" -tAc 'select 1' 2>&1 | head -5 || true
        docker exec ${DB_CONTAINER} sh -lc 'ls -ldn /var/lib/postgresql/*/docker' 2>&1 || true
        echo "-- last 50 lines of ${DB_CONTAINER} --"
        docker logs --tail 50 ${DB_CONTAINER} 2>&1 || true
        exit 1
    fi

    echo "-- PGDATA ownership after repair --"
    docker exec ${DB_CONTAINER} sh -lc 'ls -ldn /var/lib/postgresql/*/docker' 2>&1 || true
fi

echo "Container postgres is healthy."
