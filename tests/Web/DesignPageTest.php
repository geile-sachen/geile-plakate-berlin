<?php
// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace GeilePlakate\Tests\Web;

use GeilePlakate\Tests\Support\WebTestCase;
use PHPUnit\Framework\Attributes\TestDox;

/** Spec: admin-interface. */
final class DesignPageTest extends WebTestCase
{
    #[TestDox('Look at everything at once: every building block is on the page')]
    public function testOverview(): void
    {
        $this->signedInOwner();
        self::assertStringContainsString('href="/design"', $this->get('/settings')->body);

        $page = $this->get('/design');
        self::assertSame(200, $page->status);
        foreach (['colours', 'type', 'spacing', 'buttons', 'fields', 'tags', 'tiles', 'messages', 'progress', 'lists', 'header'] as $block) {
            self::assertStringContainsString('id="' . $block . '"', $page->body);
        }
    }

    #[TestDox('A stranger opens the overview: sent to sign-in')]
    public function testStranger(): void
    {
        $this->signedInOwner();
        self::assertSame(200, $this->get('/design')->status);
        $this->signOut();
        self::assertSame('/login', $this->get('/design')->header('Location'));
    }

    #[TestDox('Switch the language: found in the menu when signed in, at the bottom of the sign-in page otherwise')]
    public function testLanguage(): void
    {
        $this->signedInOwner();
        $page = $this->get('/inbox')->body;
        self::assertSame(1, preg_match('~<div id="more".*?</div>~s', $page, $menu));
        self::assertStringContainsString('href="/lang?to=en&amp;back=%2Finbox"', $menu[0]);
        self::assertSame(1, substr_count($page, '/lang?'));
        $this->signOut();
        self::assertStringContainsString('<footer><a href="/lang?to=en&amp;back=%2Flogin"', $this->get('/login')->body);
    }

    #[TestDox('Where am I: the menu marks the open page')]
    public function testCurrentPage(): void
    {
        $this->signedInOwner();
        foreach (['/inbox', '/collection', '/upload', '/vocabulary', '/designers', '/settings', '/account'] as $path) {
            preg_match_all('~<a href="([^"]+)" aria-current="page"~', $this->get($path)->body, $marked);
            self::assertSame([$path], $marked[1]);
        }
        self::assertStringContainsString('<a href="/vocabulary" aria-current="true">', $this->get('/vocabulary/proposals')->body);
    }

    #[TestDox('Pull down to refresh: offered on pages, but not on the answer to a form')]
    public function testPullToRefresh(): void
    {
        $csrf = $this->signedInOwner();

        self::assertStringContainsString('/assets/refresh.js', $this->get('/inbox')->body);
        $answer = $this->post('/shortcut', ['csrf' => $csrf, 'action' => 'create']);
        self::assertSame(200, $answer->status);
        self::assertStringNotContainsString('/assets/refresh.js', $answer->body);
    }
}
