# Ekin roadmap and to-do list

Living checklist. Longer-term product direction lives in [the product plan](PRODUCT_PLAN.md); what has been checked lives in [verification notes](VERIFICATION.md); running the stack is in [operations](OPERATIONS.md). Size is a rough guess: **S** under a day, **M** a few days, **L** a week or more.

## Done

- [x] Accounts, spaces (pots and map-drawn plots), plants, soil-check tasks with forecast-aware intervals
- [x] AI helper (OpenAI-compatible; Gemini by default, LM Studio still works) with rule-based fallback
- [x] "What can I grow?" suggestions from seasonal climate history, with strict AI explanation validation
- [x] Ekin rebrand, PostgreSQL runtime, SQLite importer
- [x] Firebase Google sign-in and Google Maps plot drawing
- [x] Value-first onboarding wizard with an anonymous suggestions preview
- [x] Upcoming care events per plant (soil checks, maintenance, frost/heat/rain), with optional AI advice
- [x] In-app reminders and phone notifications for every event, with done and snooze
- [x] Preferred reminder hour (DST-safe); next check follows the due date; optional indoor coordinates
- [x] Edit and delete plants and spaces, with Undo for 30 days
- [x] Account page: sign out everywhere, data export, deletion (also removes the Firebase identity), email verification, password reset
- [x] Rebuild-free local development, backup/verify/restore scripts, CI workflow, request-timing logs, operations guide
- [x] API in controllers with declarative routes; app split into screens, a context and small components
- [x] Native-style interface: tab bar, sheets, pull-to-refresh, haptics, skeleton loading, app icon and splash
- [x] **Care that learns:** soil feedback adapts each plant's interval, and "Why this schedule?" explains it
- [x] **Actionable notifications:** Checked, Done and Snooze buttons on phone reminders
- [x] **Server push:** Expo push delivery from a scheduler service for due checks, today's events, a Sunday summary and a monthly planting note, with a local fallback
- [x] **Plant journal** with notes, an automatic timeline of checks and a harvest log
- [x] **Planting calendar:** twelve months of what suits each space
- [x] **Guided problem checker:** ranked possible causes from structured answers, with the AI only rewriting the summary
- [x] **Weekly digest** on the garden screen and as a Sunday notification
- [x] **Household sharing** with invitation codes, member roles and a "who checked" trail
- [x] **Offline snapshot:** the last garden (without locations) is shown when the server cannot be reached
- [x] Companion-planting hints; four dev-server workers so a slow AI call no longer blocks everyone
- [x] **Growth and lifecycle:** per-plant stage, progress, what to do now, next stage and harvest window, corrected by the stages you report; height log with a growth chart
- [x] **Trees and long-lived plants:** 15 fruit trees, vines and shrubs with multi-year lifecycles, an optional age when planted, a hemisphere-aware yearly cycle, month-based yearly tasks, blossom frost alerts and watering that relaxes as trees establish
- [x] **Archive and learn:** archive plants with a reason and note, per-plant history report with lessons, cross-season insights per species, AI lesson rewrite, restore, and replacement plants that inherit the learned watering

## Now: needs a person

- [ ] **Verify on real devices (L).** Nothing in the app UI has been seen or run on a phone. Priorities: the new tab layout and sheets, notification permission and the Checked/Done/Snooze buttons, push registration, the guided checker flow, the calendar, sharing with a second phone, undo, the offline banner, Google sign-in, Maps, the plot map and the share sheet for export.
- [ ] **Check the first CI run (S).** The workflow has never executed on GitHub.
- [x] **Hosted AI (Gemini)**, streamed answers, photo check, a monthly allowance and usage log. Built and checked on the live stack with a real key; see [GEMINI_PLAN.md](GEMINI_PLAN.md). Still yours: set a Google Cloud budget alert, confirm the project is paid-tier, and try the photo picker and camera on a phone.
- [ ] **Move the Firebase service-account file out of the project folder (S).** It is gitignored but sits in the repository root; rotate it if it was ever shared.
- [x] **Add plants from a photo and AI-estimated care** for plants outside the 35-plant catalogue, plus extra AI planting ideas for your area checked against the same climate rules. Not yet: trees, vines and shrubs as AI ideas (only annual-style crops are proposed), a "this estimate was wrong, fix it" editor, and review of the estimates by someone who knows horticulture.
- [x] **AI-drawn plant icons, made on demand** and shared by everyone, with vector icons instead of emoji. Not yet: a way to redraw an icon you dislike, and a review of the drawings for recognisability.
- [x] **AI behind a confirmed account, a free monthly allowance and a paywall.** Done: confirmed email or Google required, free versus Pro allowances, plan on each account, the verify prompt and paywall sheet. Not done: real purchases (a payment provider such as RevenueCat, App Store and Play products, receipt or webhook handling that sets `plan` and `plan_expires_at`, restore purchases, and a development build to test them), pricing, and the legal pages stores require.
- [ ] **Review privacy copy (S).** One page covering what leaves the device: Open-Meteo, Google Maps, Firebase, Expo's push service and the AI endpoint.
- [ ] **Configure email delivery (S).** Reset and verification codes go to the API log until a mail provider is set.
- [ ] **Push credentials for real builds (M).** Expo Go works for development; store builds need Apple and Google push credentials in EAS.
- [ ] **Horticulture review (M).** Maintenance schedules, companion hints and the symptom checker's causes and suggestions are general guidance.

## Next: finish what shipped

- [ ] **More long-lived plants (M).** Ornamental and shade trees, hedges, roses and other perennials (herbaceous perennials such as mint or lavender), nut and timber trees, and edibles such as asparagus and rhubarb that crop for years.
- [ ] **Trees in the planting calendar (M).** Planting windows for trees (bare-root season, container planting) and pollination partners (apples and pears often need a second variety nearby).
- [ ] **Yearly records for trees (S).** A harvest total per year and a comparison of one tree's years, building on the harvest log and the archive.
- [ ] **Climate-aware seasons (M).** Seasons are fixed calendar months. Shift them with local climate history (for example a cold highland versus a mild coast) and let users adjust a phase by logging what they see.

- [ ] **Better lifecycle data (M).** Stage timings are one pattern per type of crop. Add variety-specific timings, sowing method (seed or transplant) and indoor versus outdoor adjustments, and review them with a horticulture specialist.
- [ ] **Charts across seasons (S).** Compare harvests and growth between archived plants of the same species.
- [ ] **Archive housekeeping (S).** Search and filter the archive, and an option to hide old archived plants from insights.

- [ ] **Onboarding follow-ups (S).** Keep wizard answers if the app closes mid-flow; give new Google sign-ins a first-run checklist.
- [ ] **Edit a plot outline properly (S).** Show the saved outline when editing and let users move the space's pin.
- [ ] **AI advice in notifications (S).** Notifications use rule advice; reuse cached AI text when present.
- [ ] **Event notifications for members (S).** Shared plants notify every member; consider per-person mute and quiet hours.
- [ ] **Transfer or archive shared spaces (S).** Today only the owner can delete a space and deleting an owner's account removes it for members.
- [ ] **Client interaction tests (M).** New screens are only typechecked and bundled; write interaction tests to run deliberately.
- [ ] **Cheaper `/events` and digest (S).** Both compute events per plant on every request; cache per user for a few minutes.
- [ ] **Offline changes (M).** The snapshot is read-only; queue completions and journal entries and replay them when back online.

## Next: reliability and operations

- [ ] **Production runtime (M).** Replace `artisan serve` with php-fpm or FrankenPHP behind HTTPS. Four worker processes remove the worst blocking in development but are not a production server.
- [ ] **Queue slow work (M).** Move AI calls and climate fetches to a Redis queue with job status.
- [ ] **Scheduled backups (S).** `scripts/backup-db.sh` exists; run it on a schedule and copy backups off the machine.
- [ ] **Error tracking and metrics (M).** Outside-service calls are logged; add error reporting and dashboards, including push delivery failures.
- [ ] **Web push (M).** Notifications on the web companion.

## Next: product

- [ ] **Configurable care (M).** Per-plant interval overrides, fertilising and repotting rules, manual tasks.
- [ ] **Photo journal (L).** One-off photo checks are built (analysed and discarded). Keeping photos over time needs private storage, deletion with the account and the 30-day Undo, backup size, and a timeline view; compare photos of the same plant across weeks.
- [ ] **Bigger, validated catalogue (L).** More species and varieties, with sources shown.
- [ ] **Regional accuracy (M).** Hardiness zones, typical frost dates, soil temperature for sowing (the logic uses air temperature), Southern Hemisphere checks.
- [ ] **Harvest insights (S).** Charts and totals from the harvest log; "ready to pick" prompts.
- [ ] **Feedback on advice (S).** A simple "was this useful?" on events, suggestions and symptom results.
- [ ] **Dark mode (M).** Every colour is hard-coded; introduce a theme with light and dark palettes.
- [ ] **Localisation (M).** Translate the app and the backend care text, with locale-aware dates and units; Turkish first, reviewed by a native speaker.
- [ ] **Seed inventory and shopping list (M).**

## Later

- [ ] **Offline sync (L).** Full multi-device sync.
- [ ] **Small-grower workspace (L).** Beds, batches, succession planting, roles beyond owner and member, PostGIS plot analysis.
- [ ] **Home-screen widgets (L).** Needs native builds.
- [ ] **Soil-moisture sensor integration (L).** For example through Home Assistant.
- [ ] **Map provider review (S).** Confirm Google Maps and Open-Meteo terms and quotas before a public launch.

## Engineering health

- [ ] **Form requests and API resources (M).** Controllers hold validation inline; move to form requests and add resources for stable response shapes.
- [ ] **JavaScript dependency advisories (M).** 22 findings (15 high) were reported through Expo and Metro; reassess before any public release.
- [ ] **Keep docs in step (S).** Reconcile Expo SDK version mentions across the README and verification notes.

## Release gates

Before a public launch: real iOS and Android builds; notification delivery, denial and push; native maps; timezone and DST changes; forecast and AI outages; account recovery, verification and deletion; database backups and restore; concurrent task completion; sharing and removal of members; Google Maps, Open-Meteo, Expo and AI-provider terms; and an explicit statement of catalogue and climate coverage. See "Release gates" in the product plan.
