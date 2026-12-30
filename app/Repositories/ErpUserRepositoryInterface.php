<?php

declare(strict_types=1);

namespace App\Repositories;

interface ErpUserRepositoryInterface
{
    /**
     * @return array{id: mixed, username: string, password: string, active: bool}|null
     */
    public function findByUsername(string $username): ?array;

    /**
     * @return array{id: mixed, username: string, active: bool}|null
     */
    public function findById(string $id): ?array;

    /**
     * @return list<array{id: mixed, username: string}>
     */
    public function list(int $offset, int $limit, string $sortColumn, string $direction): array;

    public function count(): int;
}
