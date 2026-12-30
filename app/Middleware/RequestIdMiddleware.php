<?php

declare(strict_types=1);

namespace App\Middleware;

use App\Core\MiddlewareInterface;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;

final class RequestIdMiddleware implements MiddlewareInterface
{
    public const ATTRIBUTE = 'request_id';

    public function process(ServerRequestInterface $request, callable $next): ResponseInterface
    {
        $requestId = bin2hex(random_bytes(16));
        $request = $request->withAttribute(self::ATTRIBUTE, $requestId);
        $response = $next($request);

        return $response->withHeader('X-Request-Id', $requestId);
    }
}
