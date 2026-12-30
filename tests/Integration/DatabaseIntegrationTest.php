<?php

declare(strict_types=1);

namespace Tests\Integration;

use PDO;
use PHPUnit\Framework\TestCase;

/**
 * Read-only database checks. They run only when all of the following are set explicitly:
 * APP_ENV=testing, INTEGRATION_TESTS=1 and TEST_DB_HOST/NAME/USER/PASSWORD.
 *
 * The suite never uses the production DB_* settings and never writes to any table.
 */
final class DatabaseIntegrationTest extends TestCase
{
    /**
     * @return array{host: string, port: string, name: string, user: string, password: string}
     */
    private function testDatabase(): array
    {
        $env = getenv();
        $env = is_array($env) ? $env : [];

        if (($env['APP_ENV'] ?? '') !== 'testing' || ($env['INTEGRATION_TESTS'] ?? '') !== '1') {
            self::markTestSkipped('Set APP_ENV=testing and INTEGRATION_TESTS=1 to run integration tests.');
        }

        $required = ['TEST_DB_HOST', 'TEST_DB_NAME', 'TEST_DB_USER', 'TEST_DB_PASSWORD'];
        foreach ($required as $key) {
            if (trim((string) ($env[$key] ?? '')) === '') {
                self::markTestSkipped(
                    sprintf('%s is not set. Integration tests need a dedicated test database.', $key)
                );
            }
        }

        if (!extension_loaded('pdo_sqlsrv')) {
            self::markTestSkipped('The pdo_sqlsrv PHP extension is not installed.');
        }

        $host = trim((string) $env['TEST_DB_HOST']);
        $name = trim((string) $env['TEST_DB_NAME']);

        $sameAsConfiguredDatabase = ($env['DB_HOST'] ?? null) === $host && ($env['DB_NAME'] ?? null) === $name;
        if ($sameAsConfiguredDatabase) {
            self::markTestSkipped(
                'TEST_DB_* points at the configured DB_* database. Use a non-production test database.'
            );
        }

        return [
            'host' => $host,
            'port' => trim((string) ($env['TEST_DB_PORT'] ?? '')) ?: '1433',
            'name' => $name,
            'user' => trim((string) $env['TEST_DB_USER']),
            'password' => (string) $env['TEST_DB_PASSWORD'],
        ];
    }

    private function connection(): PDO
    {
        $database = $this->testDatabase();
        $dsn = sprintf(
            'sqlsrv:Server=tcp:%s,%s;Database=%s;Encrypt=yes;TrustServerCertificate=no;LoginTimeout=30',
            $database['host'],
            $database['port'],
            $database['name']
        );

        return new PDO($dsn, $database['user'], $database['password'], [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_EMULATE_PREPARES => false,
        ]);
    }

    public function testTestDatabaseIsReachable(): void
    {
        $value = $this->connection()->query('SELECT 1')->fetchColumn();

        self::assertSame(1, (int) $value);
    }

    public function testAuthSchemaTablesExist(): void
    {
        $sql = 'SELECT [t].[name] FROM [sys].[tables] AS [t] '
            . 'INNER JOIN [sys].[schemas] AS [s] ON [s].[schema_id] = [t].[schema_id] '
            . 'WHERE [s].[name] = ? ORDER BY [t].[name]';
        $statement = $this->connection()->prepare($sql);
        $statement->execute(['Auth']);
        $tables = $statement->fetchAll(PDO::FETCH_COLUMN);

        $expectedTables = [
            'access_tokens',
            'auth_codes',
            'client_redirect_uris',
            'clients',
            'login_attempts',
            'refresh_tokens',
        ];

        foreach ($expectedTables as $expected) {
            self::assertContains($expected, $tables);
        }
    }

    public function testApiAccountCanReadAuthTables(): void
    {
        $statement = $this->connection()->query('SELECT COUNT(*) AS [total] FROM [Auth].[clients]');

        self::assertNotFalse($statement);
        self::assertIsNumeric($statement->fetchColumn());
    }
}
