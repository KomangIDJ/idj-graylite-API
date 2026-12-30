<?php

declare(strict_types=1);

namespace App\Repositories;

interface LoginAttemptRepositoryInterface
{
    public function countRecentFailures(string $username, string $ipAddress, int $windowMinutes): int;

    public function recordAttempt(string $username, string $ipAddress, bool $success): void;
}
