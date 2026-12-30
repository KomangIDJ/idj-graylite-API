<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Auth\LoginService;
use App\Auth\OAuthFactory;
use App\Auth\Repositories\ScopeRepository;
use App\Controllers\LoginController;
use Nyholm\Psr7\ServerRequest;
use PHPUnit\Framework\TestCase;
use Tests\Support\FakePasswordVerifier;
use Tests\Support\InMemoryAccessTokenRepository;
use Tests\Support\InMemoryAuthCodeRepository;
use Tests\Support\InMemoryClientRepository;
use Tests\Support\InMemoryErpUserRepository;
use Tests\Support\InMemoryLoginAttemptRepository;
use Tests\Support\InMemoryRefreshTokenRepository;
use Tests\Support\TestConfig;

final class LoginControllerTest extends TestCase
{
    private const USERS = [
        [
            'id' => '42',
            'username' => 'jane',
            'password' => 'stored-hash',
            'active' => true,
        ],
    ];

    /**
     * @return array{
     *     controller: LoginController,
     *     attempts: InMemoryLoginAttemptRepository,
     *     accessTokens: InMemoryAccessTokenRepository,
     *     refreshTokens: InMemoryRefreshTokenRepository
     * }
     */
    private function makeController(int $maxAttempts = 3, ?InMemoryLoginAttemptRepository $attempts = null): array
    {
        $attempts ??= new InMemoryLoginAttemptRepository();
        $accessTokens = new InMemoryAccessTokenRepository();
        $refreshTokens = new InMemoryRefreshTokenRepository();
        $clients = new InMemoryClientRepository();
        $clients->addClient('frontend', 'Frontend App', ['https://app.example.test/callback'], false);

        $oauthFactory = new OAuthFactory(
            TestConfig::make(),
            $clients,
            $accessTokens,
            new InMemoryAuthCodeRepository(),
            $refreshTokens,
            new ScopeRepository()
        );

        $service = new LoginService(
            new InMemoryErpUserRepository(self::USERS),
            new FakePasswordVerifier(),
            $attempts,
            $maxAttempts,
            15
        );

        return [
            'controller' => new LoginController($service, $oauthFactory),
            'attempts' => $attempts,
            'accessTokens' => $accessTokens,
            'refreshTokens' => $refreshTokens,
        ];
    }

    private function postFormLogin(
        string $userLogin,
        string $password,
        string $loginField = 'user_login'
    ): ServerRequest {
        return (new ServerRequest(
            'POST',
            'http://localhost/login',
            ['Content-Type' => 'application/x-www-form-urlencoded'],
            null,
            '1.1',
            ['REMOTE_ADDR' => '127.0.0.1']
        ))
            ->withAttribute('request_id', 'req-test')
            ->withParsedBody([
                $loginField => $userLogin,
                'password' => $password,
            ]);
    }

    public function testPostWithFormCredentialsIssuesBearerAndRefreshTokens(): void
    {
        ['controller' => $controller, 'attempts' => $attempts] = $this->makeController();

        $response = $controller->handle($this->postFormLogin('jane', 'correct-password'));
        $payload = json_decode((string) $response->getBody(), true, 512, JSON_THROW_ON_ERROR);

        self::assertSame(200, $response->getStatusCode());
        self::assertSame('no-store', $response->getHeaderLine('Cache-Control'));
        self::assertSame('Bearer', $payload['token_type']);
        self::assertGreaterThan(0, $payload['expires_in']);
        self::assertNotEmpty($payload['access_token']);
        self::assertNotEmpty($payload['refresh_token']);
        self::assertSame(['id' => '42', 'username' => 'jane'], $payload['user']);
        self::assertCount(1, $attempts->attempts);
        self::assertTrue($attempts->attempts[0]['success']);
    }

    public function testPostWithJsonCredentialsIssuesBearerAndRefreshTokens(): void
    {
        ['controller' => $controller] = $this->makeController();

        $request = (new ServerRequest(
            'POST',
            'http://localhost/login',
            ['Content-Type' => 'application/json'],
            json_encode([
                'user_login' => 'jane',
                'password' => 'correct-password',
            ], JSON_THROW_ON_ERROR),
            '1.1',
            ['REMOTE_ADDR' => '127.0.0.1']
        ))->withAttribute('request_id', 'req-json');

        $response = $controller->handle($request);
        $payload = json_decode((string) $response->getBody(), true, 512, JSON_THROW_ON_ERROR);

        self::assertSame(200, $response->getStatusCode());
        self::assertSame('Bearer', $payload['token_type']);
        self::assertNotEmpty($payload['access_token']);
        self::assertNotEmpty($payload['refresh_token']);
        self::assertSame(['id' => '42', 'username' => 'jane'], $payload['user']);
    }

    public function testLegacyUsernameFieldIsStillAccepted(): void
    {
        ['controller' => $controller] = $this->makeController();

        $response = $controller->handle($this->postFormLogin('jane', 'correct-password', 'username'));
        $payload = json_decode((string) $response->getBody(), true, 512, JSON_THROW_ON_ERROR);

        self::assertSame(200, $response->getStatusCode());
        self::assertNotEmpty($payload['access_token']);
        self::assertSame('jane', $payload['user']['username']);
    }

    public function testPostWithWrongPasswordReturns401Json(): void
    {
        ['controller' => $controller, 'attempts' => $attempts] = $this->makeController();

        $response = $controller->handle($this->postFormLogin('jane', 'wrong-password'));
        $payload = json_decode((string) $response->getBody(), true, 512, JSON_THROW_ON_ERROR);

        self::assertSame(401, $response->getStatusCode());
        self::assertSame('invalid_credentials', $payload['error']['code']);
        self::assertSame('req-test', $payload['error']['request_id']);
        self::assertCount(1, $attempts->attempts);
        self::assertFalse($attempts->attempts[0]['success']);
    }

    public function testLockedOutUserGets429AndRetryAfterJson(): void
    {
        $attempts = new InMemoryLoginAttemptRepository();
        for ($i = 0; $i < 3; $i++) {
            $attempts->recordAttempt('jane', '127.0.0.1', false);
        }

        ['controller' => $controller] = $this->makeController(3, $attempts);

        $response = $controller->handle($this->postFormLogin('jane', 'correct-password'));
        $payload = json_decode((string) $response->getBody(), true, 512, JSON_THROW_ON_ERROR);

        self::assertSame(429, $response->getStatusCode());
        self::assertSame('900', $response->getHeaderLine('Retry-After'));
        self::assertSame('too_many_attempts', $payload['error']['code']);
        self::assertCount(3, $attempts->attempts);
    }
}
