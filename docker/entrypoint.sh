#!/bin/sh

set -eu

mkdir -p /data /tmp/tune-ripper \
    storage/framework/cache/data \
    storage/framework/sessions \
    storage/framework/views \
    storage/logs

if [ ! -f /data/database.sqlite ]; then
    touch /data/database.sqlite
fi

if [ -z "${APP_KEY:-}" ]; then
    export APP_KEY="$(php artisan key:generate --show)"
fi

php artisan migrate --force

exec "$@"
