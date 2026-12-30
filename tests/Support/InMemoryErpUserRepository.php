<?php

declare(strict_types=1);

namespace Tests\Support;

use App\Repositories\ErpUserRepositoryInterface;

final class InMemoryErpUserRepository implements ErpUserRepositoryInterface
{
    /**
     * @var list<array{id: mixed, username: string, password: string, active: bool}>
     */
    private array $users = [];

    /**
     * @var array{offset?: int, limit?: int, sortColumn?: string, direction?: string}
     */
    public array $lastListArguments = [];

    /**
     * @param list<array{id: mixed, username: string, password: string, active: bool}> $users
     */
    public function __construct(array $users = [])
    {
        $this->users = $users;
    }

    public function findByUsername(string $username): ?array
    {
        foreach ($this->users as $user) {
            if ($user['username'] === $username) {
                return $user;
            }
        }

        return null;
    }

    public function findById(string $id): ?array
    {
        foreach ($this->users as $user) {
            if ((string) $user['id'] === $id) {
                return [
                    'id' => $user['id'],
                    'username' => $user['username'],
                    'active' => $user['active'],
                ];
            }
        }

        return null;
    }

    public function list(int $offset, int $limit, string $sortColumn, string $direction): array
    {
        $this->lastListArguments = [
            'offset' => $offset,
            'limit' => $limit,
            'sortColumn' => $sortColumn,
            'direction' => $direction,
        ];

        $users = $this->users;
        usort($users, static function (array $left, array $right) use ($sortColumn, $direction): int {
            $comparison = strcmp((string) $left[$sortColumn], (string) $right[$sortColumn]);

            return $direction === 'DESC' ? -$comparison : $comparison;
        });

        $rows = [];
        foreach (array_slice($users, $offset, $limit) as $user) {
            $rows[] = [
                'id' => $user['id'],
                'username' => $user['username'],
            ];
        }

        return $rows;
    }

    public function count(): int
    {
        return count($this->users);
    }
}
