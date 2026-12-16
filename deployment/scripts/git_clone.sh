#!/bin/bash

# PARAMETERS:
# - CI_PROJECT_NAME
# - CI_PROJECT_PATH
# - token_pull

set -e

echo "\n ----------------- git_clone ---------------- \n"

cd /home/administrator || exit 1
git clone https://${token_pull}@gitlab.bki.co.id/${CI_PROJECT_PATH}.git
git config --global --add safe.directory /home/administrator/${CI_PROJECT_NAME}

cd ${CI_PROJECT_NAME} || exit 1
git remote set-url origin "https://${token_pull}@gitlab.bki.co.id/${CI_PROJECT_PATH}.git"

echo "\n setting permissions..."
# uid/gid 1000 is the `app` user php-fpm and nginx run as (deployment/docker/php/Dockerfile).
# Group-writable is enough; 777 made the whole tree world-writable.
mkdir -p storage/app storage/framework storage/logs bootstrap/cache
# storage/docker holds the *containers'* own state, not the app's: postgres runs
# as uid 70, and redis/minio/mailpit keep their data there too. Sweeping it with
# the app's uid takes the database files away from the postgres user while the
# server is running — it keeps accepting connections but fails every query with
# `could not open file "global/pg_filenode.map": Permission denied`. 775 on those
# directories is just as fatal: postgres demands 0700/0750 on PGDATA and refuses
# to start. deployment/scripts/fix-perms.sh prunes the same path for the same reason.
find . \( -path ./.git -o -path ./storage/docker \) -prune -o -exec chown 1000:1000 {} + \
    || echo "WARNING: chown skipped — run the deploy user with sudo rights to fix ownership."
find storage/app storage/framework storage/logs bootstrap/cache -type d -exec chmod 775 {} +
