<?php

declare(strict_types=1);

namespace App\Core;

use Psr\Http\Message\ResponseInterface;

final class ResponseEmitter
{
    public static function emit(ResponseInterface $response): void
    {
        if (!headers_sent()) {
            http_response_code($response->getStatusCode());

            foreach ($response->getHeaders() as $name => $values) {
                foreach ($values as $index => $value) {
                    header($name . ': ' . $value, $index === 0);
                }
            }
        }

        echo (string) $response->getBody();
    }
}
