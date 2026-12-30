<?php

declare(strict_types=1);

namespace App\Auth\Repositories;

use App\Auth\Entities\RefreshTokenEntity;
use App\Core\Database;
use League\OAuth2\Server\Entities\RefreshTokenEntityInterface;
use League\OAuth2\Server\Exception\UniqueTokenIdentifierConstraintViolationException;
use League\OAuth2\Server\Repositories\RefreshTokenRepositoryInterface;
use PDOException;

final class RefreshTokenRepository implements RefreshTokenRepositoryInterface
{
    public function __construct(private readonly Database $database)
    {
    }

    public function getNewRefreshToken(): ?RefreshTokenEntityInterface
    {
        return new RefreshTokenEntity();
    }

    public function persistNewRefreshToken(RefreshTokenEntityInterface $refreshTokenEntity): void
    {
        $accessToken = $refreshTokenEntity->getAccessToken();
        $userIdentifier = $accessToken->getUserIdentifier();

        $sql = 'INSERT INTO [Auth].[refresh_tokens] '
            . '([id], [access_token_id], [client_id], [user_id], [expires_at], [revoked], [created_at]) '
            . 'VALUES (?, ?, ?, ?, ?, 0, SYSUTCDATETIME())';

        $statement = $this->database->connection()->prepare($sql);

        try {
            $statement->execute([
                (string) $refreshTokenEntity->getIdentifier(),
                (string) $accessToken->getIdentifier(),
                (string) $accessToken->getClient()->getIdentifier(),
                $userIdentifier === null ? null : (string) $userIdentifier,
                AccessTokenRepository::utcTimestamp($refreshTokenEntity->getExpiryDateTime()),
            ]);
        } catch (PDOException $exception) {
            if (AccessTokenRepository::isUniqueViolation($exception)) {
                throw UniqueTokenIdentifierConstraintViolationException::create();
            }

            throw $exception;
        }
    }

    public function revokeRefreshToken(mixed $tokenId): void
    {
        $statement = $this->database->connection()->prepare(
            'UPDATE [Auth].[refresh_tokens] SET [revoked] = 1 WHERE [id] = ?'
        );
        $statement->execute([(string) $tokenId]);
    }

    public function isRefreshTokenRevoked(mixed $tokenId): bool
    {
        $statement = $this->database->connection()->prepare(
            'SELECT [revoked] FROM [Auth].[refresh_tokens] WHERE [id] = ?'
        );
        $statement->execute([(string) $tokenId]);
        $row = $statement->fetch();

        if ($row === false) {
            return true;
        }

        return (bool) $row['revoked'];
    }
}
