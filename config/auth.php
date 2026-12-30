<?php

declare(strict_types=1);

/** @var array<string, string> $env */
$baseDirectory = dirname(__DIR__);
$driver = strtolower(trim($env['AUTH_STORAGE'] ?? 'database'));

if ($driver === '') {
    $driver = 'database';
}

return [
    'storage' => [
        'driver' => $driver,
        'path' => $baseDirectory . '/storage/auth',
    ],
    'seed' => [
        'client_id' => trim($env['OAUTH_CLIENT_ID'] ?? 'frontend') ?: 'frontend',
        'client_name' => trim($env['OAUTH_CLIENT_NAME'] ?? 'Frontend App') ?: 'Frontend App',
        'redirect_uri' => trim($env['OAUTH_REDIRECT_URI'] ?? ''),
    ],
];
