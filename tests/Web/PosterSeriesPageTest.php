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

        $this->post("/poster/$a", ['csrf' => $csrf, 'venue' => 'Kino', 'tags[0]' => (string)self::tagId('occasion.club'), 'designers[0]' => 'Zora Beispiel', 'done' => '1']);

        self::assertSame('Kino', find_poster($b)['venue']);
        self::assertSame([self::tagId('occasion.club')], array_keys(poster_tag_state($b)));
        self::assertSame(['Zora Beispiel'], array_column(poster_designers($b), 'name'));

        save_poster_designers($b, []);
        $this->post("/poster/$a", ['csrf' => $csrf, 'venue' => 'Kino', 'tags[0]' => (string)self::tagId('occasion.club'), 'designers[0]' => 'Zora Beispiel', 'done' => '1']);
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
}
