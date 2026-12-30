<?php

declare(strict_types=1);

/** @var array<string, string> $env */
$baseDirectory = dirname(__DIR__);
$rawOrigins = $env['CORS_ALLOWED_ORIGINS'] ?? '';
$origins = [];

if (is_string($rawOrigins)) {
    foreach (explode(',', $rawOrigins) as $origin) {
        $origin = rtrim(trim($origin), '/');
        if ($origin !== '' && $origin !== '*') {
            $origins[] = $origin;
        }
    }
}

return [
    'env' => $env['APP_ENV'] ?? 'production',
    'debug' => filter_var($env['APP_DEBUG'] ?? 'false', FILTER_VALIDATE_BOOLEAN),
    'cors_allowed_origins' => array_values(array_unique($origins)),
    'rate_limit' => [
        'max' => max(0, (int) ($env['RATE_LIMIT_MAX'] ?? 120)),
        'window' => max(1, (int) ($env['RATE_LIMIT_WINDOW'] ?? 60)),
        'storage_path' => $baseDirectory . '/storage/rate_limit',
    ],
    'log_path' => $baseDirectory . '/storage/logs/app.log',
];
