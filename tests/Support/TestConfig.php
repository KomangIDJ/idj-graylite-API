<?php

declare(strict_types=1);

namespace Tests\Support;

use App\Core\Config;
use RuntimeException;

final class TestConfig
{
    /**
     * @param array<string, mixed> $overrides
     */
    public static function make(array $overrides = []): Config
    {
        $keys = self::keys();
        $storage = sys_get_temp_dir() . '/erp-read-api-tests/';

        $base = [
            'app' => [
                'env' => 'testing',
                'debug' => true,
                'cors_allowed_origins' => ['https://app.example.test'],
                'rate_limit' => [
                    'max' => 1000,
                    'window' => 60,
                    'storage_path' => $storage . 'rate_limit',
                ],
                'log_path' => $storage . 'app.log',
            ],
            'auth' => [
                'storage' => [
                    'driver' => 'database',
                    'path' => $storage . 'auth',
                ],
                'seed' => [
                    'client_id' => 'frontend',
                    'client_name' => 'Frontend App',
                    'redirect_uri' => 'https://app.example.test/callback',
                ],
            ],
            'database' => [
                'host' => 'localhost',
                'port' => '1433',
                'name' => 'test',
                'user' => 'test',
                'password' => 'test',
                'dsn' => '',
            ],
            'oauth' => [
                'private_key_path' => $keys['private'],
                'public_key_path' => $keys['public'],
                'encryption_key' => 'test-encryption-key-0123456789abcdef',
                'access_token_ttl' => 'PT15M',
                'refresh_token_ttl' => 'PT8H',
                'auth_code_ttl' => 'PT10M',
            ],
            'erp' => [
                'users_table' => '[System].[user.management]',
                'users_columns' => [
                    'id' => 'id',
                    'username' => 'username',
                    'password' => 'password',
                    'active' => 'active',
                ],
                'login_max_attempts' => 3,
                'login_lock_minutes' => 15,
            ],
        ];

        return new Config(array_replace_recursive($base, $overrides));
    }

    /**
     * @return array{private: string, public: string}
     */
    public static function keys(): array
    {
        $directory = sys_get_temp_dir() . '/erp-read-api-test-keys';
        $private = $directory . '/private.key';
        $public = $directory . '/public.key';

        if (is_file($private) && is_file($public)) {
            return ['private' => $private, 'public' => $public];
        }

        if (!is_dir($directory) && !mkdir($directory, 0700, true) && !is_dir($directory)) {
            throw new RuntimeException('Unable to create test key directory.');
        }

        $resource = openssl_pkey_new([
            'private_key_bits' => 2048,
            'private_key_type' => OPENSSL_KEYTYPE_RSA,
        ]);

        if ($resource === false || !openssl_pkey_export($resource, $privatePem)) {
            throw new RuntimeException('Unable to generate test RSA key.');
        }

        $details = openssl_pkey_get_details($resource);
        if (!is_array($details) || !isset($details['key']) || !is_string($details['key'])) {
            throw new RuntimeException('Unable to export test public key.');
        }

        file_put_contents($private, $privatePem);
        chmod($private, 0600);
        file_put_contents($public, $details['key']);
        chmod($public, 0600);

        return ['private' => $private, 'public' => $public];
    }
}
