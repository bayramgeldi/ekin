# Operations

Running notes for the Docker stack. For first-time setup see the [README](../README.md).

## Local development without rebuilds

`compose.override.yaml` is loaded automatically and mounts the API source (`app`, `config`, `routes`, migrations, seeders, factories, `tests`) into the container. PHP edits take effect on the next request. Rebuild only after changing `composer.json`, `composer.lock` or the Dockerfile:

```sh
docker compose up -d --build api
```

New migrations are not applied automatically to a running container. Apply them with:

```sh
docker compose exec api php artisan migrate --force
```

## Backups

Back up before every schema change and on a schedule. Backups are PostgreSQL custom-format dumps in `backups/` (ignored by Git).

```sh
scripts/backup-db.sh            # writes backups/ekin-<timestamp>.dump and keeps the newest 14
scripts/verify-backup.sh backups/ekin-<timestamp>.dump
```

`verify-backup.sh` restores the dump into a throwaway database, compares row counts with the live database and drops it again. It never changes live data. Run it regularly; an untested backup is only a hope.

To restore over the live database (destructive), stop the API first:

```sh
docker compose stop api
scripts/restore-db.sh backups/ekin-<timestamp>.dump --yes
docker compose up -d api
```

The restore script refuses to run without `--yes` or while the API is running. Keep copies of backups off this computer, and store the app key (`garden-data` volume) alongside them if you use encrypted columns in future.

## Housekeeping

Expired session tokens are removed whenever that user signs in, and `php artisan ekin:prune-tokens` removes all expired tokens, password-reset codes older than a day, and event actions more than 60 days old. The command is scheduled daily, but the Docker container does not run a scheduler. To run it automatically, start one with `docker compose exec -d api php artisan schedule:work`, or call the command from your host's scheduler.

## Password reset email

Forgot-password sends a six-digit code that stays valid for 30 minutes and locks after five wrong guesses. With the default `MAIL_MAILER=log` the code is written to the API log instead of being emailed:

```sh
docker compose logs api | grep "reset code"
```

For real email, set `MAIL_MAILER`, `MAIL_HOST`, `MAIL_PORT`, `MAIL_USERNAME`, `MAIL_PASSWORD`, `MAIL_FROM_ADDRESS` and `MAIL_FROM_NAME` in the API container environment. Reset requests are limited to three a minute and always answer the same way, so they cannot be used to discover which emails have accounts.

## Logs and proxies

Calls to outside services (Open-Meteo, the local AI endpoint, Firebase) are logged as `http.client` with host, path, status and duration, and failures as `http.client.failed`. Query strings and bodies are never logged, because they can contain coordinates, plant notes and questions. View them with `docker compose logs api | grep http.client`.

Per-IP rate limits (sign-in, password reset, the anonymous onboarding preview) use the client address. Behind a load balancer or reverse proxy, set `TRUSTED_PROXIES` in the API environment to the proxy's addresses (comma separated, or `*` when the proxy is the only way in), otherwise every user appears to come from the proxy.

## Account data

Users can download their data and delete their account from the Account page. Deletion removes the account, spaces, plants, care tasks, event history and session tokens from PostgreSQL, and then deletes the person's Firebase Authentication user. The Firebase step is best effort so an outage cannot block deletion; a failure is logged as `firebase.delete_user.failed`, and the identity can then be removed in the Firebase console.

## Continuous integration

`.github/workflows/ci.yml` runs the API suite on SQLite and PostgreSQL, then the mobile typecheck, Expo dependency check, reminder logic tests and web/iOS/Android exports. It has not yet run on GitHub; check the first run after pushing.
