<?php

declare(strict_types=1);

namespace App\Support;

use Throwable;

final class FileRateLimiter implements RateLimiterInterface
{
    public function __construct(private readonly string $directory)
    {
    }

    public function consume(string $key, int $limit, int $windowSeconds): array
    {
        if ($limit < 1 || $windowSeconds < 1) {
            return ['allowed' => true, 'remaining' => max(0, $limit), 'retry_after' => 0];
        }

        try {
            if (!is_dir($this->directory) && !@mkdir($this->directory, 0770, true) && !is_dir($this->directory)) {
                return ['allowed' => true, 'remaining' => $limit, 'retry_after' => 0];
            }

            $file = rtrim($this->directory, '/\\') . DIRECTORY_SEPARATOR . hash('sha256', $key) . '.json';
            $handle = @fopen($file, 'c+');
            if ($handle === false) {
                return ['allowed' => true, 'remaining' => $limit, 'retry_after' => 0];
            }

            try {
                if (!flock($handle, LOCK_EX)) {
                    return ['allowed' => true, 'remaining' => $limit, 'retry_after' => 0];
                }

                $now = time();
                $raw = stream_get_contents($handle);
                $timestamps = [];
                if (is_string($raw) && $raw !== '') {
                    $decoded = json_decode($raw, true);
                    if (is_array($decoded)) {
                        foreach ($decoded as $timestamp) {
                            if (is_int($timestamp) && $timestamp > $now - $windowSeconds) {
                                $timestamps[] = $timestamp;
                            }
                        }
                    }
                }

                if (count($timestamps) >= $limit) {
                    $oldest = min($timestamps);
                    $retryAfter = max(1, $windowSeconds - ($now - $oldest));

                    return [
                        'allowed' => false,
                        'remaining' => 0,
                        'retry_after' => $retryAfter,
                    ];
                }

                $timestamps[] = $now;
                $encoded = json_encode($timestamps);
                if ($encoded !== false) {
                    rewind($handle);
                    ftruncate($handle, 0);
                    fwrite($handle, $encoded);
                    fflush($handle);
                }

                return [
                    'allowed' => true,
                    'remaining' => max(0, $limit - count($timestamps)),
                    'retry_after' => 0,
                ];
            } finally {
                flock($handle, LOCK_UN);
                fclose($handle);
            }
        } catch (Throwable) {
            return ['allowed' => true, 'remaining' => $limit, 'retry_after' => 0];
        }
    }
}
