<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Core\Database;
use App\Core\JsonResponse;
use App\Exceptions\HttpException;
use App\Support\Logger;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Throwable;

final class HealthController
{
    public function __construct(
        private readonly Database $database,
        private readonly Logger $logger
    ) {
    }

    public function handle(ServerRequestInterface $request): ResponseInterface
    {
        try {
            $healthy = $this->database->healthCheck();
        } catch (Throwable $exception) {
            $this->logger->error('health_check_failed', [
                'request_id' => $request->getAttribute('request_id'),
                'exception' => Logger::describeThrowable($exception),
            ]);

            throw HttpException::serverError('database_unavailable', 'Database is unavailable');
        }

        if (!$healthy) {
            throw HttpException::serverError('database_unavailable', 'Database is unavailable');
        }

        return JsonResponse::ok([
            'status' => 'ok',
            'database' => 'ok',
        ]);
    }
}
