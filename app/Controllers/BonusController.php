<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Core\JsonResponse;
use App\Services\BonusService;
use InvalidArgumentException;
use Psr\Http\Message\ResponseInterface as Response;
use Psr\Http\Message\ServerRequestInterface as Request;

class BonusController
{
    public function __construct(private BonusService $bonusService)
    {
    }

    public function index(Request $request): Response
    {
        $queryParams = $request->getQueryParams();

        try {
            $report = $this->bonusService->getReport($queryParams);

            return JsonResponse::ok([
                'status' => 'success',
                'data' => $report['data'],
                'pagination' => [
                    'total' => $report['total'],
                    'page' => $report['page'],
                    'limit' => $report['limit'],
                    'total_pages' => $report['total_pages'],
                ],
            ]);
        } catch (InvalidArgumentException $e) {
            return JsonResponse::json([
                'status' => 'error',
                'message' => $e->getMessage(),
            ], 400);
        }
    }
}
