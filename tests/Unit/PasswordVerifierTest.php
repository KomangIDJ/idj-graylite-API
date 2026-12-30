<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Auth\PasswordVerifier;
use App\Core\Database;
use App\Exceptions\ConfigurationException;
use App\Repositories\ErpUserRepository;
use PHPUnit\Framework\TestCase;
use Tests\Support\TestConfig;

final class PasswordVerifierTest extends TestCase
{
    public function testVerifiesUnsaltedSha1HashesInSupportedFormats(): void
    {
        $verifier = new PasswordVerifier();
        $hex = sha1('correct-password');

        self::assertTrue($verifier->verify('correct-password', $hex));
        self::assertTrue($verifier->verify('correct-password', strtoupper($hex)));
        self::assertTrue($verifier->verify('correct-password', '0x' . strtoupper($hex)));
        self::assertTrue($verifier->verify('correct-password', '0X' . $hex));
        self::assertTrue($verifier->verify('correct-password', sha1('correct-password', true)));
    }

    public function testRejectsWrongPasswordAndMalformedStoredHashes(): void
    {
        $verifier = new PasswordVerifier();
        $hex = sha1('correct-password');

        self::assertFalse($verifier->verify('wrong-password', $hex));
        self::assertFalse($verifier->verify('correct-password', ''));
        self::assertFalse($verifier->verify('correct-password', 'not-a-hash'));
        self::assertFalse($verifier->verify('correct-password', '0x' . substr($hex, 0, 38)));
        self::assertFalse($verifier->verify('correct-password', str_repeat('z', 40)));
    }

    public function testUserRepositoryRefusesMissingColumnMapping(): void
    {
        $database = new Database(TestConfig::make());

        $this->expectException(ConfigurationException::class);
        $this->expectExceptionMessage('ERP_USERS_ID_COLUMN');

        new ErpUserRepository($database, []);
    }

    public function testUserRepositoryRejectsEmptyConfiguredColumn(): void
    {
        $database = new Database(TestConfig::make());

        $this->expectException(ConfigurationException::class);
        $this->expectExceptionMessage('ERP_USERS_USERNAME_COLUMN');

        new ErpUserRepository($database, [
            'id' => 'id',
            'username' => '  ',
            'password' => 'password',
            'active' => 'active',
        ]);
    }
}
