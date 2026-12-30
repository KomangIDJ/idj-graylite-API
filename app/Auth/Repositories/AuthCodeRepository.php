<?php

declare(strict_types=1);

namespace App\Auth\Repositories;

use App\Auth\Entities\AuthCodeEntity;
use App\Core\Database;
use League\OAuth2\Server\Entities\AuthCodeEntityInterface;
use League\OAuth2\Server\Exception\UniqueTokenIdentifierConstraintViolationException;
use League\OAuth2\Server\Repositories\AuthCodeRepositoryInterface;
use PDOException;

final class AuthCodeRepository implements AuthCodeRepositoryInterface
{
    public function __construct(private readonly Database $database)
    {
    }

    public function getNewAuthCode(): AuthCodeEntityInterface
    {
        return new AuthCodeEntity();
    }

    public function persistNewAuthCode(AuthCodeEntityInterface $authCodeEntity): void
    {
        $sql = 'INSERT INTO [Auth].[auth_codes] '
            . '([id], [client_id], [user_id], [scopes], [expires_at], [revoked], [created_at]) '
            . 'VALUES (?, ?, ?, ?, ?, 0, SYSUTCDATETIME())';

        $scopes = [];
        foreach ($authCodeEntity->getScopes() as $scope) {
            $scopes[] = $scope->getIdentifier();
        }

        $statement = $this->database->connection()->prepare($sql);

        try {
            $statement->execute([
                (string) $authCodeEntity->getIdentifier(),
                (string) $authCodeEntity->getClient()->getIdentifier(),
                (string) $authCodeEntity->getUserIdentifier(),
                implode(' ', $scopes),
                AccessTokenRepository::utcTimestamp($authCodeEntity->getExpiryDateTime()),
            ]);
        } catch (PDOException $exception) {
            if (AccessTokenRepository::isUniqueViolation($exception)) {
                throw UniqueTokenIdentifierConstraintViolationException::create();
            }

            throw $exception;
        }
    }

    public function revokeAuthCode(mixed $codeId): void
    {
        $statement = $this->database->connection()->prepare(
            'UPDATE [Auth].[auth_codes] SET [revoked] = 1 WHERE [id] = ?'
        );
        $statement->execute([(string) $codeId]);
    }

    public function isAuthCodeRevoked(mixed $codeId): bool
    {
        $statement = $this->database->connection()->prepare(
            'SELECT [revoked] FROM [Auth].[auth_codes] WHERE [id] = ?'
        );
        $statement->execute([(string) $codeId]);
        $row = $statement->fetch();

        if ($row === false) {
            return true;
        }

        return (bool) $row['revoked'];
    }
}
