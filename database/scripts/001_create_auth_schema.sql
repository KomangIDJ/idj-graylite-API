-- =============================================================================
-- ERP Read API - Auth schema
-- Target: Azure SQL Database (T-SQL)
-- Review this script and run it manually. The application never runs DDL.
-- This script only creates objects in the new [Auth] schema.
-- =============================================================================
SET XACT_ABORT ON;
GO

IF SCHEMA_ID(N'Auth') IS NULL
BEGIN
    EXEC(N'CREATE SCHEMA [Auth]');
END;
GO

IF OBJECT_ID(N'[Auth].[clients]', N'U') IS NULL
BEGIN
    CREATE TABLE [Auth].[clients] (
        [client_id] NVARCHAR(80) NOT NULL,
        [name] NVARCHAR(200) NOT NULL,
        [secret_hash] NVARCHAR(255) NULL,
        [is_confidential] BIT NOT NULL CONSTRAINT [DF_Auth_clients_is_confidential] DEFAULT (0),
        [is_active] BIT NOT NULL CONSTRAINT [DF_Auth_clients_is_active] DEFAULT (1),
        [created_at] DATETIME2(0) NOT NULL CONSTRAINT [DF_Auth_clients_created_at] DEFAULT (SYSUTCDATETIME()),
        CONSTRAINT [PK_Auth_clients] PRIMARY KEY CLUSTERED ([client_id])
    );
END;
GO

IF OBJECT_ID(N'[Auth].[client_redirect_uris]', N'U') IS NULL
BEGIN
    CREATE TABLE [Auth].[client_redirect_uris] (
        [client_id] NVARCHAR(80) NOT NULL,
        [redirect_uri] NVARCHAR(500) NOT NULL,
        CONSTRAINT [PK_Auth_client_redirect_uris] PRIMARY KEY CLUSTERED ([client_id], [redirect_uri]),
        CONSTRAINT [FK_Auth_client_redirect_uris_clients] FOREIGN KEY ([client_id])
            REFERENCES [Auth].[clients] ([client_id]) ON DELETE CASCADE
    );
END;
GO

IF OBJECT_ID(N'[Auth].[auth_codes]', N'U') IS NULL
BEGIN
    CREATE TABLE [Auth].[auth_codes] (
        [id] NVARCHAR(100) NOT NULL,
        [client_id] NVARCHAR(80) NOT NULL,
        [user_id] NVARCHAR(100) NOT NULL,
        [scopes] NVARCHAR(MAX) NULL,
        [expires_at] DATETIME2(0) NOT NULL,
        [revoked] BIT NOT NULL CONSTRAINT [DF_Auth_auth_codes_revoked] DEFAULT (0),
        [created_at] DATETIME2(0) NOT NULL CONSTRAINT [DF_Auth_auth_codes_created_at] DEFAULT (SYSUTCDATETIME()),
        CONSTRAINT [PK_Auth_auth_codes] PRIMARY KEY CLUSTERED ([id])
    );

    CREATE INDEX [IX_Auth_auth_codes_expires_at] ON [Auth].[auth_codes] ([expires_at]);
END;
GO

IF OBJECT_ID(N'[Auth].[access_tokens]', N'U') IS NULL
BEGIN
    CREATE TABLE [Auth].[access_tokens] (
        [id] NVARCHAR(100) NOT NULL,
        [client_id] NVARCHAR(80) NOT NULL,
        [user_id] NVARCHAR(100) NULL,
        [scopes] NVARCHAR(MAX) NULL,
        [expires_at] DATETIME2(0) NOT NULL,
        [revoked] BIT NOT NULL CONSTRAINT [DF_Auth_access_tokens_revoked] DEFAULT (0),
        [created_at] DATETIME2(0) NOT NULL CONSTRAINT [DF_Auth_access_tokens_created_at] DEFAULT (SYSUTCDATETIME()),
        CONSTRAINT [PK_Auth_access_tokens] PRIMARY KEY CLUSTERED ([id])
    );

    CREATE INDEX [IX_Auth_access_tokens_expires_at] ON [Auth].[access_tokens] ([expires_at]);
END;
GO

IF OBJECT_ID(N'[Auth].[refresh_tokens]', N'U') IS NULL
BEGIN
    CREATE TABLE [Auth].[refresh_tokens] (
        [id] NVARCHAR(100) NOT NULL,
        [access_token_id] NVARCHAR(100) NOT NULL,
        [client_id] NVARCHAR(80) NOT NULL,
        [user_id] NVARCHAR(100) NULL,
        [expires_at] DATETIME2(0) NOT NULL,
        [revoked] BIT NOT NULL CONSTRAINT [DF_Auth_refresh_tokens_revoked] DEFAULT (0),
        [created_at] DATETIME2(0) NOT NULL CONSTRAINT [DF_Auth_refresh_tokens_created_at] DEFAULT (SYSUTCDATETIME()),
        CONSTRAINT [PK_Auth_refresh_tokens] PRIMARY KEY CLUSTERED ([id])
    );

    CREATE INDEX [IX_Auth_refresh_tokens_expires_at] ON [Auth].[refresh_tokens] ([expires_at]);
END;
GO

IF OBJECT_ID(N'[Auth].[login_attempts]', N'U') IS NULL
BEGIN
    CREATE TABLE [Auth].[login_attempts] (
        [id] BIGINT IDENTITY(1, 1) NOT NULL,
        [username] NVARCHAR(200) NOT NULL,
        [ip_address] VARCHAR(45) NOT NULL,
        [success] BIT NOT NULL,
        [attempted_at] DATETIME2(0) NOT NULL CONSTRAINT [DF_Auth_login_attempts_attempted_at] DEFAULT (SYSUTCDATETIME()),
        CONSTRAINT [PK_Auth_login_attempts] PRIMARY KEY CLUSTERED ([id])
    );

    CREATE INDEX [IX_Auth_login_attempts_lookup]
        ON [Auth].[login_attempts] ([username], [ip_address], [attempted_at]);
END;
GO
