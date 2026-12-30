<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Core\ArraySessionStore;
use App\Core\CsrfTokenManager;
use PHPUnit\Framework\TestCase;

final class CsrfTokenManagerTest extends TestCase
{
    public function testTokenIsGeneratedReusedValidatedAndRotated(): void
    {
        $session = new ArraySessionStore();
        $csrf = new CsrfTokenManager();

        $token = $csrf->token($session);
        self::assertSame(64, strlen($token));
        self::assertSame($token, $csrf->token($session));
        self::assertTrue($csrf->validate($session, $token));
        self::assertFalse($csrf->validate($session, $token . 'x'));
        self::assertFalse($csrf->validate($session, null));
        self::assertFalse($csrf->validate($session, ''));

        $rotated = $csrf->rotate($session);
        self::assertNotSame($token, $rotated);
        self::assertFalse($csrf->validate($session, $token));
        self::assertTrue($csrf->validate($session, $rotated));
    }

    public function testValidationFailsWithoutStoredToken(): void
    {
        $session = new ArraySessionStore();
        $csrf = new CsrfTokenManager();

        self::assertFalse($csrf->validate($session, 'anything'));
    }
}
