# Ekin

A first working slice of a plant-care app for home growers: pots, map-drawn plots, a plant catalogue, forecast-aware soil-check tasks, an optional AI helper, and phone reminders.

**Stack:** Laravel 12 / PHP 8.4 API in Docker, PostgreSQL persistent storage, Expo SDK 57 / React Native mobile and web client. Start with [the product plan](docs/PRODUCT_PLAN.md) for scope, architecture, climate design, and the next releases, and [the roadmap](docs/ROADMAP.md) for the current to-do list.

## Run with Docker

Requirements: Docker Engine with Compose, Node 22 LTS, npm, and a phone with Expo Go or an iOS/Android development environment.

From this folder:

```sh
docker compose up --build
```

The API runs at `http://localhost:8000/api`; health check: `http://localhost:8000/up`. PostgreSQL starts as a private Docker service; the API waits for database readiness, runs migrations, and generates an app key. PostgreSQL records persist in `postgres-data`; the app key and any legacy SQLite snapshot remain in `garden-data`. Do not remove these volumes. PostgreSQL does not expose a host port. Local-only credentials can be overridden with `POSTGRES_DB`, `POSTGRES_USER`, and `POSTGRES_PASSWORD` in a root `.env` file.

In another terminal:

```sh
cd mobile
cp .env.example .env
npm ci
npm start
```

Set `EXPO_PUBLIC_API_URL` in `mobile/.env` to an address the device can reach:

- Browser or iOS simulator on the API computer: `http://localhost:8000/api`.
- Android emulator: `http://10.0.2.2:8000/api`.
- Physical phone: `http://YOUR_COMPUTER_LAN_IP:8000/api`, on the same network.

Restart Expo after changing this value. Use `npm run web` for the web companion. If Expo uses a different web port, add that origin to `CORS_ALLOWED_ORIGINS` and recreate the API container.

## What can I grow?

Choose a saved space and a planting date from today through the next 12 months. Ekin screens 18 edible crops using growing requirements and historical seasonal weather, grouped Easy, Moderate, Hard. Monstera and aloe remain available for ordinary garden care.

Outdoor suggestions use Open-Meteo ERA5 daily data for the previous ten complete years, cached as monthly summaries for 30 days. These are historical patterns, not predictions or formal climate normals. Today's three-day forecast is applied only when it overlaps planting. Indoor matches assume ordinary temperatures and adequate stated light. Missing climate data produces explicitly provisional matches.

Local LM Studio provides bounded, structured starting advice; deterministic rules retain control of suitability and difficulty. If AI fails, growing-rule advice stays available. Selecting a future suggestion prefills the planting form but does not schedule anything: confirm the actual planting date before saving.

Profiles use extension guidance with conservative screening bands. Container volumes assume compact varieties, not guaranteed yields or plant counts. See [profile sources and assumptions](docs/PLANT_SUGGESTIONS.md).

## What the app does

- **Garden:** pots and map-drawn plots, plants, upcoming care events with optional AI advice, a weekly summary, and a journal with a harvest log for every plant.
- **Trees and other long-lived plants:** 15 fruit trees, vines and berry shrubs (apple, pear, cherry, plum, peach, apricot, fig, olive, lemon, orange, pomegranate, grapevine, blueberry, raspberry, hazelnut). Their life is tracked in years from an optional "age when planted", with stages such as young growth, coming into fruit and mature. A yearly cycle (dormant, blossom, fruit growing, harvest and so on, shifted for the Southern Hemisphere) drives month-based tasks such as winter pruning, spring feeding, fruit thinning and harvest, alerts for frost at blossom time, and watering that relaxes for established or dormant trees growing in the ground.
- **Growth and lifecycle:** every plant shows its stage (for example flowering or fruit developing), progress toward first harvest, what to do now, what comes next and an expected harvest window. Tell Ekin the stage you actually see and the timeline re-anchors to it; log heights for a growth chart.
- **Archive and learn:** archive a plant as finished, died or removed. It leaves the garden and stops reminders but keeps every check, harvest, measurement and note. The archive shows a report with lessons worked out from your own logs (for example how often the soil was wet), what past seasons taught per species, an optional AI rewrite of the lessons, "Plant it again" and Restore. A new plant of the same kind in the same space starts with what the archived one learned about its watering.
- **Care that learns:** each soil check asks how the soil felt. Wet soil spaces checks out, repeated dry soil brings them closer, and "Why this schedule?" shows every factor behind the interval.
- **Grow:** ideas for a chosen planting date, and a twelve-month planting calendar for each space, built from the space and ten years of local weather.
- **Guided problem checker:** a few questions about what looks wrong produce ranked possible causes with the clues that matched, what to check first and low-risk things to try. The AI only rewrites the summary.
- **Sharing:** invite someone to a growing space with a single-use code. Members can care for plants; only the owner can change or delete the space.
- **Reminders:** in-app and phone notifications with Checked, Done and Snooze buttons, server push when the phone supports it, a Sunday weekly summary and an optional monthly "what to plant" note.
- **Account:** sign out everywhere, data export, email verification, password reset, account deletion, and Undo for 30 days after deleting a plant or space.

## Local AI helper

The helper uses LM Studio on your computer with the chat model `qwen3.5-9b`. Start LM Studio's local server on port 1234 and load that model.

The API sends requests to the OpenAI-compatible `/v1/chat/completions` endpoint. No cloud provider is used. Questions, plant notes, environmental conditions, and forecast data are processed locally; exact coordinates and account details are excluded. If LM Studio is unavailable or returns an invalid answer, the helper displays labelled baseline care rules.

Configure these optional variables in a root `.env` file beside `compose.yaml`:

- `AI_BASE_URL`: Docker defaults to `http://host.docker.internal:1234/v1`; without Docker use `http://127.0.0.1:1234/v1` in `api/.env`.
- `AI_MODEL`: defaults to `qwen3.5-9b`; use the identifier shown by LM Studio.
- `AI_API_KEY`: optional; leave empty unless your local server requires authentication.

Recreate the API container after changing configuration with `docker compose up -d --build`. Requests allow up to 4096 output tokens, including model reasoning, and inference can take up to 90 seconds; the client waits up to 100 seconds for helper requests. The phone connects to the Laravel API, which connects to LM Studio.

## Run API without Docker

Install PHP 8.4, Composer 2, and PHP extensions including PostgreSQL/PDO (and SQLite/PDO for legacy imports and fast unit tests), mbstring, DOM/XML, tokenizer, ctype, fileinfo, and curl.

```sh
cd api
composer install
cp .env.example .env
php artisan key:generate

# Create a local PostgreSQL database and set DB_* in api/.env before migrating.
php artisan migrate
php artisan serve --host=0.0.0.0 --port=8000
```

For managed environments using a session certificate authority, the Dockerfile accepts an optional `proxy_ca` build secret. Preserve the platform proxy and provide its CA to the build:

```sh
docker build --secret id=proxy_ca,src="$CODEX_PROXY_CERT" -t ekin-api ./api
```

Runtime HTTPS in such environments also needs the platform's CA mounted and configured for PHP/cURL. This is environment-specific; ordinary Docker hosts use their normal certificate roots.

## Verify

```sh
docker compose exec api php artisan test
cd mobile
npm run typecheck
npm run test:reminders
npm run export:web
```

Continuous integration (`.github/workflows/ci.yml`) runs the same checks on GitHub. For backups, restores and other running notes see [operations](docs/OPERATIONS.md).

`compose.override.yaml` (loaded automatically) mounts the API source into the container, so PHP edits take effect immediately with no rebuild and `docker compose exec api php artisan test` always runs your current code. Rebuild with `docker compose up -d --build api` only after changing `composer.json`, `composer.lock` or the Dockerfile.

Fast API tests use in-memory SQLite. PostgreSQL integration tests run against a separate disposable service:

```sh
docker compose --profile test up -d --wait postgres-test
docker compose exec -e EKIN_TEST_POSTGRES=1 api php artisan test
docker compose --profile test stop postgres-test
```

The test bootstrap overrides all database credentials, and the guard refuses application databases. PostgreSQL test storage uses tmpfs, not the application volume. No UI tests are run. Dependency lockfiles are included for PHP and JavaScript.

For existing SQLite installations, stop the old API and back up `/data/garden.sqlite` before cutover. Build the new image, start PostgreSQL, then run `docker compose run --rm --no-deps api php artisan ekin:import-sqlite /data/garden.sqlite` before starting the API. The importer requires an empty migrated PostgreSQL database, verifies every record, resets ID sequences, and leaves the source unchanged. See [migration details](docs/POSTGRESQL.md).

## Current limits

- This is an MVP for local development. The Docker image uses the PHP development server with four worker processes; production hosting, TLS and error monitoring are not implemented. Password reset and verification emails go to the API log until a mail provider is configured. Dark mode and translations are not available.
- The JavaScript dependency audit reports unresolved transitive advisories, including high-severity findings. See the verification notes for details; dependency review remains a production-release gate.
- Care supports 18 edible crops, two houseplants and 15 trees, vines and shrubs with recurring moisture checks. The suggestions and planting calendar cover annual crops only. Plants and spaces can be edited and deleted (with Undo); care intervals adapt to soil feedback but cannot yet be set by hand. The maintenance schedule, companion-planting hints and symptom checker are general guidance and have not been reviewed by a horticulture specialist.
- Care uses three-day forecasts; crop suggestions additionally use ten years of historical seasonal weather, not future climate modelling. Forecast refresh happens on requests, not continuously in the background.
- Each plant shows upcoming care events (soil checks, maintenance, frost, heat and heavy rain) with optional AI-written advice. Events can be marked done or snoozed, and they appear as in-app reminders and as phone notifications at your chosen hour. Phone reminders need permission. Where push is available they come from the server through Expo's push service (the Docker `scheduler` service sends them every five minutes); otherwise up to 60 are scheduled on the phone and refreshed whenever the app opens. There are no web notifications. Push is not available in Expo Go on Android, and none of the notification paths have been tested on a physical device.
- Plot drawing uses Google Maps and requires configured platform keys and network access. Outlines are approximate; there is no area calculation or self-intersection check. Native map behavior still needs device testing.
- Native credentials use SecureStore; web credentials stay in memory and require sign-in after a reload. Tokens expire after 30 days. The app shows the last saved garden when offline, without locations, but changes cannot be made offline.
- Open-Meteo supplies weather. Review weather and Google Maps licensing and quotas for commercial deployment.

See [verification notes](docs/VERIFICATION.md) for what was checked in this workspace, and the [roadmap](docs/ROADMAP.md) for what is planned next.

Google login and Maps setup: [Firebase and Google configuration](docs/FIREBASE_GOOGLE.md).
