<?php
// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace GeilePlakate\Tests\Web;

use GeilePlakate\Tests\Support\WebTestCase;
use PHPUnit\Framework\Attributes\TestDox;

/** Spec: poster-series, the owner's side */
final class PosterSeriesPageTest extends WebTestCase
{
    #[TestDox('Link two posters: chosen on the series page, shown on the poster page')]
    public function testLinkTwoPosters(): void
    {
        $csrf = $this->signedInOwner();
        [$a, $b] = [self::givenPoster(['title' => 'Nacht']), self::givenPoster(['title' => 'Tag <b>'])];
        self::assertStringContainsString("href=\"/poster/$a/series\"", $this->get("/poster/$a")->body);
        self::assertStringContainsString('Tag &lt;b&gt;', $this->get("/poster/$a/series")->body);

        $this->post("/poster/$a/series", ['csrf' => $csrf, 'action' => 'link', 'motif' => (string)$b]);

        self::assertCount(2, series_motifs(find_poster($a)));
        self::assertStringContainsString('1 / 2', $this->get("/poster/$a")->body);
        self::assertStringContainsString('2 / 2', $this->get("/poster/$b")->body);
    }

    #[TestDox('Change the order and remove a motif on the series page')]
    public function testOrderAndRemove(): void
    {
        $csrf = $this->signedInOwner();
        [$a, $b, $c] = [self::givenPoster(), self::givenPoster(), self::givenPoster()];
        link_posters($a, $b);
        link_posters($a, $c);

        $this->post("/poster/$a/series", ['csrf' => $csrf, 'action' => 'forward', 'motif' => (string)$b]);
        self::assertEquals([$b, $a, $c], array_column(series_motifs(find_poster($a)), 'id'));

        $this->post("/poster/$a/series", ['csrf' => $csrf, 'action' => 'remove', 'motif' => (string)$c]);
        self::assertEquals([$b, $a], array_column(series_motifs(find_poster($a)), 'id'));
    }

    #[TestDox('Poster of another series or unknown poster: nothing changes')]
    public function testForeignMotif(): void
    {
        $csrf = $this->signedInOwner();
        [$a, $b, $c] = [self::givenPoster(), self::givenPoster(), self::givenPoster()];
        link_posters($b, $c);

        $this->post("/poster/$a/series", ['csrf' => $csrf, 'action' => 'remove', 'motif' => (string)$c]);
        $this->post("/poster/$a/series", ['csrf' => $csrf, 'action' => 'link', 'motif' => '999999']);

        self::assertCount(2, series_motifs(find_poster($b)));
        self::assertNull(find_poster($a)['series_id']);
    }

    #[TestDox('More posters than fit on one page: the older ones are on the next page')]
    public function testManyPosters(): void
    {
        $this->signedInOwner();
        $oldest = self::givenPoster(['title' => 'Ganz alt', 'created_at' => '2026-01-01 00:00:00']);
        for ($i = 0; $i < LIST_PAGE + 1; $i++) {
            $newest = self::givenPoster();
        }

        self::assertStringNotContainsString('Ganz alt', $this->get("/poster/$newest/series")->body);
        self::assertStringContainsString("href=\"/poster/$oldest\"", $this->get("/poster/$newest/series?page=2")->body);
    }

    #[TestDox('Shared facts: the series page says what was taken over')]
    public function testSharedFactsAreNamed(): void
    {
        $csrf = $this->signedInOwner();
        [$a, $b] = [self::givenPoster(['venue' => 'Kino']), self::givenPoster()];
        save_poster_designers($a, ['Zora Beispiel']);

        $this->post("/poster/$a/series", ['csrf' => $csrf, 'action' => 'link', 'motif' => (string)$b]);

        self::assertStringContainsString('Übernommen: Gestaltung, Ort auf dem Plakat.', $this->get("/poster/$a/series")->body);
    }

    #[TestDox('Linked before the review: the first motif done passes its facts on, later saves do not')]
    public function testFirstReviewPassesFactsOn(): void
    {
        $csrf = $this->signedInOwner();
        [$a, $b] = [self::givenPoster(), self::givenPoster()];
        link_posters($a, $b);

        $this->post("/poster/$a", ['csrf' => $csrf, 'venue' => 'Kino', 'tags[0]' => (string)self::tagId('occasion.music'), 'designers[0]' => 'Zora Beispiel', 'done' => '1']);

        self::assertSame('Kino', find_poster($b)['venue']);
        self::assertSame([self::tagId('occasion.music')], array_keys(poster_tag_state($b)));
        self::assertSame(['Zora Beispiel'], array_column(poster_designers($b), 'name'));

        save_poster_designers($b, []);
        $this->post("/poster/$a", ['csrf' => $csrf, 'venue' => 'Kino', 'tags[0]' => (string)self::tagId('occasion.music'), 'designers[0]' => 'Zora Beispiel', 'done' => '1']);
        self::assertSame([], poster_designers($b));
    }

    #[TestDox('Visitor: sent to sign-in, nothing changes')]
    public function testVisitor(): void
    {
        [$a, $b] = [self::givenPoster(), self::givenPoster()];

        self::assertSame('/login', $this->get("/poster/$a/series")->header('Location'));
        $this->post("/poster/$a/series", ['action' => 'link', 'motif' => (string)$b]);

        self::assertNull(find_poster($a)['series_id']);
    }

    #[TestDox('Define a series in the Inbox: select posters, link them, see the mark')]
    public function testSelectInTheInbox(): void
    {
        $csrf = $this->signedInOwner();
        [$a, $b, $c] = [self::givenPoster(), self::givenPoster(), self::givenPoster()];
        self::assertStringContainsString('href="/inbox?select=1', $this->get('/inbox')->body);
        self::assertStringContainsString("name=\"posters[]\" value=\"$b\"", $this->get('/inbox?select=1')->body);

        $answer = $this->post('/series', ['csrf' => $csrf, 'posters[0]' => (string)$a, 'posters[1]' => (string)$b]);

        self::assertSame("/poster/$a/series", $answer->header('Location'));
        self::assertCount(2, series_motifs(find_poster($a)));
        self::assertNull(find_poster($c)['series_id']);
        $inbox = $this->get('/inbox')->body;
        self::assertStringContainsString('Serie 1/2', $inbox);
        self::assertStringContainsString('Serie 2/2', $inbox);
    }

    #[TestDox('Fewer than two selected, or no form token: no series')]
    public function testSelectTooFew(): void
    {
        $csrf = $this->signedInOwner();
        [$a, $b] = [self::givenPoster(), self::givenPoster()];

        self::assertSame('/inbox?select=1', $this->post('/series', ['csrf' => $csrf, 'posters[0]' => (string)$a])->header('Location'));
        self::assertSame(400, $this->post('/series', ['posters[0]' => (string)$a, 'posters[1]' => (string)$b])->status);

        self::assertSame(0, self::countRows('series'));
    }

    #[TestDox('Series in the Collection: one entry that opens the series')]
    public function testOneEntryInTagged(): void
    {
        $this->signedInOwner();
        [$a, $b] = [self::givenReviewedPoster(), self::givenPoster()];
        link_posters($a, $b);

        $page = $this->get('/collection')->body;

        self::assertStringContainsString("href=\"/poster/$a/series\"", $page);
        self::assertStringContainsString('2 Motive, 1 fertig', $page);
        self::assertStringNotContainsString("href=\"/poster/$a\"", $page);
    }

    #[TestDox('Publish a series: one step, one number, motif numbers in the order of the motifs')]
    public function testPublishSeries(): void
    {
        $csrf = $this->signedInOwner();
        [$a, $b] = [self::givenReviewedPoster(['title' => 'Eins']), self::givenReviewedPoster(['title' => 'Zwei'])];
        link_posters($b, $a);
        self::assertStringContainsString("/poster/$a/publish", $this->get("/poster/$a/series")->body);
        $preview = $this->get("/poster/$a/publish")->body;
        self::assertStringContainsString('Eins', $preview);
        self::assertStringContainsString('Zwei', $preview);

        $answer = $this->post("/poster/$a/publish", ['csrf' => $csrf]);

        self::assertSame("/poster/$a/series", $answer->header('Location'));
        self::assertEquals([[1, 1], [1, 2]], [[find_poster($b)['public_no'], find_poster($b)['motif_no']], [find_poster($a)['public_no'], find_poster($a)['motif_no']]]);
        self::assertStringContainsString('2 Motive, veröffentlicht', $this->get('/collection')->body);
    }

    #[TestDox('Unfinished motif: the series cannot be published, also not by a direct request')]
    public function testPublishUnfinishedSeries(): void
    {
        $csrf = $this->signedInOwner();
        [$a, $b] = [self::givenReviewedPoster(), self::givenPoster(['title' => 'Offen'])];
        link_posters($a, $b);

        self::assertStringNotContainsString("/poster/$a/publish", $this->get("/poster/$a/series")->body);
        self::assertStringNotContainsString("/poster/$a/publish", $this->get("/poster/$a")->body);
        self::assertStringContainsString('Offen', $this->get("/poster/$a/publish")->body);
        self::assertSame(422, $this->post("/poster/$a/publish", ['csrf' => $csrf])->status);
        self::assertSame(0, (int)find_poster($a)['is_public']);
    }

    #[TestDox('Motif found later: publishing again adds it and keeps the other numbers')]
    public function testLaterMotif(): void
    {
        $csrf = $this->signedInOwner();
        [$a, $b, $c] = [self::givenReviewedPoster(), self::givenReviewedPoster(), self::givenReviewedPoster()];
        link_posters($a, $b);
        $this->post("/poster/$a/publish", ['csrf' => $csrf]);
        link_posters($a, $c);
        self::assertStringContainsString('3 Motive, 2 veröffentlicht', $this->get('/collection')->body);

        $this->post("/poster/$a/publish", ['csrf' => $csrf]);

        self::assertEquals([1, 2, 3], array_column(series_motifs(find_poster($a)), 'motif_no'));
        self::assertEquals([1, 1, 1], array_column(series_motifs(find_poster($a)), 'is_public'));
    }

    #[TestDox('One motif without photo: the others stay unpublished, the page says which one')]
    public function testMotifWithoutPhoto(): void
    {
        $csrf = $this->signedInOwner();
        [$a, $b] = [self::givenReviewedPoster(), self::givenPoster(['status' => 'tagged', 'title' => 'Ohne Foto'])];
        link_posters($a, $b);

        $answer = $this->post("/poster/$a/publish", ['csrf' => $csrf]);

        self::assertSame(422, $answer->status);
        self::assertMatchesRegularExpression('~role="alert">[^<]*Ohne Foto~', $answer->body);
        self::assertEquals([0, 0], array_column(series_motifs(find_poster($a)), 'is_public'));
        self::assertNull(find_poster($a)['public_no']);
    }

    #[TestDox('Take a series down: all motifs in one step')]
    public function testTakeDownSeries(): void
    {
        $csrf = $this->signedInOwner();
        [$a, $b] = [self::givenReviewedPoster(), self::givenReviewedPoster()];
        link_posters($a, $b);
        $this->post("/poster/$a/publish", ['csrf' => $csrf]);
        self::assertStringContainsString("/poster/$a/take-down", $this->get("/poster/$a/series")->body);

        $this->post("/poster/$b/take-down", ['csrf' => $csrf]);

        self::assertEquals([0, 0], array_column(series_motifs(find_poster($a)), 'is_public'));
        self::assertEquals([1, 2], array_column(series_motifs(find_poster($a)), 'motif_no'));
    }

    #[TestDox('Take one motif down: the others stay online, and it can be put back')]
    public function testTakeOneMotifDown(): void
    {
        $csrf = $this->signedInOwner();
        [$a, $b, $c] = [self::givenReviewedPoster(), self::givenReviewedPoster(), self::givenReviewedPoster()];
        link_series([$a, $b, $c]);
        $this->post("/poster/$a/publish", ['csrf' => $csrf]);

        $this->post("/poster/$a/series", ['csrf' => $csrf, 'action' => 'hide', 'motif' => $b]);

        self::assertEquals([1, 0, 1], array_column(series_motifs(find_poster($a)), 'is_public'));
        $page = $this->get("/poster/$a/series")->body;
        self::assertStringContainsString('3 Motive, 2 veröffentlicht', $page);
        self::assertStringNotContainsString("/poster/$a/publish", $page, 'publishing again would not bring it back');

        $this->post("/poster/$a/series", ['csrf' => $csrf, 'action' => 'show', 'motif' => $b]);
        self::assertEquals([1, 1, 1], array_column(series_motifs(find_poster($a)), 'is_public'));
    }
}
