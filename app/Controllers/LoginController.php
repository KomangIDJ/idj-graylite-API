<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Auth\InvalidCredentialsException;
use App\Auth\LoginService;
use App\Auth\OAuthFactory;
use App\Auth\TooManyLoginAttemptsException;
use App\Core\JsonResponse;
use JsonException;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;

/**
 * Authenticates a user in a single POST /login request and returns OAuth2 Bearer + refresh tokens.
 */
final class LoginController
{
    public function __construct(
        private readonly LoginService $loginService,
        private readonly OAuthFactory $oauthFactory
    ) {
    }

    public function handle(ServerRequestInterface $request): ResponseInterface
    {
        $body = self::extractBody($request);
        $requestId = is_string($request->getAttribute('request_id')) ? $request->getAttribute('request_id') : '';

        $userLoginValue = $body['user_login'] ?? $body['username'] ?? null;
        $userLogin = is_string($userLoginValue) ? $userLoginValue : '';
        $password = is_string($body['password'] ?? null) ? $body['password'] : '';
        $clientId = is_string($body['client_id'] ?? null) ? $body['client_id'] : null;

        $ipAddress = (string) ($request->getServerParams()['REMOTE_ADDR'] ?? 'unknown');

        try {
            $user = $this->loginService->authenticate($userLogin, $password, $ipAddress);
        } catch (InvalidCredentialsException) {
            return JsonResponse::error(
                'invalid_credentials',
                'Invalid user login or password.',
                $requestId,
                401
            );
        } catch (TooManyLoginAttemptsException $exception) {
            return JsonResponse::error(
                'too_many_attempts',
                'Too many login attempts. Please try again later.',
                $requestId,
                429,
                ['Retry-After' => (string) $exception->getRetryAfterSeconds()]
            );
        }

        $tokens = $this->oauthFactory->issueTokensForUser((string) $user['id'], $clientId);

        return JsonResponse::ok(array_merge($tokens, [
            'user' => [
                'id' => (string) $user['id'],
                'username' => $user['username'],
            ],
        ]));
    }

    /**
     * @return array<mixed>
     */
    private static function extractBody(ServerRequestInterface $request): array
    {
        $parsed = $request->getParsedBody();
        if (is_array($parsed) && $parsed !== []) {
            return $parsed;
        }

        $contentType = strtolower($request->getHeaderLine('Content-Type'));
        if (!str_contains($contentType, 'application/json')) {
            return is_array($parsed) ? $parsed : [];
        }

        $raw = (string) $request->getBody();
        if (trim($raw) === '') {
            return [];
        }

        try {
            $decoded = json_decode($raw, true, 512, JSON_THROW_ON_ERROR);
        } catch (JsonException) {
            return [];
        }

        return is_array($decoded) ? $decoded : [];
    }
}
