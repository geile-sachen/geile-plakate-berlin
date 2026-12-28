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

    #[TestDox('Switch the language: found in the settings when signed in, at the bottom of the sign-in page otherwise')]
    public function testLanguage(): void
    {
        $this->signedInOwner();
        self::assertStringNotContainsString('/lang?', $this->get('/inbox')->body);
        $settings = $this->get('/settings')->body;
        self::assertStringContainsString('href="/lang?to=en&amp;back=%2Fsettings"', $settings);
        self::assertMatchesRegularExpression('~aria-current="true"[^>]*><span>Deutsch</span>~', $settings);
        $this->signOut();
        self::assertStringContainsString('<footer><a href="/lang?to=en&amp;back=%2Flogin"', $this->get('/login')->body);
    }

    #[TestDox('What is where: "More" holds only taxonomy, settings, reload, sign-out and the version')]
    public function testMoreMenu(): void
    {
        $this->signedInOwner();
        self::assertSame(1, preg_match('~<div id="more".*?</div>~s', $this->get('/inbox')->body, $menu));
        preg_match_all('~<a href="([^"]+)"~', $menu[0], $links);
        self::assertSame(['/vocabulary', '/settings', '/inbox'], $links[1]);
        self::assertStringContainsString('action="/logout"', $menu[0]);
        self::assertStringContainsString('href="/account"', $this->get('/settings')->body);
        self::assertStringContainsString('<p class="back-link"><a href="/settings">', $this->get('/account')->body);
    }

    #[TestDox('See the version: number of the last pull request and time of the deploy in Berlin')]
    public function testVersion(): void
    {
        $this->signedInOwner();
        file_put_contents(TEST_DIR . '/VERSION', "52 2026-12-28T16:42:10Z\n");
        try {
            self::assertStringContainsString('<p class="meta">Version 52 · 28.12.2026, 17:42</p>', $this->get('/inbox')->body);
        } finally {
            unlink(TEST_DIR . '/VERSION');
        }
        self::assertStringContainsString('<p class="meta">Version in Entwicklung</p>', $this->get('/inbox')->body);
    }

    #[TestDox('Load the page again: the link leads to the open page with its search')]
    public function testReload(): void
    {
        $this->signedInOwner();
        self::assertStringContainsString('<a href="/collection?q=a%22b&amp;state=online">Neu laden</a>', $this->get('/collection?q=a%22b&state=online')->body);
    }

    #[TestDox('Move within the taxonomy: every list leads to the others and marks itself')]
    public function testTaxonomyLists(): void
    {
        $this->signedInOwner();
        $lists = ['/vocabulary', '/designers', '/clients'];
        foreach ($lists as $path) {
            $page = $this->get($path)->body;
            self::assertStringContainsString('<h1>Taxonomie</h1>', $page);
            preg_match_all('~<a class="chip" href="([^"]+)"( aria-current="page")?>~', $page, $links);
            self::assertSame($lists, $links[1]);
            self::assertSame($path, $links[1][array_search(' aria-current="page"', $links[2], true)]);
        }
    }

    #[TestDox('Where am I: the menu marks the open page or the area it belongs to')]
    public function testCurrentPage(): void
    {
        $this->signedInOwner();
        $marked = function (string $path): array {
            self::assertSame(1, preg_match('~<header.*?</header>~s', $this->get($path)->body, $header));
            preg_match_all('~<a href="([^"]+)" aria-current="(page|true)"~', $header[0], $m);
            return array_combine($m[1], $m[2]);
        };
        foreach (['/inbox', '/collection', '/upload', '/vocabulary', '/settings'] as $path) {
            self::assertSame([$path => 'page'], $marked($path));
        }
        foreach (['/vocabulary/proposals', '/designers', '/clients'] as $path) {
            self::assertSame(['/vocabulary' => 'true'], $marked($path));
        }
        foreach (['/account', '/settings/site', '/backup', '/shortcut', '/design'] as $path) {
            self::assertSame(['/settings' => 'true'], $marked($path));
        }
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
