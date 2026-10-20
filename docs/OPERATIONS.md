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

## Scheduler and push notifications

The `scheduler` service runs `php artisan schedule:work`. Every five minutes it runs `ekin:send-reminders`, which sends push notifications through Expo's push service for: soil checks that have fallen due, maintenance and weather events on their day (at each person's reminder hour), a weekly summary on Sunday from 18:00 local time, and the monthly planting note on the 1st for people who turned it on. Each kind remembers what it already sent, checks are only announced within 12 hours of their due time, and devices Expo reports as gone are forgotten. It also runs the daily housekeeping (`ekin:prune-tokens`). Phones register their push token through `POST /api/push-tokens`; where push is not available the app schedules local reminders instead.

If Expo enhanced push security is enabled on your Expo account, set `EXPO_ACCESS_TOKEN` in the root `.env`. To send now instead of waiting: `docker compose exec api php artisan ekin:send-reminders`.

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

## Trees and other long-lived plants

`api/config/perennials.php` defines 15 trees, vines and shrubs: how many years they take to first fruit and to mature, their frost tolerance, a yearly cycle of phases in Northern Hemisphere months (each species must cover all twelve months exactly once, which a test checks), and which yearly tasks apply. Spaces south of the equator, judged by the space's latitude, shift every month by six; spaces without coordinates are treated as Northern. Yearly tasks are month based: each stays on the list through its month, is identified by the first day of that month (so marking it done hides it for the month and it returns next year), and is pushed once on that first day rather than daily. In-ground trees (or trees in containers of 40 L or more) water half as often once over two years old, and three times less often while dormant; trees in smaller pots keep the baseline interval because their roots cannot reach further. Frost matters at bud break and blossom, so hardy trees only get frost alerts then. The data is general guidance and has not been reviewed by a horticulture specialist.

## Lifecycle, archive and history

Stage timings come from `api/config/lifecycle.php` and each crop's harvest window in `api/config/crops.php`; they are general guidance, not a prediction for a variety. Archived plants (`plants.archived_at`) are excluded from the garden, events, advice, reminders, push notifications and the weekly digest, but stay in the database with their tasks and journal and are included in the account export. Archiving deletes the plant's open soil check; restoring creates a fresh one. Lessons are rule based; the optional AI rewrite is validated and falls back to the rule text. Unlike deleted plants, archived plants are never purged automatically.

## Sharing and undo

Shared spaces use single-use invitation codes valid for 7 days, with at most five open at a time. Deleting a plant or space hides it for 30 days, during which the app can restore it; `ekin:prune-tokens` then removes it permanently with its checks and history. Deleting an owner's account removes their spaces for everyone they were shared with.

## Housekeeping

Expired session tokens are removed whenever that user signs in, and `php artisan ekin:prune-tokens` removes all expired tokens, password-reset and verification codes older than a day, event actions more than 60 days old, and plants and spaces deleted more than 30 days ago. The scheduler service runs it daily.

## Password reset and email verification

Forgot-password and email verification each send a six-digit code that stays valid for 30 minutes and locks after five wrong guesses. With the default `MAIL_MAILER=log` the code is written to the API log instead of being emailed:

```sh
docker compose logs api | grep -E "reset code|verification code"
```

For real email, set `MAIL_MAILER`, `MAIL_HOST`, `MAIL_PORT`, `MAIL_USERNAME`, `MAIL_PASSWORD`, `MAIL_FROM_ADDRESS` and `MAIL_FROM_NAME` in the API container environment. Reset requests are limited to three a minute and always answer the same way, so they cannot be used to discover which emails have accounts.

## Logs and proxies

Calls to outside services (Open-Meteo, the AI endpoint, Firebase) are logged as `http.client` with host, path, status and duration, and failures as `http.client.failed`. Query strings and bodies are never logged, because they can contain coordinates, plant notes and questions. View them with `docker compose logs api | grep http.client`.

Per-IP rate limits (sign-in, password reset, the anonymous onboarding preview) use the client address. Behind a load balancer or reverse proxy, set `TRUSTED_PROXIES` in the API environment to the proxy's addresses (comma separated, or `*` when the proxy is the only way in), otherwise every user appears to come from the proxy.

## Account data

Users can download their data and delete their account from the Account page. Deletion removes the account, spaces, plants, care tasks, event history and session tokens from PostgreSQL, and then deletes the person's Firebase Authentication user. The Firebase step is best effort so an outage cannot block deletion; a failure is logged as `firebase.delete_user.failed`, and the identity can then be removed in the Firebase console.

## Continuous integration

`.github/workflows/ci.yml` runs the API suite on SQLite and PostgreSQL, then the mobile typecheck, Expo dependency check, reminder logic tests and web/iOS/Android exports. It has not yet run on GitHub; check the first run after pushing.

## AI service

- The Gemini key is `AI_API_KEY` in the root `.env`. Rotate it in Google AI Studio, update `.env` and run `docker compose up -d api scheduler`.
- Set a budget alert in Google Cloud. At the default model and the default allowance of 200 uses a month, expect well under a dollar a month for dozens of people.
- Usage is in the `ai_usage` table (feature, units, prompt and completion tokens): for example `SELECT date_trunc('month', created_at) m, sum(units), sum(prompt_tokens), sum(completion_tokens) FROM ai_usage GROUP BY 1`.
- If Google retires `AI_MODEL`, requests fail and every feature falls back to rule text. Change `AI_MODEL` and restart the API.
- Streaming holds one PHP worker for the length of an answer (a few seconds). Rate limits per person keep that bounded; behind a proxy keep response buffering off (the API sends `X-Accel-Buffering: no`).
- AI access: `AI_REQUIRE_VERIFIED` (leave on in production), `AI_FREE_MONTHLY_ALLOWANCE` and `AI_MONTHLY_ALLOWANCE`. `ENTITLEMENT_DEV_UNLOCK` must stay `false` anywhere real people sign up: it lets any signed-in account grant itself Pro. To grant Pro by hand: `UPDATE users SET plan='pro', plan_expires_at=NULL WHERE email='...'`.
