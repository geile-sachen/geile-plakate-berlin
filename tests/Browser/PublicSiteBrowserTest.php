<?php
// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace GeilePlakate\Tests\Browser;

use GeilePlakate\Tests\Support\BrowserTestCase;
use PHPUnit\Framework\Attributes\TestDox;

/** Specs: public-website, "Fast and accessible pages" and "No tracking"; poster-series, "One entry with a slideshow". */
final class PublicSiteBrowserTest extends BrowserTestCase
{
    private static function site(): void
    {
        foreach (['operator', 'privacy_de', 'privacy_en'] as $name) {
            save_setting($name, 'Text');
        }
        save_setting('site_state', 'beta');
    }

    private static function published(string $title): int
    {
        $poster = self::givenReviewedPoster(['title' => $title]);
        publish_poster($poster);
        return $poster;
    }

    private function waitForMotif(int $place): void
    {
        $this->waitFor("document.querySelector('.stufen [aria-current]')?.getAttribute('aria-label') === 'Motiv $place'", "The slideshow did not reach motif $place");
    }

    #[TestDox('Series: button, arrow keys and swipe move through it and the stepper follows')]
    public function testSlideshow(): void
    {
        self::site();
        [$a, $b] = [self::published('Eins'), self::published('Zwei')];
        link_posters($a, $b);
        $this->visit(str_replace('//', '/', '/de' . poster_path($a)));
        $this->waitForMotif(1);

        $this->click('.diashow a[rel=next]');
        $this->waitForMotif(2);
        $this->script("document.dispatchEvent(new KeyboardEvent('keydown', {key: 'ArrowLeft', bubbles: true}));");
        $this->waitForMotif(1);
        $this->script("document.dispatchEvent(new KeyboardEvent('keydown', {key: 'ArrowRight', bubbles: true}));");
        $this->waitForMotif(2);
        // A finger moving to the right goes back.
        $this->script("const s = document.querySelector('.dia-buehne');
            const at = x => [new Touch({identifier: 1, target: s, clientX: x, clientY: 100})];
            s.dispatchEvent(new TouchEvent('touchstart', {touches: at(50), changedTouches: at(50), bubbles: true}));
            s.dispatchEvent(new TouchEvent('touchend', {touches: [], changedTouches: at(250), bubbles: true}));");
        $this->waitForMotif(1);
    }

    #[TestDox('Open About, then imprint from the About page: About is a full page, the imprint a window over it')]
    public function testAboutPageAndImprintWindow(): void
    {
        self::site();
        $this->visit('/de/');
        $this->waitFor("document.readyState === 'complete'", 'The stream did not load');

        $this->click('.leiste a[href="/de/ueber"]');
        $this->waitFor("location.pathname === '/de/ueber' && document.querySelector('.text-spalte') !== null", 'About did not open as a page');
        $this->waitFor("document.readyState === 'complete'", 'About did not load');
        self::assertTrue($this->script("return document.querySelector('.modal-huelle') === null;"));

        $this->click('.fuss a[href="/de/impressum"]');
        $this->waitFor("document.querySelector('.modal h1')?.textContent === 'Impressum' && location.pathname === '/de/impressum'", 'The imprint window did not open');
        $this->script("document.dispatchEvent(new KeyboardEvent('keydown', {key: 'Escape', bubbles: true}));");
        $this->waitFor("document.querySelector('.modal-huelle').hidden && location.pathname === '/de/ueber'", 'The window did not close');
    }

    #[TestDox('Choose dark: the next page in the same tab is dark too, and nothing else is stored')]
    public function testChooseDark(): void
    {
        self::site();
        $this->visit('/de/');
        $this->waitFor("document.readyState === 'complete'", 'The stream did not load');
        $this->script("document.querySelector('.anzeige').open = true;");
        $this->click('.anzeige-menue button[data-modus=dunkel]');
        $this->waitFor("document.documentElement.dataset.modus === 'dunkel'", 'The page did not turn dark');

        $this->visit('/de/ueber');
        $this->waitFor("document.readyState === 'complete'", 'About did not load');

        self::assertSame('dunkel', $this->script('return document.documentElement.dataset.modus;'));
        self::assertSame(['gp-modus'], $this->script('return Object.keys(sessionStorage);'));
        self::assertSame(0, $this->script('return localStorage.length + document.cookie.length;'));

        $this->visit('/de/');
        $this->waitFor("document.readyState === 'complete'", 'The stream did not load again');
        $this->script("document.querySelector('.anzeige').open = true;");
        $this->click('.anzeige-menue button[data-modus=system]');
        $this->waitFor('!document.documentElement.dataset.modus', 'The page did not follow the device again');
        self::assertSame([], $this->script('return Object.keys(sessionStorage);'));
    }

    #[TestDox('Phone: a very long title wraps in every view, nothing scrolls sideways and nothing comes from elsewhere')]
    public function testPhone(): void
    {
        self::site();
        self::published('Donaudampfschifffahrtsgesellschaftskapitänsmützenhalterungsverein');

        foreach (['/de/', '/de/?view=feed', '/de/?view=list', '/de/1', '/de/ueber'] as $path) {
            $this->visit($path);
            $this->waitFor("document.readyState === 'complete'", "$path did not load");
            self::assertSame(0, $this->script('return document.documentElement.scrollWidth - document.documentElement.clientWidth;'), $path);
            self::assertSame([], $this->script("return performance.getEntriesByType('resource').map(e => e.name).filter(n => !n.startsWith(location.origin));"), $path);
        }
    }
}
