<?php

declare(strict_types=1);

namespace App\Core;

use RuntimeException;

final class CsrfTokenManager
{
    private const SESSION_KEY = '_csrf_token';

    public function token(SessionStoreInterface $session): string
    {
        $existing = $session->get(self::SESSION_KEY);
        if (is_string($existing) && strlen($existing) === 64) {
            return $existing;
        }

        try {
            $token = bin2hex(random_bytes(32));
        } catch (\Throwable $exception) {
            throw new RuntimeException('Unable to generate CSRF token', 0, $exception);
        }

        $session->set(self::SESSION_KEY, $token);

        return $token;
    }

    public function validate(SessionStoreInterface $session, ?string $candidate): bool
    {
        $existing = $session->get(self::SESSION_KEY);
        if (!is_string($existing) || $existing === '' || !is_string($candidate) || $candidate === '') {
            return false;
        }

        return hash_equals($existing, $candidate);
    }

    public function rotate(SessionStoreInterface $session): string
    {
        $session->remove(self::SESSION_KEY);

        return $this->token($session);
    }
}
