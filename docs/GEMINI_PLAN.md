# Plan: Gemini for AI, photo analysis and streaming

Status: built and checked on 2026-10-20 (see "What was built" at the end). Written the same day.

## Goals

1. Replace the local LM Studio model with Google's cheapest Gemini model.
2. Analyse plant photos (image input).
3. Stream AI responses to the app as they are generated.

Non-goals: Firebase AI Logic client SDK (the key would live in the app). The API key stays server-side.

## What the research says (and what it does not)

Confirmed from Google's docs (checked 2026-10-20):

| Fact | Detail |
| --- | --- |
| Cheapest model with image input | `gemini-2.5-flash-lite`: $0.10 / 1M input, $0.40 / 1M output (thinking bills as output) |
| Next cheapest | `gemini-3.1-flash-lite` $0.25 / $1.50; `gemini-3.5-flash-lite` $0.30 / $2.50 |
| OpenAI-compatible endpoint | `https://generativelanguage.googleapis.com/v1beta/openai/`, beta |
| Streaming | `"stream": true`, optional `stream_options: {include_usage: true}` |
| Image input | `image_url` content part with `data:image/jpeg;base64,...` |
| Image formats | PNG, JPEG, WEBP, HEIC, HEIF |
| Inline limit | 20 MB per whole request |
| Image cost | 258 tokens if both sides ≤ 384 px, else 258 per 768x768 tile. A 1024 px photo is about 4 tiles, roughly 1,000 tokens, about $0.0001 at the cheapest price |
| Thinking | `reasoning_effort: "none"` disables it on 2.5 models; cannot be disabled on 2.5 Pro or 3.x models |
| Data use | Free tier content may be used to improve Google products; paid tier generally not |

NOT confirmed, so the first phase is a spike:

- Whether `response_format: json_schema` works on the OpenAI-compatible endpoint (docs only show SDK `parse` helpers), and whether it works together with `stream: true` and with image parts.
- Whether `max_tokens` is honoured there.
- Deprecation date of `gemini-2.5-flash-lite`. Older generations get retired, so check Google's deprecations page and keep the model an env setting.
- Rate limits and exact paid-tier terms for EEA/UK users.

Note: Google's docs list 2.5 Flash-Lite as the cheapest, but it is an older generation. If it has a retirement date within the next year, the fallback is `gemini-3.1-flash-lite` (2.5x the input price, 3.75x the output; still about $0.02 per user per month at our usage).

## Cost expectation

At about 20 calls per user per month (1,500 tokens in, 400 out): about $0.006 per user per month on 2.5 Flash-Lite. A photo analysis adds about 1,000 image tokens, so 10 photos per month is under $0.001. Cost is negligible; the real risk is abuse, hence the allowance in phase 4.

## Phase 0: Spike (about half a day, needs an API key from the user)

A throwaway script (not committed) against the real API to settle the unknowns:

1. Plain chat, `reasoning_effort: "none"`, `max_tokens`.
2. `response_format` json_schema in the shape `LocalAi` already sends (strict). If rejected, fall back to native `generateContent` with `responseSchema`, or JSON-in-prompt plus our existing strict validation.
3. `stream: true` text, then `stream: true` with json_schema, then with an image.
4. Image: a 1024 px JPEG, a HEIC, and an oversize one; record token usage.
5. Record latency to first token.

Exit criteria: a short table in this file of what works, which decides the shape of phases 1 and 2. The only decision this can change is whether we stay on the OpenAI-compatible endpoint or call Gemini's native API for some features.

## Spike results (2026-10-20, real paid-tier key)

- `gemini-2.5-flash-lite` returns 404: "no longer available to new users", Google points to `gemini-3.5-flash-lite`. The cheapest usable model is therefore **`gemini-3.1-flash-lite`** ($0.25 / $1.50 per 1M). The cost estimate becomes about $0.02 per user per month; still negligible.
- On `gemini-3.1-flash-lite` through the OpenAI-compatible endpoint, all of these work: plain chat, `max_tokens`, strict `response_format` json_schema (valid JSON in the expected shape), `stream: true` with `stream_options.include_usage`, image input as a base64 PNG data URL, and streaming combined with an image and with json_schema. Streaming with json_schema and image together also works (that stream returned no usage block).
- Latency: about 1 s total for short answers; first streamed token about 0.8-1.1 s. Streaming gains are small for short replies and matter mostly for the helper's longer answers.
- Image cost: about 1,100 prompt tokens for a 300 px and for a 1024 px image alike (about $0.0003 per photo). Resizing mainly saves upload size, not tokens.
- Thinking: `reasoning_effort: "minimal"` is accepted and answers were fast. `"none"` was accepted but did not visibly change usage. `"low"` can spend the whole `max_tokens` budget on thinking and return empty text, so keep `max_tokens` generous (at least 1,024) and default to `minimal`.
- Responses include an `extra_content.google.thought_signature`; ignore it for single-turn calls.
- Not tested: real plant photos, HEIC, rate limits under load, and `gemini-3.5-flash-lite`. Model retirement is real (2.5 Flash-Lite already closed to new users), so keep the model an env value.

Consequence for the plan: stay on the OpenAI-compatible endpoint (no need for the native API fallback), and use `AI_MODEL=gemini-3.1-flash-lite`, `AI_REASONING=minimal`.

## Phase 1: Provider-agnostic AI client

- Rename `LocalAi` to `AiClient` (keep a thin alias until callers move). Same config keys (`AI_BASE_URL`, `AI_MODEL`, `AI_API_KEY`); defaults point at Gemini, local LM Studio still works by setting the old values.
- Add `reasoning_effort` config (`AI_REASONING`, default `minimal`) so thinking tokens do not bill.
- Methods: `complete()` (unchanged contract, returns string or null), `stream()` (generator of text deltas), both accept messages that may include image parts.
- Keep the rule: every feature validates output and falls back to rule text. A failed or timed-out Gemini call must never break the page.
- Timeouts: hosted is much faster than local; cut the 90 s ceiling to about 30 s and the client's 100 s to about 40 s.
- Tests: extend the existing `Http::fake` + `Http::swap` pattern, including a fake SSE body.

## Phase 2: Streaming

Which features stream:

| Feature | Streams? | Why |
| --- | --- | --- |
| Helper (chat answers) | Yes | Free text, the most visible wait |
| Symptom explanation | Yes | Free text |
| Event advice, digest summary, history lessons | Yes (text) | Short free text, validated at the end |
| Suggestions explanations | No | Strict JSON schema per plant; stream nothing partial, show a skeleton then the result |

Server:

- New streaming endpoints as `text/event-stream` (SSE) using Laravel `response()->stream()`, proxying Gemini's SSE and emitting our own small event format: `delta` (text), `done` (final validated text, plus cache/usage info), `error`.
- Existing JSON endpoints stay, so older clients and the non-streaming fallback keep working. Streaming is opt-in via `Accept: text/event-stream`.
- Auth, rate limits, caching (6 h for event advice) apply before streaming starts. Cached answers return instantly as a single `done` event.
- Dev server note: `php artisan serve` with 4 workers streams fine but each stream holds a worker; keep a concurrency cap per user.
- Disable output buffering and send an `X-Accel-Buffering: no` header so a future reverse proxy does not buffer.
- Final text is validated (length, no leaked instructions) at `done`; if validation fails the client replaces the streamed text with the rule-text fallback.

Client (Expo):

- Web: `fetch` + `ReadableStream` works. Native React Native `fetch` does not expose a body stream reliably, so use `XMLHttpRequest` `onprogress` (works on iOS and Android and on web) behind one helper `streamApi(path, body, onDelta)` in `mobile/src/api.ts`. One code path, parsed with a small SSE line parser covered by the logic tests.
- UI: Helper, symptom explanation, events advice and digest render text as it arrives, with a stop button and the existing fallback on `error`.
- Network errors reuse `NETWORK_ERROR`.

## Phase 3: Photo analysis

Scope for v1: one feature, "Check this plant from a photo", from the plant screen and the symptom helper. It returns what the model sees (leaf colour, spots, pests, wilting), possible causes with confidence wording, and what to try, never a definitive diagnosis.

Client:

- `expo-image-picker` (camera or library). Ask the permission in context, as with notifications.
- Resize to 1024 px longest side and compress to JPEG about 0.7 on device (`expo-image-manipulator`), which also converts HEIC and strips EXIF including GPS.
- Send as multipart upload.

Server:

- `POST /plants/{id}/photo-check`: auth, ownership check, validate mime (jpeg/png/webp), max 5 MB after resize, rate limit 5/min.
- Do not store the photo by default; hold it in memory, send inline base64 to Gemini, discard. Storing photos for a journal is a separate, later decision (needs private disk storage, deletion with account and the 30-day Undo, backup size).
- Prompt includes plant species, age, lifecycle stage, recent care and the user's note. Response streams as text; a structured summary (likely issue, severity low/medium/high, next step) validated with our schema rules.
- Reuse `SymptomChecker` rules: if the model is down, fall back to the symptom picker flow with a message.
- Safety wording: no medical or pesticide dosage claims; link to the symptom checker; state it is a guess from a photo.

Privacy:

- Update the privacy copy: photos, notes and plant context are sent to Google. Use the paid tier (no product-improvement use). Show a one-time consent before the first photo upload.

## Phase 4: Cost and abuse controls

- Per-user monthly AI allowance (default 200 calls, photos count 3), stored in a counter table, reset monthly; over the limit returns rule-based text, not an error.
- Keep existing per-minute rate limits.
- Setting to turn off the per-plant suggestion explanations (the costly one).
- Log token usage per call (from `usage`) to a table for a monthly cost view.
- Cap output tokens (1,024 for chat, 512 for summaries) instead of the current 4,096.
- Google Cloud budget alert at a low threshold, set by the user.

## Phase 5: Config, docs, rollout

- `.env.example`: `AI_BASE_URL=https://generativelanguage.googleapis.com/v1beta/openai`, `AI_MODEL=gemini-3.1-flash-lite`, `AI_API_KEY=` (never in the app, never committed), `AI_REASONING=minimal`.
- Docker: pass the variables through compose; replace the `host.docker.internal` default.
- Update README, OPERATIONS (key rotation, budget, outage behaviour), ROADMAP (mark the hosted AI item done, rewrite the photo item).
- Rollout: enable on a local build, then a real device, then widen. Keep LM Studio as a documented offline mode.
- Run the whole suite on SQLite and PostgreSQL, typecheck, logic tests and exports; add live checks for streaming and photo upload with a fake provider.

## Order and size

| Phase | Size | Needs from you |
| --- | --- | --- |
| 0 Spike | S | Gemini API key (paid tier, billing enabled) |
| 1 AiClient | S | none |
| 2 Streaming | M | real-device test |
| 3 Photo analysis | M | real-device test, privacy wording approval |
| 4 Cost controls | S | allowance numbers |
| 5 Docs and rollout | S | none |

## Risks

- Beta OpenAI-compatible layer may lack some features (json_schema with streaming or images). Mitigation: the spike, with native `generateContent` as the fallback.
- Model retirement. Mitigation: model is an env value; check the deprecations page when starting.
- React Native streaming differences. Mitigation: XHR-based helper, tested on device.
- Photo content leaves the device. Mitigation: consent, EXIF stripping, no storage, paid tier.
- Hallucinated plant advice. Mitigation: confidence wording, validation, rule-text fallback, no dosages.

## Decisions for you

1. Create a Gemini API key on a paid (billing-enabled) project, so I can run the spike. Share it via `.env` only, not in chat.
2. Photos: analyse-and-discard (recommended for v1) or also keep them in a journal?
3. Monthly allowance per user: 200 calls OK?

## What was built

All phases are implemented. Differences from the plan above:

- **Streaming scope.** The helper, the symptom summary and the photo check stream. The symptom summary was switched from a one-field JSON answer to plain text so it could stream. Event advice, the weekly digest summary, history lessons and planting suggestions stay as one validated JSON answer: they return several items or strict fields, and half a JSON document cannot be shown or validated. They show a loading state instead.
- **Photo upload.** Multipart upload; accepted types JPEG, PNG, WEBP, HEIC (6 MB max). Photos are never written to disk.
- **Client resize.** `expo-image-manipulator` shrinks to 1,024 px and re-encodes as JPEG at 70% (this also removes location data).
- **Allowance.** Counted from an `ai_usage` table (one row per billed call, with token counts) by the token middleware setting the person on the shared `AiClient`; scheduler work is not counted. The usage line and the suggestions switch live in Account.
- **Markdown.** Gemini answers in markdown by default; the prompts ask for plain text and the app also strips markers for display.
- **Model.** `gemini-3.1-flash-lite`, `AI_REASONING=minimal`, 1,024 output tokens (double for structured answers), 40 s ceiling.

## Later: photo identification and AI ideas

Plants from photos and climate-aware extra suggestions build on this client; see the README section "AI helper, photo check and streaming".
