<?php

declare(strict_types=1);

namespace App\Auth;

use Defuse\Crypto\Crypto;
use Defuse\Crypto\Key;
use League\OAuth2\Server\Exception\OAuthServerException;
use League\OAuth2\Server\Repositories\AccessTokenRepositoryInterface;
use League\OAuth2\Server\Repositories\ClientRepositoryInterface;
use League\OAuth2\Server\Repositories\RefreshTokenRepositoryInterface;
use Lcobucci\JWT\Configuration;
use Lcobucci\JWT\Signer\Key\InMemory;
use Lcobucci\JWT\Signer\Rsa\Sha256;
use Lcobucci\JWT\Validation\Constraint\SignedWith;
use Psr\Http\Message\ServerRequestInterface;
use Throwable;

final class TokenRevocationService
{
    public function __construct(
        private readonly OAuthFactory $oauth,
        private readonly ClientRepositoryInterface $clients,
        private readonly AccessTokenRepositoryInterface $accessTokens,
        private readonly RefreshTokenRepositoryInterface $refreshTokens
    ) {
    }

    public function revoke(ServerRequestInterface $request): void
    {
        [$clientId, $clientSecret] = $this->clientCredentials($request);

        if ($clientId === null || $clientId === '') {
            throw OAuthServerException::invalidRequest('client_id');
        }

        if (!$this->clients->validateClient($clientId, $clientSecret, 'revocation')) {
            throw OAuthServerException::invalidClient($request);
        }

        $parsedBody = $request->getParsedBody();
        $token = is_array($parsedBody) ? ($parsedBody['token'] ?? null) : null;

        if (!is_string($token) || $token === '') {
            throw OAuthServerException::invalidRequest('token');
        }

        $decrypted = $this->tryDecrypt($token);
        if ($decrypted !== null) {
            $payload = json_decode($decrypted, true);
            if (
                is_array($payload)
                && isset($payload['refresh_token_id'], $payload['client_id'])
                && is_string($payload['refresh_token_id'])
                && is_string($payload['client_id'])
                && hash_equals($payload['client_id'], $clientId)
            ) {
                $this->refreshTokens->revokeRefreshToken($payload['refresh_token_id']);
            }

            return;
        }

        $claims = $this->parseAccessToken($token);
        if ($claims === null) {
            return;
        }

        $audience = $claims['aud'] ?? null;
        $belongsToClient = is_array($audience)
            ? in_array($clientId, $audience, true)
            : (is_string($audience) && hash_equals($audience, $clientId));

        $tokenId = $claims['jti'] ?? null;
        if ($belongsToClient && is_string($tokenId) && $tokenId !== '') {
            $this->accessTokens->revokeAccessToken($tokenId);
        }
    }

    /**
     * @return array{0: string|null, 1: string|null}
     */
    private function clientCredentials(ServerRequestInterface $request): array
    {
        $body = $request->getParsedBody();
        $body = is_array($body) ? $body : [];

        $basicId = null;
        $basicSecret = null;
        $authorization = $request->getHeaderLine('Authorization');

        if (str_starts_with($authorization, 'Basic ')) {
            $decoded = base64_decode(substr($authorization, 6), true);
            if (is_string($decoded) && str_contains($decoded, ':')) {
                [$basicId, $basicSecret] = explode(':', $decoded, 2);
            }
        }

        $clientId = isset($body['client_id']) && is_string($body['client_id'])
            ? $body['client_id']
            : $basicId;
        $clientSecret = isset($body['client_secret']) && is_string($body['client_secret'])
            ? $body['client_secret']
            : $basicSecret;

        return [$clientId, $clientSecret];
    }

    private function tryDecrypt(string $token): ?string
    {
        try {
            $key = $this->oauth->encryptionKey();

            if ($key instanceof Key) {
                return Crypto::decrypt($token, $key);
            }

            return Crypto::decryptWithPassword($token, $key);
        } catch (Throwable) {
            return null;
        }
    }

    /**
     * @return array<string, mixed>|null
     */
    private function parseAccessToken(string $token): ?array
    {
        try {
            $publicKey = $this->oauth->publicKey();
            $keyContents = $publicKey->getKeyContents();
            $passphrase = $publicKey->getPassPhrase() ?? '';
            $signingKey = InMemory::plainText($keyContents, $passphrase);

            $configuration = Configuration::forAsymmetricSigner(
                new Sha256(),
                InMemory::plainText('empty', 'empty'),
                $signingKey
            );
            $parsed = $configuration->parser()->parse($token);
            $configuration->validator()->assert($parsed, new SignedWith(new Sha256(), $signingKey));

            return $parsed->claims()->all();
        } catch (Throwable) {
            return null;
        }
    }
}
