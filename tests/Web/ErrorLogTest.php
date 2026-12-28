<?php
// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace GeilePlakate\Tests\Web;

use GeilePlakate\Tests\Support\WebTestCase;
use PHPUnit\Framework\Attributes\TestDox;

/** The owner can read what went wrong, so an error reference leads to its cause. */
final class ErrorLogTest extends WebTestCase
{
    #[TestDox('Error log: the owner sees the newest lines of the log first, strangers are sent to sign in')]
    public function testOwnerReadsTheLog(): void
    {
        app_log('[0000aaaa] RuntimeException: older <b> at x.php:1');
        app_log('[d066fb33] PDOException: newer at entries.php:15');

        self::assertSame(302, $this->get('/settings/log')->status);

        $this->signedInOwner();
        $page = $this->get('/settings/log')->body;

        self::assertStringContainsString('d066fb33', $page);
        self::assertStringContainsString('older &lt;b&gt;', $page);
        self::assertLessThan(strpos($page, '0000aaaa'), strpos($page, 'd066fb33'));
        self::assertStringContainsString('href="/settings/log"', $this->get('/settings')->body);
    }

    #[TestDox('Error log: without any entries the page says so')]
    public function testEmptyLog(): void
    {
        @unlink(var_dir() . '/log/app.log');
        $this->signedInOwner();

        self::assertStringContainsString('Keine Einträge', $this->get('/settings/log')->body);
    }
}
