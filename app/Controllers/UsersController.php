<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Core\JsonResponse;
use App\Services\UsersService;
use App\Support\Paginator;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;

final class UsersController
{
    /**
     * Explicit allowlist of non-sensitive columns exposed by the baseline users endpoint.
     */
    private const SORTABLE_COLUMNS = ['id', 'username'];

    public function __construct(
        private readonly UsersService $users,
        private readonly Paginator $paginator
    ) {
    }

    public function handle(ServerRequestInterface $request): ResponseInterface
    {
        $pageRequest = $this->paginator->parse($request->getQueryParams(), self::SORTABLE_COLUMNS);
        $result = $this->users->listUsers($pageRequest);

        return JsonResponse::ok([
            'data' => $result['data'],
            'meta' => $this->paginator->meta($pageRequest, $result['total']),
        ]);
    }
}
