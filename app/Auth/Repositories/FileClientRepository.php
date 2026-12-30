<?php

declare(strict_types=1);

namespace App\Auth\Repositories;

use App\Auth\Entities\ClientEntity;
use App\Auth\FileStore;
use League\OAuth2\Server\Entities\ClientEntityInterface;
use League\OAuth2\Server\Repositories\ClientRepositoryInterface;

/**
 * Dev-only file-backed OAuth client repository.
 */
final class FileClientRepository implements ClientRepositoryInterface
{
    private const COLLECTION = 'clients';

    public function __construct(private readonly FileStore $store)
    {
    }

    public function getClientEntity(mixed $clientIdentifier): ?ClientEntityInterface
    {
        $clientId = (string) $clientIdentifier;
        $row = $this->fetchClient($clientId);

        if ($row === null || !($row['is_active'] ?? false)) {
            return null;
        }

        $redirectUris = $this->normalizeRedirectUris($row['redirect_uris'] ?? []);

        return new ClientEntity(
            $clientId,
            (string) ($row['name'] ?? $clientId),
            $redirectUris,
            (bool) ($row['is_confidential'] ?? false)
        );
    }

    public function validateClient(mixed $clientIdentifier, mixed $clientSecret, mixed $grantType): bool
    {
        $clientId = (string) $clientIdentifier;
        $row = $this->fetchClient($clientId);

        if ($row === null || !($row['is_active'] ?? false)) {
            return false;
        }

        if (!(bool) ($row['is_confidential'] ?? false)) {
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
    private function fetchClient(string $clientId): ?array
    {
        if ($clientId === '') {
            return null;
        }

        $clients = $this->store->read(self::COLLECTION);
        $row = $clients[$clientId] ?? null;

        return is_array($row) ? $row : null;
    }

    /**
     * @return list<string>
     */
    private function normalizeRedirectUris(mixed $raw): array
    {
        if (!is_array($raw)) {
            return [];
        }

        $uris = [];
        foreach ($raw as $uri) {
            if (is_string($uri) && $uri !== '') {
                $uris[] = $uri;
            }
        }

        sort($uris);

        return $uris;
    }
}
