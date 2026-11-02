# Ekin

A first working slice of a plant-care app for home growers: pots, map-drawn plots, a plant catalogue, forecast-aware soil-check tasks, an optional AI helper, and phone reminders.

**Stack:** Laravel 12 / PHP 8.4 API in Docker, PostgreSQL persistent storage, Expo SDK 57 / React Native mobile and web client. Start with [the product plan](docs/PRODUCT_PLAN.md) for scope, architecture, climate design, and the next releases, and [the roadmap](docs/ROADMAP.md) for the current to-do list.

## Run with Docker

Requirements: Docker Engine with Compose, Node 22 LTS, npm, and a phone with Expo Go or an iOS/Android development environment.

From this folder:

```sh
docker compose up --build
```

The API runs at `http://localhost:8000/api`; health check: `http://localhost:8000/up`. PostgreSQL starts as a private Docker service; the API waits for database readiness, runs migrations, and generates an app key. PostgreSQL records persist in `postgres-data`; the app key remains in `garden-data`. Do not remove these volumes. PostgreSQL does not expose a host port. Local-only credentials can be overridden with `POSTGRES_DB`, `POSTGRES_USER`, and `POSTGRES_PASSWORD` in a root `.env` file.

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

The AI provides bounded, structured starting advice; deterministic rules retain control of suitability and difficulty. If AI fails, growing-rule advice stays available. Selecting a future suggestion prefills the planting form but does not schedule anything: confirm the actual planting date before saving.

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

## AI helper, photo check and streaming

Ekin uses Google Gemini through its OpenAI-compatible endpoint, by default the cheapest model that accepts images, `gemini-3.1-flash-lite`. The key stays on the server (`AI_API_KEY` in the root `.env`, never in the app). Use a paid-tier Google AI project: free-tier content may be used by Google to improve its products, paid-tier content generally is not.

- **Streaming.** The helper (`POST /api/helper/stream`), the symptom summary (`POST /api/plants/{id}/symptoms/explain/stream`) and the photo check stream their answer as server-sent events: `delta` pieces while it is written, then a final `done` event with the validated result (or the rule-based fallback), or `error`. The app reads them with `streamApi` in `mobile/src/api.ts`. The original JSON endpoints still work. Structured answers (planting suggestions, event advice, digest, history lessons) are validated as a whole, so they are not streamed.
- **Photo check.** `POST /api/plants/{id}/photo-check` takes one JPEG, PNG, WEBP or HEIC photo (up to 6 MB; the app shrinks it to about 1,024 px and re-encodes it, which removes location data) and an optional note. The photo is held in memory, sent to Gemini and discarded; nothing is stored. The answer is worded as a guess from a picture, never a diagnosis.
- **Allowance.** Each person gets `AI_MONTHLY_ALLOWANCE` AI uses a month (default 200; a photo counts as `AI_PHOTO_UNITS`, default 3). Over the limit every feature keeps working with rule text and the provider is not called. `GET /api/ai/usage` reports use; every call is logged in the `ai_usage` table with its token counts. A switch in Account turns off the AI tips on planting suggestions.
- **Add a plant from a photo.** `POST /api/plants/identify` (one photo, optional hint) returns up to three candidates. A plant in the built-in catalogue comes back as that species. Any other plant comes back with an AI-estimated care profile (name, scientific name, days between soil checks, light, a tip), tied to the closest catalogue species (its `template`), so growth stages, seasons and events keep working. Nothing is saved until the person confirms in the plant form, which sends the profile with `POST /api/plants`; it is stored in `plant_profiles` and shown as "AI-estimated care". Changing the species drops the estimate. Every field is validated and clamped (watering 1 to 30 days, short plain-text strings).
- **Better ideas for your place.** `POST /api/plant-suggestions` keeps the rule-scored catalogue crops and adds `ai_extras`: up to four more plants the AI proposes from the space, the date and the monthly climate history. The AI supplies temperature, frost, harvest and pot-size needs; they are clamped and run through the same climate check as catalogue crops, and a plant that fails it is dropped. Each extra is tied to its closest catalogue crop and labelled AI-estimated. Only a rounded location (about 100 km) is sent. The Account switch "Explain planting ideas with AI" turns both AI parts off.
- **Plant pictures, drawn when needed.** Nothing is predrawn. The first time the app shows a plant that has no picture yet, it asks the server (`POST /api/plant-icons` for a catalogue plant, which needs no sign-in so onboarding can use it; `POST /api/plant-icons/custom` for one of your own AI-estimated plants). The server asks `AI_ICON_MODEL` (default `gemini-3.6-flash`, a stronger model, since a drawing is made once and then shared) for a small flat SVG, rebuilds it from an allow-list of drawing elements and attributes (a script, link, image, style or event handler can never get through; unneeded attributes are dropped), and stores it in `plant_icons`. Everyone after that gets the saved drawing from `GET /api/plant-icons`; the app keeps a copy on the phone and draws it with `react-native-svg`. While a drawing is being made, or if the AI cannot make one, a vector icon stands in. Only the 35 catalogue plants and your own plant names can be requested, drawing is not counted against anyone's AI allowance, and a failed request is not retried for five minutes. Emoji are no longer used in the app.
- **Who may use AI, and the paywall.** AI needs a confirmed email address or a Google sign-in (`AI_REQUIRE_VERIFIED`, default on), so each free allowance belongs to a real address. A confirmed free account gets `AI_FREE_MONTHLY_ALLOWANCE` AI uses a month (default 20); a Pro account gets `AI_MONTHLY_ALLOWANCE` (default 200). Each user has a `plan` ("free" or "pro", with an optional end date). When AI is refused the feature falls back to rule text and the API says why in an `X-Ai-Block` header (`verify` or `limit`; streamed answers put `ai_block` in their final event), and the app opens either "Confirm your account" or the Pro paywall. `GET /api/ai/usage` reports plan, use, limits and the block reason. Ekin Pro is bought in the App Store or Google Play through RevenueCat: the app shows the Ekin Pro screen (prices, trial, renewal wording, Terms and Privacy links, Restore purchases) and, after a purchase, calls `POST /api/billing/sync`; the server then asks RevenueCat's API what the person is entitled to and saves `store_pro_until` on the account (it never believes the app or the webhook body). RevenueCat's webhook (`POST /api/webhooks/revenuecat`, shared-secret header) only nudges that same check. Pro an admin grants (`plan`) and Pro bought in the store (`store_pro_until`) are kept apart, so neither can undo the other. Setup, App Store Connect and RevenueCat steps, and the TestFlight test are in [docs/DEPLOYMENT.md](docs/DEPLOYMENT.md). With `ENTITLEMENT_DEV_UNLOCK=true` (development only, ignored in production) the screen also shows a test button.
- **Cost guard and corrections.** `AI_ENABLED=false` switches every AI feature off at once; `AI_DAILY_CALL_CAP` (default 3000) stops all AI for the rest of the day once that many provider calls were made, counting people and icon drawing (the log line `ai.daily_cap_reached` is the thing to alert on; `GET /api/ai/usage` reports `service_off`). A person can correct an AI-estimated plant (`PATCH /api/plants/{id}/profile`: name, days between soil checks, light, tip; the schedule is rebuilt) and redraw its picture (`POST /api/plant-icons/custom/redraw`, a few a day); operators redraw a catalogue icon with `php artisan plants:redraw tomato`. `/api/events` and `/api/digest` are kept for two minutes per person under a fingerprint of everything that can change them.
- **Plant lookup from open data.** `GET /api/plant-lookup?q=tomato` (signed in, 30 a minute) resolves a common or scientific name with GBIF (it must be a plant), then returns the accepted scientific name, family, a Wikipedia summary and one Wikimedia Commons photo, only if its licence is CC or public domain, with author and licence for credit. Results are cached for 30 days (not found: one day; upstream failures, reported as `status: unavailable`, are never cached). Set `LOOKUP_USER_AGENT` with real contact details, as these services ask. The Wikipedia text is CC BY-SA, so show the `sources` credit wherever it appears.
- **Fallbacks.** If the provider is down, slow or returns something invalid, labelled rule-based text is shown instead.

Configure these in the root `.env` beside `compose.yaml` (defaults are in `compose.yaml`):

- `AI_API_KEY`: your Gemini API key.
- `AI_BASE_URL`: default `https://generativelanguage.googleapis.com/v1beta/openai`. For a local model use `http://host.docker.internal:1234/v1` (Docker) or `http://127.0.0.1:1234/v1`.
- `AI_MODEL`: default `gemini-3.1-flash-lite`. Google retires older models, so check its deprecations page now and then.
- `AI_REASONING`: default `minimal` (sent as `reasoning_effort`; thinking tokens bill as output). Set it empty for models that reject the field, such as a local one.
- `AI_MAX_TOKENS` (1024; structured answers get double), `AI_TIMEOUT` (40 seconds), `AI_MONTHLY_ALLOWANCE`, `AI_PHOTO_UNITS`.

Recreate the API container after changing configuration with `docker compose up -d api`. Plant notes, questions, plant and space details, forecast summaries and photos are sent to Google; exact coordinates and account details are excluded.

## Admin panel

A Filament admin panel (`ADMIN_ENABLED=true`, then `php artisan ekin:make-admin you@example.com`) shows people, plans, AI use and cost, plant pictures and an audit log, distinguishes Apple, Google (including legacy accounts) and password-only sign-in, flags Apple private relay addresses, and lets an admin grant or end Pro, confirm an email by hand or delete an account. Apple authorization revocation requires the person’s in-app deletion flow; admin deletion removes the Firebase identity. Admins need a confirmed email and an authenticator app; the panel can live on its own host (`ADMIN_DOMAIN`). It never shows notes, coordinates, passwords or photos. Locally it is at `http://localhost:8000/admin`. Details and hardening are in [docs/DEPLOYMENT.md](docs/DEPLOYMENT.md).

## Deploying

A production image (FrankenPHP, non-root, no dev packages), a production compose file, an environment template and a step-by-step guide for Hetzner with Coolify are in [docs/DEPLOYMENT.md](docs/DEPLOYMENT.md). `php artisan ekin:check` verifies the production settings after every deploy.

## Run API without Docker

Install PHP 8.4, Composer 2, and PHP extensions including PostgreSQL/PDO (and SQLite/PDO for the fast unit tests), mbstring, DOM/XML, tokenizer, ctype, fileinfo, and curl.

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

Fast API tests use in-memory SQLite; the application itself runs only on PostgreSQL. The whole suite is also run against PostgreSQL, which is what CI does. PostgreSQL integration tests run against a separate disposable service:

```sh
docker compose --profile test up -d --wait postgres-test
docker compose exec -e EKIN_TEST_POSTGRES=1 api php artisan test
docker compose --profile test stop postgres-test
```

The test bootstrap overrides all database credentials, and the guard refuses application databases. PostgreSQL test storage uses tmpfs, not the application volume. No UI tests are run. Dependency lockfiles are included for PHP and JavaScript.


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
