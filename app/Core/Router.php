<?php

declare(strict_types=1);

namespace App\Core;

use App\Exceptions\HttpException;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;

final class Router
{
    /**
     * @var list<array{method: string, path: string, handler: callable(ServerRequestInterface): ResponseInterface}>
     */
    private array $routes = [];

    /**
     * @param callable(ServerRequestInterface): ResponseInterface $handler
     */
    public function add(string $method, string $path, callable $handler): void
    {
        $this->routes[] = [
            'method' => strtoupper($method),
            'path' => self::normalizePath($path),
            'handler' => $handler,
        ];
    }

    /**
     * @return callable(ServerRequestInterface): ResponseInterface
     */
    public function match(string $method, string $path): callable
    {
        $method = strtoupper($method);
        $path = self::normalizePath($path);
        $allowed = [];

        foreach ($this->routes as $route) {
            if ($route['path'] !== $path) {
                continue;
            }

            if ($route['method'] === $method) {
                return $route['handler'];
            }

            $allowed[] = $route['method'];
        }

        if ($allowed !== []) {
            $allowed = array_values(array_unique($allowed));

            throw new HttpException(
                405,
                'method_not_allowed',
                'Method not allowed',
                ['Allow' => implode(', ', $allowed)]
            );
        }

        throw new HttpException(404, 'not_found', 'Resource not found');
    }

    public function dispatch(ServerRequestInterface $request): ResponseInterface
    {
        $handler = $this->match($request->getMethod(), $request->getUri()->getPath());

        return $handler($request);
    }

    private static function normalizePath(string $path): string
    {
        if ($path === '') {
            return '/';
        }

        $normalized = '/' . ltrim($path, '/');
        if ($normalized !== '/') {
            $normalized = rtrim($normalized, '/');
        }

        return $normalized === '' ? '/' : $normalized;
    }
}
