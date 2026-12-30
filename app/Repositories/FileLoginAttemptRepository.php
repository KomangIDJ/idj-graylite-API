<?php

declare(strict_types=1);

namespace App\Repositories;

use App\Auth\FileStore;

/**
 * Dev-only file-backed login attempt repository for throttling without [Auth].[login_attempts].
 */
final class FileLoginAttemptRepository implements LoginAttemptRepositoryInterface
{
    private const COLLECTION = 'login_attempts';
    private const MAX_RETENTION_SECONDS = 86400;

    public function __construct(private readonly FileStore $store)
    {
    }

    public function countRecentFailures(string $username, string $ipAddress, int $windowMinutes): int
    {
        if ($windowMinutes < 1) {
            return 0;
        }

        $cutoff = time() - ($windowMinutes * 60);
        $count = 0;

        foreach ($this->store->read(self::COLLECTION) as $attempt) {
            if (!is_array($attempt)) {
                continue;
            }

            if (
                ($attempt['username'] ?? null) === $username
                && ($attempt['ip_address'] ?? null) === $ipAddress
                && ($attempt['success'] ?? true) === false
                && (int) ($attempt['attempted_at'] ?? 0) >= $cutoff
            ) {
                $count++;
            }
        }

        return $count;
    }

    public function recordAttempt(string $username, string $ipAddress, bool $success): void
    {
        $now = time();
        $retainAfter = $now - self::MAX_RETENTION_SECONDS;

        $this->store->update(
            self::COLLECTION,
            static function (array &$attempts) use ($username, $ipAddress, $success, $now, $retainAfter): void {
                $pruned = [];
                foreach ($attempts as $attempt) {
                    if (is_array($attempt) && (int) ($attempt['attempted_at'] ?? 0) >= $retainAfter) {
                        $pruned[] = $attempt;
                    }
                }

                $pruned[] = [
                    'username' => $username,
                    'ip_address' => $ipAddress,
                    'success' => $success,
                    'attempted_at' => $now,
                ];

                $attempts = $pruned;
            }
        );
    }
}
