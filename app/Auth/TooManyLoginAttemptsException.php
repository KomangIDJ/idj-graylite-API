<?php

declare(strict_types=1);

namespace App\Auth;

use RuntimeException;

final class TooManyLoginAttemptsException extends RuntimeException
{
    public function __construct(private readonly int $retryAfterSeconds)
    {
        parent::__construct('Too many failed login attempts.');
    }

    public function getRetryAfterSeconds(): int
    {
        return $this->retryAfterSeconds;
    }
}
