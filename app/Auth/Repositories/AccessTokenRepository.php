<?php

declare(strict_types=1);

namespace App\Auth\Repositories;

use App\Auth\Entities\AccessTokenEntity;
use App\Core\Database;
use DateTimeImmutable;
use DateTimeZone;
use League\OAuth2\Server\Entities\AccessTokenEntityInterface;
use League\OAuth2\Server\Entities\ClientEntityInterface;
use League\OAuth2\Server\Exception\UniqueTokenIdentifierConstraintViolationException;
use League\OAuth2\Server\Repositories\AccessTokenRepositoryInterface;
use PDOException;

final class AccessTokenRepository implements AccessTokenRepositoryInterface
{
    public function __construct(private readonly Database $database)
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
        $sql = 'INSERT INTO [Auth].[access_tokens] '
            . '([id], [client_id], [user_id], [scopes], [expires_at], [revoked], [created_at]) '
            . 'VALUES (?, ?, ?, ?, ?, 0, SYSUTCDATETIME())';

        $statement = $this->database->connection()->prepare($sql);
        $scopes = [];

        foreach ($accessTokenEntity->getScopes() as $scope) {
            $scopes[] = $scope->getIdentifier();
        }

        $userIdentifier = $accessTokenEntity->getUserIdentifier();

        try {
            $statement->execute([
                (string) $accessTokenEntity->getIdentifier(),
                (string) $accessTokenEntity->getClient()->getIdentifier(),
                $userIdentifier === null ? null : (string) $userIdentifier,
                implode(' ', $scopes),
                self::utcTimestamp($accessTokenEntity->getExpiryDateTime()),
            ]);
        } catch (PDOException $exception) {
            if (self::isUniqueViolation($exception)) {
                throw UniqueTokenIdentifierConstraintViolationException::create();
            }

            throw $exception;
        }
    }

    public function revokeAccessToken(mixed $tokenId): void
    {
        $statement = $this->database->connection()->prepare(
            'UPDATE [Auth].[access_tokens] SET [revoked] = 1 WHERE [id] = ?'
        );
        $statement->execute([(string) $tokenId]);
    }

    public function isAccessTokenRevoked(mixed $tokenId): bool
    {
        $statement = $this->database->connection()->prepare(
            'SELECT [revoked] FROM [Auth].[access_tokens] WHERE [id] = ?'
        );
        $statement->execute([(string) $tokenId]);
        $row = $statement->fetch();

        if ($row === false) {
            return false;
        }

        return (bool) $row['revoked'];
    }

    public static function utcTimestamp(DateTimeImmutable $dateTime): string
    {
        return $dateTime->setTimezone(new DateTimeZone('UTC'))->format('Y-m-d H:i:s');
    }

    public static function isUniqueViolation(PDOException $exception): bool
    {
        $driverCode = $exception->errorInfo[1] ?? null;

        return (int) $driverCode === 2627 || (int) $driverCode === 2601;
    }
}
