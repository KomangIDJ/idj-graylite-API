<?php

declare(strict_types=1);

namespace Tests\Support;

use App\Auth\Entities\AccessTokenEntity;
use League\OAuth2\Server\Entities\AccessTokenEntityInterface;
use League\OAuth2\Server\Entities\ClientEntityInterface;
use League\OAuth2\Server\Repositories\AccessTokenRepositoryInterface;

final class InMemoryAccessTokenRepository implements AccessTokenRepositoryInterface
{
    /**
     * @var array<string, AccessTokenEntityInterface>
     */
    public array $tokens = [];

    /**
     * @var array<string, bool>
     */
    public array $revoked = [];

    public function getNewToken(
        ClientEntityInterface $clientEntity,
        array $scopes,
        mixed $userIdentifier = null
    ): AccessTokenEntityInterface {
        $token = new AccessTokenEntity();
        $token->setClient($clientEntity);
        $token->setUserIdentifier($userIdentifier);

        foreach ($scopes as $scope) {
            $token->addScope($scope);
        }

        return $token;
    }

    public function persistNewAccessToken(AccessTokenEntityInterface $accessTokenEntity): void
    {
        $this->tokens[(string) $accessTokenEntity->getIdentifier()] = $accessTokenEntity;
    }

    public function revokeAccessToken(mixed $tokenId): void
    {
        $this->revoked[(string) $tokenId] = true;
    }

    public function isAccessTokenRevoked(mixed $tokenId): bool
    {
        return $this->revoked[(string) $tokenId] ?? false;
    }
}
