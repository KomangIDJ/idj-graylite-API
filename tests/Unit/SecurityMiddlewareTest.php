<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Core\Application;
use App\Core\Router;
use App\Middleware\ApiMethodGuardMiddleware;
use App\Middleware\BearerAuthMiddleware;
use App\Middleware\ErrorHandlerMiddleware;
use App\Middleware\RateLimitMiddleware;
use App\Middleware\RequestIdMiddleware;
use App\Support\InMemoryRateLimiter;
use App\Support\Logger;
use League\OAuth2\Server\AuthorizationValidators\AuthorizationValidatorInterface;
use League\OAuth2\Server\ResourceServer;
use Nyholm\Psr7\Response;
use Nyholm\Psr7\ServerRequest;
use PHPUnit\Framework\TestCase;
use RuntimeException;
use Tests\Support\InMemoryAccessTokenRepository;
use Tests\Support\TestConfig;

final class SecurityMiddlewareTest extends TestCase
{
    private string $logFile;

    protected function setUp(): void
    {
        $this->logFile = sys_get_temp_dir() . '/erp-api-security-test-' . bin2hex(random_bytes(4)) . '.log';
    }

    protected function tearDown(): void
    {
        if (is_file($this->logFile)) {
            unlink($this->logFile);
        }
    }

    private function baseRouter(): Router
    {
        $router = new Router();
        $router->add('GET', '/api/v1/me', static fn (): Response => new Response(200, [], '{"data":[]}'));
        $router->add('GET', '/api/v1/users', static fn (): Response => new Response(200, [], '{"data":[]}'));
        $router->add('GET', '/health', static fn (): Response => new Response(200, [], '{"status":"ok"}'));
        $router->add('POST', '/login', static fn (): Response => new Response(200, [], 'login'));
        $router->add('POST', '/oauth/token', static fn (): Response => new Response(200, [], 'token'));

        return $router;
    }

    private function errorHandler(): ErrorHandlerMiddleware
    {
        return new ErrorHandlerMiddleware(new Logger($this->logFile), false);
    }

    private function resourceServerWithValidator(AuthorizationValidatorInterface $validator): ResourceServer
    {
        return new ResourceServer(
            new InMemoryAccessTokenRepository(),
            TestConfig::keys()['public'],
            $validator
        );
    }

    public function testMissingBearerTokenReturns401WithoutResolvingResourceServer(): void
    {
        $middleware = new BearerAuthMiddleware(static function (): ResourceServer {
            throw new RuntimeException('Resource server should not be resolved without a bearer header.');
        });
        $application = Application::withMiddleware($this->baseRouter(), [
            new RequestIdMiddleware(),
            $this->errorHandler(),
            $middleware,
        ]);

        $response = $application->handle(new ServerRequest('GET', 'http://localhost/api/v1/me'));
        $body = json_decode((string) $response->getBody(), true);

        self::assertSame(401, $response->getStatusCode());
        self::assertSame('unauthorized', $body['error']['code']);
        self::assertStringContainsString('Bearer', $response->getHeaderLine('WWW-Authenticate'));
        self::assertSame($response->getHeaderLine('X-Request-Id'), $body['error']['request_id']);
    }

    public function testMalformedAuthorizationHeaderReturns401(): void
    {
        $middleware = new BearerAuthMiddleware(static function (): ResourceServer {
            throw new RuntimeException('Resource server should not be resolved for a malformed header.');
        });
        $application = Application::withMiddleware($this->baseRouter(), [
            new RequestIdMiddleware(),
            $this->errorHandler(),
            $middleware,
        ]);
        $request = new ServerRequest('GET', 'http://localhost/api/v1/me', [
            'Authorization' => 'Basic dXNlcjpwYXNz',
        ]);

        $response = $application->handle($request);

        self::assertSame(401, $response->getStatusCode());
    }

    public function testInvalidJwtReturns401JsonError(): void
    {
        $validator = new class implements AuthorizationValidatorInterface {
            public function validateAuthorization(\Psr\Http\Message\ServerRequestInterface $request)
            {
                throw \League\OAuth2\Server\Exception\OAuthServerException::accessDenied();
            }
        };
        $resourceServer = $this->resourceServerWithValidator($validator);
        $middleware = new BearerAuthMiddleware(static fn (): ResourceServer => $resourceServer);
        $application = Application::withMiddleware($this->baseRouter(), [
            new RequestIdMiddleware(),
            $this->errorHandler(),
            $middleware,
        ]);
        $request = new ServerRequest('GET', 'http://localhost/api/v1/me', [
            'Authorization' => 'Bearer not-a-valid-token',
        ]);

        $response = $application->handle($request);
        $body = json_decode((string) $response->getBody(), true);

        self::assertSame(401, $response->getStatusCode());
        self::assertSame('invalid_token', $body['error']['code']);
    }

    public function testValidTokenAttributesReachHandler(): void
    {
        $validator = new class implements AuthorizationValidatorInterface {
            public function validateAuthorization(\Psr\Http\Message\ServerRequestInterface $request)
            {
                return $request->withAttribute('oauth_user_id', '42');
            }
        };
        $resourceServer = $this->resourceServerWithValidator($validator);
        $middleware = new BearerAuthMiddleware(static fn (): ResourceServer => $resourceServer);
        $router = new Router();
        $router->add('GET', '/api/v1/me', static function ($request): Response {
            return new Response(200, [], (string) $request->getAttribute('oauth_user_id'));
        });
        $application = Application::withMiddleware($router, [
            new RequestIdMiddleware(),
            $this->errorHandler(),
            $middleware,
        ]);
        $request = new ServerRequest('GET', 'http://localhost/api/v1/me', [
            'Authorization' => 'Bearer anything',
        ]);

        $response = $application->handle($request);

        self::assertSame(200, $response->getStatusCode());
        self::assertSame('42', (string) $response->getBody());
    }

    public function testNonGetRequestsToApiReturn405BeforeAuthentication(): void
    {
        $middleware = new BearerAuthMiddleware(static function (): ResourceServer {
            throw new RuntimeException('Should not resolve resource server for blocked methods.');
        });
        $application = Application::withMiddleware($this->baseRouter(), [
            new RequestIdMiddleware(),
            $this->errorHandler(),
            new ApiMethodGuardMiddleware(),
            $middleware,
        ]);

        foreach (['POST', 'PUT', 'PATCH', 'DELETE', 'OPTIONS'] as $method) {
            $request = new ServerRequest($method, 'http://localhost/api/v1/users');
            $response = $application->handle($request);
            $body = json_decode((string) $response->getBody(), true);

            self::assertSame(405, $response->getStatusCode(), $method);
            self::assertSame('GET', $response->getHeaderLine('Allow'), $method);
            self::assertSame('method_not_allowed', $body['error']['code'], $method);
        }
    }

    public function testAuthRoutesStillAllowPost(): void
    {
        $application = Application::withMiddleware($this->baseRouter(), [
            new RequestIdMiddleware(),
            $this->errorHandler(),
            new ApiMethodGuardMiddleware(),
        ]);

        self::assertSame(200, $application->handle(
            new ServerRequest('POST', 'http://localhost/login')
        )->getStatusCode());
        self::assertSame(200, $application->handle(
            new ServerRequest('POST', 'http://localhost/oauth/token')
        )->getStatusCode());
    }

    public function testRateLimitReturns429WithRetryAfter(): void
    {
        $limiter = new InMemoryRateLimiter(1000000);
        $application = Application::withMiddleware($this->baseRouter(), [
            new RequestIdMiddleware(),
            $this->errorHandler(),
            new RateLimitMiddleware($limiter, 2, 60),
        ]);

        $request = new ServerRequest(
            'GET',
            'http://localhost/api/v1/me',
            [],
            null,
            '1.1',
            ['REMOTE_ADDR' => '203.0.113.10']
        );

        self::assertSame(200, $application->handle($request)->getStatusCode());
        self::assertSame(200, $application->handle($request)->getStatusCode());

        $limited = $application->handle($request);
        $body = json_decode((string) $limited->getBody(), true);

        self::assertSame(429, $limited->getStatusCode());
        self::assertSame('too_many_requests', $body['error']['code']);
        self::assertNotSame('', $limited->getHeaderLine('Retry-After'));
        self::assertGreaterThanOrEqual(1, (int) $limited->getHeaderLine('Retry-After'));
    }

    public function testHealthEndpointIsExemptFromRateLimit(): void
    {
        $limiter = new InMemoryRateLimiter(1000000);
        $application = Application::withMiddleware($this->baseRouter(), [
            new RequestIdMiddleware(),
            $this->errorHandler(),
            new RateLimitMiddleware($limiter, 1, 60),
        ]);
        $request = new ServerRequest(
            'GET',
            'http://localhost/health',
            [],
            null,
            '1.1',
            ['REMOTE_ADDR' => '203.0.113.10']
        );

        self::assertSame(200, $application->handle($request)->getStatusCode());
        self::assertSame(200, $application->handle($request)->getStatusCode());
    }
}
