# Growmate product plan

Growmate helps home growers and hobbyists keep plants healthy in pots and small plots. The first release should make three decisions easy: what to check today, how the growing environment affects that check, and what observation to make when a plant looks unhappy.

## First-release decisions

- Audience: home growers and hobbyists, confirmed during planning.
- Clients: Expo / React Native for iOS, Android, and a shared web companion.
- API: Laravel 12, PHP 8.4, containerized with Docker Compose.
- Storage: SQLite in a durable Docker volume for this single-instance MVP; PostgreSQL before collaborative or larger deployments.
- Region: not selected yet. Ask for coordinates and timezone rather than assuming a country. A small starter catalogue is editable in server configuration.
- Location consent: foreground lookup only, with manual coordinate entry available.
- Reminders: prompts to check plants. Watering remains conditional on soil and plant observations.

## Implemented first slice

1. Create an account and sign in, using expiring, hashed bearer tokens.
2. Create a pot with capacity, drainage, light exposure, indoor/outdoor status, coordinates, and timezone.
3. Create a plot by tapping at least three map points. Store the outline with the space.
4. Add basil, tomato, rosemary, lettuce, strawberry, monstera, or aloe, with a planting date and notes.
5. Generate a first moisture check from the plant baseline; small pots and forecast heat shorten the check interval. Forecast frost, rainfall, shade, and poor drainage produce guidance. Indoor spaces skip outdoor weather.
6. See pending care in chronological order. Completing a check records it and generates one next check; repeated completion requests do not create duplicate checks.
7. Request contextual AI advice. With no provider key or a failed provider request, show explicitly labelled baseline rules.
8. Opt into local notifications on a phone; web users use the checklist.

## Core flows

```mermaid
flowchart LR
    Account[Create account] --> Space[Add pot or draw plot]
    Space --> Plant[Choose plant and planting date]
    Plant --> Care[Calculate next soil check]
    Weather[Local forecast] --> Care
    Care --> Reminder[Checklist and phone reminder]
    Reminder --> Observe[Grower checks conditions]
    Observe --> Complete[Mark check complete]
    Complete --> Care
    Plant --> Helper[Ask contextual helper]
    Weather --> Helper
```

## Care and climate design

Weather and climate are separate inputs. This implementation uses a three-day Open-Meteo forecast and simple, explainable care rules. It does **not** determine climate zones, use historical climate normals, or calculate crop water demand. Baselines are starting check intervals, not horticulturally validated irrigation prescriptions.

Next add climate normals, hemisphere-aware seasonality, hardiness and heat zones where applicable, typical frost dates, soil/substrate, growth stage, pot material, mulch, shelter, and observed moisture. Keep an explanation with every suggested schedule. Allow a user to override intervals and choose a local reminder time. Use validated region-specific plant profiles reviewed by a horticultural specialist.

Weather is fetched on plant creation, task completion, and helper/advice requests, with a 30-minute cache. Existing tasks are not continuously recalculated in the background. A later daily scheduler should refresh forecasts, flag heat/frost events, and reconcile future tasks without erasing the care history.

## Next increments

| Increment | Outcome | Acceptance criteria |
| --- | --- | --- |
| Usability and data management | Edit plants/spaces, archive plants, reset passwords, verify email, delete/export account | Edits recalculate care predictably; ownership checks on all mutations |
| Better reminders | Preferred local hour, snooze, manual tasks, fertilizing/repotting/pruning rules | DST and timezone tests; no duplicate notifications; horticultural review |
| Climate and planting calendar | Suitable plants, sowing and transplant windows, frost alerts | Region-specific sources and uncertainty displayed; indoors treated separately |
| Observation journal | Photos, soil observations, growth timeline, care history | Offline capture retries safely; uploads private by default |
| AI observation assistant | Photo-based hypotheses and guided follow-up questions | No unsupported diagnosis; source-backed guidance; labelled confidence |
| Sync and delivery | Offline outbox and server-delivered push via queued jobs | Works across devices; reminders update when app is closed; delivery retries monitored |
| Small-grower workspace | Beds, planting batches, succession, harvests, collaborators | Role permissions; bulk operations; PostGIS plot analysis if needed |

## Architecture for the next release

Keep the Laravel API and Expo client. Replace route closures with controllers and form requests as features grow, use Sanctum for managed device tokens, move to PostgreSQL (PostGIS when geographic queries are needed), and add Redis queues with a scheduler and a push-delivery service. Deploy with a production PHP runtime and HTTPS; the included `artisan serve` container is for development.

Location is stored at space level because a grower can have a home windowsill and a separate allotment. Plant care history belongs to a plant. AI responses are advisory and cannot directly alter schedules. An explicit user action should apply any future AI-generated plan.

## Release gates

Test real iOS and Android builds, notification delivery and permission denial, native map drawing, timezone changes/DST, forecast outages, account recovery, database backups, and concurrent task completion. Review OpenStreetMap tile use and Open-Meteo commercial terms before a public launch. Make catalogue coverage and climate-source coverage explicit during onboarding.

Success measures: first-plant onboarding completion, weekly completed checks, useful-advice feedback, reminder opt-outs, and healthy ongoing use. Avoid rewarding unnecessary watering.
