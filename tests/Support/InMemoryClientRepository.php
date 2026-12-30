<?php

declare(strict_types=1);

namespace Tests\Support;

use App\Auth\Entities\ClientEntity;
use League\OAuth2\Server\Entities\ClientEntityInterface;
use League\OAuth2\Server\Repositories\ClientRepositoryInterface;

final class InMemoryClientRepository implements ClientRepositoryInterface
{
    /**
     * @var array<string, array{
     *     name: string,
     *     redirect_uris: list<string>,
     *     confidential: bool,
     *     active: bool,
     *     secret_hash: string|null
     * }>
     */
    private array $clients = [];

    /**
     * @param list<string> $redirectUris
     */
    public function addClient(
        string $identifier,
        string $name,
        array $redirectUris,
        bool $confidential = false,
        bool $active = true,
        ?string $secret = null
    ): void {
        $this->clients[$identifier] = [
            'name' => $name,
            'redirect_uris' => $redirectUris,
            'confidential' => $confidential,
            'active' => $active,
            'secret_hash' => $secret === null ? null : password_hash($secret, PASSWORD_DEFAULT),
        ];
    }

    public function getClientEntity(mixed $clientIdentifier): ?ClientEntityInterface
    {
        $clientId = (string) $clientIdentifier;
        if (!isset($this->clients[$clientId]) || !$this->clients[$clientId]['active']) {
            return null;
        }

        $client = $this->clients[$clientId];

        return new ClientEntity(
            $clientId,
            $client['name'],
            $client['redirect_uris'],
            $client['confidential']
        );
    }

    public function validateClient(mixed $clientIdentifier, mixed $clientSecret, mixed $grantType): bool
    {
        $clientId = (string) $clientIdentifier;
        if (!isset($this->clients[$clientId]) || !$this->clients[$clientId]['active']) {
            return false;
        }

        $client = $this->clients[$clientId];
        if (!$client['confidential']) {
            return true;
        }

        return is_string($clientSecret)
            && $clientSecret !== ''
            && is_string($client['secret_hash'])
            && password_verify($clientSecret, $client['secret_hash']);
    }
}
