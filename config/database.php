<?php

declare(strict_types=1);

/** @var array<string, string> $env */
$host = trim($env['DB_HOST'] ?? '');
$port = trim($env['DB_PORT'] ?? '1433');
$name = trim($env['DB_NAME'] ?? '');
$user = trim($env['DB_USER'] ?? '');
$password = $env['DB_PASSWORD'] ?? '';

if ($port === '') {
    $port = '1433';
}

$dsn = '';
if ($host !== '' && $name !== '') {
    $dsn = sprintf(
        'sqlsrv:Server=tcp:%s,%s;Database=%s;Encrypt=yes;TrustServerCertificate=no;LoginTimeout=30',
        $host,
        $port,
        $name
    );
}

return [
    'host' => $host,
    'port' => $port,
    'name' => $name,
    'user' => $user,
    'password' => $password,
    'dsn' => $dsn,
];
