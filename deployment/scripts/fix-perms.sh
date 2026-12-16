#!/bin/sh

# Repairs file modes after a Lubuntu -> Windows dual-boot switch.
#
# NOT a deploy step. Docker Desktop bind-mounts the repo over a 9p/drvfs mount of
# the NTFS partition with the `metadata` option, so Linux modes come from NTFS
# extended attributes. Everything Lubuntu wrote (composer install, npm install,
# vite build, logs, and hand-edited source files) reads back on Windows as mode
# 0000. The NTFS ACL is untouched -- `icacls` still reports Everyone:(F) -- so
# only the metadata attribute has to be rewritten.
#
# Root containers ignore mode bits, but non-root ones break: php-fpm and
# nginx run as `app` (uid 1000, see the Dockerfile) and nginx serves public/build
# itself, even though `docker exec` into the container is root -- so
# a zeroed mode anywhere in app/, bootstrap/, config/ or routes/ 500s the site
# with "Failed to open stream: Permission denied" the moment Laravel requires it.
#
# Run inside the container as root:
#   docker exec laravelkit26_app sh deployment/scripts/fix-perms.sh

set -e

cd "$(dirname "$0")/../.."

# Two paths are pruned from the bulk sweep:
#   storage/docker - the postgres/redis/minio data directories; postgres refuses
#                    to boot if PGDATA becomes group/world-readable.
#   .git           - only ever read by git, which runs as root here, and sweeping
#                    the object store doubles the runtime for no gain.
PRUNE='-path ./.git -o -path ./storage/docker'

# Everything the app itself reads at runtime. Swept unconditionally below, so it
# is repaired whether or not `find` can see the broken mode.
SOURCE="app bootstrap config database deployment public resources routes tests"
SOURCE_FILES=".env artisan composer.json composer.lock package.json package-lock.json vite.config.js"

MAX_PASSES=6

echo "Repairing file modes in $(pwd) ..."

total=0
pass=1
repaired=0

# Owner-write matters as much as read: drvfs maps a missing u+w bit to the NTFS
# ReadOnly attribute, which blocks writes *and* deletions, so plain 0444 would break
# composer install, npm install and Laravel's cache writes. Target 0644 / 0755.
#
# The 9p mount also reports stat results inconsistently while it is under load, so a
# single filtered pass silently misses entries. Repeat until a pass comes back clean.
# This is the fast path -- it exists to avoid rewriting metadata for all ~50k entries
# in vendor/ and node_modules/ on every run.
while [ "${pass}" -le "${MAX_PASSES}" ]; do
    dirs=$(find . \( ${PRUNE} \) -prune -o -type d \( ! -perm -o=rx -o ! -perm -u=w \) \
        -print -exec chmod u+rwx,go+rx {} + | wc -l)
    files=$(find . \( ${PRUNE} \) -prune -o -type f \( ! -perm -o=r -o ! -perm -u=w \) \
        -print -exec chmod u+rw,go+r {} + | wc -l)
    repaired=$((dirs + files))

    echo "  pass ${pass}: ${repaired} entries repaired"
    total=$((total + repaired))

    if [ "${repaired}" -eq 0 ]; then
        break
    fi

    pass=$((pass + 1))
done

# The filtered passes above cannot be trusted on their own: the mount serves stale
# stat results, so a file that reads 0777 to `find` can still read 0000 to the next
# open() and 500 the site. Measured in practice: 20 files under app/Features plus
# .env survived a run that reported every pass clean. Source is small enough to
# chmod unconditionally, which never consults stat at all.
echo "Sweeping source tree unconditionally ..."

for target in ${SOURCE}; do
    if [ -d "${target}" ]; then
        find "${target}" -type d -exec chmod u+rwx,go+rx {} +
        find "${target}" -type f -exec chmod u+rw,go+r {} +
    fi
done

# .env included on purpose: php-fpm runs as uid 1000 and cannot boot Laravel
# without reading it. It is world-readable inside the container either way -- the
# NTFS ACL on this repo is already Everyone:(F).
for target in ${SOURCE_FILES}; do
    if [ -f "${target}" ]; then
        chmod u+rw,go+r "${target}"
    fi
done

# Execute bits are unrecoverable once a mode is lost, so restore the ones that
# matter: the CLI entry points invoked directly rather than through `php`.
for bindir in vendor/bin node_modules/.bin; do
    if [ -d "${bindir}" ]; then
        chmod a+rx "${bindir}"/* 2>/dev/null || true
    fi
done

remaining=$(find . \( ${PRUNE} \) -prune -o -type f \( ! -perm -o=r -o ! -perm -u=w \) -print | wc -l)

if [ "${remaining}" -ne 0 ]; then
    echo "Warning: ${remaining} file(s) still unreadable outside the source tree:" >&2
    find . \( ${PRUNE} \) -prune -o -type f \( ! -perm -o=r -o ! -perm -u=w \) -print >&2
    exit 1
fi

echo "Done. ${total} entries repaired by the filtered passes, source tree swept."
