#!/bin/sh
# Starts the web process or the scheduler from the production image.
#   RUN_MIGRATIONS=true   run database migrations before starting (set it on the web app only, never on the scheduler)
#   PREFLIGHT_STRICT=true refuse to start if a critical production setting is wrong (see `php artisan ekin:check`)
set -eu

: "${APP_KEY:?APP_KEY must be set (php artisan key:generate --show)}"

if [ "${APP_ENV:-production}" = "production" ]; then
  php artisan config:cache
  php artisan route:cache
  php artisan event:cache
fi

if [ "${RUN_MIGRATIONS:-false}" = "true" ]; then
  php artisan migrate --force
fi

if [ "${PREFLIGHT_STRICT:-false}" = "true" ]; then
  php artisan ekin:check
else
  php artisan ekin:check || echo "ekin:check reported problems (continuing; set PREFLIGHT_STRICT=true to refuse to start)"
fi

exec "$@"
