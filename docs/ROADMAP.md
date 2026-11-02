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

## iOS release status — 31 October 2026

- [x] Apple sign-in implemented; iOS bundle ID and Firebase configuration use `com.myekin.app`.
- [x] Bundle-ID branch merged into `main` and pushed (current checkout tracks `origin/main`).
- [x] iOS Maps key allows Maps SDK for iOS; SDK enabled in Google Cloud.
- [x] App Store Connect app created: Ekin, app ID `6829134930`, SKU `ekin-ios`.
- [x] TestFlight build available; owner is testing it now. Device checks are still pending until results are recorded.
- [x] Admin updated for Apple and legacy Google identities: provider badges, filters and counts; private relay indicators; consistent email-confirmation status; provider-aware deletion guidance; monthly planting preferences; AI drawings clearly distinguished from lookup photos. These source changes still need deployment.
- [ ] Record TestFlight results: email login/recovery, Google, Apple (real and hidden email, returning sign-in, cancellation), maps, photo previews, notification permissions/delivery, export and account deletion.
- [ ] Verify Apple access revocation during account deletion. The iOS client currently ignores revocation errors; admin deletion removes the Firebase identity but does not itself revoke Apple's authorization.
- [ ] Finish App Store Connect description, keywords, screenshots, category, age rating, App Privacy questionnaire, privacy/support URLs and review notes with a working demo login. This checklist is not a verification of their current console state.
- [ ] Verify production email delivery, including Apple private relay recipients, and public privacy/support pages.
- [ ] Complete the existing production release gates below (security/dependency review, backups/restore, service terms and real-device coverage). Subscriptions are built but not switched on until the RevenueCat and App Store Connect setup below is done; until then the Ekin Pro screen only explains the allowance.

## Now: needs a person

- [ ] **Verify on real devices (L).** An iOS TestFlight build is available and testing is underway; record the results before closing this item. Work through [DEVICE_TESTING.md](DEVICE_TESTING.md) and send the failures.
- [ ] **Check the first CI run (S).** It has still never executed on GitHub. The same steps were dry-run on Linux from a clean clone (mobile: install, typecheck, logic tests, three exports; API: install and tests) and that found and fixed tests that only passed on this machine; the PostgreSQL job was not dry-run.
- [x] **Hosted AI (Gemini)**, streamed answers, photo check, a monthly allowance and usage log. Built and checked on the live stack with a real key; see [GEMINI_PLAN.md](GEMINI_PLAN.md). Still yours: set a Google Cloud budget alert, confirm the project is paid-tier, and try the photo picker and camera on a phone.
- [ ] **Move the Firebase service-account file out of the project folder (S).** It is gitignored but sits in the repository root; rotate it if it was ever shared.
- [x] **Add plants from a photo and AI-estimated care** for plants outside the 35-plant catalogue, plus extra AI planting ideas for your area checked against the same climate rules. Not yet: trees, vines and shrubs as AI ideas (only annual-style crops are proposed), a "this estimate was wrong, fix it" editor, and review of the estimates by someone who knows horticulture.
- [x] **AI-drawn plant icons, made on demand** and shared by everyone, with vector icons instead of emoji. Not yet: a way to redraw an icon you dislike, and a review of the drawings for recognisability.
- [x] **AI behind a confirmed account, a free monthly allowance and a paywall.** Done: confirmed email or Google required, free versus Pro allowances, plan on each account, the verify prompt and paywall sheet. Not done: real purchases (a payment provider such as RevenueCat, App Store and Play products, receipt or webhook handling that sets `plan` and `plan_expires_at`, restore purchases, and a development build to test them), pricing, and the legal pages stores require.
- [x] **AI cost guard.** `AI_ENABLED` kill switch and `AI_DAILY_CALL_CAP` (default 3,000 provider calls a day, counting people and icon drawing), reported in `GET /ai/usage` as `service_off`, with a log warning `ai.daily_cap_reached` to alert on.
- [x] **Correct an AI estimate and redraw its picture.** Edit the name, days between soil checks, light and tip of an AI-estimated plant (the schedule is rebuilt); redraw your own estimated plant's picture (5 a day); operators can redraw a catalogue icon with `php artisan plants:redraw tomato`.
- [x] **Backup verification covers the new tables** (`plant_profiles`, `plant_icons`, `ai_usage`).
- [ ] **Review privacy copy (S).** A plain-language draft of what is stored and what leaves the device is in [PRIVACY.md](PRIVACY.md); it needs a legal and product review, store-listing wording and App Privacy answers. Public privacy/support pages and in-app links are implemented.
- [ ] **Configure email delivery (S).** Reset and verification codes go to the API log until a mail provider is set.
- [ ] **Push credentials for real builds (M).** Expo Go works for development; store builds need Apple and Google push credentials in EAS.
- [ ] **Horticulture review (M).** Maintenance schedules, companion hints and the symptom checker's causes and suggestions are general guidance.

## Next: AI, accounts and money

- [ ] **Real subscriptions: built, needs your setup and a TestFlight test (M).** Done in code: RevenueCat purchase flow in the app (plans and prices from the store, free-trial and savings text, required renewal wording, Terms and Privacy links, Restore purchases, Manage subscription), server confirmation through RevenueCat's API, a protected webhook, store Pro kept apart from admin-granted Pro, admin panel labels, RevenueCat record removed on account deletion, privacy and support pages updated. Yours: Paid Apps Agreement and tax details, the subscription products and a review screenshot in App Store Connect, the RevenueCat project (entitlement `pro`, default offering with Monthly and Annual packages, webhook), the two server variables, `EXPO_PUBLIC_REVENUECAT_IOS_KEY` in EAS, a new build, and a sandbox purchase in TestFlight ([DEPLOYMENT.md](DEPLOYMENT.md), [DEVICE_TESTING.md](DEVICE_TESTING.md) section 11). Later: Google Play (an Android key and Play products), web billing, an introductory offer, price tests, and a win-back message.
- [ ] **Measure photo identification on real photos (M).** Collect about 30 real plant photos (common, unusual, bad light) and record how often the name and the estimated care are right. Only generated images have been tried.
- [ ] **Trees, vines and shrubs as AI ideas (M).** AI planting ideas only propose annual-style crops today; perennials need a different climate check (winter hardiness, years to first harvest).
- [ ] **Review of AI-drawn pictures (S).** Look at all 35 and flag unflattering ones for `plants:redraw`; consider a prompt tweak or a second pass that checks the drawing.
- [ ] **Security pass before launch (M).** Per-account as well as per-IP rate limits on every AI and upload route, a review of the upload paths, and a check that account deletion removes everything the new features store.
- [ ] **Notifications that explain themselves (S).** Show the reason ("frost tonight, your potted fig is exposed") using the events data.
- [ ] **App size and speed (S).** Measure startup and bundle size now that SVG, image picker and manipulator are in.
- [ ] **Accessibility (M).** Screen-reader labels (the new icon-only elements need them), text scaling, contrast.
- [x] **Cache the weekly digest too (S).** Same fingerprint approach as `/events` (`GardenFingerprint`).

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
- [x] **Cheaper `/events` (S).** Kept for two minutes per person, keyed by a fingerprint of everything that can change it, so any change shows at once. The digest is not cached yet.
- [ ] **Offline changes (M).** The snapshot is read-only; queue completions and journal entries and replay them when back online.

- [ ] **Google sign-in without credentials should say so (S).** If the Firebase service-account file is missing, Google sign-in and account deletion fail with a server error instead of a clear message.

## Next: reliability and operations

- [x] **Production runtime.** FrankenPHP image (`api/Dockerfile.prod`), production entrypoint, `compose.prod.yaml`, `.env.production.example`, `php artisan ekin:check`, and [DEPLOYMENT.md](DEPLOYMENT.md) for Hetzner with Coolify. Still to do: staging environment, error tracking, uptime monitor, a second server or failover.
- [x] **Admin panel (Filament 5).** Dashboard (people, plans, AI cost guard, charts), users with support actions (grant or end Pro, confirm email, delete account), read-only plants, spaces and AI use, plant pictures with redraw, and an audit log. Admins are made only with `ekin:make-admin`, need a confirmed email and an authenticator app, and the panel can live on its own host. Not yet: a way to turn AI on or off from the panel (it is still an environment setting), an admin view of support requests, charts of revenue (no payments yet), and a staging copy.
- [ ] **Queue slow work (M).** Move AI calls and climate fetches to a Redis queue with job status.
- [ ] **Scheduled backups (S).** Use Coolify's scheduled PostgreSQL backups to S3 (see DEPLOYMENT.md) and test a restore into a throwaway database.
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
