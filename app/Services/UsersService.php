<?php

declare(strict_types=1);

namespace App\Services;

use App\Repositories\ErpUserRepositoryInterface;
use App\Support\PageRequest;

final class UsersService
{
    public function __construct(private readonly ErpUserRepositoryInterface $users)
    {
    }

    /**
     * @return array{data: list<array{id: mixed, username: string}>, total: int}
     */
    public function listUsers(PageRequest $pageRequest): array
    {
        $rows = $this->users->list(
            $pageRequest->offset,
            $pageRequest->perPage,
            $pageRequest->sortColumn,
            $pageRequest->sortDirection
        );

        return [
            'data' => $rows,
            'total' => $this->users->count(),
        ];
    }

    /**
     * @return array{id: mixed, username: string}|null
     */
    public function findActiveById(string $id): ?array
    {
        $user = $this->users->findById($id);

        if ($user === null || !$user['active']) {
            return null;
        }

        return [
            'id' => $user['id'],
            'username' => $user['username'],
        ];
    }
}
