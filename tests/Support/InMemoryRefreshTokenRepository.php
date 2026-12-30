<?php

declare(strict_types=1);

namespace Tests\Support;

use App\Auth\Entities\RefreshTokenEntity;
use League\OAuth2\Server\Entities\RefreshTokenEntityInterface;
use League\OAuth2\Server\Repositories\RefreshTokenRepositoryInterface;

final class InMemoryRefreshTokenRepository implements RefreshTokenRepositoryInterface
{
    /**
     * @var array<string, RefreshTokenEntityInterface>
     */
    public array $tokens = [];

    /**
     * @var array<string, bool>
     */
    public array $revoked = [];

    public function getNewRefreshToken(): ?RefreshTokenEntityInterface
    {
        return new RefreshTokenEntity();
    }

    public function persistNewRefreshToken(RefreshTokenEntityInterface $refreshTokenEntity): void
    {
        $this->tokens[(string) $refreshTokenEntity->getIdentifier()] = $refreshTokenEntity;
    }

    public function revokeRefreshToken(mixed $tokenId): void
    {
        $this->revoked[(string) $tokenId] = true;
    }

    public function isRefreshTokenRevoked(mixed $tokenId): bool
    {
        $id = (string) $tokenId;

        return !isset($this->tokens[$id]) || ($this->revoked[$id] ?? false);
    }
}
