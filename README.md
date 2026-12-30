# ERP Read API

Native PHP 8.3+ REST API that lets authenticated front-end applications read ERP data from
Azure SQL / SQL Server without direct database access. This repository currently contains the
**baseline only**: database connectivity, OAuth 2.0 Authorization Code + PKCE, a login form,
pagination, a consistent error format, logging, health check and tests. ERP business endpoints
are intentionally not included.

The authoritative requirements and coding rules are in
[`docs/project_brief.md`](docs/project_brief.md) and [`agents.md`](agents.md).

## Requirements

- PHP 8.3+ with `pdo`, `pdo_sqlsrv`, `openssl` and `json` extensions
- Microsoft ODBC Driver 18 for SQL Server (required by `pdo_sqlsrv`)
- Composer 2
- SQL Server or Azure SQL Database with a dedicated least-privilege login
- Web server with document root set to `public/` (Nginx, Apache, or `php -S` for local use)

If `pdo_sqlsrv` is not installed on a development machine, `composer install` can be run with
`--ignore-platform-req=ext-pdo_sqlsrv` for unit tests and lint only. Database-backed requests and
integration tests still require the extension.

## Setup

1. Install dependencies:

   ```bash
   composer install
   ```

2. Create the local environment file and fill in the values:

   ```bash
   cp .env.example .env
   ```

   Minimum values for a working installation:

   - `APP_ENV` (`local`, `testing`, or `production`) and `APP_DEBUG=false` outside local debugging
   - `DB_HOST`, `DB_PORT`, `DB_NAME`, `DB_USER`, `DB_PASSWORD`
   - `OAUTH_ENCRYPTION_KEY` (at least 32 random characters; a `def00000...` Defuse key is also accepted)
   - `CORS_ALLOWED_ORIGINS` (comma-separated exact origins, no wildcard)
   - `ERP_USERS_*_COLUMN` mappings (see below)

   Generate an encryption key for example with:

   ```bash
   php -r 'echo bin2hex(random_bytes(32)), PHP_EOL;'
   ```

3. Generate the OAuth RSA signing keys (written to `storage/keys/` with `0600` permissions):

   ```bash
   php scripts/generate-keys.php
   ```

   The keys are generated once and must never be committed. `--force` overwrites existing keys,
   which invalidates all previously issued tokens.

4. Review and run the SQL scripts manually. **The application never runs DDL or DML itself.**

   - `database/scripts/001_create_auth_schema.sql` creates the `[Auth]` schema and its tables.
   - `database/scripts/002_grants.sql` grants read/write on `[Auth]` and read-only `SELECT` on
     the confirmed ERP user columns. Replace the placeholders before running it. Never grant
     permissions to the admin account.

5. Register an OAuth client (manually in the `[Auth]` tables; never commit real secrets):

   ```sql
   INSERT INTO [Auth].[clients] ([client_id], [name], [secret_hash], [is_confidential], [is_active])
   VALUES (N'frontend', N'Frontend App', NULL, 0, 1);

   INSERT INTO [Auth].[client_redirect_uris] ([client_id], [redirect_uri])
   VALUES (N'frontend', N'https://app.example.com/callback');
   ```

   Public browser/mobile clients set `is_confidential = 0` and `secret_hash = NULL`. Confidential
   clients set `is_confidential = 1` and store a `password_hash()` output in `secret_hash`
   (for example `php -r 'echo password_hash($argv[1], PASSWORD_DEFAULT), PHP_EOL;' -- 'secret'`).

6. The ERP user column mapping for `[System].[user.management]` is:

   ```dotenv
   ERP_USERS_ID_COLUMN=user_id
   ERP_USERS_USERNAME_COLUMN=user_login
   ERP_USERS_PASSWORD_COLUMN=user_password
   ERP_USERS_ACTIVE_COLUMN=is_active
   ```

   Login uses `user_login` (for example `nisaa`, `febi`, `General`, `IT Staff`), and the API
   exposes `user_id` as the stable identifier. The login form posts the field `user_login`
   (`POST /login`: `_csrf`, `user_login`, `password`, `next`); the legacy `username` field name
   is still accepted as an alias. Leave the values empty to disable ERP lookups with
   a configuration error. Password checking lives in `app/Auth/PasswordVerifier.php`: it hashes
   the submitted password as UTF-8 bytes with unsalted SHA-1 and compares it in constant time
   against `user_password` (raw 20-byte, 40-character hex, or `0x`-prefixed hex). Confirm this
   assumption against a real ERP credential and plan a stronger hash upgrade if possible.

7. Run locally:

   ```bash
   php -S localhost:8000 -t public public/index.php
   ```

### Local dev without `[Auth]` tables (`AUTH_STORAGE=file`)

If you cannot create the `[Auth]` schema in your local/dev database yet, you can store OAuth clients,
codes, tokens and login attempts as JSON files under `storage/auth/` (ERP user reads still query
Azure SQL read-only):

1. Set `AUTH_STORAGE=file` in `.env` (allowed only when `APP_ENV=local` or `APP_ENV=testing`;
   `production` fails closed).
2. Seed a local public OAuth client (`storage/auth/clients.json`, `0600`, git-ignored):

   ```bash
   php scripts/seed-file-auth.php --redirect-uri=https://app.example.com/callback
   ```

   Or set `OAUTH_CLIENT_ID`, `OAUTH_CLIENT_NAME` and `OAUTH_REDIRECT_URI` in `.env` and run
   `php scripts/seed-file-auth.php`.

This mode is for single-host local development/testing only and is not suitable for production.

## Configuration

See `.env.example` for all variables. The DSN is fixed to:

```text
sqlsrv:Server=tcp:{DB_HOST},{DB_PORT};Database={DB_NAME};Encrypt=yes;TrustServerCertificate=no;LoginTimeout=30
```

Do not weaken `Encrypt=yes` or `TrustServerCertificate=no`; configure a trusted certificate chain
on the server instead.

| Variable | Purpose |
| --- | --- |
| `APP_ENV`, `APP_DEBUG` | Environment name and whether 500 responses include internal error text |
| `DB_*` | Azure SQL / SQL Server connection settings |
| `OAUTH_PRIVATE_KEY_PATH`, `OAUTH_PUBLIC_KEY_PATH` | RS256 signing keys (default `storage/keys/*.key`) |
| `OAUTH_ENCRYPTION_KEY` | Encrypts authorization codes and refresh tokens at rest |
| `OAUTH_ACCESS_TOKEN_TTL` | Access token lifetime, ISO 8601, default `PT15M` |
| `OAUTH_REFRESH_TOKEN_TTL` | Refresh token lifetime, ISO 8601, default `PT8H` |
| `OAUTH_AUTH_CODE_TTL` | Authorization code lifetime, ISO 8601, default `PT10M` |
| `CORS_ALLOWED_ORIGINS` | Comma-separated exact front-end origins; `*` is rejected |
| `ERP_USERS_*_COLUMN` | ERP column names for ID, login username, password, active flag |
| `AUTH_STORAGE` | Auth state backend: `database` (default) or `file` (`local`/`testing` only) |
| `OAUTH_CLIENT_ID`, `OAUTH_REDIRECT_URI` | Optional defaults for `scripts/seed-file-auth.php` when `AUTH_STORAGE=file` |
| `LOGIN_MAX_ATTEMPTS`, `LOGIN_LOCK_MINUTES` | Failed-login lockout threshold and window, default 5 / 15 |
| `RATE_LIMIT_MAX`, `RATE_LIMIT_WINDOW` | Per-IP request limit per window in seconds, default 120 / 60 |

## Endpoints

All JSON errors from the API use:

```json
{
  "error": {
    "code": "validation_failed",
    "message": "per_page must be 1-100",
    "request_id": "0123456789abcdef0123456789abcdef"
  }
}
```

Every response includes `X-Request-Id`.

### Public and API routes

| Method | Path | Auth | Description |
| --- | --- | --- | --- |
| `GET` | `/health` | None | Checks database connectivity (`SELECT 1`); exempt from rate limiting |
| `GET` | `/api/v1/me` | Bearer | Returns the active user for the token |
| `GET` | `/api/v1/users` | Bearer | Paginated, read-only user list (`id`, `username` only) |

`/api/*` is GET-only. Any other method returns `405` with `Allow: GET` before authentication.
Missing or invalid bearer tokens return `401` (`unauthorized` / `invalid_token`). A valid token
allows access to every data endpoint; there are no roles or scopes.

### OAuth and login routes

| Method | Path | Description |
| --- | --- | --- |
| `GET` | `/oauth/authorize` | Authorization endpoint; requires PKCE `code_challenge_method=S256` |
| `GET`, `POST` | `/login` | Session login form (`user_login`, `password`); `POST` is CSRF-protected |
| `POST` | `/oauth/token` | Token exchange for `authorization_code` and `refresh_token` |
| `POST` | `/oauth/revoke` | RFC 7009 token revocation (access or refresh token) |

OAuth endpoints return standard OAuth JSON errors (for example `invalid_request`,
`invalid_client`, `invalid_grant`). Authorization errors that have a validated redirect URI are
returned as redirects. Tokens are signed with RS256, access tokens last 15 minutes, refresh tokens
are rotated and last 8 hours. Refresh token replay is rejected, and revocation marks the matching
access token or refresh token as revoked. CORS preflight from an allowlisted origin returns `204`;
a preflight from a disallowed origin returns `403 forbidden_origin`.

### Pagination

`GET /api/v1/users?page=1&per_page=25&sort=-id`

- `page`: positive integer, default `1`
- `per_page`: `1` to `100`, default `25`
- `sort`: allowlisted columns only; `id` or `username`, prefix with `-` for descending.
  Default `-id`. Results always include a unique `id` tiebreaker.

```json
{
  "data": [
    { "id": "42", "username": "jane" }
  ],
  "meta": { "page": 1, "per_page": 25, "total": 1, "total_pages": 1 }
}
```

## Project layout

```text
public/index.php          front controller
bootstrap/                environment loading, container wiring, middleware pipeline
config/                   app, database, oauth, erp configuration
routes/                   api.php (GET endpoints), auth.php (OAuth and login)
app/Core/                 PSR-7 request/response, router, container, database, session, CSRF
app/Auth/                 OAuth repositories/entities, login service, password verifier, revocation
app/Middleware/           request ID, CORS, error handling, rate limit, method guard, bearer auth
app/Controllers/          HTTP handling only
app/Services/             application rules
app/Repositories/         SQL only (ERP reads and Auth login attempts)
app/Support/              paginator, logger, rate limiters
database/scripts/         Auth schema and grants SQL for manual execution
scripts/generate-keys.php RSA key generation
storage/                  logs, rate-limit state, keys (git-ignored)
tests/Unit/               database-free unit tests
tests/Integration/        opt-in read-only checks against a test database
```

## Testing and linting

```bash
composer test
composer lint
```

Unit tests use in-memory repositories and never require a database. `composer test` runs the
`Integration` suite too, but every integration test is skipped unless all of these are set:

```bash
APP_ENV=testing INTEGRATION_TESTS=1 \
TEST_DB_HOST=your-test-server.database.windows.net \
TEST_DB_NAME=your_test_database \
TEST_DB_USER=test_api_user \
TEST_DB_PASSWORD=... \
composer test
```

Integration tests only use the `TEST_DB_*` values (never production `DB_*`), run only read-only
queries, and refuse to run if `TEST_DB_*` points at the same host/database as `DB_*`. Never point
them at production.

## Security notes

- `.env`, `vendor/`, generated keys, logs and rate-limit state are git-ignored.
- Passwords, tokens, authorization headers and connection strings are redacted from logs.
- `APP_DEBUG=false` hides internal error details from 500 responses.
- Login sessions use `HttpOnly`, `SameSite=Lax` cookies; set `HTTPS`/secure cookies appropriately
  behind your TLS-terminating proxy.
- The login form requires a per-session CSRF token and rotates it after successful login.
- No wildcard CORS origins are accepted.
- The API writes only to the `[Auth]` schema; ERP and `System` tables are read-only.

## Pending confirmation before real login works

- Verify the SHA-1 password verification (UTF-8 input, unsalted) against a known ERP credential
- Front-end redirect URIs and CORS origins
- Confirmation that the `[Auth]` schema may be created in the target database
- Hosting target and TLS certificate configuration for Azure SQL
