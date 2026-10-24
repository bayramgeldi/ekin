# What Ekin does with your data (draft for review)

This is a plain-language draft of what the app and its server do with personal data, written from how the code works today. It is not legal advice and has not been reviewed by a lawyer; the roadmap lists a privacy review before any public launch.

## What the server stores

| Data | Why | Removed when |
| --- | --- | --- |
| Name, email address, password hash (or a Google identity id) | Your account | You delete your account |
| Spaces: name, kind, light, drainage, size, timezone, and coordinates if you enter them | Care plans and weather | You delete the space (30-day Undo) or your account |
| Plants, soil checks, events you marked done or snoozed, journal entries and harvests, archive history | The app's core features | You delete the plant (30-day Undo) or your account |
| AI-estimated care details for plants outside the built-in list | Care schedule and the "AI-estimated" card | Your account is deleted |
| Phone push tokens | Sending reminders | You sign out, turn push off, or delete your account |
| AI use log: feature, how many uses, token counts, time (no questions, no answers, no photos) | Monthly allowance and cost control | Your account is deleted |
| Shared plant pictures drawn by AI, keyed by plant name | Showing a plant's picture | Kept (they contain no personal data; the key is a plant name such as "peace lily") |
| Server logs: which outside service was called, path, status, duration | Operations | Rotated by the host |

Photos you send for a photo check or plant identification are held in memory while the request runs and are not written to disk or the database.

## What leaves your phone or the server, and to whom

| Service | What it receives | When |
| --- | --- | --- |
| Open-Meteo | Space coordinates | Forecasts, past-years climate for planting ideas |
| Google Maps | Map tile requests from your device | Drawing a plot |
| Firebase Authentication (Google) | Your Google sign-in; the server verifies the token and deletes the identity when you delete your account | Google sign-in |
| Expo push service | Your push token and the notification text | Sending reminders |
| Google Gemini (AI) | Your question or note, plant and space details, a short climate summary and a rounded location (about 100 km wide, never exact coordinates) for planting ideas, and any photo you choose | Only when you use an AI feature, and only if your account is confirmed |

Account details (name, email) are never sent to the AI. Use a paid-tier Google AI project: free-tier content may be used by Google to improve its products, paid-tier content generally is not.

## Choices you have

- AI is optional. Everything except AI keeps working without it, and a switch in Account turns off the AI tips on planting suggestions.
- You can export your data (Account) and delete your account, which removes your spaces, plants, history, AI-estimated care details, usage log and push tokens, and your Firebase identity.
- Photo features ask for a one-time confirmation before the first photo is sent.

## Open questions for review

- Wording for the store listings and an in-app privacy page, and the legal basis and retention statements your country requires.
- Whether the shared plant pictures need a separate note.
- A data processing agreement or terms with Google for the AI service, and the Firebase data location.
- How long server logs are kept in production.
