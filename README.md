# ERP Read API

Native PHP 8.3+ REST API that lets authenticated front-end and backend clients read ERP data from
Azure SQL / SQL Server without direct database access. It provides database connectivity, 1-step
JSON login issuing RS256 OAuth 2.0 bearer + refresh tokens, token refresh and revocation,
pagination, a consistent error format, structured logging, health check, read-only user endpoints,
and a read-only sales report endpoint.

The coding rules are in [`AGENTS.md`](AGENTS.md) (and [`agents.md`](agents.md)).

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

4. Choose auth state storage (`database` or `file`):

   - **Database mode (`AUTH_STORAGE=database`, default):** Review and run the SQL scripts manually
     (**the application never runs DDL or DML itself**):
     - `database/scripts/001_create_auth_schema.sql` creates the `[Auth]` schema and its tables.
     - `database/scripts/002_grants.sql` grants read/write on `[Auth]` and read-only `SELECT` on
       the confirmed ERP user columns.
     - Register an OAuth client in `[Auth].[clients]` (for example `client_id = 'frontend'`,
       `is_confidential = 0`, `is_active = 1`).
   - **File mode (`AUTH_STORAGE=file`, `local`/`testing` only):** Stores OAuth clients, tokens,
     and login attempts as JSON files under `storage/auth/` without creating `[Auth]` tables
     (ERP user reads and sales reports still query SQL Server read-only). Seed the default public
     client (`storage/auth/clients.json`, `0600`, git-ignored) with:

     ```bash
     php scripts/seed-file-auth.php
     ```

5. The ERP user column mapping for `[System].[user.management]` is:

   ```dotenv
   ERP_USERS_ID_COLUMN=user_id
   ERP_USERS_USERNAME_COLUMN=user_login
   ERP_USERS_PASSWORD_COLUMN=user_password
   ERP_USERS_ACTIVE_COLUMN=is_active
   ```

   Login uses `user_login` (or `username` as an alias) and `password`, and exposes `user_id` as
   the stable user identifier. Password verification lives in `app/Auth/PasswordVerifier.php`:
   it hashes the submitted password as UTF-8 bytes with unsalted SHA-1 and compares in constant
   time against `user_password` (raw 20-byte, 40-character hex, or `0x`-prefixed hex).

6. Run locally:

   ```bash
   php -S localhost:8000 -t public public/index.php
   ```

   You can import [`postman_collection.json`](postman_collection.json) into Postman to test all
   endpoints (`POST /login` automatically saves `accessToken` and `refreshToken`).

## Deploying to a VPS (Apache)

1. Copy the project files to the VPS (for example `/var/www/graylite-api`), **excluding** local
   `.env`, `storage/keys/*`, `storage/logs/*`, `storage/rate_limits/*`, and `storage/auth/*`.

2. Install dependencies on the VPS (or ensure `vendor/` is up to date):

   ```bash
   composer install --no-dev --optimize-autoloader
   ```

3. Create a fresh `.env` from `.env.example` with production values (`APP_ENV=production`,
   `APP_DEBUG=false`, production `DB_*`, `CORS_ALLOWED_ORIGINS`, and a new
   `OAUTH_ENCRYPTION_KEY`), then generate fresh OAuth signing keys and ensure `storage/` is
   writable by the web server user (e.g. `www-data`):

   ```bash
   php scripts/generate-keys.php
   sudo chown -R www-data:www-data storage
   chmod 600 storage/keys/private.key
   ```

   - For multi-instance or standard production deployments, use `AUTH_STORAGE=database` and run the
     SQL scripts in `database/scripts/` manually.
   - If running a single-instance VPS with `AUTH_STORAGE=file`, also run
     `php scripts/seed-file-auth.php`.

4. Enable Apache `mod_rewrite` and point your `VirtualHost` `DocumentRoot` to `public/`
   (`public/.htaccess` is included to rewrite routes to `public/index.php` and forward the
   `Authorization` header):

   ```apache
   <VirtualHost *:80>
       ServerName api.yourdomain.com
       DocumentRoot /var/www/graylite-api/public

       <Directory /var/www/graylite-api/public>
           AllowOverride All
           Require all granted
       </Directory>
   </VirtualHost>
   ```

   ```bash
   sudo a2enmod rewrite && sudo systemctl reload apache2
   ```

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
| `OAUTH_ENCRYPTION_KEY` | Encrypts refresh tokens at rest |
| `OAUTH_ACCESS_TOKEN_TTL` | Access token lifetime, ISO 8601, default `PT15M` |
| `OAUTH_REFRESH_TOKEN_TTL` | Refresh token lifetime, ISO 8601, default `PT8H` |
| `OAUTH_AUTH_CODE_TTL` | Auth code TTL config, ISO 8601, default `PT10M` |
| `CORS_ALLOWED_ORIGINS` | Comma-separated exact front-end origins; `*` is rejected |
| `ERP_USERS_*_COLUMN` | ERP column names for ID, login username, password, active flag |
| `AUTH_STORAGE` | Auth state backend: `database` (default) or `file` (`local`/`testing` only) |
| `OAUTH_CLIENT_ID`, `OAUTH_REDIRECT_URI` | Optional defaults for `scripts/seed-file-auth.php` when `AUTH_STORAGE=file` |
| `LOGIN_MAX_ATTEMPTS`, `LOGIN_LOCK_MINUTES` | Failed-login lockout threshold and window, default 5 / 15 |
| `RATE_LIMIT_MAX`, `RATE_LIMIT_WINDOW` | Per-IP request limit per window in seconds, default 120 / 60 |

## Endpoints

All standard API errors use:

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

### Public and auth routes

| Method | Path | Auth | Description |
| --- | --- | --- | --- |
| `GET` | `/` | None | Returns API status and available endpoint paths |
| `GET` | `/health` | None | Checks database connectivity (`SELECT 1`); exempt from rate limiting |
| `POST` | `/login` | None | 1-step JSON or form login (`user_login` / `username`, `password`, optional `client_id`); returns `token_type`, `expires_in`, `access_token`, `refresh_token`, `user` |
| `POST` | `/oauth/token` | None | Token refresh (`grant_type=refresh_token`) |
| `POST` | `/oauth/revoke` | None | RFC 7009 token revocation (`token`, `client_id`, optional `token_type_hint`) |

Tokens are signed with RS256; access tokens last 15 minutes and refresh tokens are rotated and
last 8 hours. Refresh token replay is rejected, and revocation marks the matching access or
refresh token as revoked. Failed logins are throttled (`429 too_many_attempts` with `Retry-After`).
CORS preflight from an allowlisted origin returns `204`; a preflight from a disallowed origin
returns `403 forbidden_origin`.

### Protected API routes (`Bearer` token required)

| Method | Path | Description |
| --- | --- | --- |
| `GET` | `/api/v1/me` | Returns the active user for the bearer token |
| `GET` | `/api/v1/users` | Paginated, read-only user list (`id`, `username` only) |
| `GET` | `/api/v1/reports/sales` | Paginated sales report from `sales.[fn_getreport]` |
| `GET` | `/api/v1/reports/bonus` | Paginated bonus summary from `Sales.[fnGetBonusSummary]` |

`/api/*` is GET-only. Any other method returns `405` with `Allow: GET` before authentication.
Missing or invalid bearer tokens return `401` (`unauthorized` / `invalid_token`). A valid token
allows access to every data endpoint; there are no roles or scopes.

### Query parameters

**`GET /api/v1/users?page=1&per_page=25&sort=-id`**

- `page`: positive integer, default `1`
- `per_page`: `1` to `100`, default `25`
- `sort`: allowlisted columns only (`id` or `username`), prefix with `-` for descending (default `-id`)

**`GET /api/v1/reports/sales?start_date=2026-01-01&end_date=2026-01-31&page=1&limit=25`**

- `start_date`, `end_date`: required, `YYYY-MM-DD`
- `page`: positive integer, default `1`
- `limit`: `1` to `100`, default `25`
- `sort`: allowlisted columns (`so_id`, `tanggal_so`, `tanggal_si`, `nomor_so`, `nomor_si`,
  `pelanggan`, `kode_barang`, `nama_barang`, `revenue_netto`), default `so_id`
- `direction`: `ASC` or `DESC`, default `ASC`
- `nomor_so`, `nomor_si`, `pelanggan`: optional `LIKE` filters

**`GET /api/v1/reports/bonus?year=2026&doc_type=blackbonus&page=1&limit=25`**

- `year`: required, 4-digit integer (`1900`–`2100`)
- `doc_type`: required, `blackbonus` (`2`) or `cashback` (`4`)
- `page`: positive integer, default `1`
- `limit`: `1` to `100`, default `25`
- `sort`: allowlisted columns (`cust_id`, `cust_no`, `cust_name`, `target_year`, `actual_year`,
  `selisih_year`, `actual_q1`, `actual_q2`, `actual_q3`, `actual_q4`), default `cust_id`
- `direction`: `ASC` or `DESC`, default `ASC`
- `cust_no`, `cust_name`: optional `LIKE` filters

## Project layout

```text
public/index.php          front controller
bootstrap/                environment loading, container wiring, middleware pipeline
config/                   app, database, auth, oauth, erp configuration
routes/                   api.php (GET endpoints), auth.php (status, login, OAuth token/revoke)
app/Core/                 PSR-7 request/response, router, container, database, dotenv
app/Auth/                 OAuth repositories/entities, login service, password verifier, revocation
app/Middleware/           request ID, CORS, error handling, rate limit, method guard, bearer auth
app/Controllers/          HTTP handling only
app/Services/             application rules
app/Repositories/         SQL only (ERP reads, sales report, Auth login attempts)
app/Support/              paginator, logger, rate limiters
database/scripts/         Auth schema and grants SQL for manual execution
scripts/                  generate-keys.php, seed-file-auth.php
storage/                  logs, rate-limit state, keys, local file-auth JSON (git-ignored)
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

- `.env`, `vendor/`, generated keys, logs, `storage/auth/` and rate-limit state are git-ignored.
- Passwords, tokens, authorization headers and connection strings are redacted from logs.
- `APP_DEBUG=false` hides internal error details from 500 responses.
- No wildcard CORS origins are accepted.
- In database mode, writes go only to the `[Auth]` schema; ERP and `System` tables are read-only.
