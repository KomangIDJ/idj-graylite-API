<?php

declare(strict_types=1);

namespace App\Support;

interface RateLimiterInterface
{
    /**
     * @return array{allowed: bool, remaining: int, retry_after: int}
     */
    public function consume(string $key, int $limit, int $windowSeconds): array;
}
