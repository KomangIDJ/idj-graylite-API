-- =============================================================================
-- ERP Read API - least-privilege grants
-- Target: Azure SQL Database (T-SQL)
--
-- BEFORE RUNNING:
--   1. Replace <API_DB_USER> with the dedicated API database login/user.
--      Never grant permissions to the admin account.
--   2. Review and run this script manually. The application never runs DDL/DML.
--
-- The API writes only to the [Auth] schema. It never writes to ERP or System tables.
-- Confirm these columns match [System].[user.management]:
--   user_id, user_login, user_password, is_active
-- =============================================================================
SET XACT_ABORT ON;
GO

-- Auth schema: read and write (OAuth clients, codes, tokens, login attempts).
GRANT SELECT, INSERT, UPDATE, DELETE ON SCHEMA::[Auth] TO [<API_DB_USER>];
GO

-- ERP users: read-only on the explicitly listed non-sensitive columns only.
GRANT SELECT ON [System].[user.management]
    ([user_id], [user_login], [user_password], [is_active])
    TO [<API_DB_USER>];
GO
