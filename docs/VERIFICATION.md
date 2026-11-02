# Verification

Checked in this workspace on 19 October 2026.

| Check | Result |
| --- | --- |
| Laravel feature suite | Passed: 8 tests, 82 assertions, PHP 8.4 / SQLite in memory |
| Expo SDK 58 TypeScript | Passed: `npm run typecheck` |
| Expo web export | Passed: `npm run export:web` |
| Expo iOS and Android bundle exports | Passed: both platforms compiled to Hermes bundles; no device build or install performed |
| Expo dependency alignment | CLI reported dependencies up to date using SDK-bundled metadata in offline mode |
| Docker Compose configuration | Passed: `docker compose config --quiet` |
| Docker image build / startup | Not verified: workspace sandbox blocked access to the Docker socket |
| Real browser workflow | Passed against the running Laravel API and exported Expo web app |
| Native phone behavior | Not verified on physical iOS/Android devices |
| PHP dependency audit | Composer reported no security vulnerability advisories |
| JavaScript dependency audit | Reports 22 findings across the graph: 15 high, 7 moderate; see below |

The browser workflow creates a new account, creates an indoor pot, adds basil, completes a soil check, checks the baseline helper response, draws and saves a three-point plot, checks a 390-pixel-wide layout for horizontal overflow, and signs out. It reported no browser page errors. See [the reproducible smoke script](browser_smoke.py) and the [desktop](previews/garden-desktop.png) and [phone-width](previews/garden-phone-width.png) previews. The phone-width screenshot is a browser layout check, not a native-app screenshot.

The API suite verifies account isolation for plants, spaces, tasks, and helper requests; hashed tokens and logout; valid plot outlines and species; repeat-safe task completion; heat/cold/rain guidance; indoor weather isolation; malformed/unavailable weather fallback; and independent API/helper rate limits. The browser check caught the original shared rate-limit counter, which is now fixed and covered by a regression test.

## Remaining validation

Test notification permission denial and delivery, native WebView maps, location permission and accuracy, phone-to-server networking, and timezone/DST behavior on actual devices. Forecast outage behavior is tested with HTTP fakes; no live AI provider was configured or tested. Map drawing and outline persistence passed in the web client; map-tile availability in a particular deployment remains dependent on network access and provider policies.

## Dependency audit

Updating from the initial Expo SDK 54 selection to SDK 58 reduced the reported JavaScript graph findings from 36 to 22. `npm audit` identifies three underlying advisory families propagated through the Expo/Metro/native build dependencies:

- `braces <=3.0.3`: nested-pattern denial of service, GHSA-vfj7-8cjw-p6xm.
- `node-forge <=1.4.0`: RSA signature validation, GHSA-86w9-cpqp-85rv.
- `uuid <11.1.1`: buffer bounds validation, GHSA-w5hq-g745-h8pq.

The registry's current `braces` and `node-forge` releases were 3.0.3 and 1.4.0 at the time of the check. The automated suggested fixes included incompatible Expo/React Native downgrades; those were not applied. Keep the development servers private, track upstream fixes, review exposure, and resolve or explicitly assess these advisories before a production release. No clean JavaScript security audit is claimed.

## Ekin and local LM Studio verification

The Ekin rebrand retains SDK 57 and changes native identifiers to com.ekin.app. API regression tests pass (10 tests, 122 assertions), as do TypeScript, Expo dependency validation, and iOS/web bundle exports. A mocked SecureStore check verifies legacy-token migration, current-token precedence, failed-write preservation, and logout cleanup; migration has not been verified on a physical device.

An authenticated helper smoke check returned mode ai from local qwen3.5-9b. Qwen used the original 500-token budget entirely for reasoning, so requests now allow 4096 tokens while preserving the 90-second inference deadline. Only final message content is displayed. Re-run the live check with: `docker compose exec -T -e DB_DATABASE=:memory: -e CACHE_STORE=array -e SESSION_DRIVER=array api php tests/local-ai-smoke.php`. The smoke check refuses any database other than :memory:.

During validation, Docker environment values overrode the original PHPUnit configuration and the first test run reset the local application database. No recoverable records or backup were found. The current file was preserved as api/database/recovery-snapshot.sqlite (ignored by Git). The test bootstrap now overrides both environment stores, and TestCase refuses non-isolated database/cache settings before migrations.

## Plant suggestions verification

The guarded in-memory API suite passes 19 tests (191 assertions), including seasonal and hemisphere logic, year boundaries, frost/heat, container constraints, indoor isolation, provisional climate, complete archive validation and caching, forecast overlap, strict AI schema validation, ownership and separate rate limits. The mobile component test passes timezone date, request context, nine-card limit, Show more, selection handoff, stale-result rejection and absence of planting side effects. TypeScript, Expo dependency alignment and iOS/web exports pass.

Live LM Studio produced structured mode ai suggestions with qwen3.5-9b. A synthetic Istanbul lookup retrieved all twelve monthly summaries for 2016–2025. Structured requests use reasoning_effort none and compact prompts because the loaded model context is 4096 tokens.

An explicitly approved disposable browser account and sunny indoor space were created. The browser showed Easy and Moderate results, and choosing a future recommendation prefilled the correct species/space with today's actual-date field. Save remained disabled until confirmation, and editing the date cleared confirmation. No plant was added in that walkthrough. Screenshots are in docs/previews/. Physical-device UI testing remains outstanding.

Before deployment, the SQLite file was backed up to api/database/before-suggestions.sqlite (ignored by Git). The application account/space records remained present after the rebuilt API's isolated tests.

## PostgreSQL cutover

The runtime database is PostgreSQL 17.11, reached through the private postgres Compose service with no published database port. The current SQLite source was frozen by stopping the API and exported consistently using VACUUM INTO, then copied to api/database/before-postgres-migration.sqlite (ignored by Git). The app key remains in garden-data; PostgreSQL records persist separately in postgres-data.

The importer verified every normalized record across all twelve application tables, preserving 2 users, 2 spaces, 2 plants, 3 care tasks and 5 API tokens. It preserves password hashes and timestamps and resets sequence values. A first attempt rolled back on coordinate precision differences; floating-point columns and 17-digit transfer strings now preserve SQLite's actual values. Care instructions were widened to text because PostgreSQL correctly enforced the old 255-character limit. The source snapshot was not modified.

Twenty backend tests pass against a separate tmpfs PostgreSQL test service (203 assertions), including the real import, full coordinate precision, JSON/booleans, token hashes, ID sequences and overwrite refusal. The default fast suite retains isolated SQLite. TestCase rejects the application's database before schema changes. Backend health returned HTTP 200 after cutover.

User instruction from this point forward: do not automatically run UI, browser, component-interaction or device tests. None were run for the PostgreSQL migration.

## Firebase Google login and Maps verification

Checked on 20 October 2026 after rebuilding the API image. The fast in-memory suite passes 25 tests with 1 skipped (the PostgreSQL import test); the guarded PostgreSQL suite against the disposable `postgres-test` service passes 26 tests (237 assertions), including verified-Google-identity, revoked/expired/disabled-token, explicit-linking and account-isolation cases. `npm run typecheck` and `npx expo install --check` pass, and Expo web, iOS and Android exports compile (written to a scratch directory, not `mobile/dist`).

An earlier run failed two Firebase verifier tests only because the running API image predated the test-fixture fix; rebuild with `docker compose build api` before testing after pulling changes. No UI, browser or device tests were run.

Not verified: a real Google sign-in against the configured Firebase project, Google Maps rendering with restricted keys, and native Google Sign-In on iOS/Android development builds.

## Onboarding redesign verification

New users now start in a value-first wizard (`mobile/src/Onboarding.tsx`): setting, light and drainage, location (with an in-context location prompt), a live "what can I grow?" preview, then account creation. The account, growing space and first plant are created together only at the last step; a reminder opt-in is offered afterwards on native builds. Returning users use "I already have an account".

The preview uses a new unauthenticated `POST /plant-suggestions/preview`. It evaluates the submitted space in memory (nothing stored), always plans for today in the supplied timezone, skips the AI step (rules only) and is limited to 8 requests per minute per IP.

Checked on 20 October 2026: the in-memory API suite passes 26 tests with 1 skipped (248 assertions), including a new test for the preview endpoint (no token, rules mode, nothing sent to the AI endpoint, nothing stored, validation, rate limit). `npm run typecheck` passes and Expo web, iOS and Android exports compile. No UI, browser or device tests were run, so the screens themselves, the native location prompt, the plot map inside the wizard and the reminder opt-in are unverified.

Known limits: wizard answers are held in memory only, so closing the app mid-flow restarts it; indoor spaces still need approximate coordinates because the spaces API requires them; users who sign in with Google from the sign-in screen skip onboarding and land on the empty dashboard.

## Upcoming care events and reminders verification

Each plant now has upcoming care events for the next 14 days. Rules decide what happens and when: the open soil check, species maintenance from `api/config/maintenance.php` (thinning, pinching, feeding, supports, harvest windows, computed from the planting date) and forecast events for frost, heat and heavy rain on outdoor plants. The local AI only rewrites each event's advice (strict schema, one entry per event, 300 characters, cached for 6 hours) and cannot add, remove or move events; invalid output falls back to the rule text.

Endpoints: `GET /api/events` (all of a user's plants, rules only), `GET /api/plants/{id}/events` (rules only, instant) and `POST /api/plants/{id}/events/advice` (AI, 6 per minute). In the app, events appear as in-app reminders (a Today's reminders card on the dashboard and a Maintenance and weather list on the care checklist), as a per-plant Upcoming care panel with an Explain with AI button, and as phone notifications at 9 am on the event date. Soil checks keep their existing due-time notifications and are not scheduled twice. Notifications share the existing cap of 60 scheduled reminders and are refreshed when the garden loads or care changes.

Checked on 20 October 2026: the in-memory API suite passes 33 tests with 1 skipped (358 assertions), including new tests for rule events, forecast events, AI validation and caching, fallbacks, ownership, rate limits and the all-plants list. `npm run typecheck` passes and Expo web, iOS and Android exports compile. The new routes answer 401 without a token on the running API. No UI, browser or device tests were run, so notification delivery, permission prompts and the screens are unverified.

Known limits: events have no done state, so maintenance reminders follow their fixed schedule and cannot be marked complete; overdue one-off tasks drop out after 7 days; notification text uses the rule advice, not AI advice; maintenance guidance is general and not specific to a variety or region.

## Roadmap work verification (overnight run)

Work done on branch `overnight/roadmap`, checked on 20 October 2026: preferred reminder hour and DST-safe scheduling, next soil check from the previous due date, event done and snooze, optional indoor coordinates, plant and space editing and deletion, sign out everywhere, data export, account deletion (password or Google, plus Firebase cleanup), code-based password reset, token pruning, a trimmed `/garden`, controllers with declarative routes, request-timing logs for outside services, backup scripts and a CI workflow.

Results: the API suite passes 52 tests with 1 skipped on in-memory SQLite (593 assertions) and all 53 on PostgreSQL (605 assertions), including the legacy-SQLite importer. `npm run typecheck`, `npm run test:reminders` (reminder planning logic) and `npx expo install --check` pass, and Expo web, iOS and Android exports compile.

Live end-to-end checks against the running Docker stack used disposable accounts that deleted themselves. They covered registration, an indoor space without coordinates, a plant with its first check, all-plants events, marking an event done, the reminder hour, editing a plant, data export, refused and accepted account deletion, and the full password reset including reading the code from the API log. Row counts before and after matched exactly (3 users, 4 spaces, 4 plants, 5 tasks, 6 tokens). `scripts/backup-db.sh` and `scripts/verify-backup.sh` were run against the live database: the backup restored into a temporary database with matching row counts, and the restore script's safety guards were checked without running a restore.

Problems found and fixed while verifying: the coordinate migration briefly reset the latitude and longitude columns from double to decimal precision (the live columns were converted back); the legacy-SQLite importer rejected snapshots missing a column with a default; and `POST /spaces` omitted `latitude` for indoor spaces instead of returning null. A throwaway account left behind by a crashed check was removed by hand and the smoke scripts now always clean up.

Not verified: any screen or interaction in the app (no UI, browser or device tests were run), notification delivery, Google sign-in and Maps, the shell scripts on another operating system, the CI workflow on GitHub, and sending real reset emails.

## Native-style interface redesign

The signed-in app now follows mobile conventions instead of a web page layout: a bottom tab bar with icons and a due-count badge (Garden, Care, Grow, Spaces, Account), a large-title header that respects the status bar and notch, forms and plant details in slide-up sheets with Cancel and Save in the header, plants as a tappable list that opens a detail sheet, pull-to-refresh instead of a Refresh button, readable chip labels, touch targets of at least 44 to 48 points, press feedback and light haptics. The plant helper is reached from a plant's detail sheet, and Sign out moved to the Account tab. The signed-out screens and onboarding also respect the status bar. New dependencies, all included in Expo Go: `react-native-safe-area-context`, `@expo/vector-icons` and `expo-haptics`.

Checked: `npm run typecheck`, `npx expo install --check`, the reminder logic test, and Expo web, iOS and Android exports all pass. Not checked: how any screen actually looks or behaves. No UI, browser or device tests were run, so spacing, the sheets on a real phone and the Android appearance are unverified and likely need a pass of adjustments after a look on the device. `npm run test:suggestions` loads the suggestions screen and was not run.

## Adaptive care, journal, sharing, push and more

Checked on 20 October 2026. New in this round: soil feedback that adapts each plant's check interval (with a "Why this schedule?" explanation), a plant journal and harvest log, companion-planting hints, household sharing with invitation codes, undo for deletes (30 days), email verification, a twelve-month planting calendar, a guided symptom checker, a weekly digest, server push notifications with a scheduler service and actionable notification buttons, an offline snapshot, skeleton loading, an app icon and splash, and a restructured app (`App.tsx` went from over 1,000 lines to about 550, with screens in `mobile/src/screens`).

Results:
- **API:** 94 tests pass with 1 skipped on in-memory SQLite (1,262 assertions) and all 95 pass on PostgreSQL (1,274 assertions). New suites cover adaptive care, the journal, sharing (roles, single-use and expiring codes, removal and leaving), soft delete and purge, email verification, the calendar, the symptom checker (including AI fallback), the digest and every kind of push. The legacy-SQLite importer test now builds its source from the original migrations only.
- **App:** `npm run typecheck`, `npx expo install --check` and the logic tests (`npm run test:reminders`, now also covering notification taps and the data attached to reminders) pass, and Expo web, iOS and Android exports compile with the new icon, storage and haptics packages. `docker compose config` validates with the new scheduler service.
- **Live stack:** a backup was taken, the new migrations were applied to the live PostgreSQL database and the scheduler service started. Two disposable accounts then exercised soil feedback, the journal, the symptom checker, the calendar, the digest, sharing (join, complete a check as a member, blocked edit, single-use code, leave), delete and undo, push token registration, and email verification with the code read from the log. They deleted themselves and row counts matched before and after. While a real AI request ran for 3.3 seconds, the health check answered in about 0.04 seconds, confirming the extra server workers.

A stronger test helper was needed along the way: stacked `Http::fake()` stubs are matched first-registered-first, so several older AI fallback tests had only ever exercised their first case. They now reset the fake for each case, and all pass.

Not verified: any screen, sheet or interaction in the app, notification delivery and the Checked/Done/Snooze buttons, push delivery through Expo, the generated icon on a device (it was viewed as an image only), the offline banner, and CI on GitHub. No UI, browser or device tests were run. Push could only be exercised against a faked Expo endpoint; no real push was sent.

Not built, with reasons: dark mode (every colour is hard-coded and needs a theme rewrite), Turkish translation (backend care text also needs translating and a native-speaker review), home-screen widgets and sensor integration (need native builds or hardware), and seed inventory.

## Lifecycle, growth tracking and the plant archive

Checked on 20 October 2026. New: a lifecycle for every plant (stages by type of crop, timed from the crop's harvest window, with progress, what to do now, the next stage and an expected harvest window), stages the user reports re-anchoring the timeline, height measurements with a growth chart, archiving plants (finished, died, removed, other) with their whole history kept, a per-plant history report with rule-based lessons and an optional AI rewrite, cross-season insights per species, "Plant it again", Restore, and replacement plants inheriting the learned watering of the last archived plant of the same kind in the same space. Archived plants are excluded from the garden, events, advice, symptom checks, reminders, push and the digest, and the account export now includes journal entries and archived plants.

Results: the API suite passes 112 tests with 1 skipped on in-memory SQLite (1,605 assertions) and all 113 on PostgreSQL (1,617 assertions). New suites cover every stage boundary for a fruiting crop, the other archetypes, progress and harvest windows, observation re-anchoring and its validation, measurements, archive and restore, exclusion from every feature, report facts and lessons (including the "too little data" cases), AI lesson validation and fallbacks, insights, inheritance and access control with sharing. `npm run typecheck`, `npm run test:reminders` and Expo web, iOS and Android exports pass.

A live check on the running stack (after a backup and applying the migration) used a disposable account: it created a 36 day old tomato, confirmed flowering at 60% progress, re-anchored the timeline by reporting fruiting, logged heights, a harvest and three wet soil checks, archived the plant as died, confirmed it left the garden, events and advice, read the report (lessons named wet soil and a likely overwatering cause, and kept the user's note), received lessons rewritten by the real local AI, saw the insights, created a replacement tomato that inherited the learned watering, restored the archived plant and checked the export. The account was deleted and row counts matched before and after.

Not verified: how any new screen looks or behaves (the growth card, stage timeline, chart, archive panel and history screens were only typechecked and bundled; no UI, browser or device tests were run). Stage timings and lessons are general guidance that has not been reviewed by a horticulture specialist.

## Trees and other long-lived plants

Checked on 20 October 2026. New: 15 fruit trees, vines and shrubs in the catalogue (35 species in total, each grouped as annual, houseplant, tree, shrub or vine), an optional age when planted, multi-year lifecycle stages timed in years, a yearly season for each species that is shifted six months for spaces south of the equator, month-based yearly tasks that stay on the list through their month and are pushed once, blossom-time frost alerts (hardy trees ignore ordinary winter frost), and watering that relaxes for established or dormant trees growing in the ground while small pots keep the baseline. The app's plant form groups species and asks for age when planted for long-lived plants; the plant page shows the age as years and months, a season card with a twelve-month strip, and the expected first-fruit window.

Results: the API suite passes 128 tests with 1 skipped on in-memory SQLite (2,417 assertions) and all 129 on PostgreSQL (2,429 assertions). A new suite covers the configuration (every species' phases cover all twelve months, every task is valid and happens in some month in both hemispheres), age validation and editing, lifecycle stages by age, saplings that were already old when planted, overlapping stage thresholds, observed stages, seasons for both hemispheres and evergreens, care intervals for young, established, dormant, potted and annual plants, yearly tasks (shown as due today, identified by month, done and snoozed, returning next year), task choice by kind of tree, age and hemisphere, blossom frost versus dormant hardy trees, once-a-month push, and archiving a tree. `npm run typecheck`, `npm run test:reminders` (now also covering yearly tasks) and Expo web, iOS and Android exports pass. A live check with a disposable account on the running stack planted a five year old apple tree, confirmed the multi-year stage and season, the water interval for a tree in a small pot, in the ground and in a large container, month-based tasks and marking one done, the Southern Hemisphere shift, planting all 14 other species and the garden payload. It deleted itself and row counts matched. Along the way the live check showed that containers of 40 L or more count as in-ground by design.

Not verified: how the new form groups, season card or twelve-month strip look or behave (only typechecked and bundled; no UI, browser or device tests were run). Seasons and tasks use fixed calendar months and general practice, and have not been reviewed by a horticulture specialist.

## Gemini, streaming and photo check

Checked on 20 October 2026. New: the AI client now talks to Gemini (`gemini-3.1-flash-lite`) by default, with streamed helper, symptom summary and photo-check answers, a monthly allowance with a usage log, a switch for AI planting tips, and a photo-check screen in the app. `gemini-2.5-flash-lite` was tried first and is closed to new users.

Results: the API suite passes 137 tests with 1 skipped on in-memory SQLite (2,504 assertions) and all 138 on PostgreSQL (2,516 assertions). New tests cover the event stream (deltas then done), fallbacks on provider errors, leaked reasoning tags and empty streams, usage and token logging, the allowance (inclusive limit, previous months ignored, no provider call when over it), photo validation and that nothing is stored, and the planting-suggestions switch. A node test covers the event parser at every possible split point. The app typechecks, `expo install --check` is clean, and the web, iOS and Android bundles export.

Live: with a real key on the running stack, a disposable account got streamed helper, symptom and photo-check answers (first text in about 0.8 to 1.4 seconds, 12 pieces for a helper answer), usage counted 5 after three calls (1 + 1 + 3), and the account deleted itself. In the browser, the helper answer visibly grew while the Stop button showed, the photo tab showed its consent notice, and a browser XMLHttpRequest multipart upload of a generated JPEG streamed back progressively.

Not verified: the camera and photo picker on a phone (the browser file chooser could not be driven), HEIC uploads, real plant photos (only generated images were used, so answer quality on real leaves is unknown), rate limits under load, behaviour when Google retires the model, and the Account usage line after a fresh load (it was added during a live reload that did not remount the screen).

## Plants from photos and AI planting ideas

Checked on 20 October 2026. New: identifying a plant from a photo with AI-estimated care profiles for plants outside the catalogue (`plant_profiles`, tied to a closest catalogue species), and `ai_extras` in planting suggestions that are clamped and run through the same climate check as catalogue crops.

Results: the API suite passes 148 tests with 1 skipped on in-memory SQLite (2,597 assertions) and all 149 on PostgreSQL (2,609 assertions). New tests cover identification (catalogue match, outside-catalogue profile, clamping, dropped invalid output, not-a-plant, provider failure, allowance), profile storage and care use (name, watering, tip, history, export, species change drops it, account deletion removes it), input validation, and extras (accepted, climate-rejected, duplicates, out-of-range numbers, links in text, AI down, switch off). The app typechecks, the bundles export for web, iOS and Android.

Live: with the real key, suggestions for an outdoor balcony in Istanbul returned 11 catalogue crops plus AI extras (arugula and fennel; garlic was proposed and dropped by the climate check), and a generated non-plant image was answered "not a plant" through the strict schema. In the browser the AI extras appeared with an "AI-estimated" label and choosing one filled the plant form with its estimated care; an existing AI-estimated plant showed its care card.

Not verified: identifying real plant photos (only generated images were available, so accuracy and the candidate picker in the app were not exercised), the camera and photo picker on a phone, how good the AI-estimated care is for a given species (nobody with horticulture knowledge has reviewed it), and trees, vines or shrubs added from a photo (they map to the nearest catalogue tree and may be a poor fit).

## AI-drawn plant icons

Checked on 20 October 2026. New: plant pictures are drawn by the AI the first time they are needed, sanitised, stored and shared (`plant_icons`), drawn in the app with react-native-svg; vector icons replace every emoji. A spike compared two models on eight plants first; `gemini-3.6-flash` drew clearly recognisable tomato, carrot, strawberry and apple tree, and the cheaper `gemini-3.1-flash-lite` produced rougher shapes, so drawing uses the stronger one.

Results: the API suite passes 159 tests with 1 skipped on in-memory SQLite (2,696 assertions) and all 160 on PostgreSQL (2,708 assertions). New tests cover the sanitiser (a script, event handler, external image, foreign object, links in fills, styles, doctype and entities, nested svg, stray text, foreign namespaces, too many elements are all rejected or dropped; good drawings are rebuilt keeping only allowed parts), drawing on first request and reuse, the icon model and thinking effort used, that drawing is not counted against anyone's allowance, retry after an unusable answer, who may ask for what (only catalogue plants, or your own AI-estimated names), a drawing already in progress returning 202, and failures returning 503. The app typechecks and the web, iOS and Android bundles export.

Live: with a real key and an empty icon table, signing in to the web app with four plants (three catalogue plants and an AI-estimated one) showed vector stand-ins first, and the AI drawings replaced them as they arrived. The first run exposed that the sanitiser rejected harmless extras such as `opacity`, so unneeded attributes are now dropped instead of rejecting the drawing.

Not verified: how the drawings look in the app on a phone and in dark conditions, how recognisable the drawings are for all 35 plants (only some were seen), and what happens if the model draws something unflattering (there is no way yet to redraw one).

## AI behind a confirmed account, free allowance and paywall

Checked on 20 October 2026. New: AI features need a confirmed email or Google sign-in; free accounts get a small monthly allowance and Pro accounts a larger one; refusals are reported to the app (`X-Ai-Block` header, or `ai_block` in streamed answers) which opens a "Confirm your account" prompt or the paywall; a development-only switch grants Pro for testing.

Results: the API suite passes 167 tests with 1 skipped on in-memory SQLite (2,777 assertions) and all 168 on PostgreSQL (2,789 assertions). New tests cover an unconfirmed account (rule text, header, no provider call, nothing counted), confirming by email or Google, the free limit and the header, Pro raising and an ended Pro lowering the limit, the monthly reset, streamed and photo features saying why they fell back, the dev unlock existing only when switched on, plans not being editable by the account owner, and the gate being switchable off for local models. A node test covers the notification logic (only the two reasons announced, repeats within a minute ignored, the Account button always opens the paywall). The app typechecks and the bundles export.

Live: a disposable account was refused AI with a `verify` header, confirmed its email with the code from the API log, then got AI answers and a usage count of 1 of 20; the dev unlock switched it to Pro with a limit of 200. In the browser an unconfirmed account asking for planting ideas got rule-based results and the "Confirm your account" sheet, and the Account screen's "See Ekin Pro" opened the paywall with the usage line.

Not verified: any real purchase (none is built), the sheets on a phone, how the paywall reads once real prices exist, and the Google sign-in path through the gate (covered by a test, not tried on a device).

## Cost guard, estimate corrections, caching and backups

Checked on 20 October 2026. New: an AI kill switch and daily call cap; correcting an AI-estimated plant and redrawing its picture; `/events` and `/digest` kept for two minutes per person under a change fingerprint; backup verification covering the new tables; a privacy draft ([PRIVACY.md](PRIVACY.md)).

Results: the API suite passes 178 tests with 1 skipped on in-memory SQLite (2,859 assertions) and all 179 on PostgreSQL. New tests cover the kill switch and the cap (icon drawing counts, a new day resets, 0 means no cap), estimate corrections (schedule follows, partial updates, validation, owner only, catalogue plants refused), redraw (replaces, failure keeps the old drawing, own estimated names only, daily limit) and the operator command, and the caches (served from cache, any change through the app refreshes at once, per person). A fresh backup was taken from the live database and `verify-backup.sh` restored it with matching counts for all nine tables.

Not verified: the new correction card and redraw button on a phone (typechecked only), the cap under real traffic, and cache behaviour with several app servers (it uses the file cache of one server).

## Linux dry run of CI and line endings

Checked on 24 October 2026. The CI steps were run from a clean clone inside Linux containers (Node 22 for the app, the API image for the server), because the workflow has never run on GitHub and this machine is case-insensitive.

Results: the app steps all passed on Linux (clean install, typecheck, Expo dependency check, the four logic tests, web, iOS and Android exports). The API suite found four tests that passed here only because a Firebase credentials file exists in the local container: they failed in a clean environment with a server error. Tests now bind a fake Firebase client (`tests/TestCase.php`), after which the full suite passed on Linux with SQLite and 178 passed locally. The clean run also showed `.env` read warnings from `artisan test`, so CI now copies `.env.example` first. Line endings: the repository was already stored as LF apart from one file; `.gitattributes` now has `* text=auto` with scripts pinned to LF, and `git add --renormalize` changed only that one file.

Not verified: the PostgreSQL job in CI (it needs the service container and a hosts entry), and the real GitHub run.

## Production image and deployment guide

Checked on 25 October 2026. New: a FrankenPHP production image run as a normal user, a production entrypoint (caches config and routes, optional migrations, preflight), `compose.prod.yaml`, `.env.production.example`, `php artisan ekin:check`, an EAS config pointing at `https://api.myekin.com/api`, a CI job that builds the image, and `docs/DEPLOYMENT.md`. The root route became a controller so routes can be cached, and the development unlock is ignored when `APP_ENV=production`.

Results: the image built and ran locally with PostgreSQL 17 through `compose.prod.yaml`: migrations ran once on the web container and not on the scheduler, the preflight table reported all production checks `ok` except two expected warnings (a non-https URL and the log mailer), `/up` and `/` answered, the scheduler listed its two jobs, both containers ran as a non-root user, and a streamed helper answer through the production server arrived in nine events with the first after 0.8 seconds, with no compression and `X-Accel-Buffering: no`. Plant icon drawing, registration, email confirmation and account deletion worked through it. The suite passes 182 tests with 1 skipped (SQLite), including four new tests of the preflight check.

Not verified: a real Hetzner server or Coolify (the guide's Coolify screens were written from documentation, not tried), Let's Encrypt certificates, streaming through Cloudflare's proxy and Coolify's proxy, real email delivery, restoring a Coolify backup, the CI image job on GitHub, and behaviour under load.

## Admin panel

Checked on 26 October 2026. New: a Filament 5 admin panel (Livewire 4) with a dashboard, resources for users, plants, spaces, AI use, plant pictures and an audit log, required authenticator-app sign-in, an `is_admin` flag that only a command can set, an account-removal service shared with the app, sessions and cookie settings for production, and `intl`/`zip` added to both images (Filament needs `intl`).

Results: the API suite passes 198 tests with 1 skipped on SQLite (2,987 assertions) and all 199 on PostgreSQL (2,999 assertions). New tests cover who may open the panel (confirmed admins only), the authenticator requirement, the admin flag not being settable through the app, the command (grant, revoke, create with a strong password), user search and filters, granting and ending Pro, confirming an email, deleting an account (reason required, removes everything, hidden for admins and yourself), that notes, Google ids, coordinates and passwords never appear, AI use, plant pictures (shown as images, never inlined; redraw and delete), the audit log and every dashboard widget. In the browser on the development stack an admin signed in with email, password and a six-digit code and saw the dashboard (people, AI cost guard, charts), and the plant pictures list showed the drawings. The production image served the panel with its assets after `route:cache`, and with `ADMIN_DOMAIN` set the panel answered only on that host (404 on the API host).

Not verified: the panel behind real HTTPS, Coolify and Cloudflare (with or without Cloudflare Access), setting up the authenticator by scanning the QR code (the browser check used a secret set directly in the database), the Grant Pro, delete and redraw buttons clicked in a browser (covered by tests that call them), and how the panel looks on a phone.

## SQLite clean-up

Checked on 26 October 2026. Removed the one-time SQLite importer (`ekin:import-sqlite`) and its test, the migration sections of the README and `docs/POSTGRESQL.md`, and SQLite as the default for queue and batch settings (now PostgreSQL). `ekin:check` now warns when production is not on PostgreSQL. SQLite stays for the fast in-memory test run only; CI and every local check also run the whole suite on PostgreSQL.

Results: 199 tests pass on SQLite (2,989 assertions) and all 199 on PostgreSQL (the importer's test was the one skipped on SQLite, so nothing is skipped now). The production image builds. Not changed: the legacy SQLite backup files in `api/database/` (ignored by git, kept on this machine in case you want them), and the `pdo_sqlite` driver in the production image, which the FrankenPHP base image already bundles and cannot be removed without rebuilding PHP.

## Email troubleshooting

Checked on 26 October 2026. New: `php artisan ekin:mail-test` (shows the mail settings with the key masked, sends one email, prints the provider's error and a hint), a `mail.failed` log line with the provider's message when a confirmation or reset email fails to send, and a plain 503 for a failed confirmation email instead of a bare server error. Seven tests cover these (the failure is logged without the code or the address, the reset answer is identical for known and unknown emails, the command explains the log mailer, a missing key, a provider error with a hint and a success). Not verified against the real Resend service, since that needs your key.

## Subscriptions (RevenueCat)

Checked on 2 November 2026. New: a RevenueCat integration for Ekin Pro. App: `react-native-purchases`, a purchase wrapper that identifies the person to RevenueCat with their Ekin id, the Ekin Pro screen (store prices, trial and savings text, required renewal wording, Terms of Use and Privacy links, Restore purchases, Manage subscription), shown when the monthly allowance runs out and from Account; account deletion warns that it does not cancel a subscription. Server: `POST /api/billing/sync` (asks RevenueCat's API what the person is entitled to), a protected `POST /api/webhooks/revenuecat` that is only a nudge, `store_pro_until` kept apart from the admin-granted `plan`, a `billing_events` log, RevenueCat record removal on account deletion, preflight checks, admin panel labels (`pro (store)` / `pro (granted)`) and a store count on the dashboard, privacy and support pages updated. Dependencies were also brought to the current SDK 58 patch versions so CI's `expo install --check` passes.

Results: the API suite passes 249 tests on SQLite (3,361 assertions) and all 248 earlier ones on PostgreSQL before the last admin test was added. New tests cover a purchase confirmed with RevenueCat and its Authorization header and URL, expired, missing, 404 and other-named entitlements, lifetime entitlements, RevenueCat being down (nothing changes, 502, recovery message), purchases switched off (503), rate limits, store and granted Pro kept apart, the webhook secret and what happens without one, a webhook body claiming 50 years being ignored, duplicate deliveries, anonymous and unknown ids, transfers and aliases, a failed lookup answering 500 so RevenueCat redelivers, malformed bodies, id round-trips, account deletion removing the RevenueCat record without blocking on it, and the admin panel labels and filters. A node test covers plan order, savings, trial wording and the required text. The app typechecks, `expo-doctor` passes 20 of 20, and the web, iOS and Android bundles export. An event for an account that no longer exists used to fail on a foreign key; the test found it and it is fixed.

Not verified: any real purchase. No RevenueCat project, App Store Connect products or sandbox tester exist yet, so the purchase sheet, the store prices, Restore purchases, the webhook against RevenueCat itself and the screen on a phone have not been seen. The RevenueCat REST response shape was written from its documentation (`subscriber.entitlements.<id>.expires_date` and `product_identifier`), not from a live response: the first sandbox purchase is the real check. Google Play is not set up.
