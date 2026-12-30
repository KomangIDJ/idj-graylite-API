<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Auth\Entities\UserEntity;
use App\Core\SessionStoreInterface;
use App\Services\UsersService;
use League\OAuth2\Server\AuthorizationServer;
use League\OAuth2\Server\Exception\OAuthServerException;
use Nyholm\Psr7\Response;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;

final class AuthorizeController
{
    public function __construct(
        private readonly AuthorizationServer $server,
        private readonly SessionStoreInterface $session,
        private readonly UsersService $users
    ) {
    }

    public function handle(ServerRequestInterface $request): ResponseInterface
    {
        $query = $request->getQueryParams();
        $challenge = $query['code_challenge'] ?? null;
        $challengeMethod = $query['code_challenge_method'] ?? null;

        if (!is_string($challenge) || $challenge === '' || $challengeMethod !== 'S256') {
            throw OAuthServerException::invalidRequest(
                'code_challenge',
                'PKCE with code_challenge_method=S256 is required'
            );
        }

        $authRequest = $this->server->validateAuthorizationRequest($request);

        $userId = $this->session->get('user_id');
        if ((!is_string($userId) && !is_int($userId)) || (string) $userId === '') {
            return $this->redirectToLogin($request);
        }

        $user = $this->users->findActiveById((string) $userId);
        if ($user === null) {
            $this->session->remove('user_id');
            $this->session->remove('username');

            return $this->redirectToLogin($request);
        }

        $authRequest->setUser(new UserEntity((string) $userId));
        $authRequest->setAuthorizationApproved(true);

        return $this->server->completeAuthorizationRequest($authRequest, new Response())
            ->withHeader('Cache-Control', 'no-store')
            ->withHeader('Pragma', 'no-cache');
    }

    private function redirectToLogin(ServerRequestInterface $request): ResponseInterface
    {
        $uri = $request->getUri();
        $next = $uri->getPath() . ($uri->getQuery() !== '' ? '?' . $uri->getQuery() : '');

        return new Response(302, [
            'Location' => '/login?next=' . rawurlencode($next),
            'Cache-Control' => 'no-store',
        ]);
    }
}
