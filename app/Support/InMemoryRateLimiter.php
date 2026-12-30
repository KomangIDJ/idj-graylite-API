<?php

declare(strict_types=1);

namespace App\Support;

final class InMemoryRateLimiter implements RateLimiterInterface
{
    /**
     * @var array<string, list<int>>
     */
    private array $hits = [];

    public function __construct(private readonly ?int $fixedNow = null)
    {
    }

    public function consume(string $key, int $limit, int $windowSeconds): array
    {
        $now = $this->fixedNow ?? time();
        $hits = array_values(array_filter(
            $this->hits[$key] ?? [],
            static fn (int $timestamp): bool => $timestamp > $now - $windowSeconds
        ));

        if (count($hits) >= $limit) {
            $this->hits[$key] = $hits;
            $retryAfter = max(1, $windowSeconds - ($now - min($hits)));

            return ['allowed' => false, 'remaining' => 0, 'retry_after' => $retryAfter];
        }

        $hits[] = $now;
        $this->hits[$key] = $hits;

        return ['allowed' => true, 'remaining' => max(0, $limit - count($hits)), 'retry_after' => 0];
    }
}
