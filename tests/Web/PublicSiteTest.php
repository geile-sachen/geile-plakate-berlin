<?php
// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace GeilePlakate\Tests\Web;

use GeilePlakate\Tests\Support\WebTestCase;
use PHPUnit\Framework\Attributes\TestDox;

/** Spec: public-website (launch switch, stream, poster page, tips) and poster-publishing (take down). */
final class PublicSiteTest extends WebTestCase
{
    private static function site(string $state): void
    {
        foreach (['operator', 'privacy_de', 'privacy_en'] as $name) {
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

    private static function webImage(int $poster): string
    {
        return (string)poster_file($poster, 'web_l')['storage_key'];
    }

    #[TestDox('Before the beta: strangers see the placeholder for every address, the owner sees the site')]
    public function testBeforeTheBeta(): void
    {
        $poster = self::published(['title' => 'Geheimes Plakat']);
        $placeholder = $this->get('/');

        foreach (['/de/', '/en/', '/de/1', '/de/99', '/de/1/1'] as $path) {
            $page = $this->get($path);
            self::assertSame([200, $placeholder->body], [$page->status, $page->body], $path);
            self::assertStringContainsString('noindex', $page->header('X-Robots-Tag'));
        }
        self::assertStringNotContainsString('Geheimes Plakat', $placeholder->body);
        self::assertSame(404, $this->get('/media/' . self::webImage($poster))->status);

        $this->signedInOwner();
        self::assertStringContainsString('Geheimes Plakat', $this->get('/de/1')->body);
        $image = $this->get('/media/' . self::webImage($poster));
        self::assertSame(200, $image->status);
        // Only the owner's browser may keep it, no cache on the way.
        self::assertStringStartsWith('private', $image->header('Cache-Control'));
    }

    #[TestDox('Beta: a visitor sees the poster page with the beta mark, and search engines are asked not to index it')]
    public function testBeta(): void
    {
        self::site('beta');
        self::published(['title' => 'Nachtflohmarkt']);

        $page = $this->get('/en/1');

        self::assertSame(200, $page->status);
        self::assertStringContainsString('Nachtflohmarkt', $page->body);
        self::assertStringContainsString('class="knopf dunkel beta" href="/en/beta"', $page->body);
        self::assertStringContainsString('noindex', $page->header('X-Robots-Tag'));
    }

    #[TestDox('Official start: no beta mark, search engines may index, and addresses stay the same')]
    public function testOfficialStart(): void
    {
        self::site('live');
        self::published(['title' => 'Nachtflohmarkt']);

        $page = $this->get('/en/1');

        self::assertStringContainsString('Nachtflohmarkt', $page->body);
        self::assertStringNotContainsString('dunkel beta', $page->body);
        self::assertSame('', $page->header('X-Robots-Tag'));
        self::assertStringNotContainsString('noindex', $page->body);
    }

    #[TestDox('Imprint missing: switching to beta is refused and names what is missing')]
    public function testImprintMissing(): void
    {
        $csrf = $this->signedInOwner();

        $answer = $this->post('/settings/site', ['csrf' => $csrf, 'site_state' => 'beta', 'privacy_de' => 'c']);

        self::assertSame(422, $answer->status);
        self::assertMatchesRegularExpression('~role="alert">[^<]*Betreiber, Datenschutz, englisch~', $answer->body);
        self::assertSame('hidden', setting('site_state', 'hidden'));
    }

    #[TestDox('Switch the site: the owner chooses hidden, beta or live in the settings')]
    public function testSwitch(): void
    {
        $csrf = $this->signedInOwner();
        $texts = ['operator' => 'a', 'privacy_de' => 'c', 'privacy_en' => 'd'];

        $this->post('/settings/site', ['csrf' => $csrf, 'site_state' => 'beta'] + $texts);

        self::assertSame('beta', setting('site_state'));
        self::assertStringContainsString('value="beta" checked', $this->get('/settings/site')->body);
    }

    #[TestDox('Hide again: visitors see the placeholder again and nothing is deleted')]
    public function testHideAgain(): void
    {
        self::site('live');
        $poster = self::published(['title' => 'Nachtflohmarkt']);
        self::site('hidden');

        self::assertStringNotContainsString('Nachtflohmarkt', $this->get('/de/1')->body);
        self::assertSame(1, (int)find_poster($poster)['is_public']);
    }

    #[TestDox('Unpublished poster: its page and image answer "not found"')]
    public function testUnpublishedPoster(): void
    {
        self::site('beta');
        self::published();
        $waiting = self::givenReviewedPoster();
        insert_file_rows($waiting, make_web_images(poster_file($waiting, 'large')['storage_key']));

        self::assertSame(404, $this->get('/de/2')->status);
        self::assertSame(404, $this->get('/media/' . self::webImage($waiting))->status);
        self::assertSame(404, $this->get('/media/' . poster_file($waiting, 'large')['storage_key'])->status);
    }

    #[TestDox('Take down: the page answers "gone", the image is no longer served, and it leaves the stream')]
    public function testTakeDown(): void
    {
        self::site('beta');
        $poster = self::published(['title' => 'Nachtflohmarkt']);
        $image = self::webImage($poster);
        self::assertSame(200, $this->get("/media/$image")->status);

        take_down_poster($poster);

        self::assertSame(410, $this->get('/de/1')->status);
        self::assertSame(404, $this->get("/media/$image")->status);
        self::assertStringNotContainsString('Nachtflohmarkt', $this->get('/de/')->body);
    }

    #[TestDox('First visit: the bare address leads to German or English by the browser, English for other languages')]
    public function testFirstVisitLanguage(): void
    {
        self::site('beta');

        self::assertSame('/de/', $this->get('/', ['Accept-Language: de-DE,de;q=0.9,en;q=0.8'])->header('Location'));
        self::assertSame('/en/', $this->get('/', ['Accept-Language: fr-FR,fr;q=0.9'])->header('Location'));
        self::assertSame('/en/', $this->get('/', ['Accept-Language: en-US,de;q=0.5'])->header('Location'));
        $answer = $this->get('/');
        self::assertSame(302, $answer->status);
        self::assertStringContainsString('Accept-Language', $answer->header('Vary'));
    }

    #[TestDox('First visit: no cookie is set and the page loads nothing from other servers')]
    public function testFirstVisitNoCookies(): void
    {
        self::site('beta');
        self::published();

        foreach (['/', '/de/', '/en/1', '/de/99'] as $path) {
            $page = $this->get($path);
            self::assertSame('', $page->header('Set-Cookie'), $path);
            // The page names its own full address for search engines; nothing else may be a full address.
            self::assertDoesNotMatchRegularExpression('~(src|href)="(https?:)?//~', str_replace('href="' . self::baseUrl() . '/', 'href="/', $page->body), $path);
        }
        self::assertSame([], $this->cookies());
    }

    #[TestDox('New poster: it is the first one in the stream')]
    public function testNewPoster(): void
    {
        self::site('beta');
        self::published(['title' => 'Älteres']);
        self::published(['title' => 'Neues']);

        $page = $this->get('/de/')->body;

        self::assertLessThan(strpos($page, 'Älteres'), strpos($page, 'Neues'));
        self::assertStringContainsString('href="/de/2"', $page);
        self::assertMatchesRegularExpression('~<img [^>]*srcset="/media/[^"]+ \d+w, /media/[^"]+ \d+w"[^>]*width="\d+" height="\d+"~', $page);
    }

    #[TestDox('More than one page: a link leads to the older posters in the same view, and the footer stays reachable')]
    public function testMoreThanOnePage(): void
    {
        self::site('beta');
        for ($i = 1; $i <= 11; $i++) {
            self::published(['title' => "Plakat $i"]);
        }

        $first = $this->get('/de/?view=feed')->body;
        self::assertStringContainsString('Plakat 11', $first);
        self::assertStringNotContainsString('Plakat 1</p>', $first);
        self::assertStringContainsString('href="/de/?view=feed&amp;before=2"', $first);
        self::assertStringContainsString('<footer', $first);

        $older = $this->get('/de/?view=feed&before=2')->body;
        self::assertStringContainsString('Plakat 1</p>', $older);
        self::assertStringNotContainsString('class="mehr"', $older);
        // The grid shows more posters on one page.
        self::assertStringNotContainsString('before=', $this->get('/de/')->body);
    }

    #[TestDox('Three views: grid at the start, feed and list from the view menu, which works without JavaScript')]
    public function testThreeViews(): void
    {
        self::site('beta');
        self::published(['title' => 'Einzeln']);
        [$a, $b] = [self::published(['title' => 'Serie']), self::published()];
        link_posters($a, $b);

        $grid = $this->get('/de/')->body;
        self::assertStringContainsString('<div class="grid auto">', $grid);
        self::assertMatchesRegularExpression('~<details class="anzeige"><summary class="knopf" aria-label="Anzeige" title="Anzeige"><span class="nur-breit"><svg ~', $grid);
        self::assertStringContainsString('<a href="/de/?view=grid" class="an-breit">', $grid);
        self::assertStringContainsString('<a href="/de/?view=feed" class="an-schmal">', $grid);
        self::assertStringContainsString('<a href="/de/?view=list">', $grid);
        // Each entry: title (and Kiez, when known) below the image; a series carries an icon that says how many motifs it has.
        self::assertStringContainsString('</span><p class="zeile">Einzeln</p></a>', $grid);
        self::assertSame(1, substr_count($grid, 'class="serie-icon"'));
        self::assertStringContainsString('aria-label="Serie, 2 Motive"', $grid);

        self::assertStringContainsString('<div class="feed">', $this->get('/de/?view=feed')->body);
        $list = $this->get('/en/?view=list')->body;
        self::assertMatchesRegularExpression('~<div class="liste"><a href="/en/(\d+)" data-bild="/media/[^"]+"><span class="nr">00\1</span> <span class="werk">Serie</span></a>~', $list);
        self::assertStringContainsString('<a href="/en/?view=list" aria-current="page">', $list);
        // An unknown view shows the grid.
        self::assertStringContainsString('<div class="grid auto">', $this->get('/de/?view=quatsch')->body);
        $chosen = $this->get('/de/?view=grid')->body;
        self::assertStringContainsString('<div class="grid">', $chosen, 'a chosen grid stays a grid on phones');
        self::assertStringContainsString('<a href="/de/?view=grid" aria-current="page">', $chosen);
    }

    #[TestDox('Text pages: About, Beta, imprint and privacy have their own address in each language, with the other language linked')]
    public function testTextPages(): void
    {
        self::site('beta');
        save_setting('operator', "Max Muster\nBeispielweg 1");
        self::published();

        foreach (['/de/ueber' => '/en/about', '/de/beta' => '/en/beta', '/de/impressum' => '/en/imprint', '/de/datenschutz' => '/en/privacy'] as $de => $en) {
            foreach ([[$de, $en], [$en, $de]] as [$path, $other]) {
                $page = $this->get($path);
                self::assertSame(200, $page->status, $path);
                self::assertStringContainsString('<div class="text text-', $page->body, $path);
                self::assertStringContainsString('<a href="' . $other . '" lang="' . substr($other, 1, 2) . '" hreflang=', $page->body, $path);
                if (!in_array($path, ['/de/ueber', '/en/about'], true)) {
                    self::assertStringContainsString('<a class="schliessen" href="' . substr($path, 0, 4) . '">', $page->body, $path);
                }
            }
        }
        $imprint = $this->get('/de/impressum')->body;
        self::assertStringContainsString('<h1>Impressum</h1><h2 class="rubrik">Betreiber</h2><p>Max Muster<br>Beispielweg 1</p>', $imprint);
        self::assertStringContainsString('<h2 class="rubrik">Schriften</h2>', $imprint);
        self::assertSame(404, $this->get('/de/about')->status);
        self::assertSame(301, $this->get('/de/ueber/')->status);
    }

    #[TestDox('Short imprint: the About page shows operator, typefaces, data and code beside the text, and no note or disclaimer in that column')]
    public function testShortImprint(): void
    {
        self::site('beta');
        save_setting('operator', "Max Muster\nBeispielweg 1");
        save_setting('note_de', 'Nur im Text');

        foreach (['/de/ueber' => ['Betreiber', 'Schriften'], '/en/about' => ['Operator', 'Typefaces']] as $path => $headings) {
            $page = $this->get($path)->body;
            self::assertStringContainsString('<aside class="text-spalte"', $page);
            foreach ($headings as $heading) {
                self::assertStringContainsString('<h2 class="rubrik">' . $heading . '</h2>', $page);
            }
            self::assertStringContainsString('<p>Max Muster<br>Beispielweg 1</p>', $page);
            self::assertStringNotContainsString('Nur im Text', substr($page, (int)strpos($page, '<aside')));
            self::assertStringNotContainsString('class="schliessen"', $page);
            self::assertStringContainsString('<a class="knopf dunkel" href="' . $path . '" aria-current="page">', $page);
        }
        $imprint = $this->get('/de/impressum')->body;
        self::assertStringNotContainsString('<aside', $imprint);
        self::assertStringContainsString('<a class="knopf" href="/de/ueber">', $imprint, 'About is only dark on its own page');
    }

    #[TestDox('Nothing published: the page says so')]
    public function testNothingPublished(): void
    {
        self::site('beta');
        self::assertStringContainsString('Noch keine Plakate', $this->get('/de/')->body);
        self::assertStringContainsString('No posters yet', $this->get('/en/')->body);
    }

    #[TestDox('Poster page: image, title, designers, place, date and visible tags, with links to newer and older posters')]
    public function testPosterPage(): void
    {
        self::site('beta');
        $place = db()->query('SELECT id, name, ortsteil FROM places ORDER BY id LIMIT 1')->fetch();
        self::published();
        $poster = self::published(['title' => 'Nachtflohmarkt', 'place_id' => $place['id'], 'spotted_on' => '2026-03-05', 'alt_text' => 'Rotes Plakat']);
        save_poster_designers($poster, ['Studio Beispiel']);
        self::givenTag($poster, 'occasion.music', confirmed: true);
        self::published();

        $de = $this->get('/de/2')->body;
        $en = $this->get('/en/2')->body;

        foreach (['Nachtflohmarkt', 'Studio Beispiel', $place['name'], $place['ortsteil'], 'Rotes Plakat', 'März 2026'] as $text) {
            self::assertStringContainsString(e($text), $de);
        }
        foreach (['alt="Rotes Plakat"', 'href="/de/3"', 'href="/de/1"'] as $html) {
            self::assertStringContainsString($html, $de);
        }
        self::assertStringContainsString('<dt>Photographed</dt><dd>March 2026</dd>', $en);
        // The month only, also in what a link preview shows.
        self::assertStringNotContainsString('5. März', $de);
        self::assertStringNotContainsString('March 5', $en);
        self::assertStringContainsString(e((string)db()->query("SELECT name_en FROM tags WHERE tag_key = 'occasion.music'")->fetchColumn()), $en);
    }

    #[TestDox('Kiez known: "title / Kiez" below the image and as the heading, "Kiez, Ortsteil" in the facts, tags as pills')]
    public function testKiezAndTags(): void
    {
        self::site('beta');
        $place = db()->query("SELECT id, code, name, ortsteil FROM places WHERE ortsteil <> '' AND ortsteil <> name ORDER BY id LIMIT 1")->fetch();
        $poster = self::published(['title' => 'Nachtflohmarkt', 'place_id' => $place['id']]);
        save_poster_clients($poster, ['Verein Beispiel']);
        self::givenTag($poster, 'occasion.music', confirmed: true);
        $line = 'Nachtflohmarkt <span class="ort">/ ' . e($place['name']) . '</span>';

        foreach (['/de/', '/de/?view=feed'] as $view) {
            self::assertStringContainsString('</span><p class="zeile">' . $line . '</p></a>', $this->get($view)->body, $view);
        }
        $page = $this->get('/de/1')->body;
        self::assertStringContainsString('<h1 class="zeile">' . $line . '</h1>', $page);
        self::assertStringContainsString('>' . e($place['name']) . '</a>, <a href="/de/stadtteil/', $page);
        self::assertMatchesRegularExpression('~<dd class="marken"><a href="/de/tag/occasion\.music" class="marke">[^<]+</a></dd>~', $page);
    }

    #[TestDox('Large space under the buttons only where posters are listed: stream and lists, not the poster page or the texts')]
    public function testSpaceUnderTheButtons(): void
    {
        self::site('beta');
        self::givenTag(self::published(), 'occasion.music', confirmed: true);

        foreach (['/de/', '/de/?view=list', '/de/tag/occasion.music'] as $path) {
            self::assertStringContainsString('<main id="inhalt" tabindex="-1" class="uebersicht">', $this->get($path)->body, $path);
        }
        foreach (['/de/1', '/de/ueber', '/de/impressum', '/de/99'] as $path) {
            self::assertStringContainsString('<main id="inhalt" tabindex="-1">', $this->get($path)->body, $path);
        }
    }

    #[TestDox('Pixelfed button: in the footer once an account is connected, leading to its profile')]
    public function testPixelfedButton(): void
    {
        self::site('beta');
        self::assertStringNotContainsString('>Pixelfed</a>', $this->get('/de/')->body);

        save_setting('pixelfed_server', 'https://pixelfed.example');
        save_setting('pixelfed_token', 'secret-token');
        save_setting('pixelfed_account', 'plakate');
        $page = $this->get('/de/')->body;

        self::assertStringContainsString('<footer class="fuss"><a class="knopf pixelfed" href="https://pixelfed.example/plakate" rel="me noopener" target="_blank">Pixelfed</a><span class="fuss-gruppe">', $page);
        self::assertStringNotContainsString('secret-token', $page);
    }

    #[TestDox('Facts missing: unknown place, photo date and tags are left out')]
    public function testFactsMissing(): void
    {
        self::site('beta');
        self::published(['spotted_on' => null]);

        $page = $this->get('/de/1')->body;

        foreach (["Ort", "Fotografiert", "Tags"] as $label) {
            self::assertStringNotContainsString("<dt>$label</dt>", $page);
        }
    }

    #[TestDox('No title: "Ohne Titel" in German and "Untitled" in English')]
    public function testNoTitle(): void
    {
        self::site('beta');
        self::published(['title' => '']);

        self::assertStringContainsString('Ohne Titel', $this->get('/de/1')->body);
        self::assertStringContainsString('Untitled', $this->get('/en/1')->body);
    }

    #[TestDox('Only the upload date is known: no date is shown')]
    public function testOnlyTheUploadDate(): void
    {
        self::site('beta');
        self::published(['spotted_source' => 'upload', 'spotted_on' => '2026-03-05']);

        self::assertStringNotContainsString('2026', strip_tags(explode('<footer', $this->get('/de/1')->body)[0]));
    }

    #[TestDox('Designer unknown: the page says so, and a link opens an email that names the poster and its address')]
    public function testDesignerUnknown(): void
    {
        self::site('beta');
        save_setting('contact_email', 'tipps@example.org');
        self::published();

        $page = $this->get('/de/1')->body;

        self::assertStringContainsString('<dt>Gestaltung</dt><dd>Unbekannt <a ', $page);
        self::assertSame(1, preg_match('~class="tip" href="(mailto:[^"]+)"~', $page, $link));
        $mail = html_entity_decode($link[1]);
        self::assertStringStartsWith('mailto:tipps@example.org?', $mail);
        self::assertStringContainsString('Nr. 1', rawurldecode($mail));
        self::assertStringContainsString(self::baseUrl() . '/de/1', rawurldecode($mail));
    }

    #[TestDox('Designer known: the designers are shown and no tip link')]
    public function testDesignerKnown(): void
    {
        self::site('beta');
        save_setting('contact_email', 'tipps@example.org');
        $poster = self::published();
        save_poster_designers($poster, ['Studio Beispiel']);

        $page = $this->get('/de/1')->body;

        self::assertStringContainsString('Studio Beispiel', $page);
        self::assertStringNotContainsString('class="tip"', $page);
    }

    #[TestDox('Series with one unknown designer: the link appears for that motif and names its number')]
    public function testSeriesWithOneUnknownDesigner(): void
    {
        self::site('beta');
        save_setting('contact_email', 'tipps@example.org');
        [$a, $b] = [self::givenReviewedPoster(), self::givenReviewedPoster()];
        save_poster_designers($a, ['Studio Beispiel']);
        link_series([$a, $b]);
        db()->prepare('DELETE FROM poster_designers WHERE poster_id = ?')->execute([$b]);
        publish_poster($a);

        self::assertStringNotContainsString('class="tip"', $this->get('/de/1/1')->body);
        $second = rawurldecode(html_entity_decode($this->get('/de/1/2')->body));
        self::assertStringContainsString('Nr. 1/2', $second);
        self::assertStringContainsString(self::baseUrl() . '/de/1/2', $second);
    }

    #[TestDox('No contact address: the page says that the designer is unknown and shows no link')]
    public function testNoContactAddress(): void
    {
        self::site('beta');
        self::published();

        $page = $this->get('/de/1')->body;

        self::assertStringContainsString('<dt>Gestaltung</dt><dd>Unbekannt</dd>', $page);
        self::assertStringNotContainsString('class="tip"', $page);
    }

    #[TestDox('Moved address: an old number leads to the new one')]
    public function testMovedAddress(): void
    {
        self::site('beta');
        [$a, $b] = [self::published(), self::published()];
        link_posters($a, $b);

        $answer = $this->get('/en/1');

        self::assertSame(301, $answer->status);
        self::assertSame('/en/3/1', $answer->header('Location'));
        self::assertSame(404, $this->get('/en/4')->status);
    }

    #[TestDox('Frame: name at the top, then About, the view menu and both languages, the legal links at the very end')]
    public function testFrame(): void
    {
        self::site('beta');
        self::published();

        $page = $this->get('/de/1')->body;

        self::assertMatchesRegularExpression('~<header class="kopf"><a class="name" href="/de/"[^>]*>.*Geile</span>.*Plakate</span>.*\.Berlin</span></a>~s', $page);
        self::assertStringContainsString('<a class="knopf dunkel" href="/de/">Plakate</a><a class="knopf" href="/de/ueber">Über</a><span class="knopf sprache">', $page);
        self::assertLessThan(strpos($page, '<details class="anzeige">'), strpos($page, 'class="knopf sprache"'), 'the view menu is last');
        self::assertMatchesRegularExpression('~<summary class="knopf" aria-label="Anzeige" title="Anzeige"><svg ~', $page);
        self::assertStringContainsString('<a href="/de/1" lang="de" aria-current="true">DE</a>', $page);
        self::assertStringContainsString('<a href="/en/1" lang="en" hreflang="en">EN</a>', $page);
        self::assertLessThan(strpos($page, '/de/impressum'), strpos($page, '</main>'));
        self::assertLessThan(strpos($page, '/de/datenschutz'), strpos($page, '/de/impressum'));
        self::assertMatchesRegularExpression('~<script src="/assets/site\.js\?v=[0-9a-f]+" defer></script>~', $page);
    }

    #[TestDox('Where the visitor is: Posters is dark on the start page, About on its own page, which has no view menu')]
    public function testWhereTheVisitorIs(): void
    {
        self::site('beta');
        self::published();

        $start = $this->get('/en/?view=list')->body;
        self::assertStringContainsString('<a class="knopf dunkel" href="/en/" aria-current="page">Posters</a>', $start);
        self::assertStringContainsString('<a class="knopf" href="/en/about">About</a>', $start);

        $about = $this->get('/en/about')->body;
        self::assertStringContainsString('<a class="knopf" href="/en/">Posters</a><a class="knopf dunkel" href="/en/about" aria-current="page">About</a>', $about);
        self::assertStringNotContainsString('class="anzeige"', $about);

        $imprint = $this->get('/en/imprint')->body;
        self::assertStringNotContainsString('class="knopf dunkel" href', $imprint);
    }

    #[TestDox('Poster page: back to the overview, title / Kiez, the facts and links to the newer and older entry')]
    public function testPosterPageLayout(): void
    {
        self::site('beta');
        self::published();
        self::published(['title' => 'Nachtflohmarkt']);
        self::published();

        $page = $this->get('/de/2')->body;

        self::assertStringContainsString('<a class="zurueck" href="/de/">← Übersicht</a>', $page);
        self::assertStringContainsString('<h1 class="zeile">Nachtflohmarkt</h1>', $page);
        self::assertStringContainsString('<dt>Nummer</dt><dd>002</dd><dt>Plakat</dt><dd>Nachtflohmarkt</dd>', $page);
        self::assertStringContainsString('<dt>Auftraggeber</dt><dd>Unbekannt</dd>', $page);
        self::assertStringContainsString('<a rel="prev" href="/de/3">← Zurück</a><a rel="next" href="/de/1">Nächstes →</a>', $page);
        self::assertStringNotContainsString('class="diashow"', $page);
    }

    #[TestDox('Series: the poster page shows a slideshow with links to the motifs, which keep their addresses')]
    public function testSlideshow(): void
    {
        self::site('beta');
        [$a, $b] = [self::published(), self::published()];
        link_posters($a, $b);
        $path = (string)poster_path($a);
        $number = (int)substr($path, 1);

        $first = $this->get("/de/$number/1")->body;
        $second = $this->get("/de/$number/2")->body;

        // Arrows lie on the poster, the stepper below it leads to every motif.
        self::assertMatchesRegularExpression('~<div class="dia-buehne"><img [^>]+><nav class="diashow" aria-label="Motiv 1 von 2">~', $first);
        self::assertStringContainsString('<nav class="stufen" aria-label="Motive"><a href="/de/' . $number . '/1" aria-label="Motiv 1" aria-current="true"></a><a href="/de/' . $number . '/2" aria-label="Motiv 2"></a></nav>', $first);
        self::assertStringContainsString('<a aria-disabled="true" aria-label="Vorheriges Motiv"><svg ', $first);
        self::assertStringContainsString('<a rel="next" href="/de/' . $number . '/2" aria-label="Nächstes Motiv"><svg ', $first);
        self::assertStringContainsString('aria-label="Motiv 2" aria-current="true"', $second);
        self::assertStringContainsString('<a rel="prev" href="/de/' . $number . '/1" aria-label="Vorheriges Motiv"><svg ', $second);
    }

    #[TestDox('Title card: only the first page of the grid carries it, and it stays hidden without the script')]
    public function testTitleCard(): void
    {
        self::site('beta');
        for ($i = 1; $i <= 25; $i++) {
            self::published();
        }

        $home = $this->get('/de/')->body;
        self::assertStringContainsString('<div class="karte" id="karte" aria-hidden="true" hidden>', $home);
        // The room for the flight stands above the whole page, so the words end where the name is.
        self::assertMatchesRegularExpression('~<div class="karte-abstand" id="karte-abstand" hidden></div><div class="flaeche-seite">~', $home);
        foreach (['/de/?view=feed', '/de/?view=list', '/de/?before=2', '/en/3', '/de/ueber'] as $path) {
            self::assertStringNotContainsString('id="karte"', $this->get($path)->body, $path);
        }
    }

    /** The title card only knows a visitor came from within the site if public pages pass their address along, and only to the site itself. */
    public function testPublicPagesTellTheSiteWhereAVisitorCameFrom(): void
    {
        self::site('beta');
        self::published();

        foreach (['/de/', '/en/1'] as $path) {
            self::assertStringContainsString('<meta name="referrer" content="same-origin">', $this->get($path)->body, $path);
        }
    }

    #[TestDox('Design drafts removed: their addresses answer "not found"')]
    public function testDraftsAreGone(): void
    {
        self::site('beta');

        foreach (['/entwurf/1/', '/entwurf/2/', '/entwurf/daten.js'] as $path) {
            self::assertSame(404, $this->get($path)->status, $path);
        }
    }

    #[TestDox('Unpublished motif: visitors see no trace of it, and a series with one published motif looks like a single poster')]
    public function testUnpublishedMotif(): void
    {
        self::site('beta');
        $a = self::published(['title' => 'Sichtbar']);
        $b = self::givenReviewedPoster(['title' => 'Noch verborgen']);
        link_posters($a, $b);

        $page = $this->get('/de/1')->body;

        self::assertStringContainsString('Sichtbar', $page);
        self::assertStringNotContainsString('Noch verborgen', $page);
        self::assertStringNotContainsString('class="diashow"', $page);
        self::assertStringNotContainsString('serie-icon', $this->get('/de/')->body);
    }
}
