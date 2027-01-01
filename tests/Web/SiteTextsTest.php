<?php
// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace GeilePlakate\Tests\Web;

use GeilePlakate\Tests\Support\WebTestCase;
use PHPUnit\Framework\Attributes\TestDox;

/** Spec: public-website, "Read about the site": how the texts of the text pages are built. */
final class SiteTextsTest extends WebTestCase
{
    /** site_text() leaves the page language at the one it built, and the tests share one process. */
    protected function tearDown(): void
    {
        set_page_language('de');
        parent::tearDown();
    }

    private static function site(string $state): void
    {
        foreach (['imprint_de', 'imprint_en', 'privacy_de', 'privacy_en'] as $name) {
            save_setting($name, 'Text');
        }
        save_setting('site_state', $state);
    }

    #[TestDox('About text from the settings: first paragraph is the heading, [text](address) becomes a link, web and email addresses too')]
    public function testAboutFromTheSettings(): void
    {
        self::site('beta');
        save_setting('about_de', "Über <uns>\n\nText mit [Link](https://example.org/a?b=1&c=2).\nSchreib an a@example.org.\n\n[böse](javascript:alert(1))\n\nAngeregt von https://example.org/x/.");

        $about = ['de' => site_text('ueber', 'de'), 'en' => site_text('ueber', 'en')];

        self::assertSame('<h1>Über &lt;uns&gt;</h1><p>Text mit <a target="_blank" rel="noopener" href="https://example.org/a?b=1&amp;c=2">Link</a>.<br>'
            . 'Schreib an <a href="mailto:a@example.org">a@example.org</a>.</p><p>[böse](javascript:alert(1))</p>'
            . '<p>Angeregt von <a target="_blank" rel="noopener" href="https://example.org/x/">https://example.org/x/</a>.</p>', $about['de']);
        self::assertStringStartsWith('<h1>About geileplakate.berlin', $about['en'], 'an empty field uses the approved text');
    }

    #[TestDox('Approved texts: About and Beta as approved, with the contact address; a short first line without a full stop becomes a subheading; the imprint ends with typefaces, place data and code; links to other sites open in a new tab')]
    public function testApprovedTexts(): void
    {
        self::site('beta');
        save_setting('contact_email', 'hinweis@example.org');
        save_setting('imprint_de', "Impressum\n\nMax <Muster>\nStraße 1\n\nE-Mail: hinweis@example.org");
        save_setting('privacy_de', "Datenschutz\n\nWer verantwortlich ist\nMax, siehe Impressum.\n\nKeine Cookies.");

        $texts = [];
        foreach (array_keys(SITE_TEXT_PAGES) as $key) {
            $texts[$key] = ['de' => site_text($key, 'de'), 'en' => site_text($key, 'en')];
        }

        self::assertStringStartsWith('<h1>Über geileplakate.berlin – Plakate, die positiv auffallen.</h1>', $texts['ueber']['de']);
        self::assertStringContainsString('Gestalter*innen', $texts['ueber']['de']);
        self::assertStringContainsString('<a href="mailto:hinweis@example.org">hinweis@example.org</a>', $texts['ueber']['de']);
        self::assertStringContainsString('<a href="mailto:hinweis@example.org">hinweis@example.org</a>', $texts['beta']['en']);
        self::assertStringContainsString('geileplakate.berlin ist noch im Aufbau.', $texts['beta']['de']);
        self::assertStringNotContainsString('zweimal', $texts['beta']['de']);

        self::assertStringStartsWith('<h1>Impressum</h1><p><strong>Max &lt;Muster&gt;</strong><br>Straße 1</p><p>E-Mail: <a href="mailto:hinweis@example.org">hinweis@example.org</a></p>', $texts['impressum']['de']);
        self::assertSame(1, substr_count($texts['impressum']['de'], '<h1>'));
        foreach (['Schriften', 'Daten', 'Code'] as $heading) {
            self::assertStringContainsString("<h2 class=\"rubrik\">$heading</h2><p>", $texts['impressum']['de']);
        }
        self::assertStringContainsString('<h2 class="rubrik">Typefaces</h2>', $texts['impressum']['en']);
        self::assertStringContainsString('GeilePlakate Sans', $texts['impressum']['de']);
        self::assertStringContainsString('CC BY 3.0 DE', $texts['impressum']['en']);
        self::assertStringContainsString('<a target="_blank" rel="noopener" href="https://github.com/geile-sachen/geile-plakate-berlin">', $texts['impressum']['en']);
        self::assertStringContainsString('<a target="_blank" rel="noopener" href="https://www.instagram.com/', $texts['ueber']['de']);
        self::assertSame('<h1>Datenschutz</h1><p><strong>Wer verantwortlich ist</strong><br>Max, siehe Impressum.</p><p>Keine Cookies.</p>', $texts['datenschutz']['de']);
    }

    #[TestDox('Note in both places: the imprint and the About text at its marker show the note of the settings')]
    public function testNoteInBothPlaces(): void
    {
        self::site('beta');
        save_setting('contact_email', 'hinweis@example.org');
        save_setting('note_de', 'Neuer Hinweis an a@example.org.');
        save_setting('about_de', "Anfang\n\n{hinweis}\n\nEnde");
        save_setting('about_en', "Start\n\n{note}\n\nEnd");

        $link = '<a href="mailto:a@example.org">a@example.org</a>';
        self::assertSame("<h1>Anfang</h1><p>Neuer Hinweis an $link.</p><p>Ende</p>", site_text('ueber', 'de'));
        self::assertStringContainsString("<p>Neuer Hinweis an $link.</p>", site_text('impressum', 'de'));
        self::assertStringContainsString('<p>Designers are credited where known.', site_text('ueber', 'en'), 'an empty field uses the approved note');
        self::assertStringContainsString('<p>Designers are credited where known.', site_text('impressum', 'en'));
        self::assertStringNotContainsString('{note}', site_text('ueber', 'en'));
    }

    #[TestDox('About text without the marker: shown as it is, without the note')]
    public function testAboutWithoutTheMarker(): void
    {
        self::site('beta');
        save_setting('note_de', 'Hinweis');
        save_setting('about_de', "Anfang\n\nEnde");

        self::assertSame('<h1>Anfang</h1><p>Ende</p>', site_text('ueber', 'de'));
    }

    #[TestDox('Imprint: operator, other text, note and credits, in this order; no operator line turns into a subheading')]
    public function testImprintOrder(): void
    {
        self::site('beta');
        save_setting('operator', "Max <Muster>\nStraße 1\nm@example.org");
        save_setting('note_de', 'Hinweis');
        save_setting('imprint_de', 'Sonstiges');

        self::assertStringStartsWith('<h1>Impressum</h1><h2 class="rubrik">Betreiber</h2><p>Max &lt;Muster&gt;<br>Straße 1<br>'
            . '<a href="mailto:m@example.org">m@example.org</a></p><p>Sonstiges</p><p>Hinweis</p><h2 class="rubrik">Schriften</h2>', site_text('impressum', 'de'));
    }
}
