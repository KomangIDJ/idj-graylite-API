<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Support\Logger;
use PHPUnit\Framework\TestCase;

final class LoggerTest extends TestCase
{
    private string $logFile;

    protected function setUp(): void
    {
        $this->logFile = sys_get_temp_dir() . '/erp-api-logger-test-' . bin2hex(random_bytes(4)) . '.log';
    }

    protected function tearDown(): void
    {
        if (is_file($this->logFile)) {
            unlink($this->logFile);
        }
    }

    public function testRedactsSensitiveKeysAndStrings(): void
    {
        $logger = new Logger($this->logFile);
        $logger->error('Login failed for password=hunter2 Bearer abc.def.ghi', [
            'password' => 'hunter2',
            'access_token' => 'token-value',
            'authorization' => 'Bearer xyz',
            'dsn' => 'sqlsrv:Server=foo;Password=secret',
            'nested' => [
                'refresh_token' => 'refresh-value',
                'safe' => 'ok',
            ],
            'message' => 'failed with password=topsecret;server=x',
        ]);

        $contents = (string) file_get_contents($this->logFile);
        $decoded = json_decode(trim($contents), true);

        self::assertIsArray($decoded);
        self::assertStringNotContainsString('hunter2', $contents);
        self::assertStringNotContainsString('token-value', $contents);
        self::assertStringNotContainsString('Bearer xyz', $contents);
        self::assertStringNotContainsString('Password=secret', $contents);
        self::assertStringNotContainsString('refresh-value', $contents);
        self::assertStringNotContainsString('topsecret', $contents);
        self::assertStringNotContainsString('abc.def.ghi', $contents);
        self::assertSame('ok', $decoded['context']['nested']['safe']);
        self::assertSame('[REDACTED]', $decoded['context']['password']);
        self::assertSame('[REDACTED]', $decoded['context']['nested']['refresh_token']);
    }
}
