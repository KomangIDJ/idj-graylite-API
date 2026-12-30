<?php

declare(strict_types=1);

namespace Tests\Support;

use App\Auth\Entities\AuthCodeEntity;
use League\OAuth2\Server\Entities\AuthCodeEntityInterface;
use League\OAuth2\Server\Repositories\AuthCodeRepositoryInterface;

final class InMemoryAuthCodeRepository implements AuthCodeRepositoryInterface
{
    /**
     * @var array<string, AuthCodeEntityInterface>
     */
    public array $codes = [];

    /**
     * @var array<string, bool>
     */
    public array $revoked = [];

    public function getNewAuthCode(): AuthCodeEntityInterface
    {
        return new AuthCodeEntity();
    }

    public function persistNewAuthCode(AuthCodeEntityInterface $authCodeEntity): void
    {
        $this->codes[(string) $authCodeEntity->getIdentifier()] = $authCodeEntity;
    }

    public function revokeAuthCode(mixed $codeId): void
    {
        $this->revoked[(string) $codeId] = true;
    }

    public function isAuthCodeRevoked(mixed $codeId): bool
    {
        $id = (string) $codeId;

        return !isset($this->codes[$id]) || ($this->revoked[$id] ?? false);
    }
}
