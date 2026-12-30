<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Auth\Entities\AuthCodeEntity;
use App\Auth\Entities\ClientEntity;
use App\Auth\Entities\RefreshTokenEntity;
use App\Auth\Entities\ScopeEntity;
use App\Auth\FileStore;
use App\Auth\PasswordVerifier;
use App\Auth\Repositories\FileAccessTokenRepository;
use App\Auth\Repositories\FileAuthCodeRepository;
use App\Auth\Repositories\FileClientRepository;
use App\Auth\Repositories\FileRefreshTokenRepository;
use App\Core\Application;
use App\Core\ArraySessionStore;
use App\Core\SessionStoreInterface;
use App\Exceptions\ConfigurationException;
use App\Repositories\ErpUserRepositoryInterface;
use App\Repositories\FileLoginAttemptRepository;
use App\Repositories\LoginAttemptRepositoryInterface;
use App\Support\InMemoryRateLimiter;
use App\Support\RateLimiterInterface;
use DateTimeImmutable;
use League\OAuth2\Server\Exception\UniqueTokenIdentifierConstraintViolationException;
use Nyholm\Psr7\ServerRequest;
use PHPUnit\Framework\TestCase;
use RuntimeException;
use Tests\Support\FakePasswordVerifier;
use Tests\Support\InMemoryErpUserRepository;
use Tests\Support\TestConfig;

final class FileAuthStorageTest extends TestCase
{
    private string $tempDir;

    protected function setUp(): void
    {
        $this->tempDir = sys_get_temp_dir() . '/erp-file-auth-test-' . bin2hex(random_bytes(8));
    }

    protected function tearDown(): void
    {
        $this->removeDirectory($this->tempDir);
    }

    private function removeDirectory(string $directory): void
    {
        if (!is_dir($directory)) {
            return;
        }

        $entries = scandir($directory);
        if ($entries === false) {
            return;
        }

        foreach ($entries as $entry) {
            if ($entry === '.' || $entry === '..') {
                continue;
            }

            $path = $directory . DIRECTORY_SEPARATOR . $entry;
            if (is_dir($path)) {
                $this->removeDirectory($path);
            } else {
                @unlink($path);
            }
        }

        @rmdir($directory);
    }

    public function testFileStorePersistsWithPrivatePermissionsAndRejectsBadNames(): void
    {
        $store = new FileStore($this->tempDir);

        self::assertSame([], $store->read('clients'));

        $store->update('clients', static function (array &$data): void {
            $data['frontend'] = ['name' => 'Frontend'];
        });

        $reloaded = new FileStore($this->tempDir);
        self::assertSame(['frontend' => ['name' => 'Frontend']], $reloaded->read('clients'));

        $file = $this->tempDir . DIRECTORY_SEPARATOR . 'clients.json';
        self::assertFileExists($file);
        self::assertSame(0600, fileperms($file) & 0777);

        $this->expectException(RuntimeException::class);
        $store->read('../escape');
    }

    public function testFileClientRepositoryValidatesPublicConfidentialAndInactiveClients(): void
    {
        $store = new FileStore($this->tempDir);
        $store->update('clients', static function (array &$clients): void {
            $clients['public-app'] = [
                'client_id' => 'public-app',
                'name' => 'Public App',
                'secret_hash' => null,
                'is_confidential' => false,
                'is_active' => true,
                'redirect_uris' => ['https://b.example/cb', 'https://a.example/cb'],
            ];
            $clients['secret-app'] = [
                'client_id' => 'secret-app',
                'name' => 'Secret App',
                'secret_hash' => password_hash('top-secret', PASSWORD_DEFAULT),
                'is_confidential' => true,
                'is_active' => true,
                'redirect_uris' => ['https://secret.example/cb'],
            ];
            $clients['disabled-app'] = [
                'client_id' => 'disabled-app',
                'name' => 'Disabled App',
                'secret_hash' => null,
                'is_confidential' => false,
                'is_active' => false,
                'redirect_uris' => ['https://disabled.example/cb'],
            ];
        });

        $repo = new FileClientRepository($store);

        $public = $repo->getClientEntity('public-app');
        self::assertNotNull($public);
        self::assertSame('public-app', $public->getIdentifier());
        self::assertSame(['https://a.example/cb', 'https://b.example/cb'], $public->getRedirectUri());
        self::assertFalse($public->isConfidential());
        self::assertTrue($repo->validateClient('public-app', null, 'authorization_code'));

        self::assertTrue($repo->validateClient('secret-app', 'top-secret', 'authorization_code'));
        self::assertFalse($repo->validateClient('secret-app', 'wrong-secret', 'authorization_code'));
        self::assertFalse($repo->validateClient('secret-app', '', 'authorization_code'));
        self::assertFalse($repo->validateClient('secret-app', null, 'authorization_code'));

        self::assertNull($repo->getClientEntity('disabled-app'));
        self::assertFalse($repo->validateClient('disabled-app', null, 'authorization_code'));
        self::assertNull($repo->getClientEntity('missing-app'));
        self::assertFalse($repo->validateClient('missing-app', null, 'authorization_code'));
    }

    public function testFileAuthCodeRepositoryLifecycleAndUniqueness(): void
    {
        $store = new FileStore($this->tempDir);
        $repo = new FileAuthCodeRepository($store);
        $client = new ClientEntity('frontend', 'Frontend', ['https://app.example.test/callback'], false);

        self::assertTrue($repo->isAuthCodeRevoked('missing-code'));

        $code = new AuthCodeEntity();
        $code->setIdentifier('code-123');
        $code->setClient($client);
        $code->setUserIdentifier('42');
        $code->setExpiryDateTime(new DateTimeImmutable('+10 minutes'));
        $code->addScope(new ScopeEntity('read'));

        $repo->persistNewAuthCode($code);
        self::assertFalse($repo->isAuthCodeRevoked('code-123'));

        $repo->revokeAuthCode('code-123');
        self::assertTrue($repo->isAuthCodeRevoked('code-123'));

        $this->expectException(UniqueTokenIdentifierConstraintViolationException::class);
        $repo->persistNewAuthCode($code);
    }

    public function testFileAccessAndRefreshTokenRepositoriesLifecycleAndUniqueness(): void
    {
        $store = new FileStore($this->tempDir);
        $accessRepo = new FileAccessTokenRepository($store);
        $refreshRepo = new FileRefreshTokenRepository($store);
        $client = new ClientEntity('frontend', 'Frontend', ['https://app.example.test/callback'], false);

        self::assertFalse($accessRepo->isAccessTokenRevoked('missing-access'));
        self::assertTrue($refreshRepo->isRefreshTokenRevoked('missing-refresh'));

        $access = $accessRepo->getNewToken($client, [new ScopeEntity('read')], '42');
        $access->setIdentifier('access-1');
        $access->setExpiryDateTime(new DateTimeImmutable('+15 minutes'));
        $accessRepo->persistNewAccessToken($access);

        self::assertFalse($accessRepo->isAccessTokenRevoked('access-1'));
        $accessRepo->revokeAccessToken('access-1');
        self::assertTrue($accessRepo->isAccessTokenRevoked('access-1'));

        $refresh = new RefreshTokenEntity();
        $refresh->setIdentifier('refresh-1');
        $refresh->setAccessToken($access);
        $refresh->setExpiryDateTime(new DateTimeImmutable('+8 hours'));
        $refreshRepo->persistNewRefreshToken($refresh);

        self::assertFalse($refreshRepo->isRefreshTokenRevoked('refresh-1'));
        $refreshRepo->revokeRefreshToken('refresh-1');
        self::assertTrue($refreshRepo->isRefreshTokenRevoked('refresh-1'));

        try {
            $accessRepo->persistNewAccessToken($access);
            self::fail('Expected duplicate access token exception.');
        } catch (UniqueTokenIdentifierConstraintViolationException) {
            self::assertTrue(true);
        }

        $this->expectException(UniqueTokenIdentifierConstraintViolationException::class);
        $refreshRepo->persistNewRefreshToken($refresh);
    }

    public function testFileLoginAttemptRepositoryCountsRecentFailuresAndPrunesOldRows(): void
    {
        $store = new FileStore($this->tempDir);
        $store->update('login_attempts', static function (array &$attempts): void {
            $attempts[] = [
                'username' => 'alice',
                'ip_address' => '127.0.0.1',
                'success' => false,
                'attempted_at' => time() - 3600,
            ];
            $attempts[] = [
                'username' => 'alice',
                'ip_address' => '127.0.0.1',
                'success' => false,
                'attempted_at' => time() - 90000,
            ];
        });

        $repo = new FileLoginAttemptRepository($store);
        self::assertSame(0, $repo->countRecentFailures('alice', '127.0.0.1', 15));

        $repo->recordAttempt('alice', '127.0.0.1', false);
        $repo->recordAttempt('alice', '127.0.0.1', true);
        $repo->recordAttempt('alice', '10.0.0.1', false);
        $repo->recordAttempt('bob', '127.0.0.1', false);

        self::assertSame(1, $repo->countRecentFailures('alice', '127.0.0.1', 15));
        self::assertCount(5, $store->read('login_attempts'));
    }

    public function testContainerRejectsFileStorageInProduction(): void
    {
        $basePath = dirname(__DIR__, 2);
        $buildContainer = require $basePath . '/bootstrap/container.php';
        $config = TestConfig::make([
            'app' => ['env' => 'production'],
            'auth' => [
                'storage' => [
                    'driver' => 'file',
                    'path' => $this->tempDir,
                ],
            ],
        ]);

        $this->expectException(ConfigurationException::class);
        $this->expectExceptionMessage('local or testing');

        $buildContainer($config, $basePath);
    }

    public function testContainerRejectsUnsupportedAuthStorageDriver(): void
    {
        $basePath = dirname(__DIR__, 2);
        $buildContainer = require $basePath . '/bootstrap/container.php';
        $config = TestConfig::make([
            'auth' => [
                'storage' => [
                    'driver' => 'redis',
                    'path' => $this->tempDir,
                ],
            ],
        ]);

        $this->expectException(ConfigurationException::class);
        $this->expectExceptionMessage('Unsupported AUTH_STORAGE driver');

        $buildContainer($config, $basePath);
    }

    public function testFullOAuthPkceFlowWorksWithFileAuthStorage(): void
    {
        $store = new FileStore($this->tempDir);
        $store->update('clients', static function (array &$clients): void {
            $clients['frontend'] = [
                'client_id' => 'frontend',
                'name' => 'Frontend App',
                'secret_hash' => null,
                'is_confidential' => false,
                'is_active' => true,
                'redirect_uris' => ['https://app.example.test/callback'],
            ];
        });

        $basePath = dirname(__DIR__, 2);
        $buildContainer = require $basePath . '/bootstrap/container.php';
        $config = TestConfig::make([
            'app' => ['env' => 'local'],
            'auth' => [
                'storage' => [
                    'driver' => 'file',
                    'path' => $this->tempDir,
                ],
            ],
        ]);

        $session = new ArraySessionStore();
        $container = $buildContainer($config, $basePath, [
            ErpUserRepositoryInterface::class => new InMemoryErpUserRepository([
                ['id' => '42', 'username' => 'jane', 'password' => 'stored-hash', 'active' => true],
            ]),
            PasswordVerifier::class => new FakePasswordVerifier('correct-password', 'stored-hash'),
            SessionStoreInterface::class => $session,
            RateLimiterInterface::class => new InMemoryRateLimiter(1000),
        ]);

        self::assertInstanceOf(
            FileLoginAttemptRepository::class,
            $container->get(LoginAttemptRepositoryInterface::class)
        );

        /** @var callable $buildApplication */
        $buildApplication = require $basePath . '/bootstrap/application.php';
        /** @var Application $app */
        $app = $buildApplication($container, $basePath);

        $loginResponse = $app->handle((new ServerRequest(
            'POST',
            'http://localhost/login',
            ['Content-Type' => 'application/json'],
            json_encode([
                'user_login' => 'jane',
                'password' => 'correct-password',
            ], JSON_THROW_ON_ERROR),
            '1.1',
            ['REMOTE_ADDR' => '127.0.0.1']
        )));
        self::assertSame(200, $loginResponse->getStatusCode());
        $tokens = json_decode((string) $loginResponse->getBody(), true);
        $accessToken = $tokens['access_token'] ?? '';
        $refreshToken = $tokens['refresh_token'] ?? '';
        self::assertNotSame('', $accessToken);
        self::assertNotSame('', $refreshToken);

        $me = $app->handle(new ServerRequest(
            'GET',
            'http://localhost/api/v1/me',
            ['Authorization' => 'Bearer ' . $accessToken]
        ));
        self::assertSame(200, $me->getStatusCode());
        self::assertSame(
            ['data' => ['id' => '42', 'username' => 'jane']],
            json_decode((string) $me->getBody(), true)
        );

        $revoke = $app->handle((new ServerRequest(
            'POST',
            'http://localhost/oauth/revoke',
            ['Content-Type' => 'application/x-www-form-urlencoded']
        ))->withParsedBody([
            'client_id' => 'frontend',
            'token' => $accessToken,
        ]));
        self::assertSame(200, $revoke->getStatusCode());

        $meAfterRevoke = $app->handle(new ServerRequest(
            'GET',
            'http://localhost/api/v1/me',
            ['Authorization' => 'Bearer ' . $accessToken]
        ));
        self::assertSame(401, $meAfterRevoke->getStatusCode());

        self::assertFileExists($this->tempDir . '/login_attempts.json');
        self::assertFileExists($this->tempDir . '/access_tokens.json');
        self::assertFileExists($this->tempDir . '/refresh_tokens.json');
    }
}
