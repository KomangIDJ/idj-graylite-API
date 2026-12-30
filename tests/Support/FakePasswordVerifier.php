<?php

declare(strict_types=1);

namespace Tests\Support;

use App\Auth\PasswordVerifier;

final class FakePasswordVerifier extends PasswordVerifier
{
    public function __construct(
        private readonly string $expectedPassword = 'correct-password',
        private readonly string $expectedHash = 'stored-hash'
    ) {
    }

    public function verify(string $plainPassword, string $storedHash): bool
    {
        return hash_equals($this->expectedPassword, $plainPassword)
            && hash_equals($this->expectedHash, $storedHash);
    }
}
