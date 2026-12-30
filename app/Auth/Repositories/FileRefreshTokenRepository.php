<?php

declare(strict_types=1);

namespace App\Auth\Repositories;

use App\Auth\Entities\RefreshTokenEntity;
use App\Auth\FileStore;
use League\OAuth2\Server\Entities\RefreshTokenEntityInterface;
use League\OAuth2\Server\Exception\UniqueTokenIdentifierConstraintViolationException;
use League\OAuth2\Server\Repositories\RefreshTokenRepositoryInterface;

/**
 * Dev-only file-backed OAuth refresh token repository.
 */
final class FileRefreshTokenRepository implements RefreshTokenRepositoryInterface
{
    private const COLLECTION = 'refresh_tokens';

    public function __construct(private readonly FileStore $store)
    {
    }

    public function getNewRefreshToken(): ?RefreshTokenEntityInterface
    {
        return new RefreshTokenEntity();
    }

    public function persistNewRefreshToken(RefreshTokenEntityInterface $refreshTokenEntity): void
    {
        $id = (string) $refreshTokenEntity->getIdentifier();
        $accessToken = $refreshTokenEntity->getAccessToken();
        $userIdentifier = $accessToken->getUserIdentifier();

        $record = [
            'id' => $id,
            'access_token_id' => (string) $accessToken->getIdentifier(),
            'client_id' => (string) $accessToken->getClient()->getIdentifier(),
            'user_id' => $userIdentifier === null ? null : (string) $userIdentifier,
            'expires_at' => AccessTokenRepository::utcTimestamp($refreshTokenEntity->getExpiryDateTime()),
            'revoked' => false,
            'created_at' => gmdate('Y-m-d H:i:s'),
        ];

        $this->store->update(self::COLLECTION, static function (array &$tokens) use ($id, $record): void {
            if (array_key_exists($id, $tokens)) {
                throw UniqueTokenIdentifierConstraintViolationException::create();
            }

            $tokens[$id] = $record;
        });
    }

    public function revokeRefreshToken(mixed $tokenId): void
    {
        $id = (string) $tokenId;

        $this->store->update(self::COLLECTION, static function (array &$tokens) use ($id): void {
            if (isset($tokens[$id]) && is_array($tokens[$id])) {
                $tokens[$id]['revoked'] = true;
            }
        });
    }

    public function isRefreshTokenRevoked(mixed $tokenId): bool
    {
        $tokens = $this->store->read(self::COLLECTION);
        $record = $tokens[(string) $tokenId] ?? null;

        if (!is_array($record)) {
            return true;
        }

        return (bool) ($record['revoked'] ?? true);
    }
}
