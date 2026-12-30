<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Core\JsonResponse;
use App\Exceptions\HttpException;
use App\Services\UsersService;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;

final class MeController
{
    public function __construct(private readonly UsersService $users)
    {
    }

    public function handle(ServerRequestInterface $request): ResponseInterface
    {
        $userId = $request->getAttribute('oauth_user_id');

        if (!is_string($userId) && !is_int($userId)) {
            throw HttpException::unauthorized('Authentication required');
        }

        $user = $this->users->findActiveById((string) $userId);

        if ($user === null) {
            throw HttpException::notFound('User not found');
        }

        return JsonResponse::ok(['data' => $user]);
    }
}
