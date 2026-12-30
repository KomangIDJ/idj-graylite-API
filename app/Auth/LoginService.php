<?php

declare(strict_types=1);

namespace App\Auth;

use App\Repositories\ErpUserRepositoryInterface;
use App\Repositories\LoginAttemptRepositoryInterface;

class LoginService
{
    public function __construct(
        private readonly ErpUserRepositoryInterface $users,
        private readonly PasswordVerifier $passwordVerifier,
        private readonly LoginAttemptRepositoryInterface $attempts,
        private readonly int $maxAttempts = 5,
        private readonly int $lockMinutes = 15
    ) {
    }

    /**
     * @return array{id: mixed, username: string}
     */
    public function authenticate(string $username, string $password, string $ipAddress): array
    {
        if ($username === '' || $password === '' || strlen($username) > 200 || strlen($password) > 1024) {
            throw new InvalidCredentialsException('Invalid username or password.');
        }

        $recentFailures = $this->attempts->countRecentFailures($username, $ipAddress, $this->lockMinutes);
        if ($recentFailures >= $this->maxAttempts) {
            throw new TooManyLoginAttemptsException($this->lockMinutes * 60);
        }

        $user = $this->users->findByUsername($username);

        if ($user === null || !$user['active']) {
            $this->attempts->recordAttempt($username, $ipAddress, false);
            throw new InvalidCredentialsException('Invalid username or password.');
        }

        if (!$this->passwordVerifier->verify($password, $user['password'])) {
            $this->attempts->recordAttempt($username, $ipAddress, false);
            throw new InvalidCredentialsException('Invalid username or password.');
        }

        $this->attempts->recordAttempt($username, $ipAddress, true);

        return [
            'id' => $user['id'],
            'username' => $user['username'],
        ];
    }
}
