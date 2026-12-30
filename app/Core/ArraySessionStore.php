<?php

declare(strict_types=1);

namespace App\Core;

/**
 * In-memory session store for tests.
 */
final class ArraySessionStore implements SessionStoreInterface
{
    private int $generation = 1;

    /**
     * @param array<string, mixed> $data
     */
    public function __construct(private array $data = [])
    {
    }

    public function get(string $key, mixed $default = null): mixed
    {
        return $this->data[$key] ?? $default;
    }

    public function set(string $key, mixed $value): void
    {
        $this->data[$key] = $value;
    }

    public function remove(string $key): void
    {
        unset($this->data[$key]);
    }

    public function regenerate(): void
    {
        $this->generation++;
    }

    public function generation(): int
    {
        return $this->generation;
    }

    /**
     * @return array<string, mixed>
     */
    public function all(): array
    {
        return $this->data;
    }
}
