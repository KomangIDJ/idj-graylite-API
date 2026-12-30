<?php

declare(strict_types=1);

namespace App\Auth\Entities;

use League\OAuth2\Server\Entities\ClientEntityInterface;
use League\OAuth2\Server\Entities\Traits\ClientTrait;
use League\OAuth2\Server\Entities\Traits\EntityTrait;

final class ClientEntity implements ClientEntityInterface
{
    use ClientTrait;
    use EntityTrait;

    /**
     * @var list<string>
     */
    private array $redirectUris;

    /**
     * @param list<string> $redirectUris
     */
    public function __construct(
        string $identifier,
        string $name,
        array $redirectUris,
        bool $confidential
    ) {
        $this->identifier = $identifier;
        $this->name = $name;
        $this->redirectUris = array_values($redirectUris);
        $this->isConfidential = $confidential;
    }

    /**
     * @return string|string[]
     */
    public function getRedirectUri()
    {
        return count($this->redirectUris) === 1 ? $this->redirectUris[0] : $this->redirectUris;
    }
}
