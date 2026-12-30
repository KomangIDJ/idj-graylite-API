<?php

declare(strict_types=1);

namespace App\Support;

use Throwable;

final class Logger
{
    public function __construct(private readonly string $path)
    {
    }

    /**
     * @param array<string, mixed> $context
     */
    public function info(string $message, array $context = []): void
    {
        $this->log('info', $message, $context);
    }

    /**
     * @param array<string, mixed> $context
     */
    public function warning(string $message, array $context = []): void
    {
        $this->log('warning', $message, $context);
    }

    /**
     * @param array<string, mixed> $context
     */
    public function error(string $message, array $context = []): void
    {
        $this->log('error', $message, $context);
    }

    /**
     * @param array<string, mixed> $context
     */
    private function log(string $level, string $message, array $context): void
    {
        $entry = [
            'timestamp' => gmdate('c'),
            'level' => $level,
            'message' => self::redactString($message),
            'context' => self::redact($context),
        ];

        $encoded = json_encode($entry, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
        if ($encoded === false) {
            return;
        }

        $directory = dirname($this->path);
        if (!is_dir($directory)) {
            @mkdir($directory, 0770, true);
        }

        @file_put_contents($this->path, $encoded . PHP_EOL, FILE_APPEND | LOCK_EX);
    }

    /**
     * @param array<mixed> $context
     * @return array<mixed>
     */
    public static function redact(array $context): array
    {
        $safe = [];

        foreach ($context as $key => $value) {
            if (is_string($key) && self::isSensitiveKey($key)) {
                $safe[$key] = '[REDACTED]';
                continue;
            }

            if (is_array($value)) {
                $safe[$key] = self::redact($value);
            } elseif (is_string($value)) {
                $safe[$key] = self::redactString($value);
            } elseif ($value instanceof Throwable) {
                $safe[$key] = self::describeThrowable($value);
            } else {
                $safe[$key] = $value;
            }
        }

        return $safe;
    }

    public static function redactString(string $value): string
    {
        $patterns = [
            '/(password|pwd|secret|token|authorization)\s*[=:]\s*[^;\s,]+/i' => '$1=[REDACTED]',
            '/Bearer\s+[A-Za-z0-9\-._~+\/]+=*/i' => 'Bearer [REDACTED]',
            '/Basic\s+[A-Za-z0-9+\/]+=*/i' => 'Basic [REDACTED]',
            '/Password\s*=\s*[^;]+/i' => 'Password=[REDACTED]',
        ];

        return (string) preg_replace(array_keys($patterns), array_values($patterns), $value);
    }

    /**
     * @return array<string, mixed>
     */
    public static function describeThrowable(Throwable $throwable): array
    {
        return [
            'class' => $throwable::class,
            'message' => self::redactString($throwable->getMessage()),
            'file' => $throwable->getFile(),
            'line' => $throwable->getLine(),
        ];
    }

    private static function isSensitiveKey(string $key): bool
    {
        return preg_match('/(pass|pwd|secret|token|authorization|dsn|connection|private_key|encryption_key)/i', $key)
            === 1;
    }
}
