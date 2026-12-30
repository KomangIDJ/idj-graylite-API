<?php

declare(strict_types=1);

namespace App\Middleware;

use App\Core\MiddlewareInterface;
use App\Exceptions\HttpException;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;

final class ApiMethodGuardMiddleware implements MiddlewareInterface
{
    public function process(ServerRequestInterface $request, callable $next): ResponseInterface
    {
        $path = $request->getUri()->getPath();

        if (($path === '/api' || str_starts_with($path, '/api/')) && strtoupper($request->getMethod()) !== 'GET') {
            throw new HttpException(405, 'method_not_allowed', 'Method not allowed', ['Allow' => 'GET']);
        }

        return $next($request);
    }
}
