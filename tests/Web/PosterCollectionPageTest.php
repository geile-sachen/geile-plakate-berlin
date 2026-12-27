<?php
// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace GeilePlakate\Tests\Web;

use GeilePlakate\Tests\Support\WebTestCase;
use PHPUnit\Framework\Attributes\TestDox;

/** Spec: poster-collection, and the menu around it (admin-interface) */
final class PosterCollectionPageTest extends WebTestCase
{
    #[TestDox('Only online posters: listed alone, the numbers of all states stay visible')]
    public function testOnlyOnline(): void
    {
        $this->signedInOwner();
        self::givenPoster(['status' => 'tagged', 'title' => 'Fertiges']);
        self::givenPoster(['status' => 'tagged', 'title' => 'Sichtbares', 'is_public' => 1, 'public_no' => 7]);

        $page = $this->get('/collection?state=online')->body;

        self::assertStringContainsString('Sichtbares', $page);
        self::assertStringContainsString('Nr. 7 · online', $page);
        self::assertStringNotContainsString('Fertiges', $page);
        self::assertStringContainsString('Alle <small>2</small>', $page);
        self::assertStringContainsString('Fertig <small>1</small>', $page);
        self::assertStringContainsString('Online <small>1</small>', $page);
        self::assertStringContainsString('Offline <small>0</small>', $page);
    }

    #[TestDox('Search and state: choosing a state keeps the search, and its text is escaped')]
    public function testSearchIsKept(): void
    {
        $this->signedInOwner();
        self::givenPoster(['status' => 'tagged', 'title' => 'Nacht "1"']);

        $page = $this->get('/collection?q=' . rawurlencode('nacht "1"'))->body;

        self::assertStringContainsString('href="/collection?q=nacht+%221%22&amp;state=online"', $page);
        self::assertStringContainsString('value="nacht &quot;1&quot;"', $page);
    }

    #[TestDox('Nothing found: the page says so and offers all posters')]
    public function testNothingFound(): void
    {
        $this->signedInOwner();
        self::givenPoster(['status' => 'tagged', 'title' => 'Nacht']);

        $page = $this->get('/collection?q=Sommer')->body;

        self::assertStringContainsString('Nichts gefunden', $page);
        self::assertStringContainsString('href="/collection">Alle zeigen', $page);
    }

    #[TestDox('Bookmark: the old address leads to the Collection and keeps the filter')]
    public function testOldAddress(): void
    {
        self::assertSame('/collection?tag%5B0%5D=3', $this->get('/tagged?tag%5B0%5D=3')->header('Location'));
        self::assertSame('/collection', $this->get('/tagged')->header('Location'));
        self::assertSame('/login', $this->get('/collection')->header('Location'));
    }

    #[TestDox('Look at a finished poster: state and facts without a form for tags, the form behind "Edit"')]
    public function testFinishedPoster(): void
    {
        $this->signedInOwner();
        $poster = self::givenReviewedPoster(['venue' => 'Kino <Zukunft>']);
        self::givenTag($poster, 'occasion.club', confirmed: true);

        $page = $this->get("/poster/$poster")->body;

        self::assertStringContainsString('Clubnacht', $page);
        self::assertStringContainsString('Kino &lt;Zukunft&gt;', $page);
        self::assertStringContainsString('<strong>Fertig</strong>', $page);
        self::assertStringContainsString('Fehlt noch: Gestaltung, Ort, Bildbeschreibung', $page);
        self::assertStringNotContainsString('name="tags[]"', $page);
        self::assertStringContainsString("href=\"/poster/$poster/edit\"", $page);
        self::assertStringContainsString('name="tags[]"', $this->get("/poster/$poster/edit")->body);
    }

    #[TestDox('State on the page: online and offline with the number')]
    public function testStateOnThePage(): void
    {
        $this->signedInOwner();
        $poster = self::givenReviewedPoster();
        publish_poster($poster);
        self::assertStringContainsString('<strong>Online</strong>', $this->get("/poster/$poster")->body);
        take_down_poster($poster);
        self::assertStringContainsString('<strong>Offline</strong>', $this->get("/poster/$poster")->body);
    }

    #[TestDox('Save changes: back on the page of the poster, with the change')]
    public function testSaveChanges(): void
    {
        $csrf = $this->signedInOwner();
        $poster = self::givenReviewedPoster();

        $answer = $this->post("/poster/$poster", ['csrf' => $csrf, 'title' => 'Tagtraum', 'save' => '1']);

        self::assertSame("/poster/$poster", $answer->header('Location'));
        self::assertStringContainsString('<h1>Tagtraum</h1>', $this->get("/poster/$poster")->body);
    }

    #[TestDox('Unusable entry on a finished poster: back in the form, which says what is wrong')]
    public function testUnusableEntry(): void
    {
        $csrf = $this->signedInOwner();
        $poster = self::givenReviewedPoster();

        $answer = $this->post("/poster/$poster", ['csrf' => $csrf, 'place' => 'Atlantis', 'save' => '1']);

        self::assertSame("/poster/$poster/edit", $answer->header('Location'));
        self::assertStringContainsString('Atlantis', $this->get("/poster/$poster/edit")->body);
    }

    #[TestDox('Unfinished poster: the review starts at once')]
    public function testUnfinishedPoster(): void
    {
        $this->signedInOwner();
        self::assertStringContainsString('name="tags[]"', $this->get('/poster/' . self::givenPoster())->body);
    }

    #[TestDox('What is where: daily pages in the header, the rest under "More"')]
    public function testMenu(): void
    {
        $this->signedInOwner();
        $page = $this->get('/inbox')->body;
        self::assertSame(1, preg_match('~<header class="bar">(.*?)<div id="more"(.*?)</div>~s', $page, $menu));

        foreach (['/inbox', '/collection', '/upload'] as $path) {
            self::assertStringContainsString("href=\"$path\"", $menu[1]);
        }
        foreach (['/vocabulary', '/designers', '/settings', '/account'] as $path) {
            self::assertStringContainsString("href=\"$path\"", $menu[2]);
            self::assertStringNotContainsString("href=\"$path\"", $menu[1]);
        }
    }

    #[TestDox('On the page of a poster: Inbox is marked for an unfinished one, Collection for a finished one')]
    public function testMenuOnPosterPage(): void
    {
        $this->signedInOwner();
        self::assertStringContainsString('<a href="/inbox" aria-current="true">', $this->get('/poster/' . self::givenPoster())->body);
        $done = self::givenReviewedPoster();
        foreach (['', '/edit', '/publish', '/series'] as $page) {
            self::assertStringContainsString('<a href="/collection" aria-current="true">', $this->get("/poster/$done$page")->body);
        }
    }

    #[TestDox('Continue tagging: opens the next poster; with an empty Inbox uploading is offered instead')]
    public function testContinueTagging(): void
    {
        $this->signedInOwner();
        self::assertStringNotContainsString('Weiter taggen', $this->get('/inbox')->body);
        self::assertStringContainsString('<a class="button" href="/upload">', $this->get('/inbox')->body);

        $poster = self::givenPoster();
        self::assertStringContainsString("<a class=\"button wide\" href=\"/poster/$poster\">Weiter taggen", $this->get('/inbox')->body);
    }
}
