# Ekin roadmap and to-do list

Living checklist. Longer-term product direction lives in [the product plan](PRODUCT_PLAN.md); what has been checked lives in [verification notes](VERIFICATION.md); running the stack is in [operations](OPERATIONS.md). Size is a rough guess: **S** under a day, **M** a few days, **L** a week or more.

## Done

- [x] Accounts, spaces (pots and map-drawn plots), plants, soil-check tasks with forecast-aware intervals
- [x] Local AI helper (LM Studio / OpenAI-compatible) with rule-based fallback
- [x] "What can I grow?" suggestions from seasonal climate history, with strict AI explanation validation
- [x] Ekin rebrand, PostgreSQL runtime, SQLite importer
- [x] Firebase Google sign-in and Google Maps plot drawing
- [x] Value-first onboarding wizard with an anonymous suggestions preview
- [x] Upcoming care events per plant (soil checks, maintenance, frost/heat/rain), with optional AI advice
- [x] In-app reminders and phone notifications for every event
- [x] Rebuild-free local development (`compose.override.yaml`)
- [x] Mark events done or snooze them
- [x] Preferred reminder hour; soil checks scheduled at that local hour in each space's timezone (DST-safe)
- [x] Next soil check follows the previous due date and never lands in the past
- [x] Indoor pots no longer need coordinates
- [x] Edit and delete plants and spaces; care is replanned when species, space or conditions change
- [x] Account page: sign out everywhere, download my data, delete my account (confirmed by password or Google, also removes the Firebase identity)
- [x] Password reset with an emailed six-digit code (expiry, lockout, no account enumeration)
- [x] Expired tokens pruned on login and by `ekin:prune-tokens`; `/garden` returns open and last-30-day tasks only
- [x] Backup, verify and restore scripts; operations guide
- [x] API restructured into controllers with declarative routes
- [x] Logic tests for reminder planning; request-timing logs for outside services (no query strings or bodies)
- [x] CI workflow written (API on SQLite and PostgreSQL, mobile typecheck, exports)

## Now: needs a person

- [ ] **Verify on real devices (M).** Notification permission and delivery, native location prompt, the plot map inside the wizard, Google sign-in, Maps keys, the reminder opt-in, the Account page share sheet, and editing a plot. Nothing built in the last six features has been run on a phone or in a browser.
- [ ] **Check the first CI run (S).** The workflow has never executed on GitHub. Push, watch the run, and fix whatever differs from the local Docker setup.
- [ ] **Move the Firebase service-account file out of the project folder (S).** It is gitignored, but the key sits in the repository root. Store it outside the repo or in a secret manager, and rotate it if it was ever shared.
- [ ] **Review privacy copy (S).** One clear page covering what leaves the device: Open-Meteo, Google Maps, Firebase, and the local AI endpoint. The Account page has a one-line summary only.
- [ ] **Decide reset-email delivery (S).** Reset codes are written to the API log until a mail provider is configured (see operations).

## Next: finish what just shipped

- [ ] **Onboarding follow-ups (S).** Keep wizard answers if the app closes mid-flow; send new Google sign-ins from the sign-in screen through onboarding or a first-run checklist instead of an empty dashboard.
- [ ] **Edit a plot outline properly (S).** Editing a plot shows a blank map; show the saved outline and let users adjust it, and let users move a space's pin on the map.
- [ ] **Undo for deletes (S).** Deleting a plant or space is immediate and permanent after one confirmation. Consider a short undo window or soft delete.
- [ ] **Use AI advice in notifications when it exists (S).** Notification text uses rule advice only; reuse the cached AI text when present.
- [ ] **Email verification (M).** Reset exists; verifying addresses at sign-up does not, so a mistyped email cannot recover its account.
- [ ] **Client tests for the new screens (M).** Onboarding, account and edit flows are only typechecked. Write interaction tests, to be run deliberately.
- [ ] **Cheaper `/events` (S).** It builds events for every plant on each garden load. Cache the result per user for a few minutes, and avoid blocking the garden load on weather.

## Next: reliability and operations

- [ ] **Production runtime (M).** Replace `artisan serve` with php-fpm or FrankenPHP behind HTTPS. The dev server handles one request at a time, so a 60 to 90 second AI call stalls everyone.
- [ ] **Move slow work off the request (M).** Queue AI explanations and climate fetches (Redis queue), return a job status, and let the app poll or receive a push.
- [ ] **Server push notifications (L).** Local notifications are capped at 60 and only refresh when the app opens. Add device tokens, a scheduler and queued delivery, with retry monitoring. See "Sync and delivery" in the product plan.
- [ ] **Run a scheduler in the stack (S).** `ekin:prune-tokens` is scheduled but nothing runs the scheduler in Docker.
- [ ] **Scheduled backups (S).** `scripts/backup-db.sh` exists; run it on a schedule and copy backups off the machine.
- [ ] **Error tracking and metrics (M).** Outside-service calls are logged; add error reporting and dashboards.

## Next: product

- [ ] **Configurable care (M).** Per-plant interval overrides, fertilising, repotting and pruning rules, manual tasks. Explain every suggested schedule.
- [ ] **Observation journal (L).** Photos, soil notes, growth timeline, care history. Private by default; safe offline capture.
- [ ] **Bigger, validated catalogue (L).** More species and variety-specific guidance, reviewed by a horticulture specialist, with sources shown. The maintenance schedule in `api/config/maintenance.php` is general guidance and needs the same review.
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

- [ ] **Split `mobile/App.tsx` (M).** It is now about 1,400 lines. Move pages and forms into screens and components, and share form styles.
- [ ] **Form requests and API resources (M).** Controllers hold validation inline; move to form requests and add resources for stable response shapes.
- [ ] **JavaScript dependency advisories (M).** 22 findings (15 high) were reported through Expo and Metro. Track upstream fixes and reassess before any public release.
- [ ] **Keep docs in step (S).** Reconcile Expo SDK version mentions across the README and verification notes, and trim the README's "Current limits" as items land.

## Release gates

Before a public launch: real iOS and Android builds; notification delivery and denial; native maps; timezone and DST changes; forecast and AI outages; account recovery and deletion; database backups and restore; concurrent task completion; Google Maps, Open-Meteo and OpenStreetMap terms; and an explicit statement of catalogue and climate coverage. See "Release gates" in the product plan.
