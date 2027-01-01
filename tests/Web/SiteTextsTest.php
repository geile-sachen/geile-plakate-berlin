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
        foreach (['operator', 'privacy_de', 'privacy_en'] as $name) {
            save_setting($name, 'Text');
        }
        save_setting('site_state', $state);
    }

    #[TestDox('About text from the settings: plain paragraphs under a hidden page name, [text](address) becomes a link, web and email addresses too')]
    public function testAboutFromTheSettings(): void
    {
        self::site('beta');
        save_setting('about_de', "Über <uns>\n\nText mit [Link](https://example.org/a?b=1&c=2).\nSchreib an a@example.org.\n\n[böse](javascript:alert(1))\n\nAngeregt von https://example.org/x/.");

        $about = ['de' => site_text('ueber', 'de'), 'en' => site_text('ueber', 'en')];

        self::assertStringStartsWith('<h1 class="versteckt">Über</h1><p>Über &lt;uns&gt;</p><p>Text mit <a target="_blank" rel="noopener" href="https://example.org/a?b=1&amp;c=2">Link</a>.<br>'
            . 'Schreib an <a href="mailto:a@example.org">a@example.org</a>.</p><p>[böse](javascript:alert(1))</p>'
            . '<p>Angeregt von <a target="_blank" rel="noopener" href="https://example.org/x/">https://example.org/x/</a>.</p>', $about['de']);
        self::assertStringStartsWith('<h1 class="versteckt">About</h1><p>About geileplakate.berlin', $about['en'], 'an empty field uses the approved text');
    }

    #[TestDox('Approved texts: About and Beta as approved, with the contact address; a short first line without a full stop becomes a subheading; the imprint ends with typefaces, place data and code; links to other sites open in a new tab')]
    public function testApprovedTexts(): void
    {
        self::site('beta');
        save_setting('contact_email', 'hinweis@example.org');
        save_setting('operator', "Max <Muster>\nStraße 1\n\nE-Mail: hinweis@example.org");
        save_setting('privacy_de', "Datenschutz\n\nWer verantwortlich ist\nMax, siehe Impressum.\n\nKeine Cookies.");

        $texts = [];
        foreach (array_keys(SITE_TEXT_PAGES) as $key) {
            $texts[$key] = ['de' => site_text($key, 'de'), 'en' => site_text($key, 'en')];
        }

        self::assertStringStartsWith('<h1 class="versteckt">Über</h1><p>Über geileplakate.berlin – Plakate, die positiv auffallen.</p>', $texts['ueber']['de']);
        self::assertStringContainsString('Gestalter*innen', $texts['ueber']['de']);
        self::assertStringContainsString('<a href="mailto:hinweis@example.org">hinweis@example.org</a>', $texts['ueber']['de']);
        self::assertStringContainsString('<a href="mailto:hinweis@example.org">hinweis@example.org</a>', $texts['beta']['en']);
        self::assertStringContainsString('geileplakate.berlin ist noch im Aufbau.', $texts['beta']['de']);
        self::assertStringNotContainsString('zweimal', $texts['beta']['de']);

        self::assertStringStartsWith('<h1>Impressum</h1><h2 class="rubrik">Betreiber</h2><p>Max &lt;Muster&gt;<br>Straße 1</p><p>E-Mail: <a href="mailto:hinweis@example.org">hinweis@example.org</a></p>', $texts['impressum']['de']);
        self::assertSame(1, substr_count($texts['impressum']['de'], '<h1>'));
        foreach (['Schriften', 'Daten', 'Code'] as $heading) {
            self::assertStringContainsString("<h2 class=\"rubrik\">$heading</h2><p>", $texts['impressum']['de']);
        }
        self::assertStringContainsString('<h2 class="rubrik">Typefaces</h2>', $texts['impressum']['en']);
        foreach (['ueber' => site_short_imprint('de'), 'impressum' => $texts['impressum']['de']] as $page => $html) {
            self::assertMatchesRegularExpression('~<h2 class="rubrik">Schriften</h2><p>.*?</p><h2 class="rubrik">Icons</h2><p>Material Symbols von Google, Lizenz Apache 2\.0\.</p><h2 class="rubrik">Daten</h2>~s', $html, $page);
        }
        self::assertStringContainsString('<h2 class="rubrik">Icons</h2><p>Material Symbols by Google, licensed Apache 2.0.</p>', $texts['impressum']['en']);
        self::assertStringContainsString('GeilePlakate Sans', $texts['impressum']['de']);
        self::assertStringContainsString('CC BY 3.0 DE', $texts['impressum']['en']);
        self::assertStringContainsString('<a target="_blank" rel="noopener" href="https://github.com/geile-sachen/geile-plakate-berlin">', $texts['impressum']['en']);
        self::assertStringContainsString('<a target="_blank" rel="noopener" href="https://www.instagram.com/', $texts['ueber']['de']);
        self::assertSame('<h1>Datenschutz</h1><p><strong>Wer verantwortlich ist</strong><br>Max, siehe Impressum.</p><p>Keine Cookies.</p>', $texts['datenschutz']['de']);
    }

    #[TestDox('Note and disclaimer in both places, greetings only on About: four fields, shown in this order')]
    public function testAboutInParts(): void
    {
        self::site('beta');
        save_setting('about_de', "Anfang\n\nText");
        save_setting('note_de', 'Hinweis an a@example.org.');
        save_setting('disclaimer_de', 'Privat.');
        save_setting('greetings_de', 'Grüße.');

        $note = '<p>Hinweis an <a href="mailto:a@example.org">a@example.org</a>.</p><p>Privat.</p>';
        self::assertSame("<h1 class=\"versteckt\">Über</h1><p>Anfang</p><p>Text</p>$note<p>Grüße.</p>", site_text('ueber', 'de'));
        self::assertStringContainsString($note, site_text('impressum', 'de'));
        self::assertStringNotContainsString('Grüße.', site_text('impressum', 'de'));
        foreach (['Designers are credited where known.', 'private project', 'Shout-out to'] as $approved) {
            self::assertStringContainsString($approved, site_text('ueber', 'en'), 'an empty field uses the approved text');
        }
    }

    #[TestDox('Imprint: operator, note, disclaimer and credits, in this order; no operator line turns into a subheading')]
    public function testImprintOrder(): void
    {
        self::site('beta');
        save_setting('operator', "Max <Muster>\nStraße 1\nm@example.org");
        save_setting('note_de', 'Hinweis');
        save_setting('disclaimer_de', 'Privat');

        self::assertStringStartsWith('<h1>Impressum</h1><h2 class="rubrik">Betreiber</h2><p>Max &lt;Muster&gt;<br>Straße 1<br>'
            . '<a href="mailto:m@example.org">m@example.org</a></p><p>Hinweis</p><p>Privat</p><h2 class="rubrik">Schriften</h2>', site_text('impressum', 'de'));
    }

    #[TestDox('Email address as a variable: {email} in any text shows the contact address; saving the settings puts {email} where the address was written out')]
    public function testEmailVariable(): void
    {
        save_setting('contact_email', 'alt@example.org');
        $csrf = $this->signedInOwner();
        $this->post('/settings/site', ['csrf' => $csrf, 'site_state' => 'beta', 'contact_email' => 'neu@example.org',
            'operator' => "Max\nalt@example.org", 'privacy_de' => 'Schreib an alt@example.org.', 'privacy_en' => 'Write to {email}.',
            'note_de' => 'An neu@example.org, nicht an xalt@example.org.']);

        self::assertSame("Max\n{email}", setting('operator'));
        self::assertSame('Schreib an {email}.', setting('privacy_de'));
        self::assertSame('An {email}, nicht an xalt@example.org.', setting('note_de'));
        $link = '<a href="mailto:neu@example.org">neu@example.org</a>';
        foreach (['impressum' => 'de', 'datenschutz' => 'en', 'ueber' => 'en'] as $key => $lang) {
            $html = site_text($key, $lang);
            self::assertStringContainsString($link, $html, $key);
            self::assertStringNotContainsString('{email}', $html, $key);
        }
        self::assertStringContainsString('{email}', $this->get('/settings/site')->body);
    }
}
