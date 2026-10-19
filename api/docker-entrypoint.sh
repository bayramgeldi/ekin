#!/bin/sh
set -eu
mkdir -p /data
if [ ! -s /data/app-key ]; then php -r 'echo "base64:".base64_encode(random_bytes(32));' > /data/app-key; fi
export APP_KEY="$(cat /data/app-key)"
touch /data/garden.sqlite
php artisan migrate --force
exec "$@"
