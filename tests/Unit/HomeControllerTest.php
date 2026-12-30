<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Controllers\HomeController;
use Nyholm\Psr7\ServerRequest;
use PHPUnit\Framework\TestCase;

final class HomeControllerTest extends TestCase
{
    public function testGetReturnsApiStatusAndEndpoints(): void
    {
        $controller = new HomeController();
        $response = $controller->handle(new ServerRequest('GET', 'http://localhost/'));
        $payload = json_decode((string) $response->getBody(), true, 512, JSON_THROW_ON_ERROR);

        self::assertSame(200, $response->getStatusCode());
        self::assertSame('no-store', $response->getHeaderLine('Cache-Control'));
        self::assertSame('ok', $payload['status']);
        self::assertSame('/login', $payload['endpoints']['login']);
        self::assertSame('/oauth/token', $payload['endpoints']['token']);
        self::assertSame('/api/v1/reports/sales', $payload['endpoints']['sales_report']);
        self::assertSame('/api/v1/reports/bonus', $payload['endpoints']['bonus_report']);
    }
}
