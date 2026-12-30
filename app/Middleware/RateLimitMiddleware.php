<?php

declare(strict_types=1);

namespace App\Middleware;

use App\Core\MiddlewareInterface;
use App\Exceptions\HttpException;
use App\Support\RateLimiterInterface;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;

final class RateLimitMiddleware implements MiddlewareInterface
{
    public function __construct(
        private readonly RateLimiterInterface $limiter,
        private readonly int $limit,
        private readonly int $windowSeconds,
        private readonly array $exemptPaths = ['/health']
    ) {
    }

    public function process(ServerRequestInterface $request, callable $next): ResponseInterface
    {
        $path = $request->getUri()->getPath();

        if ($this->limit < 1 || in_array($path, $this->exemptPaths, true)) {
            return $next($request);
        }

        $ip = $request->getServerParams()['REMOTE_ADDR'] ?? 'unknown';
        $bucket = str_starts_with($path, '/oauth') || $path === '/login' ? 'auth' : 'api';
        $result = $this->limiter->consume($bucket . ':' . (string) $ip, $this->limit, $this->windowSeconds);

        if (!$result['allowed']) {
            throw HttpException::tooManyRequests('Too many requests', [
                'Retry-After' => (string) $result['retry_after'],
            ]);
        }

        return $next($request);
    }
}
