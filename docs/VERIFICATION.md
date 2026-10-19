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
