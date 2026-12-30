<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Services\SalesService;
use Exception;
use InvalidArgumentException;
use Psr\Http\Message\ResponseInterface as Response;
use Psr\Http\Message\ServerRequestInterface as Request;

class SalesController
{
    public function __construct(private SalesService $salesService)
    {
    }

    public function index(Request $request, Response $response): Response
    {
        $queryParams = $request->getQueryParams();

        try {
            $report = $this->salesService->getReport($queryParams);

            $payload = json_encode([
                'status' => 'success',
                'data' => $report['data'],
                'pagination' => [
                    'total' => $report['total'],
                    'page' => $report['page'],
                    'limit' => $report['limit'],
                    'total_pages' => $report['total_pages'],
                ],
            ], JSON_THROW_ON_ERROR);

            $response->getBody()->write($payload);
            return $response->withHeader('Content-Type', 'application/json')->withStatus(200);
        } catch (InvalidArgumentException $e) {
            $payload = json_encode([
                'status' => 'error',
                'message' => $e->getMessage(),
            ], JSON_THROW_ON_ERROR);

            $response->getBody()->write($payload);
            return $response->withHeader('Content-Type', 'application/json')->withStatus(400);
        } catch (Exception $e) {
            $payload = json_encode([
                'status' => 'error',
                'message' => 'Internal server error',
            ], JSON_THROW_ON_ERROR);

            $response->getBody()->write($payload);
            return $response->withHeader('Content-Type', 'application/json')->withStatus(500);
        }
    }
}
