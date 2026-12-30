<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Auth\OAuthFactory;
use App\Auth\PasswordVerifier;
use App\Auth\Repositories\ScopeRepository;
use App\Auth\TokenRevocationService;
use App\Core\Application;
use App\Core\ArraySessionStore;
use App\Core\Config;
use App\Core\CsrfTokenManager;
use App\Core\SessionStoreInterface;
use App\Repositories\ErpUserRepositoryInterface;
use App\Repositories\LoginAttemptRepositoryInterface;
use App\Support\InMemoryRateLimiter;
use App\Support\RateLimiterInterface;
use App\Auth\Repositories\AccessTokenRepository as DbAccessTokenRepository;
use App\Auth\Repositories\ClientRepository as DbClientRepository;
use App\Auth\Repositories\RefreshTokenRepository as DbRefreshTokenRepository;
use League\OAuth2\Server\AuthorizationServer;
use League\OAuth2\Server\CryptKey;
use League\OAuth2\Server\ResourceServer;
use Lcobucci\JWT\Configuration;
use Lcobucci\JWT\Signer\Key\InMemory;
use Lcobucci\JWT\Signer\Rsa\Sha256;
use Nyholm\Psr7\Response;
use Nyholm\Psr7\ServerRequest;
use PHPUnit\Framework\TestCase;
use Psr\Http\Message\ResponseInterface;
use Tests\Support\FakePasswordVerifier;
use Tests\Support\InMemoryAccessTokenRepository;
use Tests\Support\InMemoryAuthCodeRepository;
use Tests\Support\InMemoryClientRepository;
use Tests\Support\InMemoryErpUserRepository;
use Tests\Support\InMemoryLoginAttemptRepository;
use Tests\Support\InMemoryRefreshTokenRepository;
use Tests\Support\TestConfig;

final class OAuthFlowTest extends TestCase
{
    private const CLIENT_ID = 'frontend';
    private const REDIRECT_URI = 'https://app.example.test/callback';
    private const USER_ID = '42';
    private const PASSWORD = 'correct-password';

    private Config $config;
    private InMemoryClientRepository $clients;
    private InMemoryAccessTokenRepository $accessTokens;
    private InMemoryAuthCodeRepository $authCodes;
    private InMemoryRefreshTokenRepository $refreshTokens;
    private InMemoryErpUserRepository $users;
    private InMemoryLoginAttemptRepository $loginAttempts;
    private FakePasswordVerifier $passwordVerifier;
    private ArraySessionStore $session;
    private OAuthFactory $oauthFactory;

    protected function setUp(): void
    {
        $this->config = TestConfig::make();
        $this->clients = new InMemoryClientRepository();
        $this->clients->addClient(self::CLIENT_ID, 'Frontend App', [self::REDIRECT_URI], false);

        $this->accessTokens = new InMemoryAccessTokenRepository();
        $this->authCodes = new InMemoryAuthCodeRepository();
        $this->refreshTokens = new InMemoryRefreshTokenRepository();
        $this->users = new InMemoryErpUserRepository([
            ['id' => '42', 'username' => 'jane', 'password' => 'stored-hash', 'active' => true],
            ['id' => '43', 'username' => 'alice', 'password' => 'stored-hash', 'active' => true],
            ['id' => '44', 'username' => 'bob', 'password' => 'stored-hash', 'active' => true],
        ]);
        $this->loginAttempts = new InMemoryLoginAttemptRepository();
        $this->passwordVerifier = new FakePasswordVerifier(self::PASSWORD, 'stored-hash');
        $this->session = new ArraySessionStore();

        $this->oauthFactory = new OAuthFactory(
            $this->config,
            $this->clients,
            $this->accessTokens,
            $this->authCodes,
            $this->refreshTokens,
            new ScopeRepository()
        );
    }

    private function buildApplication(): Application
    {
        $basePath = dirname(__DIR__, 2);
        $buildContainer = require $basePath . '/bootstrap/container.php';

        $container = $buildContainer($this->config, $basePath, [
            ErpUserRepositoryInterface::class => $this->users,
            PasswordVerifier::class => $this->passwordVerifier,
            LoginAttemptRepositoryInterface::class => $this->loginAttempts,
            SessionStoreInterface::class => $this->session,
            RateLimiterInterface::class => new InMemoryRateLimiter(1000000),
            OAuthFactory::class => $this->oauthFactory,
            DbClientRepository::class => $this->clients,
            DbAccessTokenRepository::class => $this->accessTokens,
            DbRefreshTokenRepository::class => $this->refreshTokens,
        ]);

        $buildApplication = require $basePath . '/bootstrap/application.php';

        return $buildApplication($container, $basePath);
    }

    private function get(Application $app, string $path, array $query = [], array $headers = []): ResponseInterface
    {
        $uri = 'http://localhost' . $path;
        if ($query !== []) {
            $uri .= '?' . http_build_query($query);
        }

        $request = (new ServerRequest(
            'GET',
            $uri,
            $headers,
            null,
            '1.1',
            ['REMOTE_ADDR' => '127.0.0.1']
        ))->withQueryParams($query);

        return $app->handle($request);
    }

    private function postForm(
        Application $app,
        string $path,
        array $fields,
        array $headers = []
    ): ResponseInterface {
        $request = (new ServerRequest(
            'POST',
            'http://localhost' . $path,
            array_merge(['Content-Type' => 'application/x-www-form-urlencoded'], $headers),
            null,
            '1.1',
            ['REMOTE_ADDR' => '127.0.0.1']
        ))->withParsedBody($fields);

        return $app->handle($request);
    }

    private function extractCsrf(string $html): string
    {
        preg_match('/name="_csrf" value="([a-f0-9]{64})"/', $html, $matches);

        return $matches[1] ?? '';
    }

    private function authorizeParams(string $verifier): array
    {
        $challenge = rtrim(strtr(base64_encode(hash('sha256', $verifier, true)), '+/', '-_'), '=');

        return [
            'response_type' => 'code',
            'client_id' => self::CLIENT_ID,
            'redirect_uri' => self::REDIRECT_URI,
            'state' => 'state-123',
            'code_challenge' => $challenge,
            'code_challenge_method' => 'S256',
        ];
    }

    /**
     * @return array{access_token: string, refresh_token: string, expires_in: int}
     */
    private function completeAuthorizationCodeFlow(
        Application $app
    ): array {
        $loginResponse = $this->postForm($app, '/login', [
            'user_login' => 'jane',
            'password' => self::PASSWORD,
        ]);
        self::assertSame(200, $loginResponse->getStatusCode());
        $tokens = json_decode((string) $loginResponse->getBody(), true);

        self::assertIsArray($tokens);
        self::assertSame('Bearer', $tokens['token_type'] ?? null);
        self::assertIsString($tokens['access_token'] ?? null);
        self::assertIsString($tokens['refresh_token'] ?? null);
        self::assertIsInt($tokens['expires_in'] ?? null);
        self::assertGreaterThan(850, $tokens['expires_in']);
        self::assertLessThanOrEqual(900, $tokens['expires_in']);

        return [
            'access_token' => $tokens['access_token'],
            'refresh_token' => $tokens['refresh_token'],
            'expires_in' => $tokens['expires_in'],
            'code' => $callbackQuery['code'],
            'verifier' => $verifier,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function decodeJwt(string $jwt): array
    {
        $parts = explode('.', $jwt);
        self::assertCount(3, $parts);

        $decoded = json_decode((string) base64_decode(strtr($parts[1], '-_', '+/')), true);
        self::assertIsArray($decoded);

        return $decoded;
    }

    public function testLoginIssuesPersistedTokens(): void
    {
        $app = $this->buildApplication();
        $flow = $this->completeAuthorizationCodeFlow($app);
        $claims = $this->decodeJwt($flow['access_token']);

        self::assertSame(self::USER_ID, $claims['sub'] ?? null);
        self::assertSame([self::CLIENT_ID], (array) ($claims['aud'] ?? []));
        self::assertSame([], (array) ($claims['scopes'] ?? []));
        self::assertArrayHasKey('jti', $claims);

        self::assertArrayHasKey((string) $claims['jti'], $this->accessTokens->tokens);
        self::assertCount(1, $this->refreshTokens->tokens);
    }

    public function testFullApplicationPipelineWithTokenPaginationAndErrors(): void
    {
        $app = $this->buildApplication();

        $missingToken = $this->get($app, '/api/v1/me');
        $missingBody = json_decode((string) $missingToken->getBody(), true);
        self::assertSame(401, $missingToken->getStatusCode());
        self::assertSame('unauthorized', $missingBody['error']['code'] ?? null);
        self::assertNotSame('', $missingBody['error']['request_id'] ?? '');

        $invalidToken = $this->get($app, '/api/v1/me', [], ['Authorization' => 'Bearer not-a-jwt']);
        $invalidBody = json_decode((string) $invalidToken->getBody(), true);
        self::assertSame(401, $invalidToken->getStatusCode());
        self::assertSame('invalid_token', $invalidBody['error']['code'] ?? null);

        $expiredToken = $this->get($app, '/api/v1/me', [], [
            'Authorization' => 'Bearer ' . $this->expiredJwt(),
        ]);
        $expiredBody = json_decode((string) $expiredToken->getBody(), true);
        self::assertSame(401, $expiredToken->getStatusCode());
        self::assertSame('invalid_token', $expiredBody['error']['code'] ?? null);

        $postApi = $this->postForm($app, '/api/v1/users', []);
        self::assertSame(405, $postApi->getStatusCode());
        self::assertSame('GET', $postApi->getHeaderLine('Allow'));

        $preflight = $app->handle(new ServerRequest(
            'OPTIONS',
            'http://localhost/api/v1/users',
            [
                'Origin' => 'https://app.example.test',
                'Access-Control-Request-Method' => 'GET',
            ],
            null,
            '1.1',
            ['REMOTE_ADDR' => '127.0.0.1']
        ));
        self::assertSame(204, $preflight->getStatusCode());
        self::assertSame('https://app.example.test', $preflight->getHeaderLine('Access-Control-Allow-Origin'));

        $badPreflight = $app->handle(new ServerRequest(
            'OPTIONS',
            'http://localhost/api/v1/users',
            ['Origin' => 'https://evil.example'],
            null,
            '1.1',
            ['REMOTE_ADDR' => '127.0.0.1']
        ));
        self::assertSame(403, $badPreflight->getStatusCode());

        $flow = $this->completeAuthorizationCodeFlow($app);
        $authHeaders = ['Authorization' => 'Bearer ' . $flow['access_token']];

        $me = $this->get($app, '/api/v1/me', [], $authHeaders);
        $meBody = json_decode((string) $me->getBody(), true);
        self::assertSame(200, $me->getStatusCode());
        self::assertSame(['data' => ['id' => '42', 'username' => 'jane']], $meBody);

        $firstPage = $this->get($app, '/api/v1/users', [
            'page' => '1',
            'per_page' => '2',
            'sort' => 'username',
        ], $authHeaders);
        $firstBody = json_decode((string) $firstPage->getBody(), true);

        self::assertSame(200, $firstPage->getStatusCode());
        self::assertSame([
            ['id' => '43', 'username' => 'alice'],
            ['id' => '44', 'username' => 'bob'],
        ], $firstBody['data']);
        self::assertSame(
            ['page' => 1, 'per_page' => 2, 'total' => 3, 'total_pages' => 2],
            $firstBody['meta']
        );

        $secondPage = $this->get($app, '/api/v1/users', [
            'page' => '2',
            'per_page' => '2',
            'sort' => '-username',
        ], $authHeaders);
        $secondBody = json_decode((string) $secondPage->getBody(), true);
        self::assertSame([['id' => '43', 'username' => 'alice']], $secondBody['data']);
        self::assertSame(
            ['page' => 2, 'per_page' => 2, 'total' => 3, 'total_pages' => 2],
            $secondBody['meta']
        );

        $tooLarge = $this->get($app, '/api/v1/users', ['per_page' => '101'], $authHeaders);
        $tooLargeBody = json_decode((string) $tooLarge->getBody(), true);
        self::assertSame(400, $tooLarge->getStatusCode());
        self::assertSame('validation_failed', $tooLargeBody['error']['code'] ?? null);
        self::assertSame('per_page must be 1-100', $tooLargeBody['error']['message'] ?? null);

        $badSort = $this->get($app, '/api/v1/users', ['sort' => 'password'], $authHeaders);
        self::assertSame(400, $badSort->getStatusCode());

        $corsActual = $this->get($app, '/api/v1/me', [], array_merge($authHeaders, [
            'Origin' => 'https://app.example.test',
        ]));
        self::assertSame('https://app.example.test', $corsActual->getHeaderLine('Access-Control-Allow-Origin'));
        self::assertStringContainsString('Origin', $corsActual->getHeaderLine('Vary'));
        self::assertNotSame('', $corsActual->getHeaderLine('X-Request-Id'));
    }

    public function testEndpointMatrixForAuthMethodsAndPaginationLimits(): void
    {
        $app = $this->buildApplication();

        foreach (['/api/v1/me', '/api/v1/users', '/health'] as $path) {
            $response = $this->postForm($app, $path, []);
            $body = json_decode((string) $response->getBody(), true);

            self::assertSame(405, $response->getStatusCode(), $path);
            self::assertSame('GET', $response->getHeaderLine('Allow'), $path);
            self::assertSame('method_not_allowed', $body['error']['code'] ?? null, $path);
            self::assertNotSame('', $body['error']['request_id'] ?? '', $path);
        }

        $getToken = $this->get($app, '/oauth/token');
        $getTokenBody = json_decode((string) $getToken->getBody(), true);
        self::assertSame(405, $getToken->getStatusCode());
        self::assertSame('POST', $getToken->getHeaderLine('Allow'));
        self::assertSame('method_not_allowed', $getTokenBody['error']['code'] ?? null);

        foreach (['/api/v1/me', '/api/v1/users'] as $path) {
            $missingToken = $this->get($app, $path);
            $missingBody = json_decode((string) $missingToken->getBody(), true);

            self::assertSame(401, $missingToken->getStatusCode(), $path);
            self::assertSame('unauthorized', $missingBody['error']['code'] ?? null, $path);
            self::assertStringContainsString('Bearer', $missingToken->getHeaderLine('WWW-Authenticate'), $path);
        }

        $flow = $this->completeAuthorizationCodeFlow($app);
        $headers = ['Authorization' => 'Bearer ' . $flow['access_token']];

        $maxPage = $this->get($app, '/api/v1/users', ['per_page' => '100'], $headers);
        $maxBody = json_decode((string) $maxPage->getBody(), true);
        self::assertSame(200, $maxPage->getStatusCode());
        self::assertCount(3, $maxBody['data']);
        self::assertSame(100, $maxBody['meta']['per_page']);
        self::assertSame(1, $maxBody['meta']['total_pages']);

        $overLimit = $this->get($app, '/api/v1/users', ['per_page' => '101'], $headers);
        self::assertSame(400, $overLimit->getStatusCode());
    }

    public function testLoginGetReturnsMethodNotAllowed(): void
    {
        $app = $this->buildApplication();

        $response = $this->get($app, '/login');
        self::assertSame(405, $response->getStatusCode());
        self::assertSame('POST', $response->getHeaderLine('Allow'));
    }

    public function testRefreshTokenRotationAndReplayRejection(): void
    {
        $app = $this->buildApplication();
        $flow = $this->completeAuthorizationCodeFlow($app);
        $oldClaims = $this->decodeJwt($flow['access_token']);

        $refresh = $this->postForm($app, '/oauth/token', [
            'grant_type' => 'refresh_token',
            'client_id' => self::CLIENT_ID,
            'refresh_token' => $flow['refresh_token'],
        ]);
        $refreshed = json_decode((string) $refresh->getBody(), true);

        self::assertSame(200, $refresh->getStatusCode());
        self::assertNotSame($flow['access_token'], $refreshed['access_token'] ?? null);
        self::assertNotSame($flow['refresh_token'], $refreshed['refresh_token'] ?? null);
        self::assertTrue($this->accessTokens->isAccessTokenRevoked((string) $oldClaims['jti']));
        self::assertCount(1, $this->refreshTokens->revoked);

        $newMe = $this->get($app, '/api/v1/me', [], [
            'Authorization' => 'Bearer ' . $refreshed['access_token'],
        ]);
        self::assertSame(200, $newMe->getStatusCode());

        $replay = $this->postForm($app, '/oauth/token', [
            'grant_type' => 'refresh_token',
            'client_id' => self::CLIENT_ID,
            'refresh_token' => $flow['refresh_token'],
        ]);
        $replayBody = json_decode((string) $replay->getBody(), true);
        self::assertSame(401, $replay->getStatusCode());
        self::assertSame('invalid_request', $replayBody['error'] ?? null);
    }

    public function testRevocationInvalidatesRefreshAndAccessTokens(): void
    {
        $app = $this->buildApplication();
        $flow = $this->completeAuthorizationCodeFlow($app);
        $claims = $this->decodeJwt($flow['access_token']);
        $refreshId = (string) array_key_first($this->refreshTokens->tokens);

        $revokeRefresh = $this->postForm($app, '/oauth/revoke', [
            'client_id' => self::CLIENT_ID,
            'token' => $flow['refresh_token'],
        ]);
        self::assertSame(200, $revokeRefresh->getStatusCode());
        self::assertSame('', (string) $revokeRefresh->getBody());
        self::assertTrue($this->refreshTokens->isRefreshTokenRevoked($refreshId));

        $revokeAccess = $this->postForm($app, '/oauth/revoke', [
            'client_id' => self::CLIENT_ID,
            'token' => $flow['access_token'],
        ]);
        self::assertSame(200, $revokeAccess->getStatusCode());
        self::assertTrue($this->accessTokens->isAccessTokenRevoked((string) $claims['jti']));

        $afterRevoke = $this->get($app, '/api/v1/me', [], [
            'Authorization' => 'Bearer ' . $flow['access_token'],
        ]);
        $afterBody = json_decode((string) $afterRevoke->getBody(), true);
        self::assertSame(401, $afterRevoke->getStatusCode());
        self::assertSame('invalid_token', $afterBody['error']['code'] ?? null);

        $unknown = $this->postForm($app, '/oauth/revoke', [
            'client_id' => self::CLIENT_ID,
            'token' => 'not-a-real-token',
        ]);
        self::assertSame(200, $unknown->getStatusCode());
    }

    public function testRevocationRequiresClientAndToken(): void
    {
        $app = $this->buildApplication();

        $noClient = $this->postForm($app, '/oauth/revoke', ['token' => 'abc']);
        $noClientBody = json_decode((string) $noClient->getBody(), true);
        self::assertSame(400, $noClient->getStatusCode());
        self::assertSame('invalid_request', $noClientBody['error'] ?? null);

        $badClient = $this->postForm($app, '/oauth/revoke', [
            'client_id' => 'unknown-client',
            'token' => 'abc',
        ]);
        $badClientBody = json_decode((string) $badClient->getBody(), true);
        self::assertSame(401, $badClient->getStatusCode());
        self::assertSame('invalid_client', $badClientBody['error'] ?? null);

        $noToken = $this->postForm($app, '/oauth/revoke', ['client_id' => self::CLIENT_ID]);
        self::assertSame(400, $noToken->getStatusCode());
    }

    public function testConfidentialClientMustProvideSecretWhenRefreshing(): void
    {
        $this->clients->addClient(
            'confidential-client',
            'Confidential App',
            [self::REDIRECT_URI],
            true,
            true,
            'super-secret'
        );
        $app = $this->buildApplication();

        $noSecret = $this->postForm($app, '/oauth/token', [
            'grant_type' => 'refresh_token',
            'client_id' => 'confidential-client',
            'refresh_token' => 'irrelevant',
        ]);
        $body = json_decode((string) $noSecret->getBody(), true);
        self::assertSame(401, $noSecret->getStatusCode());
        self::assertSame('invalid_client', $body['error'] ?? null);
    }

    private function expiredJwt(): string
    {
        $privateKey = (string) file_get_contents(TestConfig::keys()['private']);
        $configuration = Configuration::forAsymmetricSigner(
            new Sha256(),
            InMemory::plainText($privateKey),
            InMemory::plainText('empty', 'empty')
        );
        $issuedAt = new \DateTimeImmutable('-2 hours');

        return $configuration->builder()
            ->permittedFor(self::CLIENT_ID)
            ->identifiedBy('expired-token-id')
            ->issuedAt($issuedAt)
            ->canOnlyBeUsedAfter($issuedAt)
            ->expiresAt($issuedAt->modify('+1 minute'))
            ->relatedTo(self::USER_ID)
            ->withClaim('scopes', [])
            ->getToken($configuration->signer(), $configuration->signingKey())
            ->toString();
    }
}
