# Growmate

A first working slice of a plant-care app for home growers: pots, map-drawn plots, a plant catalogue, forecast-aware soil-check tasks, an optional AI helper, and phone reminders.

**Stack:** Laravel 12 / PHP 8.4 API in Docker, SQLite persistent storage, Expo SDK 58 / React Native mobile and web client. Start with [the product plan](docs/PRODUCT_PLAN.md) for scope, architecture, climate design, and the next releases.

## Run with Docker

Requirements: Docker Engine with Compose, Node 22 LTS, npm, and a phone with Expo Go or an iOS/Android development environment.

From this folder:

```sh
docker compose up --build
```

The API runs at `http://localhost:8000/api`; health check: `http://localhost:8000/up`. On first startup it creates the database, runs migrations, and generates an app key. The database and key persist in `garden-data`. Do not remove this volume if you want to keep your garden.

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

## Optional AI helper

Set `OPENAI_API_KEY` in a root `.env` file (beside `compose.yaml`), then recreate the container. `OPENAI_MODEL` defaults to `gpt-4.1-mini` and can be changed to an available compatible chat-completions model.

```sh
docker compose up -d --force-recreate
```

The key stays on the server. Questions, plant notes, environmental conditions, and forecast data are sent to OpenAI when AI is enabled. Exact coordinates and account details are excluded. Without AI, the helper returns labelled care rules; it cannot meaningfully answer arbitrary questions in that mode.

## Run API without Docker

Install PHP 8.4, Composer 2, and PHP extensions including SQLite/PDO, mbstring, DOM/XML, tokenizer, ctype, fileinfo, and curl.

```sh
cd api
composer install
cp .env.example .env
php artisan key:generate
touch database/database.sqlite
php artisan migrate
php artisan serve --host=0.0.0.0 --port=8000
```

For managed environments using a session certificate authority, the Dockerfile accepts an optional `proxy_ca` build secret. Preserve the platform proxy and provide its CA to the build:

```sh
docker build --secret id=proxy_ca,src="$CODEX_PROXY_CERT" -t growmate-api ./api
```

Runtime HTTPS in such environments also needs the platform's CA mounted and configured for PHP/cURL. This is environment-specific; ordinary Docker hosts use their normal certificate roots.

## Verify

```sh
docker compose exec api php artisan test
cd mobile
npm run typecheck
npm run export:web
```

Without Docker, run `php artisan test` in `api`. The tests use an in-memory SQLite database. Dependency lockfiles are included for PHP and JavaScript.

## Current limits

- This is an MVP for local development. The Docker image uses the PHP development server; production hosting, TLS, account recovery, email verification, account deletion, and operational monitoring are not implemented.
- The JavaScript dependency audit reports unresolved transitive advisories, including high-severity findings. See the verification notes for details; dependency review remains a production-release gate.
- Care supports seven starter plants and recurring moisture checks. Other care categories and configurable intervals are planned. Plant/space editing and deletion are not yet in the client.
- Weather uses three-day forecasts, not long-term climate modelling. Forecast refresh happens on care-related requests, not continuously in the background.
- Phone notifications are local, require permission, and are refreshed when the garden loads or care changes. Up to 60 future checks are scheduled; the app must be reopened to extend the schedule. No server push or web notifications yet. Native delivery still needs testing on physical devices.
- Plot drawing uses bundled Leaflet and requires network access to OpenStreetMap tiles. Outlines are approximate; there is no area calculation or self-intersection check. Native map behavior still needs device testing.
- Native credentials use SecureStore; web credentials stay in memory and require sign-in after a reload. Tokens expire after 30 days. There is no offline synchronization yet.
- Open-Meteo supplies weather. Review provider licensing/limits for commercial deployment and replace the public OpenStreetMap tile source with a production-appropriate provider as usage grows.

See [verification notes](docs/VERIFICATION.md) for what was checked in this workspace.
