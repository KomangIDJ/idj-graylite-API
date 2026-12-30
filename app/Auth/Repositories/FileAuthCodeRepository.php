<?php

declare(strict_types=1);

namespace App\Auth\Repositories;

use App\Auth\Entities\AuthCodeEntity;
use App\Auth\FileStore;
use League\OAuth2\Server\Entities\AuthCodeEntityInterface;
use League\OAuth2\Server\Exception\UniqueTokenIdentifierConstraintViolationException;
use League\OAuth2\Server\Repositories\AuthCodeRepositoryInterface;

/**
 * Dev-only file-backed OAuth authorization code repository.
 */
final class FileAuthCodeRepository implements AuthCodeRepositoryInterface
{
    private const COLLECTION = 'auth_codes';

    public function __construct(private readonly FileStore $store)
    {
    }

    public function getNewAuthCode(): AuthCodeEntityInterface
    {
        return new AuthCodeEntity();
    }

    public function persistNewAuthCode(AuthCodeEntityInterface $authCodeEntity): void
    {
        $id = (string) $authCodeEntity->getIdentifier();
        $scopes = [];
        foreach ($authCodeEntity->getScopes() as $scope) {
            $scopes[] = $scope->getIdentifier();
        }

        $record = [
            'id' => $id,
            'client_id' => (string) $authCodeEntity->getClient()->getIdentifier(),
            'user_id' => (string) $authCodeEntity->getUserIdentifier(),
            'scopes' => implode(' ', $scopes),
            'expires_at' => AccessTokenRepository::utcTimestamp($authCodeEntity->getExpiryDateTime()),
            'revoked' => false,
            'created_at' => gmdate('Y-m-d H:i:s'),
        ];

        $this->store->update(self::COLLECTION, static function (array &$codes) use ($id, $record): void {
            if (array_key_exists($id, $codes)) {
                throw UniqueTokenIdentifierConstraintViolationException::create();
            }

            $codes[$id] = $record;
        });
    }

    public function revokeAuthCode(mixed $codeId): void
    {
        $id = (string) $codeId;

        $this->store->update(self::COLLECTION, static function (array &$codes) use ($id): void {
            if (isset($codes[$id]) && is_array($codes[$id])) {
                $codes[$id]['revoked'] = true;
            }
        });
    }

    public function isAuthCodeRevoked(mixed $codeId): bool
    {
        $codes = $this->store->read(self::COLLECTION);
        $record = $codes[(string) $codeId] ?? null;

        if (!is_array($record)) {
            return true;
        }

        return (bool) ($record['revoked'] ?? true);
    }
}
