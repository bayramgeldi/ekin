# Ekin roadmap and to-do list

Living checklist. Longer-term product direction lives in [the product plan](PRODUCT_PLAN.md); what has been checked lives in [verification notes](VERIFICATION.md). Size is a rough guess: **S** under a day, **M** a few days, **L** a week or more.

## Done

- [x] Accounts, spaces (pots and map-drawn plots), plants, soil-check tasks with forecast-aware intervals
- [x] Local AI helper (LM Studio / OpenAI-compatible) with rule-based fallback
- [x] "What can I grow?" suggestions from seasonal climate history, with strict AI explanation validation
- [x] Ekin rebrand, PostgreSQL runtime, SQLite importer
- [x] Firebase Google sign-in and Google Maps plot drawing
- [x] Value-first onboarding wizard with an anonymous suggestions preview
- [x] Upcoming care events per plant (soil checks, maintenance, frost/heat/rain), with optional AI advice
- [x] In-app reminders and 9 am phone notifications for every event
- [x] Rebuild-free local development (`compose.override.yaml`)

## Now: close the gaps in what just shipped

- [ ] **Verify on real devices (M).** Notification permission and delivery, native location prompt, plot map inside the wizard, Google sign-in, Maps keys, reminder opt-in. Nothing in the last four features has been run on a phone.
- [ ] **Mark events done or snooze them (M).** Maintenance and weather reminders currently follow a fixed schedule and cannot be completed. Add an `event_completions` record (plant, event, date), a Done/Snooze action, and skip completed events in the list and notifications.
- [ ] **Schedule the next soil check from the due date, not "now" (S).** Completing a check late currently shifts the whole rhythm.
- [ ] **Preferred reminder hour (S).** Reminders are fixed at 9 am; let users choose a time (and quiet days). Needs DST and timezone tests.
- [ ] **Edit and delete plants and spaces in the app (M).** The API can delete spaces; the client cannot. Add plant edit, archive and delete, and recalculate care predictably after edits.
- [ ] **Make indoor coordinates optional (S).** Indoor spaces still require approximate coordinates only to satisfy the API. Make latitude and longitude nullable when `indoors` is true (migration, validation, tests) and drop the step for indoor users.
- [ ] **Onboarding follow-ups (S).** Keep wizard answers if the app closes mid-flow; send new Google sign-ins (from the sign-in screen) through onboarding or a first-run checklist instead of an empty dashboard.
- [ ] **Use AI advice in notifications when it exists (S).** Notification text uses rule advice only; reuse the cached AI text when present.

## Next: reliability and operations

- [ ] **Production runtime (M).** Replace `artisan serve` with php-fpm or FrankenPHP behind HTTPS. The dev server handles one request at a time, so a 60 to 90 second AI call stalls everyone.
- [ ] **Move slow work off the request (M).** Queue AI explanations and climate fetches (Redis queue), return a job status, and let the app poll or receive a push.
- [ ] **Server push notifications (L).** Local notifications are capped at 60 and only refresh when the app opens. Add device tokens, a scheduler and queued delivery, with retry monitoring. See "Sync and delivery" in the product plan.
- [ ] **Cheaper `/events` (S).** It currently builds events for every plant on each garden load. Batch weather per space, cache the result for a few minutes, and avoid blocking the garden load.
- [ ] **Trim `/garden` (S).** It returns every task ever completed. Return open tasks plus a short history, with pagination.
- [ ] **Database backups (S).** Scheduled `pg_dump` with a tested restore. An earlier test run once wiped the local database, so this matters.
- [ ] **CI (S).** Run the API suites (SQLite and PostgreSQL), `npm run typecheck`, `npx expo install --check` and the three exports on every push.
- [ ] **Observability (M).** Structured logs, error tracking, and timing for AI, Open-Meteo and Firebase calls.
- [ ] **Trusted proxy and IP limits (S).** The anonymous preview limit keys on the client IP; configure trusted proxies so it works correctly behind a load balancer.

## Next: accounts and privacy

- [ ] **Password reset, email verification (M).**
- [ ] **Delete and export my account (M).** Remove or export spaces, plants, tasks and tokens.
- [ ] **Token hygiene (S).** Purge expired tokens, add "sign out everywhere", and consider Sanctum for managed device tokens.
- [ ] **Move the Firebase service-account file out of the project folder (S).** It is gitignored, but the key currently sits in the repository root. Store it outside the repo or in a secret manager, and rotate it if it was ever shared.
- [ ] **Privacy copy review (S).** One clear page covering what leaves the device: Open-Meteo, Google Maps, Firebase, and the local AI endpoint.

## Next: product

- [ ] **Configurable care (M).** Per-plant interval overrides, fertilising, repotting and pruning rules, manual tasks. Explain every suggested schedule.
- [ ] **Observation journal (L).** Photos, soil notes, growth timeline, care history. Private by default; safe offline capture.
- [ ] **Bigger, validated catalogue (L).** More species and variety-specific guidance, reviewed by a horticulture specialist, with sources shown. Make coverage limits explicit during onboarding.
- [ ] **Regional accuracy (M).** Hardiness zones, typical frost dates, soil temperature for sowing (current logic uses air temperature), and a check of Southern Hemisphere behaviour.
- [ ] **Harvest tracking (M).** Record harvests and surface "ready to pick" from observations, not just estimated days.
- [ ] **Localisation (M).** Translate the app and care text (Turkish is an obvious first candidate), with locale-aware dates and units.
- [ ] **Feedback on advice (S).** A simple "was this useful?" on events and suggestions, to guide improvements. Avoid rewarding unnecessary watering.

## Later

- [ ] **AI observation assistant (L).** Photo-based hypotheses with labelled confidence and no unsupported diagnosis.
- [ ] **Offline sync (L).** Outbox with safe retries across devices.
- [ ] **Small-grower workspace (L).** Beds, batches, succession planting, collaborators, role permissions, PostGIS plot analysis.
- [ ] **Web push (M).** Notifications on the web companion.
- [ ] **Map provider review (S).** Confirm Google Maps and Open-Meteo terms and quotas before a public launch.

## Engineering health

- [ ] **Controllers and form requests (M).** Replace the route closures in `api/routes/api.php` as the API grows; add API resources for stable response shapes.
- [ ] **Split `mobile/App.tsx` (M).** It is over 1,100 lines. Move pages and forms into screens and components, and share form styles.
- [ ] **Client tests (M).** Unit tests for onboarding, event reminders and notification scheduling logic (`eventReminderTime`, the 60-notification cap, duplicate avoidance). These can be written without automatically running UI tests.
- [ ] **JavaScript dependency advisories (M).** 22 findings (15 high) were reported through Expo and Metro. Track upstream fixes and reassess before any public release.
- [ ] **Keep docs in step (S).** Reconcile Expo SDK version mentions across the README and verification notes, and trim the README's "Current limits" as items land.

## Release gates

Before a public launch: real iOS and Android builds; notification delivery and denial; native maps; timezone and DST changes; forecast and AI outages; account recovery; database backups and restore; concurrent task completion; Google Maps, Open-Meteo and OpenStreetMap terms; and an explicit statement of catalogue and climate coverage. See "Release gates" in the product plan.
