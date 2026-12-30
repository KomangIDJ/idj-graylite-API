<?php

declare(strict_types=1);

namespace App\Auth;

/**
 * Single place that knows how ERP passwords are verified.
 *
 * [System].[user.management].[user_password] stores unsalted SHA-1 digests
 * (20 raw bytes or 40 hex characters, optionally with a "0x" prefix).
 * Input is hashed as UTF-8 bytes and compared with hash_equals().
 */
class PasswordVerifier
{
    private const RAW_SHA1_LENGTH = 20;
    private const HEX_SHA1_LENGTH = 40;

    public function verify(string $plainPassword, string $storedHash): bool
    {
        $expected = self::decodeStoredHash($storedHash);
        if ($expected === null) {
            return false;
        }

        return hash_equals($expected, sha1($plainPassword, true));
    }

    private static function decodeStoredHash(string $storedHash): ?string
    {
        if (strlen($storedHash) === self::RAW_SHA1_LENGTH) {
            return $storedHash;
        }

        if (strncasecmp($storedHash, '0x', 2) === 0) {
            $storedHash = substr($storedHash, 2);
        }

        if (
            strlen($storedHash) !== self::HEX_SHA1_LENGTH
            || preg_match('/\A[0-9a-fA-F]{40}\z/', $storedHash) !== 1
        ) {
            return null;
        }

        $decoded = hex2bin($storedHash);

        return $decoded === false ? null : $decoded;
    }
}
