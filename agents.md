# AGENTS.md

Rules for coding agents. Read `README.md` first; it is the spec.

## Current task
Build the baseline only (README sections 1 and 10). Do not add ERP business endpoints.

## Commands
Create these during setup:
- Install: `composer install`
- Run: `php -S localhost:8000 -t public public/index.php`
- Test: `composer test`
- Lint: `composer lint` (PSR-12)

## Hard rules
1. `/api/*` is GET only. POST exists only for the OAuth and login routes.
2. Never write to ERP or `System` tables. Writes go only to the `Auth` schema.
3. Never run DDL or DML against the Azure database yourself. Put scripts in `database/scripts/` for a human to review and run.
4. Never invent table or column names. Ask, or inspect the schema read-only.
5. Never commit `.env`, keys, tokens or real data.
6. No frameworks. Add a Composer package only after asking (approved: `league/oauth2-server`, a PSR-7 implementation, `phpunit`, a PSR-12 checker).

## Code style
- `declare(strict_types=1);`, PSR-4 (`App\`), PSR-12, typed parameters and returns.
- Controllers handle HTTP, Services hold rules, Repositories hold SQL. Do not mix them.
- Use constructor injection; no global state.

## SQL (SQL Server, T-SQL)
- Prepared statements for every value.
- Sort and filter columns come from an allowlist; never concatenate user input.
- List the columns; no `SELECT *`.
- Quote as `[System].[user.management]`.
- Paginate with a unique `ORDER BY` tiebreaker:
  `ORDER BY [col], [id] OFFSET ? ROWS FETCH NEXT ? ROWS ONLY`
- Bind offset and limit as `PDO::PARAM_INT`.

## Security
- Stored passwords are not `password_hash` output (20-byte binary, likely SHA-1). Do not guess the method; ask. Keep it in `PasswordVerifier` and compare with `hash_equals`.
- No role or permission checks. A valid token is enough.
- Never log passwords, tokens or connection strings.
- Keep `Encrypt=yes` and `TrustServerCertificate=no`.
- No wildcard CORS origin. Protect the login form against CSRF.
- Return no internal error details when `APP_DEBUG=false`.

## Tests
- Every endpoint: success, 401, 405 and pagination limits.
- Unit tests must not need the database. Integration tests run only against a non-production database.

## Before finishing
Run test and lint, update `README.md` if behavior changed, and report what you did not verify.

## Ask first
Schema changes, new dependencies, changes to the auth flow, or anything touching production.