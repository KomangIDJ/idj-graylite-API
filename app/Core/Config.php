<?php

declare(strict_types=1);

namespace App\Core;

final class Config
{
    /**
     * @param array<string, mixed> $values
     */
    public function __construct(private readonly array $values)
    {
    }

    /**
     * Build configuration from files that each receive an `$env` array in scope.
     *
     * @param array<string, string> $files
     * @param array<string, string> $env
     */
    public static function fromFiles(array $files, array $env): self
    {
        $values = [];

        foreach ($files as $key => $file) {
            $loaded = (static function (string $file, array $env): array {
                return require $file;
            })($file, $env);

            $values[$key] = $loaded;
        }

        return new self($values);
    }

    public function get(string $key, mixed $default = null): mixed
    {
        $segments = explode('.', $key);
        $value = $this->values;

        foreach ($segments as $segment) {
            if (!is_array($value) || !array_key_exists($segment, $value)) {
                return $default;
            }

            $value = $value[$segment];
        }

        return $value;
    }

    /**
     * @return array<string, mixed>
     */
    public function all(): array
    {
        return $this->values;
    }
}
