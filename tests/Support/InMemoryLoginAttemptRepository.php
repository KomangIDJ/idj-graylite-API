<?php

declare(strict_types=1);

namespace Tests\Support;

use App\Repositories\LoginAttemptRepositoryInterface;

final class InMemoryLoginAttemptRepository implements LoginAttemptRepositoryInterface
{
    /**
     * @var list<array{username: string, ip: string, success: bool}>
     */
    public array $attempts = [];

    public function countRecentFailures(string $username, string $ipAddress, int $windowMinutes): int
    {
        $count = 0;

        foreach ($this->attempts as $attempt) {
            if (
                $attempt['username'] === $username
                && $attempt['ip'] === $ipAddress
                && $attempt['success'] === false
            ) {
                $count++;
            }
        }

        return $count;
    }

    public function recordAttempt(string $username, string $ipAddress, bool $success): void
    {
        $this->attempts[] = [
            'username' => $username,
            'ip' => $ipAddress,
            'success' => $success,
        ];
    }
}
