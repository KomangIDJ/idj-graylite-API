<?php

declare(strict_types=1);

/** @var array<string, string> $env */
return [
    'users_table' => '[System].[user.management]',
    'users_columns' => [
        'id' => trim($env['ERP_USERS_ID_COLUMN'] ?? ''),
        'username' => trim($env['ERP_USERS_USERNAME_COLUMN'] ?? ''),
        'password' => trim($env['ERP_USERS_PASSWORD_COLUMN'] ?? ''),
        'active' => trim($env['ERP_USERS_ACTIVE_COLUMN'] ?? ''),
    ],
    'login_max_attempts' => max(1, (int) ($env['LOGIN_MAX_ATTEMPTS'] ?? 5)),
    'login_lock_minutes' => max(1, (int) ($env['LOGIN_LOCK_MINUTES'] ?? 15)),
];
