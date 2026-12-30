<?php

declare(strict_types=1);

namespace App\Auth\Repositories;

use App\Auth\Entities\AccessTokenEntity;
use App\Auth\FileStore;
use League\OAuth2\Server\Entities\AccessTokenEntityInterface;
use League\OAuth2\Server\Entities\ClientEntityInterface;
use League\OAuth2\Server\Exception\UniqueTokenIdentifierConstraintViolationException;
use League\OAuth2\Server\Repositories\AccessTokenRepositoryInterface;

/**
 * Dev-only file-backed OAuth access token repository.
 */
final class FileAccessTokenRepository implements AccessTokenRepositoryInterface
{
    private const COLLECTION = 'access_tokens';

    public function __construct(private readonly FileStore $store)
    {
    }

    public function getNewToken(
        ClientEntityInterface $clientEntity,
        array $scopes,
        mixed $userIdentifier = null
    ): AccessTokenEntityInterface {
        $accessToken = new AccessTokenEntity();
        $accessToken->setClient($clientEntity);
        $accessToken->setUserIdentifier($userIdentifier);

        foreach ($scopes as $scope) {
            $accessToken->addScope($scope);
        }

        return $accessToken;
    }

    public function persistNewAccessToken(AccessTokenEntityInterface $accessTokenEntity): void
    {
        $id = (string) $accessTokenEntity->getIdentifier();
        $scopes = [];
        foreach ($accessTokenEntity->getScopes() as $scope) {
            $scopes[] = $scope->getIdentifier();
        }

        $userIdentifier = $accessTokenEntity->getUserIdentifier();

        $record = [
            'id' => $id,
            'client_id' => (string) $accessTokenEntity->getClient()->getIdentifier(),
            'user_id' => $userIdentifier === null ? null : (string) $userIdentifier,
            'scopes' => implode(' ', $scopes),
            'expires_at' => AccessTokenRepository::utcTimestamp($accessTokenEntity->getExpiryDateTime()),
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

    public function revokeAccessToken(mixed $tokenId): void
    {
        $id = (string) $tokenId;

        $this->store->update(self::COLLECTION, static function (array &$tokens) use ($id): void {
            if (isset($tokens[$id]) && is_array($tokens[$id])) {
                $tokens[$id]['revoked'] = true;
            }
        });
    }

    public function isAccessTokenRevoked(mixed $tokenId): bool
    {
        $tokens = $this->store->read(self::COLLECTION);
        $record = $tokens[(string) $tokenId] ?? null;

        if (!is_array($record)) {
            return false;
        }

        return (bool) ($record['revoked'] ?? false);
    }
}
