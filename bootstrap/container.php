<?php

declare(strict_types=1);

use App\Auth\FileStore;
use App\Auth\LoginService;
use App\Auth\OAuthFactory;
use App\Auth\PasswordVerifier;
use App\Auth\Repositories\AccessTokenRepository;
use App\Auth\Repositories\AuthCodeRepository;
use App\Auth\Repositories\ClientRepository;
use App\Auth\Repositories\FileAccessTokenRepository;
use App\Auth\Repositories\FileAuthCodeRepository;
use App\Auth\Repositories\FileClientRepository;
use App\Auth\Repositories\FileRefreshTokenRepository;
use App\Auth\Repositories\RefreshTokenRepository;
use App\Auth\Repositories\ScopeRepository;
use App\Auth\TokenRevocationService;
use App\Controllers\AuthorizeController;
use App\Controllers\HealthController;
use App\Controllers\HomeController;
use App\Controllers\LoginController;
use App\Controllers\MeController;
use App\Controllers\RevokeController;
use App\Controllers\TokenController;
use App\Controllers\UsersController;
use App\Controllers\SalesController;
use App\Repositories\SalesRepository;
use App\Services\SalesService;
use App\Core\Config;
use App\Core\Container;
use App\Core\CsrfTokenManager;
use App\Core\Database;
use App\Core\NativeSessionStore;
use App\Core\SessionStoreInterface;
use App\Exceptions\ConfigurationException;
use App\Repositories\ErpUserRepository;
use App\Repositories\ErpUserRepositoryInterface;
use App\Repositories\FileLoginAttemptRepository;
use App\Repositories\LoginAttemptRepository;
use App\Repositories\LoginAttemptRepositoryInterface;
use App\Services\UsersService;
use App\Support\FileRateLimiter;
use App\Support\Logger;
use App\Support\Paginator;
use App\Support\RateLimiterInterface;
use League\OAuth2\Server\AuthorizationServer;
use League\OAuth2\Server\ResourceServer;

// $overrides maps service id => instance, or id => closure(Container): mixed factory.
return static function (Config $config, string $basePath, array $overrides = []): Container {
    $authDriver = strtolower(trim((string) $config->get('auth.storage.driver', 'database')));
    $appEnv = strtolower(trim((string) $config->get('app.env', 'production')));

    if ($authDriver === 'file') {
        if (!in_array($appEnv, ['local', 'testing'], true)) {
            throw new ConfigurationException(
                'File auth storage is only allowed in local or testing environments.'
            );
        }
    } elseif ($authDriver !== 'database') {
        throw new ConfigurationException(
            sprintf('Unsupported AUTH_STORAGE driver "%s".', $authDriver)
        );
    }

    $container = new Container();

    $container->instance(Config::class, $config);

    $container->singleton(Logger::class, static function () use ($config, $basePath): Logger {
        return new Logger((string) $config->get('app.log_path', $basePath . '/storage/logs/app.log'));
    });

    $container->singleton(Database::class, static fn (): Database => new Database($config));
    $container->singleton(Paginator::class, static fn (): Paginator => new Paginator());
    $container->singleton(CsrfTokenManager::class, static fn (): CsrfTokenManager => new CsrfTokenManager());
    $container->singleton(
        SessionStoreInterface::class,
        static fn (): SessionStoreInterface => new NativeSessionStore()
    );
    $container->singleton(
        RateLimiterInterface::class,
        static fn (): RateLimiterInterface => new FileRateLimiter(
            (string) $config->get('app.rate_limit.storage_path', $basePath . '/storage/rate_limit')
        )
    );

    $container->singleton(
        ErpUserRepositoryInterface::class,
        static fn (Container $c): ErpUserRepositoryInterface => new ErpUserRepository(
            $c->get(Database::class),
            (array) $config->get('erp.users_columns', [])
        )
    );
    $container->singleton(
        FileStore::class,
        static fn (): FileStore => new FileStore(
            (string) $config->get('auth.storage.path', $basePath . '/storage/auth')
        )
    );
    $container->singleton(
        LoginAttemptRepositoryInterface::class,
        static fn (Container $c): LoginAttemptRepositoryInterface => $authDriver === 'file'
            ? new FileLoginAttemptRepository($c->get(FileStore::class))
            : new LoginAttemptRepository($c->get(Database::class))
    );
    $container->singleton(PasswordVerifier::class, static fn (): PasswordVerifier => new PasswordVerifier());
    $container->singleton(
        LoginService::class,
        static fn (Container $c): LoginService => new LoginService(
            $c->get(ErpUserRepositoryInterface::class),
            $c->get(PasswordVerifier::class),
            $c->get(LoginAttemptRepositoryInterface::class),
            (int) $config->get('erp.login_max_attempts', 5),
            (int) $config->get('erp.login_lock_minutes', 15)
        )
    );
    $container->singleton(
        UsersService::class,
        static fn (Container $c): UsersService => new UsersService($c->get(ErpUserRepositoryInterface::class))
    );
    $container->singleton(
        SalesRepository::class,
        static fn (Container $c): SalesRepository => new SalesRepository($c->get(Database::class)->getConnection())
    );
    $container->singleton(
        SalesService::class,
        static fn (Container $c): SalesService => new SalesService($c->get(SalesRepository::class))
    );
    $container->singleton(
        SalesController::class,
        static fn (Container $c): SalesController => new SalesController($c->get(SalesService::class))
    );

    $container->singleton(
        ClientRepository::class,
        static fn (Container $c): ClientRepository => new ClientRepository($c->get(Database::class))
    );
    $container->singleton(
        AccessTokenRepository::class,
        static fn (Container $c): AccessTokenRepository => new AccessTokenRepository($c->get(Database::class))
    );
    $container->singleton(
        AuthCodeRepository::class,
        static fn (Container $c): AuthCodeRepository => new AuthCodeRepository($c->get(Database::class))
    );
    $container->singleton(
        RefreshTokenRepository::class,
        static fn (Container $c): RefreshTokenRepository => new RefreshTokenRepository($c->get(Database::class))
    );
    $container->singleton(
        FileClientRepository::class,
        static fn (Container $c): FileClientRepository => new FileClientRepository($c->get(FileStore::class))
    );
    $container->singleton(
        FileAccessTokenRepository::class,
        static fn (Container $c): FileAccessTokenRepository => new FileAccessTokenRepository(
            $c->get(FileStore::class)
        )
    );
    $container->singleton(
        FileAuthCodeRepository::class,
        static fn (Container $c): FileAuthCodeRepository => new FileAuthCodeRepository(
            $c->get(FileStore::class)
        )
    );
    $container->singleton(
        FileRefreshTokenRepository::class,
        static fn (Container $c): FileRefreshTokenRepository => new FileRefreshTokenRepository(
            $c->get(FileStore::class)
        )
    );
    $container->singleton(ScopeRepository::class, static fn (): ScopeRepository => new ScopeRepository());

    $clientRepoId = $authDriver === 'file'
        ? FileClientRepository::class
        : ClientRepository::class;
    $accessTokenRepoId = $authDriver === 'file'
        ? FileAccessTokenRepository::class
        : AccessTokenRepository::class;
    $authCodeRepoId = $authDriver === 'file'
        ? FileAuthCodeRepository::class
        : AuthCodeRepository::class;
    $refreshTokenRepoId = $authDriver === 'file'
        ? FileRefreshTokenRepository::class
        : RefreshTokenRepository::class;

    $container->singleton(
        OAuthFactory::class,
        static fn (Container $c): OAuthFactory => new OAuthFactory(
            $config,
            $c->get($clientRepoId),
            $c->get($accessTokenRepoId),
            $c->get($authCodeRepoId),
            $c->get($refreshTokenRepoId),
            $c->get(ScopeRepository::class)
        )
    );
    $container->singleton(
        AuthorizationServer::class,
        static fn (Container $c): AuthorizationServer => $c->get(OAuthFactory::class)->authorizationServer()
    );
    $container->singleton(
        ResourceServer::class,
        static fn (Container $c): ResourceServer => $c->get(OAuthFactory::class)->resourceServer()
    );
    $container->singleton(
        TokenRevocationService::class,
        static fn (Container $c): TokenRevocationService => new TokenRevocationService(
            $c->get(OAuthFactory::class),
            $c->get($clientRepoId),
            $c->get($accessTokenRepoId),
            $c->get($refreshTokenRepoId)
        )
    );

    $container->singleton(
        HomeController::class,
        static fn (): HomeController => new HomeController()
    );
    $container->singleton(
        HealthController::class,
        static fn (Container $c): HealthController => new HealthController(
            $c->get(Database::class),
            $c->get(Logger::class)
        )
    );
    $container->singleton(
        MeController::class,
        static fn (Container $c): MeController => new MeController($c->get(UsersService::class))
    );
    $container->singleton(
        UsersController::class,
        static fn (Container $c): UsersController => new UsersController(
            $c->get(UsersService::class),
            $c->get(Paginator::class)
        )
    );
    $container->singleton(
        AuthorizeController::class,
        static fn (Container $c): AuthorizeController => new AuthorizeController(
            $c->get(AuthorizationServer::class),
            $c->get(SessionStoreInterface::class),
            $c->get(UsersService::class)
        )
    );
    $container->singleton(
        LoginController::class,
        static fn (Container $c): LoginController => new LoginController(
            $c->get(LoginService::class),
            $c->get(OAuthFactory::class)
        )
    );
    $container->singleton(
        TokenController::class,
        static fn (Container $c): TokenController => new TokenController($c->get(AuthorizationServer::class))
    );
    $container->singleton(
        RevokeController::class,
        static fn (Container $c): RevokeController => new RevokeController(
            $c->get(TokenRevocationService::class)
        )
    );

    foreach ($overrides as $id => $override) {
        if ($override instanceof Closure) {
            $container->singleton((string) $id, $override);
        } else {
            $container->instance((string) $id, $override);
        }
    }

    return $container;
};
