<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Middleware\CorsMiddleware;
use App\Middleware\RequestIdMiddleware;
use Nyholm\Psr7\Response;
use Nyholm\Psr7\ServerRequest;
use PHPUnit\Framework\TestCase;
use Psr\Http\Message\ResponseInterface;

final class CorsMiddlewareTest extends TestCase
{
    private function next(): callable
    {
        return static fn (): ResponseInterface => new Response(200, [], 'ok');
    }

    public function testAllowedOriginGetsCorsHeaders(): void
    {
        $middleware = new CorsMiddleware(['https://app.example.test/']);
        $request = new ServerRequest('GET', 'http://localhost/api/v1/users', [
            'Origin' => 'https://app.example.test',
        ]);

        $response = $middleware->process($request, $this->next());

        self::assertSame('https://app.example.test', $response->getHeaderLine('Access-Control-Allow-Origin'));
        self::assertSame('Origin', $response->getHeaderLine('Vary'));
        self::assertSame('X-Request-Id', $response->getHeaderLine('Access-Control-Expose-Headers'));
    }

    public function testDisallowedOriginGetsNoCorsHeaders(): void
    {
        $middleware = new CorsMiddleware(['https://app.example.test']);
        $request = new ServerRequest('GET', 'http://localhost/api/v1/users', [
            'Origin' => 'https://evil.example',
        ]);

        $response = $middleware->process($request, $this->next());

        self::assertSame(200, $response->getStatusCode());
        self::assertFalse($response->hasHeader('Access-Control-Allow-Origin'));
    }

    public function testWildcardIsNeverAllowed(): void
    {
        $middleware = new CorsMiddleware(['*']);
        $request = new ServerRequest('OPTIONS', 'http://localhost/api/v1/users', [
            'Origin' => 'https://evil.example',
        ]);

        $response = $middleware->process($request, $this->next());

        self::assertSame(403, $response->getStatusCode());
        self::assertFalse($response->hasHeader('Access-Control-Allow-Origin'));
    }

    public function testPreflightForAllowedApiOriginIsRestrictedToGet(): void
    {
        $middleware = new CorsMiddleware(['https://app.example.test']);
        $request = new ServerRequest('OPTIONS', 'http://localhost/api/v1/users', [
            'Origin' => 'https://app.example.test',
            'Access-Control-Request-Method' => 'POST',
        ]);

        $response = $middleware->process($request, $this->next());

        self::assertSame(204, $response->getStatusCode());
        self::assertSame('https://app.example.test', $response->getHeaderLine('Access-Control-Allow-Origin'));
        self::assertSame('GET, OPTIONS', $response->getHeaderLine('Access-Control-Allow-Methods'));
        self::assertStringContainsString('Authorization', $response->getHeaderLine('Access-Control-Allow-Headers'));
    }

    public function testPreflightForOAuthAllowsPost(): void
    {
        $middleware = new CorsMiddleware(['https://app.example.test']);
        $request = new ServerRequest('OPTIONS', 'http://localhost/oauth/token', [
            'Origin' => 'https://app.example.test',
        ]);

        $response = $middleware->process($request, $this->next());

        self::assertSame(204, $response->getStatusCode());
        self::assertStringContainsString('POST', $response->getHeaderLine('Access-Control-Allow-Methods'));
    }

    public function testPreflightWithoutAllowedOriginIsForbidden(): void
    {
        $middleware = new CorsMiddleware(['https://app.example.test']);
        $request = (new ServerRequest('OPTIONS', 'http://localhost/api/v1/users', [
            'Origin' => 'https://evil.example',
        ]))->withAttribute(RequestIdMiddleware::ATTRIBUTE, 'req-1');

        $response = $middleware->process($request, $this->next());
        $body = json_decode((string) $response->getBody(), true);

        self::assertSame(403, $response->getStatusCode());
        self::assertSame('forbidden_origin', $body['error']['code']);
        self::assertSame('req-1', $body['error']['request_id']);
    }
}
