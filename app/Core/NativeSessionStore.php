<?php

declare(strict_types=1);

namespace App\Core;

final class NativeSessionStore implements SessionStoreInterface
{
    private bool $started = false;

    public function __construct(private readonly string $sessionName = 'erp_api_session')
    {
    }

    public function get(string $key, mixed $default = null): mixed
    {
        $this->start();

        return $_SESSION[$key] ?? $default;
    }

    public function set(string $key, mixed $value): void
    {
        $this->start();
        $_SESSION[$key] = $value;
    }

    public function remove(string $key): void
    {
        $this->start();
        unset($_SESSION[$key]);
    }

    public function regenerate(): void
    {
        $this->start();

        if (session_status() === PHP_SESSION_ACTIVE) {
            session_regenerate_id(true);
        }
    }

    private function start(): void
    {
        if ($this->started) {
            return;
        }

        if (session_status() !== PHP_SESSION_ACTIVE) {
            $https = $_SERVER['HTTPS'] ?? '';
            $secure = !empty($https) && strtolower((string) $https) !== 'off';

            session_name($this->sessionName);
            session_set_cookie_params([
                'lifetime' => 0,
                'path' => '/',
                'secure' => $secure,
                'httponly' => true,
                'samesite' => 'Lax',
            ]);
            session_start();
        }

        $this->started = true;
    }
}
