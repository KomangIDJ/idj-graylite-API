<?php

declare(strict_types=1);

namespace App\Exceptions;

use RuntimeException;

final class HttpException extends RuntimeException
{
    /**
     * @param array<string, string> $headers
     */
    public function __construct(
        private readonly int $status,
        private readonly string $errorCode,
        string $message,
        private readonly array $headers = []
    ) {
        parent::__construct($message);
    }

    public function getStatus(): int
    {
        return $this->status;
    }

    public function getErrorCode(): string
    {
        return $this->errorCode;
    }

    /**
     * @return array<string, string>
     */
    public function getHeaders(): array
    {
        return $this->headers;
    }

    public static function badRequest(string $code, string $message): self
    {
        return new self(400, $code, $message);
    }

    public static function unauthorized(string $message = 'Authentication required'): self
    {
        return new self(
            401,
            'unauthorized',
            $message,
            ['WWW-Authenticate' => 'Bearer realm="api"']
        );
    }

    public static function forbidden(string $code, string $message): self
    {
        return new self(403, $code, $message);
    }

    public static function notFound(string $message = 'Resource not found'): self
    {
        return new self(404, 'not_found', $message);
    }

    /**
     * @param array<string, string> $headers
     */
    public static function tooManyRequests(string $message, array $headers = []): self
    {
        return new self(429, 'too_many_requests', $message, $headers);
    }

    public static function serverError(string $code, string $message): self
    {
        return new self(500, $code, $message);
    }
}
