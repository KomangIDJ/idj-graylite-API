<?php

declare(strict_types=1);

namespace App\Auth\Repositories;

use App\Auth\Entities\ClientEntity;
use App\Core\Database;
use League\OAuth2\Server\Entities\ClientEntityInterface;
use League\OAuth2\Server\Repositories\ClientRepositoryInterface;

final class ClientRepository implements ClientRepositoryInterface
{
    public function __construct(private readonly Database $database)
    {
    }

    public function getClientEntity(mixed $clientIdentifier): ?ClientEntityInterface
    {
        $clientId = (string) $clientIdentifier;
        $row = $this->fetchClientRow($clientId);

        if ($row === null || !(bool) $row['is_active']) {
            return null;
        }

        $redirectUris = $this->fetchRedirectUris($clientId);

        return new ClientEntity(
            (string) $row['client_id'],
            (string) $row['name'],
            $redirectUris,
            (bool) $row['is_confidential']
        );
    }

    public function validateClient(mixed $clientIdentifier, mixed $clientSecret, mixed $grantType): bool
    {
        $clientId = (string) $clientIdentifier;
        $row = $this->fetchClientRow($clientId);

        if ($row === null || !(bool) $row['is_active']) {
            return false;
        }

        if (!(bool) $row['is_confidential']) {
            return true;
        }

        if (!is_string($clientSecret) || $clientSecret === '') {
            return false;
        }

        $hash = $row['secret_hash'] ?? null;
        if (!is_string($hash) || $hash === '') {
            return false;
        }

        return password_verify($clientSecret, $hash);
    }

    /**
     * @return array<string, mixed>|null
     */
    private function fetchClientRow(string $clientId): ?array
    {
        if ($clientId === '') {
            return null;
        }

        $statement = $this->database->connection()->prepare(
            'SELECT [client_id], [name], [secret_hash], [is_confidential], [is_active] '
            . 'FROM [Auth].[clients] WHERE [client_id] = ?'
        );
        $statement->execute([$clientId]);
        $row = $statement->fetch();

        return $row === false ? null : $row;
    }

    /**
     * @return list<string>
     */
    private function fetchRedirectUris(string $clientId): array
    {
        $statement = $this->database->connection()->prepare(
            'SELECT [redirect_uri] FROM [Auth].[client_redirect_uris] '
            . 'WHERE [client_id] = ? ORDER BY [redirect_uri]'
        );
        $statement->execute([$clientId]);

        $uris = [];
        while (($row = $statement->fetch()) !== false) {
            $uris[] = (string) $row['redirect_uri'];
        }

        return $uris;
    }
}
