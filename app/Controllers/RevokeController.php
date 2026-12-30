<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Auth\TokenRevocationService;
use Nyholm\Psr7\Response;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;

final class RevokeController
{
    public function __construct(private readonly TokenRevocationService $service)
    {
    }

    public function handle(ServerRequestInterface $request): ResponseInterface
    {
        $this->service->revoke($request);

        return new Response(200, ['Cache-Control' => 'no-store']);
    }
}
