<?php

declare(strict_types=1);

namespace App\Middleware;

use App\Core\MiddlewareInterface;
use App\Exceptions\HttpException;
use Closure;
use League\OAuth2\Server\Exception\OAuthServerException;
use League\OAuth2\Server\ResourceServer;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;

final class BearerAuthMiddleware implements MiddlewareInterface
{
    private readonly Closure $resourceServerResolver;

    /**
     * @param callable(): ResourceServer $resourceServerResolver
     */
    public function __construct(callable $resourceServerResolver)
    {
        $this->resourceServerResolver = Closure::fromCallable($resourceServerResolver);
    }

    public function process(ServerRequestInterface $request, callable $next): ResponseInterface
    {
        $path = $request->getUri()->getPath();

        if (!str_starts_with($path, '/api/')) {
            return $next($request);
        }

        if (preg_match('/^Bearer\s+\S+/i', trim($request->getHeaderLine('Authorization'))) !== 1) {
            throw new HttpException(
                401,
                'unauthorized',
                'Authentication required',
                ['WWW-Authenticate' => 'Bearer realm="api"']
            );
        }

        $resourceServer = ($this->resourceServerResolver)();

        try {
            $validated = $resourceServer->validateAuthenticatedRequest($request);
        } catch (OAuthServerException) {
            throw new HttpException(
                401,
                'invalid_token',
                'Missing or invalid access token',
                ['WWW-Authenticate' => 'Bearer realm="api", error="invalid_token"']
            );
        }

        return $next($validated);
    }
}
