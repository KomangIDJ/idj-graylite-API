<?php

declare(strict_types=1);

namespace App\Core;

use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;

final class Application
{
    public function __construct(
        private readonly Pipeline $pipeline,
        private readonly Router $router
    ) {
    }

    public function handle(ServerRequestInterface $request): ResponseInterface
    {
        return $this->pipeline->process(
            $request,
            function (ServerRequestInterface $request): ResponseInterface {
                return $this->router->dispatch($request);
            }
        );
    }

    /**
     * Convenience method used by tests: pipeline with only the router final handler.
     *
     * @param list<MiddlewareInterface> $middleware
     */
    public static function withMiddleware(Router $router, array $middleware): self
    {
        return new self(new Pipeline($middleware), $router);
    }
}
