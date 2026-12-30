<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Auth\InvalidCredentialsException;
use App\Auth\LoginService;
use App\Auth\TooManyLoginAttemptsException;
use PHPUnit\Framework\TestCase;
use Tests\Support\FakePasswordVerifier;
use Tests\Support\InMemoryErpUserRepository;
use Tests\Support\InMemoryLoginAttemptRepository;

final class LoginServiceTest extends TestCase
{
    private const USERS = [
        [
            'id' => '42',
            'username' => 'jane',
            'password' => 'stored-hash',
            'active' => true,
        ],
        [
            'id' => '7',
            'username' => 'inactive',
            'password' => 'stored-hash',
            'active' => false,
        ],
    ];

    public function testSuccessfulLoginReturnsSanitizedUser(): void
    {
        $users = new InMemoryErpUserRepository(self::USERS);
        $attempts = new InMemoryLoginAttemptRepository();
        $service = new LoginService($users, new FakePasswordVerifier(), $attempts, 3, 15);

        $result = $service->authenticate('jane', 'correct-password', '127.0.0.1');

        self::assertSame(['id' => '42', 'username' => 'jane'], $result);
        self::assertCount(1, $attempts->attempts);
        self::assertTrue($attempts->attempts[0]['success']);
    }

    public function testWrongPasswordIsRejectedAndRecorded(): void
    {
        $users = new InMemoryErpUserRepository(self::USERS);
        $attempts = new InMemoryLoginAttemptRepository();
        $service = new LoginService($users, new FakePasswordVerifier(), $attempts, 3, 15);

        try {
            $service->authenticate('jane', 'wrong-password', '127.0.0.1');
            self::fail('Expected invalid credentials exception.');
        } catch (InvalidCredentialsException $exception) {
            self::assertSame('Invalid username or password.', $exception->getMessage());
        }

        self::assertCount(1, $attempts->attempts);
        self::assertFalse($attempts->attempts[0]['success']);
    }

    public function testUnknownUserAndInactiveUserAreRejectedGenerically(): void
    {
        $users = new InMemoryErpUserRepository(self::USERS);
        $attempts = new InMemoryLoginAttemptRepository();
        $service = new LoginService($users, new FakePasswordVerifier(), $attempts, 5, 15);

        foreach (['nobody', 'inactive'] as $username) {
            try {
                $service->authenticate($username, 'correct-password', '127.0.0.1');
                self::fail('Expected invalid credentials exception.');
            } catch (InvalidCredentialsException $exception) {
                self::assertSame('Invalid username or password.', $exception->getMessage());
            }
        }

        self::assertCount(2, $attempts->attempts);
        self::assertFalse($attempts->attempts[0]['success']);
        self::assertFalse($attempts->attempts[1]['success']);
    }

    public function testTooManyFailuresLockLoginAndDoNotRecordMoreAttempts(): void
    {
        $users = new InMemoryErpUserRepository(self::USERS);
        $attempts = new InMemoryLoginAttemptRepository();
        $service = new LoginService($users, new FakePasswordVerifier(), $attempts, 3, 15);

        for ($i = 0; $i < 3; $i++) {
            try {
                $service->authenticate('jane', 'wrong', '127.0.0.1');
            } catch (InvalidCredentialsException) {
                // expected
            }
        }

        self::assertCount(3, $attempts->attempts);

        try {
            $service->authenticate('jane', 'correct-password', '127.0.0.1');
            self::fail('Expected lockout exception.');
        } catch (TooManyLoginAttemptsException $exception) {
            self::assertSame(900, $exception->getRetryAfterSeconds());
        }

        self::assertCount(3, $attempts->attempts);
    }

    public function testEmptyCredentialsAreRejectedWithoutDatabaseCalls(): void
    {
        $users = new InMemoryErpUserRepository(self::USERS);
        $attempts = new InMemoryLoginAttemptRepository();
        $service = new LoginService($users, new FakePasswordVerifier(), $attempts, 3, 15);

        foreach ([['', 'x'], ['jane', ''], [str_repeat('a', 201), 'x']] as [$username, $password]) {
            try {
                $service->authenticate($username, $password, '127.0.0.1');
                self::fail('Expected invalid credentials exception.');
            } catch (InvalidCredentialsException $exception) {
                self::assertSame('Invalid username or password.', $exception->getMessage());
            }
        }

        self::assertSame([], $attempts->attempts);
    }
}
