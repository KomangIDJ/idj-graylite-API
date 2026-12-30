<?php

declare(strict_types=1);

namespace App\Controllers;

use League\OAuth2\Server\AuthorizationServer;
use Nyholm\Psr7\Response;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;

final class TokenController
{
    public function __construct(private readonly AuthorizationServer $server)
    {
    }

    public function handle(ServerRequestInterface $request): ResponseInterface
    {
        return $this->server->respondToAccessTokenRequest($request, new Response());
    }
}
