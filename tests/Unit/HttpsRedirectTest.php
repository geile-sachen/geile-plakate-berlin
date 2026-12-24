<?php
// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace GeilePlakate\Tests\Unit;

use PHPUnit\Framework\Attributes\BackupGlobals;
use PHPUnit\Framework\TestCase;

/** Visitors are sent to the encrypted address (ADR-0012). */
#[BackupGlobals(true)]
final class HttpsRedirectTest extends TestCase
{
    private const VISIT = ['HTTP_HOST' => 'posters.example', 'REQUEST_METHOD' => 'GET'];

    public function testPlainHttpIsRedirected(): void
    {
        self::assertTrue(needs_https_redirect(self::VISIT));
    }

    public function testNoCircleWhenTheConnectionIsAlreadyEncrypted(): void
    {
        self::assertFalse(needs_https_redirect(self::VISIT + ['HTTP_SEC_FETCH_SITE' => 'none']), 'the hosting hides https from PHP');
        $_SERVER['HTTPS'] = 'on';
        self::assertFalse(needs_https_redirect(self::VISIT));
    }

    public function testLocalServerAndFormsAreLeftAlone(): void
    {
        self::assertFalse(needs_https_redirect(['HTTP_HOST' => '127.0.0.1:8000'] + self::VISIT));
        self::assertFalse(needs_https_redirect(['REQUEST_METHOD' => 'POST'] + self::VISIT));
    }
}
