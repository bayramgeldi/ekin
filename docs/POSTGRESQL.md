# PostgreSQL local setup and migration

The API uses PostgreSQL 17 through the private Compose `postgres` service. Its records persist in `postgres-data`. The existing `garden-data` volume still holds the app key and legacy SQLite file. Keep both volumes. No PostgreSQL port is published to the host.

Override `POSTGRES_DB`, `POSTGRES_USER`, and `POSTGRES_PASSWORD` in a root `.env` before the first PostgreSQL startup. The built-in defaults are for local development. Changing those variables does not change an already initialized database's credentials.

For native PHP development, create a PostgreSQL database and configure `DB_CONNECTION=pgsql`, `DB_HOST`, `DB_PORT=5432`, `DB_DATABASE`, `DB_USERNAME`, and `DB_PASSWORD` in `api/.env`. Install the PDO PostgreSQL extension. SQLite/PDO is retained only for legacy import and isolated fast tests.

## Existing SQLite data

1. Build the API image and start PostgreSQL: `docker compose build api`, then `docker compose up -d --wait postgres`.
2. Stop the old API to freeze writes: `docker compose stop api`.
3. Copy `/data/garden.sqlite` from the stopped API container to a dated local backup. Keep any SQLite WAL sidecar files if present; use a consistent SQLite snapshot before importing.
4. Import with `docker compose run --rm --no-deps api php artisan ekin:import-sqlite /data/garden.sqlite`. The entrypoint creates the PostgreSQL schema first. The destination application tables must be empty.
5. Start the API: `docker compose up -d --wait api`.

The importer copies all application tables in foreign-key order, preserving IDs, hashes, tokens, timestamps, JSON and booleans. Migration bookkeeping is created by Laravel rather than copied. Every record is compared after type normalization; all row changes roll back on failure. ID sequences are reset above existing IDs. The SQLite source is opened query-only and never deleted or changed.

The importer refuses missing files, unknown/incompatible schemas, non-PostgreSQL destinations and nonempty destination tables. Never clear a populated destination to force a rerun. Keep the SQLite backup until the PostgreSQL application has been verified. PostgreSQL backups can be created with `docker compose exec -T postgres pg_dump -U ekin -d ekin --format=custom --file=/tmp/ekin.dump`, followed by copying the dump out of the container; substitute configured database/user names.

## Backend tests only

Do not run UI, browser or device tests automatically. The user performs UI testing.

Fast API tests continue using guarded in-memory SQLite. Run PostgreSQL integration tests with:

```sh
docker compose --profile test up -d --wait postgres-test
docker compose exec -e EKIN_TEST_POSTGRES=1 api php artisan test
docker compose --profile test stop postgres-test
```

The dedicated test server has a fixed `ekin_test` database and credentials, a distinct service hostname, tmpfs storage and no published ports. The test bootstrap overrides inherited DB credentials and URLs, while TestCase rejects any other destination before `RefreshDatabase` runs. Import tests exercise actual PostgreSQL booleans, JSON, full-precision floating-point coordinates, preserved hashes, sequences and overwrite refusal. Production/local application tables are never used for testing.

The optional local AI smoke script still requires explicitly selecting `DB_CONNECTION=sqlite` and `DB_DATABASE=:memory:`; its guard rejects PostgreSQL application storage.
