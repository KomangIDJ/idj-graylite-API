<?php

declare(strict_types=1);

namespace App\Core;

/**
 * Minimal .env loader. Real environment variables always win over file values.
 */
final class Dotenv
{
    /**
     * @return array<string, string>
     */
    public static function load(string $path): array
    {
        $environment = getenv();
        $values = is_array($environment) ? $environment : [];

        if (!is_file($path) || !is_readable($path)) {
            return $values;
        }

        $lines = file($path, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES);
        if ($lines === false) {
            return $values;
        }

        foreach ($lines as $line) {
            $line = trim($line);
            if ($line === '' || str_starts_with($line, '#')) {
                continue;
            }

            if (str_starts_with($line, 'export ')) {
                $line = trim(substr($line, 7));
            }

            $separator = strpos($line, '=');
            if ($separator === false) {
                continue;
            }

            $key = trim(substr($line, 0, $separator));
            if ($key === '') {
                continue;
            }

            $value = trim(substr($line, $separator + 1));
            $value = self::unquote($value);

            $existing = $values[$key] ?? null;
            if ($existing === false || $existing === null || $existing === '') {
                $values[$key] = $value;
            }
        }

        return $values;
    }

    private static function unquote(string $value): string
    {
        if (strlen($value) < 2) {
            return $value;
        }

        $first = $value[0];
        $last = $value[strlen($value) - 1];

        if (($first === '"' || $first === "'") && $first === $last) {
            $inner = substr($value, 1, -1);

            return $first === '"' ? stripcslashes($inner) : $inner;
        }

        return $value;
    }
}
