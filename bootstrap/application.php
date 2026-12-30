<?php

declare(strict_types=1);

use App\Core\Application;
use App\Core\Config;
use App\Core\Container;
use App\Core\Router;
use App\Middleware\ApiMethodGuardMiddleware;
use App\Middleware\BearerAuthMiddleware;
use App\Middleware\CorsMiddleware;
use App\Middleware\ErrorHandlerMiddleware;
use App\Middleware\RateLimitMiddleware;
use App\Middleware\RequestIdMiddleware;
use App\Support\Logger;
use App\Support\RateLimiterInterface;
use League\OAuth2\Server\ResourceServer;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;

return static function (Container $container, string $basePath): Application {
    $config = $container->get(Config::class);
    $router = new Router();

    $routeFiles = [
        $basePath . '/routes/api.php',
        $basePath . '/routes/auth.php',
    ];

    foreach ($routeFiles as $routeFile) {
        $routes = require $routeFile;

        foreach ($routes as [$method, $path, $controllerId, $action]) {
            $router->add(
                $method,
                $path,
                static function (ServerRequestInterface $request) use (
                    $container,
                    $controllerId,
                    $action
                ): ResponseInterface {
                    $controller = $container->get($controllerId);

                    return $controller->{$action}($request);
                }
            );
        }
    }

    $middleware = [
        new RequestIdMiddleware(),
        new CorsMiddleware((array) $config->get('app.cors_allowed_origins', [])),
        new ErrorHandlerMiddleware(
            $container->get(Logger::class),
            (bool) $config->get('app.debug', false)
        ),
        new RateLimitMiddleware(
            $container->get(RateLimiterInterface::class),
            (int) $config->get('app.rate_limit.max', 120),
            (int) $config->get('app.rate_limit.window', 60)
        ),
        new ApiMethodGuardMiddleware(),
        new BearerAuthMiddleware(static fn (): ResourceServer => $container->get(ResourceServer::class)),
    ];

    return Application::withMiddleware($router, $middleware);
};
