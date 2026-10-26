# PostgreSQL local setup

The API uses PostgreSQL 17 through the private Compose `postgres` service. Its records persist in `postgres-data`. The `garden-data` volume holds the development app key. Do not remove either volume.

Override `POSTGRES_DB`, `POSTGRES_USER`, and `POSTGRES_PASSWORD` in a root `.env` before the first PostgreSQL startup. The built-in defaults are for local development. Changing those variables does not change an already initialized database's credentials.

For native PHP development, create a PostgreSQL database and configure `DB_CONNECTION=pgsql`, `DB_HOST`, `DB_PORT=5432`, `DB_DATABASE`, `DB_USERNAME`, and `DB_PASSWORD` in `api/.env`. Install the PDO PostgreSQL extension. SQLite/PDO is retained only for legacy import and isolated fast tests.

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
