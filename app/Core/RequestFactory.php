<?php

declare(strict_types=1);

namespace App\Core;

use Nyholm\Psr7\ServerRequest;
use Nyholm\Psr7\Stream;
use Psr\Http\Message\ServerRequestInterface;

final class RequestFactory
{
    /**
     * @param array<string, mixed> $server
     * @param array<string, mixed> $query
     * @param array<string, mixed> $body
     * @param array<string, mixed> $cookies
     */
    public static function create(
        string $method,
        string $uri,
        array $headers = [],
        string $body = '',
        array $server = [],
        array $query = [],
        array $cookies = [],
        mixed $parsedBody = null
    ): ServerRequestInterface {
        $stream = Stream::create($body);
        $request = new ServerRequest($method, $uri, $headers, $stream, '1.1', $server);

        if ($query !== []) {
            $request = $request->withQueryParams($query);
        }

        if ($cookies !== []) {
            $request = $request->withCookieParams($cookies);
        }

        if ($parsedBody !== null) {
            $request = $request->withParsedBody($parsedBody);
        }

        return $request;
    }

    public static function fromGlobals(): ServerRequestInterface
    {
        $method = strtoupper((string) ($_SERVER['REQUEST_METHOD'] ?? 'GET'));
        $uri = self::buildUri($_SERVER);
        $headers = self::collectHeaders($_SERVER);
        $rawBody = file_get_contents('php://input');
        $body = $rawBody === false ? '' : $rawBody;

        $request = self::create(
            $method,
            $uri,
            $headers,
            $body,
            $_SERVER,
            $_GET,
            $_COOKIE,
            null
        );

        $contentType = $request->getHeaderLine('Content-Type');
        if ($_POST !== [] && str_starts_with(strtolower($contentType), 'application/x-www-form-urlencoded')) {
            $request = $request->withParsedBody($_POST);
        } elseif ($_POST !== [] && str_starts_with(strtolower($contentType), 'multipart/form-data')) {
            $request = $request->withParsedBody($_POST);
        }

        return $request;
    }

    /**
     * @param array<string, mixed> $server
     */
    private static function buildUri(array $server): string
    {
        $https = $server['HTTPS'] ?? '';
        $scheme = (!empty($https) && strtolower((string) $https) !== 'off') ? 'https' : 'http';
        $host = (string) ($server['HTTP_HOST'] ?? $server['SERVER_NAME'] ?? 'localhost');
        $requestUri = (string) ($server['REQUEST_URI'] ?? '/');

        if ($requestUri === '') {
            $requestUri = '/';
        }

        if (!str_starts_with($requestUri, '/')) {
            $requestUri = '/' . $requestUri;
        }

        return $scheme . '://' . $host . $requestUri;
    }

    /**
     * @param array<string, mixed> $server
     * @return array<string, string>
     */
    private static function collectHeaders(array $server): array
    {
        $headers = [];

        foreach ($server as $key => $value) {
            if (!is_string($key) || !is_scalar($value)) {
                continue;
            }

            if (str_starts_with($key, 'HTTP_')) {
                $name = str_replace(' ', '-', ucwords(strtolower(str_replace('_', ' ', substr($key, 5)))));
                $headers[$name] = (string) $value;
            } elseif (in_array($key, ['CONTENT_TYPE', 'CONTENT_LENGTH'], true)) {
                $name = str_replace(' ', '-', ucwords(strtolower(str_replace('_', ' ', $key))));
                $headers[$name] = (string) $value;
            }
        }

        return $headers;
    }
}
