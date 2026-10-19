# Plant suggestions

`POST /api/plant-suggestions` requires an authenticated user, their saved `space_id`, and a `planting_date` in YYYY-MM-DD format. Dates are validated from today through one year ahead in the space's timezone. Suggestions have a separate five-per-minute token limit. Requests do not create plants, plans or tasks.

The response includes space context, climate and forecast provenance/status, warnings, excluded crops with reasons, explanation mode, and ordered suggestions. Existing catalogue fields are retained; 18 edible profiles supplement the two ornamental profiles. Difficulty is a curated baseline, independent of suitability. Results are sorted by difficulty, suitability and label. Local AI only supplies advice keyed to existing species IDs; rankings and warnings remain server-controlled.

## Profile evidence and assumptions

- [Oregon State University: An educator's guide to vegetable gardening](https://extension.oregonstate.edu/catalog/em-9032-educators-guide-vegetable-gardening) informs growing methods, maturity ranges, warm/cool-season distinctions and light requirements.
- [University of Maryland: Growing vegetables in containers](https://extension.umd.edu/resource/growing-vegetables-containers-and-salad-tables) informs container capacity, compact varieties, drainage and herb care.
- [University of Minnesota: Growing herbs](https://extension.umn.edu/garden-and-home/yard-and-garden/gardening-in-minnesota/growing-herbs) provides additional herb guidance.
- [University of Minnesota: Day-neutral strawberries](https://extension.umn.edu/agriculture/specialty-crops/commercial-fruit-production/strawberry-farming/day-neutral-strawberries) informs the day-neutral strawberry profile.

Individual profiles retain source URLs. Difficulty labels and air-temperature screening thresholds are application heuristics, not quoted agronomic standards. Volume minima are conservative planning allowances for compact varieties; container depth, width and plant density still need checking. Harvest ranges vary with cultivar and start method; rosemary and strawberry assume established nursery starts and do not guarantee a first-year harvest. Care intervals prompt moisture checks rather than automatic watering.

The app assumes ordinary indoor temperatures and the stated light level. It does not infer heating, grow lights, soil temperature, soil type or plot capacity. It does not calculate how many plants fit in a polygon.

## Seasonal evidence

[Open-Meteo historical weather](https://open-meteo.com/en/docs/historical-weather-api) supplies ERA5 daily low/high air temperatures and precipitation for ten complete calendar years preceding the current year in the space's timezone. The complete daily sequence must validate before caching monthly aggregates for 30 days. Cache keys include rounded coordinates, timezone, reference years and an algorithm version.

Monthly summaries contain mean air temperature, the tenth percentile of daily lows, the ninetieth percentile of highs, observed frost frequency and mean monthly rain. All calendar months through the upper harvest range are considered, including year boundaries. These ten-year patterns are not predictions or a formal 30-year climate normal.

Mean temperatures more than 5°C outside a profile's band, substantial frost frequency for tender crops, or severe cold exclude the crop. Other departures, uncertain capacity and drainage/light limitations yield conditional matches with explicit cautions. Missing historical data yields provisional space-based matches. Three-day forecast warnings only apply when planting overlaps the forecast; indoor spaces skip outdoor weather entirely.

Archive and applicable forecast requests run concurrently with eight- and six-second limits. The AI call has a 75-second deadline; the client waits up to 100 seconds. Structured suggestions disable model reasoning and use a compact prompt with a 2048-token generation cap to fit commonly loaded 4096-token contexts. Existing helper settings remain unchanged. No cloud fallback is used.

## Verification

Run backend tests and static/build checks only. PostgreSQL integration tests use `docker compose exec -e EKIN_TEST_POSTGRES=1 api php artisan test` with the dedicated postgres-test service. TestCase must enforce either isolated PostgreSQL or in-memory SQLite and array cache before migrations. Do not run UI, browser, component-interaction or device tests automatically; the user performs UI testing.

The isolated live check is `docker compose exec -T -e DB_CONNECTION=sqlite -e DB_DATABASE=:memory: -e CACHE_STORE=array -e SESSION_DRIVER=array api php tests/local-ai-smoke.php --suggestions`. It refuses persistent databases. Back up the application database before deploying changes.
