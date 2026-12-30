<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Core\Application;
use App\Core\Router;
use App\Exceptions\HttpException;
use App\Middleware\ErrorHandlerMiddleware;
use App\Middleware\RequestIdMiddleware;
use App\Support\Logger;
use League\OAuth2\Server\Exception\OAuthServerException;
use Nyholm\Psr7\Response;
use Nyholm\Psr7\ServerRequest;
use PHPUnit\Framework\TestCase;
use RuntimeException;

final class ErrorHandlerMiddlewareTest extends TestCase
{
    private string $logFile;

    protected function setUp(): void
    {
        $this->logFile = sys_get_temp_dir() . '/erp-api-error-test-' . bin2hex(random_bytes(4)) . '.log';
    }

    protected function tearDown(): void
    {
        if (is_file($this->logFile)) {
            unlink($this->logFile);
        }
    }

    private function application(Router $router, bool $debug = false): Application
    {
        return Application::withMiddleware($router, [
            new RequestIdMiddleware(),
            new ErrorHandlerMiddleware(new Logger($this->logFile), $debug),
        ]);
    }

    public function testHttpExceptionUsesErrorFormatWithRequestId(): void
    {
        $router = new Router();
        $router->add('GET', '/bad', static function (): Response {
            throw HttpException::badRequest('validation_failed', 'per_page must be 1-100');
        });

        $response = $this->application($router)->handle(new ServerRequest('GET', 'http://localhost/bad'));
        $body = json_decode((string) $response->getBody(), true);

        self::assertSame(400, $response->getStatusCode());
        self::assertSame('application/json; charset=utf-8', $response->getHeaderLine('Content-Type'));
        self::assertSame('validation_failed', $body['error']['code']);
        self::assertSame('per_page must be 1-100', $body['error']['message']);
        self::assertSame($response->getHeaderLine('X-Request-Id'), $body['error']['request_id']);
        self::assertNotSame('', $body['error']['request_id']);
    }

    public function testUnexpectedErrorHidesDetailsWhenDebugIsFalse(): void
    {
        $router = new Router();
        $router->add('GET', '/boom', static function (): Response {
            throw new RuntimeException('SQLSTATE [42S02] password=secret');
        });

        $response = $this->application($router, false)->handle(new ServerRequest('GET', 'http://localhost/boom'));
        $body = (string) $response->getBody();
        $log = (string) file_get_contents($this->logFile);

        self::assertSame(500, $response->getStatusCode());
        self::assertStringContainsString('server_error', $body);
        self::assertStringContainsString('An internal error occurred.', $body);
        self::assertStringNotContainsString('SQLSTATE', $body);
        self::assertStringNotContainsString('password=secret', $body);
        self::assertStringContainsString('unhandled_exception', $log);
        self::assertStringNotContainsString('password=secret', $log);
        self::assertStringContainsString('[REDACTED]', $log);
    }

    public function testUnexpectedErrorShowsDetailsWhenDebugIsTrueButStillRedactsLogs(): void
    {
        $router = new Router();
        $router->add('GET', '/boom', static function (): Response {
            throw new RuntimeException('Detailed failure password=secret');
        });

        $response = $this->application($router, true)->handle(new ServerRequest('GET', 'http://localhost/boom'));
        $log = (string) file_get_contents($this->logFile);

        self::assertSame(500, $response->getStatusCode());
        self::assertStringContainsString('Detailed failure', (string) $response->getBody());
        self::assertStringNotContainsString('password=secret', $log);
        self::assertStringContainsString('[REDACTED]', $log);
    }

    public function testOAuthExceptionUsesStandardOAuthErrorFormat(): void
    {
        $router = new Router();
        $router->add('POST', '/oauth/token', static function (): Response {
            throw OAuthServerException::invalidRequest('code');
        });

        $response = $this->application($router)->handle(new ServerRequest('POST', 'http://localhost/oauth/token'));
        $body = json_decode((string) $response->getBody(), true);

        self::assertSame(400, $response->getStatusCode());
        self::assertSame('invalid_request', $body['error']);
        self::assertArrayHasKey('error_description', $body);
        self::assertArrayHasKey('hint', $body);
        self::assertArrayNotHasKey('message', $body);
        self::assertArrayNotHasKey('request_id', $body);
    }

    public function testOAuthRedirectErrorsAreRedirects(): void
    {
        $router = new Router();
        $router->add('GET', '/oauth/authorize', static function (): Response {
            throw OAuthServerException::invalidScope('bad', 'https://client.example/callback');
        });

        $request = new ServerRequest('GET', 'http://localhost/oauth/authorize');
        $response = $this->application($router)->handle($request);

        self::assertSame(302, $response->getStatusCode());
        self::assertStringStartsWith('https://client.example/callback?', $response->getHeaderLine('Location'));
        self::assertStringContainsString('error=invalid_scope', $response->getHeaderLine('Location'));
    }

    public function testOAuthServerErrorIsSanitizedWhenDebugIsFalse(): void
    {
        $router = new Router();
        $router->add('POST', '/oauth/token', static function (): Response {
            throw OAuthServerException::serverError('sensitive internal hint');
        });

        $response = $this->application($router, false)->handle(
            new ServerRequest('POST', 'http://localhost/oauth/token')
        );
        $body = (string) $response->getBody();

        self::assertSame(500, $response->getStatusCode());
        self::assertStringContainsString('server_error', $body);
        self::assertStringNotContainsString('sensitive internal hint', $body);
        self::assertStringContainsString('oauth_server_error', (string) file_get_contents($this->logFile));
    }
}
