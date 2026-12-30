<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Core\JsonResponse;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;

/**
 * Returns service status and available API endpoints at GET /.
 */
final class HomeController
{
    public function handle(ServerRequestInterface $request): ResponseInterface
    {
        return JsonResponse::ok([
            'status' => 'ok',
            'endpoints' => [
                'login' => '/login',
                'token' => '/oauth/token',
                'revoke' => '/oauth/revoke',
                'health' => '/health',
                'sales_report' => '/api/v1/reports/sales',
                'bonus_report' => '/api/v1/reports/bonus',
            ],
        ]);
    }
}
