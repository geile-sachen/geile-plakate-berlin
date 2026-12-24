<?php
// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace GeilePlakate\Tests\Unit;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/** Sign-in codes against the test vectors of RFC 6238 (SHA-1, last 6 of the 8 digits). */
final class TotpTest extends TestCase
{
    private const SECRET = 'GEZDGNBVGY3TQOJQGEZDGNBVGY3TQOJQ';
    private const NOW = 1234567890;
    private const STEP = 41152263;

    public function testBase32(): void
    {
        self::assertSame(self::SECRET, base32_encode('12345678901234567890'));
        self::assertSame('12345678901234567890', base32_decode(self::SECRET));
    }

    #[DataProvider('vectors')]
    public function testRfcVectors(int $time, string $code): void
    {
        self::assertSame($code, totp_code(self::SECRET, intdiv($time, 30)));
    }

    public static function vectors(): array
    {
        return [[59, '287082'], [1111111109, '081804'], [1111111111, '050471'],
            [1234567890, '005924'], [2000000000, '279037'], [20000000000, '353130']];
    }

    public function testCurrentCodeIsAccepted(): void
    {
        self::assertSame(self::STEP, totp_verify(self::SECRET, '005924', 0, self::NOW));
        self::assertSame(self::STEP, totp_verify(self::SECRET, '005 924', 0, self::NOW), 'spaces are ignored');
    }

    public function testClockMayBeOneStepOff(): void
    {
        self::assertSame(self::STEP - 1, totp_verify(self::SECRET, totp_code(self::SECRET, self::STEP - 1), 0, self::NOW));
        self::assertNull(totp_verify(self::SECRET, totp_code(self::SECRET, self::STEP - 2), 0, self::NOW));
    }

    public function testCodeWorksOnlyOnce(): void
    {
        self::assertNull(totp_verify(self::SECRET, '005924', self::STEP, self::NOW));
    }

    public function testNonDigitsAreRefused(): void
    {
        self::assertNull(totp_verify(self::SECRET, 'abcdef', 0, self::NOW));
    }

    public function testNewSecretHas32Characters(): void
    {
        self::assertSame(32, strlen(totp_new_secret()));
    }
}
