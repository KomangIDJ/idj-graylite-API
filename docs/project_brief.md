# ERP Read API

A native PHP (no framework) REST API that lets front-end apps read ERP data from SQL Server on Azure. Clients never connect to the database directly.

## 1. Scope

**Baseline (build now):** project skeleton, Azure SQL connection, OAuth 2.0 login, pagination, error format, logging, health check, tests.

**Later:** ERP business endpoints (inventory, sales, finance and so on).

**Out of scope:** creating, updating or deleting ERP data.

## 2. Key decisions

- **ERP data is GET only.** `POST` is allowed only for `/oauth/token`, `/oauth/revoke` and the login form, because OAuth requires it and passwords must never appear in a URL.
- **OAuth 2.0 Authorization Code + PKCE.** The password grant is not used; current OAuth security guidance (RFC 9700) forbids it.
- **Composer libraries for security only.** Use `league/oauth2-server` rather than hand-written OAuth or JWT code. Routing and the rest stay native.

## 3. Stack

- PHP 8.3+, Composer, PHPUnit
- `pdo_sqlsrv` with Microsoft ODBC Driver 18 for SQL Server
- Nginx or Apache, web root at `public/`

## 4. Structure

```
public/index.php        front controller
bootstrap/              autoload, wiring
config/                 app, database, oauth
routes/                 api.php, auth.php
app/
  Core/                 router, request, response, container, database
  Auth/                 OAuth repositories, login, password check
  Middleware/           bearer token, rate limit, CORS
  Controllers/          HTTP only
  Services/             rules
  Repositories/         SQL only
  Support/              paginator, logger
  Exceptions/
database/scripts/       SQL for the Auth schema and grants
storage/                logs, keys (git-ignored)
tests/                  Unit, Integration
```

Flow: `Router → Middleware → Controller → Service → Repository → SQL Server`

## 5. Configuration (`.env`)

```
APP_ENV=local
APP_DEBUG=false
DB_HOST=yourserver.database.windows.net
DB_PORT=1433
DB_NAME=
DB_USER=
DB_PASSWORD=
OAUTH_PRIVATE_KEY_PATH=storage/keys/private.key
OAUTH_PUBLIC_KEY_PATH=storage/keys/public.key
OAUTH_ENCRYPTION_KEY=
CORS_ALLOWED_ORIGINS=
```

DSN:

```
sqlsrv:Server=tcp:{DB_HOST},{DB_PORT};Database={DB_NAME};Encrypt=yes;TrustServerCertificate=no;LoginTimeout=30
```

Add the API server's IP to the Azure SQL firewall, or use a private endpoint.

## 6. Database access

- Use a dedicated database login, never the admin account.
- Grant `SELECT` on the ERP objects the API needs.
- Grant writes only on a new `Auth` schema (clients, authorization codes, refresh tokens, login attempts).
- Users are read from `[System].[user.management]`.

## 7. Authentication

1. The front end sends the user to `GET /oauth/authorize` with a PKCE challenge.
2. The user signs in on the API's login page; the password is checked against `[System].[user.management]`.
3. The API redirects back with a one-time code.
4. The front end exchanges it at `POST /oauth/token`.
5. Data requests send `Authorization: Bearer <token>`.

There are no role checks: any valid token can call every data endpoint.

Passwords: the sample hashes are 20 bytes, which suggests SHA-1, so `password_verify` will not work. Confirm the exact method (input encoding, salt) before writing the check, and keep it in one `PasswordVerifier` class so it can be upgraded later.

Access tokens: RS256, 15 minutes. Refresh tokens: rotated, revocable, 8 hours. Lock or throttle repeated failed logins.

## 8. API conventions

Base path `/api/v1`. Baseline endpoints: `GET /health` (no auth), `GET /api/v1/me`, `GET /api/v1/users` (pagination reference, any valid token, returns only explicitly listed non-sensitive columns).

Pagination: `?page=1&per_page=25&sort=-id` (maximum `per_page` 100).

```json
{
  "data": [],
  "meta": { "page": 1, "per_page": 25, "total": 0, "total_pages": 0 }
}
```

Errors:

```json
{ "error": { "code": "validation_failed", "message": "per_page must be 1-100", "request_id": "..." } }
```

Status codes: 200, 400, 401, 404, 405, 429, 500. The OAuth endpoints use the standard OAuth error format.

## 9. Open questions

- [ ] Column names of `[System].[user.management]` (ID, username, password, active flag)
- [ ] How exactly does the ERP hash passwords (algorithm, encoding, salt)? If unsalted SHA-1, plan an upgrade.
- [ ] Which front ends will connect (redirect URIs, origins)?
- [ ] Can we create the `Auth` schema in this database?
- [ ] Hosting: Azure App Service, VM or container?

## 10. Baseline done when

- [ ] `/health` confirms the database connection
- [ ] Login with PKCE issues a working token
- [ ] Missing or expired token returns 401
- [ ] `/api/v1/users` paginates correctly
- [ ] Non-GET requests to `/api/*` return 405
- [ ] Tests pass and no secrets are in git