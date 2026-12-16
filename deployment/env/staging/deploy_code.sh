#!/bin/bash

# PARAMETERS:
# - CI_PROJECT_NAME
# - FLUX_USERNAME, FLUX_LICENSE_KEY (passed through to laravel_migrate.sh for
#   the composer.fluxui.dev http-basic auth livewire/flux-pro needs)

set -e

echo "==================================================================="
echo "                          STAGING_PULL                             "
echo "==================================================================="

cd /home/administrator/${CI_PROJECT_NAME} || exit 1

# The pipeline delivers .env from the GitLab CI/CD variable STAGING_ENV_FILE
# before this script runs. There is no server-side copy to fall back on.
if [ ! -f .env ]; then
    echo "ERROR: .env is missing — expected the pipeline to deliver it from the"
    echo "       STAGING_ENV_FILE CI/CD variable before running this script."
    exit 1
fi

# No container restart needed: php-fpm picks up the new code per request
# (opcache.validate_timestamps = 1). nginx runs inside the `app` container, so the
# old `docker compose restart app web` would fail: there is no `web` service.
bash deployment/scripts/laravel_migrate.sh

echo "\n Deploy selesai."
