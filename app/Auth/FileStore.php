<?php

declare(strict_types=1);

namespace App\Auth;

use JsonException;
use RuntimeException;

/**
 * Dev-only JSON file store for local auth state when no [Auth] schema exists.
 *
 * Each collection is a JSON file under the storage directory. Access is serialized with
 * an exclusive/shared flock() on a sibling .lock file and writes are atomic renames.
 * Files are chmod 0600 because they contain token IDs, codes and password hashes.
 */
final class FileStore
{
    public function __construct(private readonly string $directory)
    {
    }

    /**
     * @return array<mixed>
     */
    public function read(string $collection): array
    {
        $lock = $this->openLock($collection, LOCK_SH);

        try {
            return $this->readUnlocked($collection);
        } finally {
            flock($lock, LOCK_UN);
            fclose($lock);
        }
    }

    /**
     * Atomically read, mutate (by reference) and write a collection.
     *
     * @param callable(array<mixed>&): mixed $callback
     */
    public function update(string $collection, callable $callback): mixed
    {
        $lock = $this->openLock($collection, LOCK_EX);

        try {
            $data = $this->readUnlocked($collection);
            $result = $callback($data);
            $this->writeUnlocked($collection, $data);

            return $result;
        } finally {
            flock($lock, LOCK_UN);
            fclose($lock);
        }
    }

    /**
     * @return resource
     */
    private function openLock(string $collection, int $operation)
    {
        $this->ensureDirectory();

        $handle = @fopen($this->path($collection) . '.lock', 'c');
        if ($handle === false) {
            throw new RuntimeException('Unable to open auth storage lock file.');
        }

        if (!flock($handle, $operation)) {
            fclose($handle);
            throw new RuntimeException('Unable to lock auth storage.');
        }

        return $handle;
    }

    /**
     * @return array<mixed>
     */
    private function readUnlocked(string $collection): array
    {
        $file = $this->path($collection);
        if (!is_file($file)) {
            return [];
        }

        $raw = file_get_contents($file);
        if ($raw === false) {
            throw new RuntimeException('Unable to read auth storage.');
        }

        if (trim($raw) === '') {
            return [];
        }

        try {
            $decoded = json_decode($raw, true, 512, JSON_THROW_ON_ERROR);
        } catch (JsonException $exception) {
            throw new RuntimeException('Auth storage is corrupted.', 0, $exception);
        }

        if (!is_array($decoded)) {
            throw new RuntimeException('Auth storage is corrupted.');
        }

        return $decoded;
    }

    /**
     * @param array<mixed> $data
     */
    private function writeUnlocked(string $collection, array $data): void
    {
        try {
            $encoded = json_encode($data, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR);
        } catch (JsonException $exception) {
            throw new RuntimeException('Unable to encode auth storage.', 0, $exception);
        }

        $file = $this->path($collection);
        $temporary = $file . '.' . bin2hex(random_bytes(6)) . '.tmp';

        if (file_put_contents($temporary, $encoded . "\n", LOCK_EX) === false) {
            throw new RuntimeException('Unable to write auth storage.');
        }

        @chmod($temporary, 0600);

        if (!rename($temporary, $file)) {
            @unlink($temporary);
            throw new RuntimeException('Unable to replace auth storage.');
        }
    }

    private function ensureDirectory(): void
    {
        if (is_dir($this->directory)) {
            return;
        }

        if (!@mkdir($this->directory, 0770, true) && !is_dir($this->directory)) {
            throw new RuntimeException('Unable to create auth storage directory.');
        }
    }

    private function path(string $collection): string
    {
        if (preg_match('/\A[a-z0-9_]+\z/', $collection) !== 1) {
            throw new RuntimeException('Invalid auth storage collection name.');
        }

        return rtrim($this->directory, '/\\') . DIRECTORY_SEPARATOR . $collection . '.json';
    }
}
