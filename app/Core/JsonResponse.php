<?php

declare(strict_types=1);

namespace App\Core;

use JsonException;
use Nyholm\Psr7\Response;
use Psr\Http\Message\ResponseInterface;

final class JsonResponse
{
    /**
     * @param array<string, mixed> $payload
     * @param array<string, string> $headers
     */
    public static function ok(array $payload, int $status = 200, array $headers = []): ResponseInterface
    {
        return self::json($payload, $status, $headers);
    }

    /**
     * @param array<string, mixed> $payload
     * @param array<string, string> $headers
     */
    public static function json(array $payload, int $status = 200, array $headers = []): ResponseInterface
    {
        try {
            $body = json_encode($payload, JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
        } catch (JsonException) {
            $body = '{"error":{"code":"server_error","message":"Unable to encode response"}}';
            $status = 500;
        }

        return new Response($status, array_merge([
            'Content-Type' => 'application/json; charset=utf-8',
            'Cache-Control' => 'no-store',
        ], $headers), $body);
    }

    /**
     * @param array<string, mixed> $extra
     * @param array<string, string> $headers
     */
    public static function error(
        string $code,
        string $message,
        string $requestId,
        int $status,
        array $headers = [],
        array $extra = []
    ): ResponseInterface {
        $payload = [
            'error' => array_merge([
                'code' => $code,
                'message' => $message,
                'request_id' => $requestId,
            ], $extra),
        ];

        return self::json($payload, $status, $headers);
    }
}
