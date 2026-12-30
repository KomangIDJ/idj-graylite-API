<?php

declare(strict_types=1);

namespace App\Middleware;

use App\Core\JsonResponse;
use App\Core\MiddlewareInterface;
use Nyholm\Psr7\Response;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;

final class CorsMiddleware implements MiddlewareInterface
{
    /**
     * @var list<string>
     */
    private array $allowedOrigins;

    /**
     * @param list<string> $allowedOrigins
     */
    public function __construct(array $allowedOrigins)
    {
        $normalized = [];

        foreach ($allowedOrigins as $origin) {
            $origin = rtrim(trim($origin), '/');
            if ($origin !== '' && $origin !== '*') {
                $normalized[] = $origin;
            }
        }

        $this->allowedOrigins = array_values(array_unique($normalized));
    }

    public function process(ServerRequestInterface $request, callable $next): ResponseInterface
    {
        $origin = $request->getHeaderLine('Origin');
        $allowed = $origin !== '' && in_array($origin, $this->allowedOrigins, true);

        if (strtoupper($request->getMethod()) === 'OPTIONS') {
            if (!$allowed) {
                return JsonResponse::error(
                    'forbidden_origin',
                    'Origin is not allowed',
                    $this->requestId($request),
                    403
                );
            }

            $path = $request->getUri()->getPath();
            $methods = str_starts_with($path, '/api/') || $path === '/api'
                ? 'GET, OPTIONS'
                : 'GET, POST, OPTIONS';

            return new Response(204, [
                'Access-Control-Allow-Origin' => $origin,
                'Vary' => 'Origin',
                'Access-Control-Allow-Methods' => $methods,
                'Access-Control-Allow-Headers' => 'Authorization, Content-Type, X-Request-Id',
                'Access-Control-Max-Age' => '600',
            ]);
        }

        $response = $next($request);

        if ($allowed) {
            $response = $response
                ->withHeader('Access-Control-Allow-Origin', $origin)
                ->withAddedHeader('Vary', 'Origin')
                ->withHeader('Access-Control-Expose-Headers', 'X-Request-Id');
        }

        return $response;
    }

    private function requestId(ServerRequestInterface $request): string
    {
        $requestId = $request->getAttribute(RequestIdMiddleware::ATTRIBUTE);

        return is_string($requestId) && $requestId !== '' ? $requestId : '';
    }
}
