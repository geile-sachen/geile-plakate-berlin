<?php
// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace GeilePlakate\Tests\Web;

use GeilePlakate\Tests\Support\WebTestCase;
use PHPUnit\Framework\Attributes\TestDox;

/** The two design drafts of the public website, tried out with the real posters (etarak-36, 2026-12-30). */
final class DraftSiteTest extends WebTestCase
{
    private static function site(string $state): void
    {
        foreach (['imprint_de', 'imprint_en', 'privacy_de', 'privacy_en'] as $name) {
            save_setting($name, 'Text');
        }
        save_setting('site_state', $state);
    }

    private static function published(array $columns = []): int
    {
        $poster = self::givenReviewedPoster($columns);
        publish_poster($poster);
        return $poster;
    }

    #[TestDox('Drafts behind the switch: while the site is hidden, strangers see the placeholder and no data; the owner sees both drafts')]
    public function testBehindTheSwitch(): void
    {
        self::published(['title' => 'Geheimes Plakat']);
        $placeholder = $this->get('/')->body;

        foreach (['/entwurf/1/', '/entwurf/2/', '/entwurf/daten.js'] as $path) {
            self::assertSame($placeholder, $this->get($path)->body, $path);
        }

        $this->signedInOwner();
        self::assertStringContainsString('Geheimes Plakat', $this->get('/entwurf/daten.js')->body);
        self::assertSame(200, $this->get('/entwurf/2/')->status);
    }

    #[TestDox('Both drafts: switch in the view menu, real data instead of placeholders, no Submit, no social links, no inline script')]
    public function testDrafts(): void
    {
        self::site('beta');
        self::published();

        foreach (['1', '2'] as $n) {
            $page = $this->get("/entwurf/$n/");
            self::assertSame(200, $page->status);
            self::assertStringContainsString('noindex', $page->header('X-Robots-Tag'));
            self::assertStringContainsString('<a href="/entwurf/' . $n . '/" aria-current="page">Entwurf ' . $n . '</a>', $page->body);
            self::assertStringContainsString('<script src="/entwurf/daten.js"></script>', $page->body);
            self::assertStringContainsString('data-t="einsenden" hidden>', $page->body);
            self::assertStringNotContainsString('<script>', $page->body);
            self::assertStringNotContainsStringIgnoringCase('pixelfed', $page->body);
            $script = (string)file_get_contents(dirname(__DIR__, 2) . "/public/entwurf/$n/app.js");
            self::assertStringNotContainsString('gpb-modus', $script);
            self::assertStringContainsString('class="serie-icon" role="img" aria-label="', $script, 'a series is marked by an icon with a spoken label');
            self::assertStringNotContainsString('class="serie-hinweis"', $script);
            self::assertStringContainsString('<span class="name">', $script, 'the list has a column for the number and one for the name');
            self::assertStringNotContainsString('daten.js"></script><script src="../gemeinsam/daten.js', $page->body);
        }
        self::assertSame('/entwurf/1/', $this->get('/entwurf/1')->header('Location'));
        self::assertSame(404, $this->get('/entwurf/3/')->status);
    }

    #[TestDox('Draft data: number, title, image, motifs, facts in both languages; HTML in titles is escaped; a missing client stays empty')]
    public function testDraftData(): void
    {
        self::site('beta');
        save_setting('imprint_de', "Anschrift\n\nZweiter Absatz");
        $poster = self::published(['title' => 'Nacht <b>und</b> Nebel']);

        $script = $this->get('/entwurf/daten.js');
        self::assertStringContainsString('javascript', $script->header('Content-Type'));
        self::assertMatchesRegularExpression('~^window\.PLAKATE = (\[.*\]);\nwindow\.TEXTE_ECHT = (\{.*\});$~s', trim($script->body));
        preg_match('~^window\.PLAKATE = (\[.*\]);\nwindow\.TEXTE_ECHT = (\{.*\});$~s', trim($script->body), $m);
        $entries = json_decode($m[1], true, flags: JSON_THROW_ON_ERROR);
        $texts = json_decode($m[2], true, flags: JSON_THROW_ON_ERROR);

        self::assertCount(1, $entries);
        $image = '/media/' . poster_file($poster, 'web_l')['storage_key'];
        self::assertSame(1, $entries[0]['nr']);
        self::assertSame('Nacht &lt;b&gt;und&lt;/b&gt; Nebel', $entries[0]['titel']);
        self::assertSame($image, $entries[0]['bild']);
        self::assertSame([$image], $entries[0]['motive']);
        self::assertNull($entries[0]['auftrag']);
        self::assertNull($entries[0]['gestaltung']);
        self::assertSame(['de', 'en'], array_keys($entries[0]['tags']));
        self::assertSame(['de', 'en'], array_keys($entries[0]['datum']));
        self::assertStringStartsWith('<h1>Impressum</h1><p>Anschrift</p><p>Zweiter Absatz</p><p><strong>Schriften</strong><br>Nimbus Sans', $texts['impressum']['de']);
        self::assertSame('<h1>Privacy</h1><p>Text</p>', $texts['datenschutz']['en']);
        self::assertStringNotContainsString('<b>', $script->body);
    }

    #[TestDox('Draft data holds every published poster, also past the first 200')]
    public function testMoreThan200(): void
    {
        self::site('beta');
        for ($number = 1; $number <= 201; $number++) {
            self::givenPoster(['public_no' => $number, 'is_public' => 1, 'status' => 'tagged']);
        }

        $entries = draft_entries();

        self::assertCount(201, $entries);
        self::assertSame([201, 1], [$entries[0]['nr'], $entries[200]['nr']]);
    }

    #[TestDox('About text from the settings: first paragraph is the heading, [text](address) becomes a link, web and email addresses too')]
    public function testAboutFromTheSettings(): void
    {
        self::site('beta');
        save_setting('about_de', "Über <uns>\n\nText mit [Link](https://example.org/a?b=1&c=2).\nSchreib an a@example.org.\n\n[böse](javascript:alert(1))\n\nAngeregt von https://example.org/x/.");

        preg_match('~^window\.TEXTE_ECHT = (\{.*\});$~m', $this->get('/entwurf/daten.js')->body, $m);
        $about = json_decode($m[1], true, flags: JSON_THROW_ON_ERROR)['ueber'];

        self::assertSame('<h1>Über &lt;uns&gt;</h1><p>Text mit <a target="_blank" rel="noopener" href="https://example.org/a?b=1&amp;c=2">Link</a>.<br>'
            . 'Schreib an <a href="mailto:a@example.org">a@example.org</a>.</p><p>[böse](javascript:alert(1))</p>'
            . '<p>Angeregt von <a target="_blank" rel="noopener" href="https://example.org/x/">https://example.org/x/</a>.</p>', $about['de']);
        self::assertStringStartsWith('<h1>About geileplakate.berlin', $about['en'], 'an empty field uses the approved text');
    }

    #[TestDox('Draft texts: About and Beta as approved, with the contact address; a short first line without a full stop becomes a subheading; the imprint ends with typefaces, place data and code; links to other sites open in a new tab')]
    public function testDraftTexts(): void
    {
        self::site('beta');
        save_setting('contact_email', 'hinweis@example.org');
        save_setting('imprint_de', "Impressum\n\nMax <Muster>\nStraße 1\n\nE-Mail: hinweis@example.org");
        save_setting('privacy_de', "Datenschutz\n\nWer verantwortlich ist\nMax, siehe Impressum.\n\nKeine Cookies.");

        preg_match('~^window\.TEXTE_ECHT = (\{.*\});$~m', $this->get('/entwurf/daten.js')->body, $m);
        $texts = json_decode($m[1], true, flags: JSON_THROW_ON_ERROR);

        self::assertStringStartsWith('<h1>Über geileplakate.berlin – Plakate, die positiv auffallen.</h1>', $texts['ueber']['de']);
        self::assertStringContainsString('Gestalter*innen', $texts['ueber']['de']);
        self::assertStringContainsString('<a href="mailto:hinweis@example.org">hinweis@example.org</a>', $texts['ueber']['de']);
        self::assertStringContainsString('<a href="mailto:hinweis@example.org">hinweis@example.org</a>', $texts['beta']['en']);
        self::assertStringContainsString('geileplakate.berlin ist noch im Aufbau.', $texts['beta']['de']);
        self::assertStringNotContainsString('zweimal', $texts['beta']['de']);

        self::assertStringStartsWith('<h1>Impressum</h1><p><strong>Max &lt;Muster&gt;</strong><br>Straße 1</p><p>E-Mail: <a href="mailto:hinweis@example.org">hinweis@example.org</a></p>', $texts['impressum']['de']);
        self::assertSame(1, substr_count($texts['impressum']['de'], '<h1>'));
        foreach (['Schriften', 'Daten', 'Code'] as $heading) {
            self::assertStringContainsString("<p><strong>$heading</strong><br>", $texts['impressum']['de']);
        }
        self::assertStringContainsString('<p><strong>Typefaces</strong><br>', $texts['impressum']['en']);
        self::assertStringContainsString('GeilePlakate Sans', $texts['impressum']['de']);
        self::assertStringContainsString('CC BY 3.0 DE', $texts['impressum']['en']);
        self::assertStringContainsString('<a target="_blank" rel="noopener" href="https://github.com/geile-sachen/geile-plakate-berlin">', $texts['impressum']['en']);
        self::assertStringContainsString('<a target="_blank" rel="noopener" href="https://www.instagram.com/', $texts['ueber']['de']);
        self::assertSame('<h1>Datenschutz</h1><p><strong>Wer verantwortlich ist</strong><br>Max, siehe Impressum.</p><p>Keine Cookies.</p>', $texts['datenschutz']['de']);
    }
}
