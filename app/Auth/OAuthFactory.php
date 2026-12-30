<?php

declare(strict_types=1);

namespace App\Auth;

use App\Auth\Entities\ClientEntity;
use App\Core\Config;
use App\Exceptions\ConfigurationException;
use DateInterval;
use DateTimeImmutable;
use Defuse\Crypto\Key;
use Exception;
use League\OAuth2\Server\AuthorizationServer;
use League\OAuth2\Server\CryptKey;
use League\OAuth2\Server\Grant\AuthCodeGrant;
use League\OAuth2\Server\Grant\RefreshTokenGrant;
use League\OAuth2\Server\Repositories\AccessTokenRepositoryInterface;
use League\OAuth2\Server\Repositories\AuthCodeRepositoryInterface;
use League\OAuth2\Server\Repositories\ClientRepositoryInterface;
use League\OAuth2\Server\Repositories\RefreshTokenRepositoryInterface;
use League\OAuth2\Server\Repositories\ScopeRepositoryInterface;
use League\OAuth2\Server\ResourceServer;
use League\OAuth2\Server\ResponseTypes\BearerTokenResponse;
use Nyholm\Psr7\Response;

final class OAuthFactory
{
    private ?CryptKey $privateKey = null;
    private ?CryptKey $publicKey = null;

    /**
     * @var string|Key|null
     */
    private string|Key|null $encryptionKey = null;

    private ?AuthorizationServer $authorizationServer = null;
    private ?ResourceServer $resourceServer = null;

    public function __construct(
        private readonly Config $config,
        private readonly ClientRepositoryInterface $clients,
        private readonly AccessTokenRepositoryInterface $accessTokens,
        private readonly AuthCodeRepositoryInterface $authCodes,
        private readonly RefreshTokenRepositoryInterface $refreshTokens,
        private readonly ScopeRepositoryInterface $scopes
    ) {
    }

    public function authorizationServer(): AuthorizationServer
    {
        if ($this->authorizationServer instanceof AuthorizationServer) {
            return $this->authorizationServer;
        }

        $accessTokenTtl = $this->interval('oauth.access_token_ttl', 'PT15M');
        $refreshTokenTtl = $this->interval('oauth.refresh_token_ttl', 'PT8H');
        $authCodeTtl = $this->interval('oauth.auth_code_ttl', 'PT10M');

        $server = new AuthorizationServer(
            $this->clients,
            $this->accessTokens,
            $this->scopes,
            $this->privateKey(),
            $this->encryptionKey()
        );
        $server->setDefaultScope('');

        $authCodeGrant = new AuthCodeGrant($this->authCodes, $this->refreshTokens, $authCodeTtl);
        $authCodeGrant->setRefreshTokenTTL($refreshTokenTtl);

        $refreshTokenGrant = new RefreshTokenGrant($this->refreshTokens);
        $refreshTokenGrant->setRefreshTokenTTL($refreshTokenTtl);

        $server->enableGrantType($authCodeGrant, $accessTokenTtl);
        $server->enableGrantType($refreshTokenGrant, $accessTokenTtl);

        $this->authorizationServer = $server;

        return $server;
    }

    public function resourceServer(): ResourceServer
    {
        if ($this->resourceServer instanceof ResourceServer) {
            return $this->resourceServer;
        }

        $this->resourceServer = new ResourceServer($this->accessTokens, $this->publicKey());

        return $this->resourceServer;
    }

    /**
     * Issue an RS256 OAuth2 access token and refresh token directly for an authenticated user.
     *
     * @return array{token_type: string, expires_in: int, access_token: string, refresh_token?: string}
     */
    public function issueTokensForUser(string $userId, ?string $clientId = null): array
    {
        $resolvedClientId = ($clientId !== null && trim($clientId) !== '')
            ? trim($clientId)
            : (string) $this->config->get('auth.seed.client_id', 'frontend');

        $client = $this->clients->getClientEntity($resolvedClientId)
            ?? new ClientEntity($resolvedClientId, 'API Client', [], false);

        $now = new DateTimeImmutable();
        $accessTokenTtl = $this->interval('oauth.access_token_ttl', 'PT15M');
        $refreshTokenTtl = $this->interval('oauth.refresh_token_ttl', 'PT8H');

        $accessToken = $this->accessTokens->getNewToken($client, [], $userId);
        $accessToken->setIdentifier(bin2hex(random_bytes(40)));
        $accessToken->setExpiryDateTime($now->add($accessTokenTtl));
        $accessToken->setPrivateKey($this->privateKey());
        $this->accessTokens->persistNewAccessToken($accessToken);

        $responseType = new BearerTokenResponse();
        $responseType->setPrivateKey($this->privateKey());
        $responseType->setEncryptionKey($this->encryptionKey());
        $responseType->setAccessToken($accessToken);

        $refreshToken = $this->refreshTokens->getNewRefreshToken();
        if ($refreshToken !== null) {
            $refreshToken->setIdentifier(bin2hex(random_bytes(40)));
            $refreshToken->setExpiryDateTime($now->add($refreshTokenTtl));
            $refreshToken->setAccessToken($accessToken);
            $this->refreshTokens->persistNewRefreshToken($refreshToken);
            $responseType->setRefreshToken($refreshToken);
        }

        $psrResponse = $responseType->generateHttpResponse(new Response());

        /** @var array{token_type: string, expires_in: int, access_token: string, refresh_token?: string} $payload */
        $payload = json_decode((string) $psrResponse->getBody(), true, 512, JSON_THROW_ON_ERROR);

        return $payload;
    }

    public function publicKey(): CryptKey
    {
        if ($this->publicKey instanceof CryptKey) {
            return $this->publicKey;
        }

        $path = (string) $this->config->get('oauth.public_key_path', '');
        self::assertKeyFile($path, 'public');

        $this->publicKey = new CryptKey($path);

        return $this->publicKey;
    }

    /**
     * @return string|Key
     */
    public function encryptionKey(): string|Key
    {
        if ($this->encryptionKey !== null) {
            return $this->encryptionKey;
        }

        $value = trim((string) $this->config->get('oauth.encryption_key', ''));
        if (strlen($value) < 32) {
            throw new ConfigurationException('OAUTH_ENCRYPTION_KEY must be at least 32 characters.');
        }

        if (str_starts_with($value, 'def00000')) {
            try {
                $this->encryptionKey = Key::loadFromAsciiSafeString($value);
            } catch (Exception $exception) {
                throw new ConfigurationException('OAUTH_ENCRYPTION_KEY is not a valid key.', 0, $exception);
            }

            return $this->encryptionKey;
        }

        $this->encryptionKey = $value;

        return $this->encryptionKey;
    }

    private function privateKey(): CryptKey
    {
        if ($this->privateKey instanceof CryptKey) {
            return $this->privateKey;
        }

        $path = (string) $this->config->get('oauth.private_key_path', '');
        self::assertKeyFile($path, 'private');

        $this->privateKey = new CryptKey($path);

        return $this->privateKey;
    }

    private function interval(string $key, string $default): DateInterval
    {
        $value = (string) $this->config->get($key, $default);

        try {
            return new DateInterval($value);
        } catch (Exception $exception) {
            throw new ConfigurationException(sprintf('%s is not a valid ISO 8601 duration.', $key), 0, $exception);
        }
    }

    private static function assertKeyFile(string $path, string $label): void
    {
        if ($path === '' || !is_file($path) || !is_readable($path)) {
            throw new ConfigurationException(
                sprintf('OAuth %s key not found. Run scripts/generate-keys.php first.', $label)
            );
        }

        $permissions = fileperms($path);
        if ($permissions === false || ($permissions & 0077) !== 0) {
            throw new ConfigurationException(
                sprintf('OAuth %s key permissions must be 0600 (owner read/write only).', $label)
            );
        }
    }
}
