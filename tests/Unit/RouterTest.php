<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Core\Router;
use App\Exceptions\HttpException;
use Nyholm\Psr7\Response;
use Nyholm\Psr7\ServerRequest;
use PHPUnit\Framework\TestCase;

final class RouterTest extends TestCase
{
    public function testMatchesRouteAndDispatches(): void
    {
        $router = new Router();
        $router->add('GET', '/health', static fn (): Response => new Response(200, [], 'ok'));

        $response = $router->dispatch(new ServerRequest('GET', 'http://localhost/health'));

        self::assertSame(200, $response->getStatusCode());
        self::assertSame('ok', (string) $response->getBody());
    }

    public function testTrailingSlashIsNormalized(): void
    {
        $router = new Router();
        $router->add('GET', '/api/v1/users', static fn (): Response => new Response(200));

        $response = $router->dispatch(new ServerRequest('GET', 'http://localhost/api/v1/users/'));

        self::assertSame(200, $response->getStatusCode());
    }

    public function testUnknownPathReturns404(): void
    {
        $router = new Router();

        try {
            $router->dispatch(new ServerRequest('GET', 'http://localhost/missing'));
            self::fail('Expected 404 exception.');
        } catch (HttpException $exception) {
            self::assertSame(404, $exception->getStatus());
            self::assertSame('not_found', $exception->getErrorCode());
        }
    }

    public function testWrongMethodReturns405WithAllowHeader(): void
    {
        $router = new Router();
        $router->add('POST', '/oauth/token', static fn (): Response => new Response(200));

        try {
            $router->dispatch(new ServerRequest('GET', 'http://localhost/oauth/token'));
            self::fail('Expected 405 exception.');
        } catch (HttpException $exception) {
            self::assertSame(405, $exception->getStatus());
            self::assertSame('method_not_allowed', $exception->getErrorCode());
            self::assertSame(['Allow' => 'POST'], $exception->getHeaders());
        }
    }
}
