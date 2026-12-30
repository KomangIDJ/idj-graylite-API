<?php

declare(strict_types=1);

/** @var array<string, string> $env */
$baseDirectory = dirname(__DIR__);

$resolvePath = static function (string $path) use ($baseDirectory): string {
    $path = trim($path);
    if ($path === '') {
        return '';
    }

    if (str_starts_with($path, '/') || preg_match('/^[A-Za-z]:[\\\\\/]/', $path) === 1) {
        return $path;
    }

    return $baseDirectory . '/' . ltrim($path, '/\\');
};

return [
    'private_key_path' => $resolvePath($env['OAUTH_PRIVATE_KEY_PATH'] ?? 'storage/keys/private.key'),
    'public_key_path' => $resolvePath($env['OAUTH_PUBLIC_KEY_PATH'] ?? 'storage/keys/public.key'),
    'encryption_key' => $env['OAUTH_ENCRYPTION_KEY'] ?? '',
    'access_token_ttl' => $env['OAUTH_ACCESS_TOKEN_TTL'] ?? 'PT15M',
    'refresh_token_ttl' => $env['OAUTH_REFRESH_TOKEN_TTL'] ?? 'PT8H',
    'auth_code_ttl' => $env['OAUTH_AUTH_CODE_TTL'] ?? 'PT10M',
];
