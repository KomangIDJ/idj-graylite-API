<?php

declare(strict_types=1);

namespace App\Middleware;

use App\Core\JsonResponse;
use App\Core\MiddlewareInterface;
use App\Exceptions\HttpException;
use App\Support\Logger;
use League\OAuth2\Server\Exception\OAuthServerException;
use Nyholm\Psr7\Response;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Throwable;

final class ErrorHandlerMiddleware implements MiddlewareInterface
{
    public function __construct(
        private readonly Logger $logger,
        private readonly bool $debug
    ) {
    }

    public function process(ServerRequestInterface $request, callable $next): ResponseInterface
    {
        try {
            return $next($request);
        } catch (OAuthServerException $exception) {
            return $this->handleOAuthException($request, $exception);
        } catch (HttpException $exception) {
            return $this->handleHttpException($request, $exception);
        } catch (Throwable $exception) {
            return $this->handleUnexpected($request, $exception);
        }
    }

    private function handleHttpException(ServerRequestInterface $request, HttpException $exception): ResponseInterface
    {
        if ($exception->getStatus() >= 500) {
            $this->logger->error('http_server_error', [
                'request_id' => $this->requestId($request),
                'method' => $request->getMethod(),
                'path' => $request->getUri()->getPath(),
                'code' => $exception->getErrorCode(),
                'message' => $exception->getMessage(),
            ]);
        }

        return JsonResponse::error(
            $exception->getErrorCode(),
            $exception->getMessage(),
            $this->requestId($request),
            $exception->getStatus(),
            $exception->getHeaders()
        );
    }

    private function handleOAuthException(
        ServerRequestInterface $request,
        OAuthServerException $exception
    ): ResponseInterface {
        if ($exception->hasRedirect()) {
            return $exception->generateHttpResponse(new Response(), false, JSON_UNESCAPED_SLASHES)
                ->withHeader('Cache-Control', 'no-store')
                ->withHeader('Pragma', 'no-cache');
        }

        $payload = $exception->getPayload();
        unset($payload['message']);

        if ($exception->getHttpStatusCode() >= 500) {
            $this->logger->error('oauth_server_error', [
                'request_id' => $this->requestId($request),
                'error' => $exception->getErrorType(),
                'exception' => Logger::describeThrowable($exception),
            ]);

            if (!$this->debug) {
                $payload = [
                    'error' => 'server_error',
                    'error_description' => 'The authorization server encountered an error.',
                ];
            }
        }

        $headers = [
            'Content-Type' => 'application/json; charset=utf-8',
            'Cache-Control' => 'no-store',
        ];

        $authorization = $request->getHeaderLine('Authorization');
        if ($exception->getErrorType() === 'invalid_client' && str_starts_with($authorization, 'Basic ')) {
            $headers['WWW-Authenticate'] = 'Basic realm="OAuth"';
        }

        $body = json_encode($payload, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
        if ($body === false) {
            $body = '{"error":"server_error"}';
        }

        return new Response($exception->getHttpStatusCode(), $headers, $body);
    }

    private function handleUnexpected(ServerRequestInterface $request, Throwable $exception): ResponseInterface
    {
        $this->logger->error('unhandled_exception', [
            'request_id' => $this->requestId($request),
            'method' => $request->getMethod(),
            'path' => $request->getUri()->getPath(),
            'exception' => Logger::describeThrowable($exception),
        ]);

        $message = $this->debug ? $exception->getMessage() : 'An internal error occurred.';

        return JsonResponse::error(
            'server_error',
            $message,
            $this->requestId($request),
            500
        );
    }

    private function requestId(ServerRequestInterface $request): string
    {
        $requestId = $request->getAttribute(RequestIdMiddleware::ATTRIBUTE);

        if (is_string($requestId) && $requestId !== '') {
            return $requestId;
        }

        return bin2hex(random_bytes(8));
    }
}
