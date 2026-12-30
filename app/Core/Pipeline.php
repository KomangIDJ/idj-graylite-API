<?php

declare(strict_types=1);

namespace App\Core;

use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;

final class Pipeline
{
    /**
     * @param list<MiddlewareInterface> $middleware
     */
    public function __construct(private readonly array $middleware)
    {
    }

    /**
     * @param callable(ServerRequestInterface): ResponseInterface $final
     */
    public function process(ServerRequestInterface $request, callable $final): ResponseInterface
    {
        $next = $final;

        foreach (array_reverse($this->middleware) as $middleware) {
            $previous = $next;
            $next = static fn (ServerRequestInterface $request): ResponseInterface => $middleware->process(
                $request,
                $previous
            );
        }

        return $next($request);
    }
}
