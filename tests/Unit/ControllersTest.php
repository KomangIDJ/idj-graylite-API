<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Controllers\HealthController;
use App\Controllers\MeController;
use App\Controllers\UsersController;
use App\Core\Database;
use App\Exceptions\HttpException;
use App\Services\UsersService;
use App\Support\Logger;
use App\Support\Paginator;
use Nyholm\Psr7\ServerRequest;
use PHPUnit\Framework\TestCase;
use RuntimeException;
use Tests\Support\InMemoryErpUserRepository;
use Tests\Support\TestConfig;

final class ControllersTest extends TestCase
{
    private string $logFile;

    protected function setUp(): void
    {
        $this->logFile = sys_get_temp_dir() . '/erp-api-controllers-test-' . bin2hex(random_bytes(4)) . '.log';
    }

    protected function tearDown(): void
    {
        if (is_file($this->logFile)) {
            unlink($this->logFile);
        }
    }

    public function testHealthReturnsOkWhenDatabaseResponds(): void
    {
        $database = new class (TestConfig::make()) extends Database {
            public function healthCheck(): bool
            {
                return true;
            }
        };
        $controller = new HealthController($database, new Logger($this->logFile));

        $response = $controller->handle(new ServerRequest('GET', 'http://localhost/health'));
        $body = json_decode((string) $response->getBody(), true);

        self::assertSame(200, $response->getStatusCode());
        self::assertSame(['status' => 'ok', 'database' => 'ok'], $body);
    }

    public function testHealthHidesDatabaseFailureAndLogsSafely(): void
    {
        $database = new class (TestConfig::make()) extends Database {
            public function healthCheck(): bool
            {
                throw new RuntimeException('connection failed; Password=secret');
            }
        };
        $controller = new HealthController($database, new Logger($this->logFile));
        $request = (new ServerRequest('GET', 'http://localhost/health'))->withAttribute('request_id', 'req-123');

        try {
            $controller->handle($request);
            self::fail('Expected server error.');
        } catch (HttpException $exception) {
            self::assertSame(500, $exception->getStatus());
            self::assertSame('database_unavailable', $exception->getErrorCode());
            self::assertSame('Database is unavailable', $exception->getMessage());
        }

        $log = (string) file_get_contents($this->logFile);
        self::assertStringContainsString('req-123', $log);
        self::assertStringNotContainsString('Password=secret', $log);
        self::assertStringContainsString('[REDACTED]', $log);
    }

    public function testMeReturnsCurrentActiveUser(): void
    {
        $repository = new InMemoryErpUserRepository([
            ['id' => '42', 'username' => 'jane', 'password' => 'hash', 'active' => true],
            ['id' => '7', 'username' => 'inactive', 'password' => 'hash', 'active' => false],
        ]);
        $controller = new MeController(new UsersService($repository));
        $request = (new ServerRequest('GET', 'http://localhost/api/v1/me'))
            ->withAttribute('oauth_user_id', '42');

        $response = $controller->handle($request);
        $body = json_decode((string) $response->getBody(), true);

        self::assertSame(200, $response->getStatusCode());
        self::assertSame(['data' => ['id' => '42', 'username' => 'jane']], $body);
    }

    public function testMeRejectsMissingOauthUser(): void
    {
        $controller = new MeController(new UsersService(new InMemoryErpUserRepository()));
        $request = new ServerRequest('GET', 'http://localhost/api/v1/me');

        try {
            $controller->handle($request);
            self::fail('Expected 401.');
        } catch (HttpException $exception) {
            self::assertSame(401, $exception->getStatus());
        }
    }

    public function testMeReturns404ForUnknownOrInactiveUser(): void
    {
        $repository = new InMemoryErpUserRepository([
            ['id' => '7', 'username' => 'inactive', 'password' => 'hash', 'active' => false],
        ]);
        $controller = new MeController(new UsersService($repository));

        foreach (['404', '7'] as $userId) {
            $request = (new ServerRequest('GET', 'http://localhost/api/v1/me'))
                ->withAttribute('oauth_user_id', $userId);

            try {
                $controller->handle($request);
                self::fail('Expected 404.');
            } catch (HttpException $exception) {
                self::assertSame(404, $exception->getStatus());
            }
        }
    }

    public function testUsersPaginatesAndReportsMeta(): void
    {
        $users = [];
        for ($i = 1; $i <= 30; $i++) {
            $users[] = [
                'id' => (string) $i,
                'username' => sprintf('user-%02d', $i),
                'password' => 'hash',
                'active' => true,
            ];
        }

        $repository = new InMemoryErpUserRepository($users);
        $paginator = new Paginator();
        $controller = new UsersController(new UsersService($repository), $paginator);
        $request = (new ServerRequest('GET', 'http://localhost/api/v1/users'))
            ->withQueryParams(['page' => '2', 'per_page' => '10', 'sort' => 'username']);

        $response = $controller->handle($request);
        $body = json_decode((string) $response->getBody(), true);

        self::assertSame(200, $response->getStatusCode());
        self::assertCount(10, $body['data']);
        self::assertSame('user-11', $body['data'][0]['username']);
        self::assertSame(
            ['page' => 2, 'per_page' => 10, 'total' => 30, 'total_pages' => 3],
            $body['meta']
        );
        self::assertSame(
            ['offset' => 10, 'limit' => 10, 'sortColumn' => 'username', 'direction' => 'ASC'],
            $repository->lastListArguments
        );
        self::assertArrayNotHasKey('password', $body['data'][0]);
    }

    public function testUsersRejectsInvalidPaginationAndSort(): void
    {
        $controller = new UsersController(
            new UsersService(new InMemoryErpUserRepository()),
            new Paginator()
        );

        $cases = [
            [['per_page' => '101'], 'per_page must be 1-100'],
            [['per_page' => '0'], 'per_page must be 1-100'],
            [['page' => '0'], 'page must be a positive integer'],
            [['sort' => 'password'], 'sort is not allowed'],
            [['sort' => '-password'], 'sort is not allowed'],
        ];

        foreach ($cases as [$query, $message]) {
            $request = (new ServerRequest('GET', 'http://localhost/api/v1/users'))->withQueryParams($query);

            try {
                $controller->handle($request);
                self::fail('Expected validation failure for ' . json_encode($query));
            } catch (HttpException $exception) {
                self::assertSame(400, $exception->getStatus());
                self::assertSame('validation_failed', $exception->getErrorCode());
                self::assertSame($message, $exception->getMessage());
            }
        }
    }
}
