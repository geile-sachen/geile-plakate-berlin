<?php
// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace GeilePlakate\Tests\Database;

use GeilePlakate\Tests\Support\DatabaseTestCase;
use PHPUnit\Framework\Attributes\TestDox;

/** Spec: poster-publishing (Permanent number) and poster-series (addresses). */
final class EntryNumbersTest extends DatabaseTestCase
{
    /** A published series of reviewed posters; returns its motif ids in order. */
    private static function publishedSeries(int $motifs): array
    {
        $ids = [];
        for ($i = 0; $i < $motifs; $i++) {
            $ids[] = self::givenReviewedPoster();
        }
        link_series($ids);
        publish_poster($ids[0]);
        return $ids;
    }

    private static function published(): int
    {
        $poster = self::givenReviewedPoster();
        publish_poster($poster);
        return $poster;
    }

    /** @return array{0: int, 1: ?int} entry number and motif number of a poster */
    private static function numbers(int $poster): array
    {
        $p = find_poster($poster);
        return [(int)$p['public_no'], $p['motif_no'] === null ? null : (int)$p['motif_no']];
    }

    #[TestDox('Poster and series share the count: the series gets the next number, then the single poster')]
    public function testSharedCount(): void
    {
        $first = self::published();
        $series = self::publishedSeries(3);
        $last = self::published();

        self::assertSame([1, 1], self::numbers($first));
        self::assertSame([[2, 1], [2, 2], [2, 3]], array_map(self::numbers(...), $series));
        self::assertSame([3, 1], self::numbers($last));
        self::assertSame(['show', $first], array_slice(public_target(1, null), 0, 2));
    }

    #[TestDox('Never published: uses up no number')]
    public function testUnpublishedPosters(): void
    {
        self::givenReviewedPoster();
        self::givenPoster();
        self::assertSame([1, 1], self::numbers(self::published()));
    }

    #[TestDox('Take one motif down: visitors see the others, and its address leads to the series for now')]
    public function testTakeOneMotifDown(): void
    {
        [$a, $b, $c] = self::publishedSeries(3);

        take_down_motif($b);

        self::assertSame(0, (int)find_poster($b)['is_public']);
        self::assertSame(1, (int)find_poster($c)['is_public']);
        self::assertSame(['redirect', '/1', 302], public_target(1, 2));
        self::assertSame(['show', $a], array_slice(public_target(1, null), 0, 2));
        self::assertSame([$a, $c], public_motifs(1));
    }

    #[TestDox('Publish the series again: a motif taken down on its own stays down, until it is put back')]
    public function testMotifStaysDown(): void
    {
        [$a, $b] = self::publishedSeries(3);
        take_down_motif($b);

        publish_poster($a);
        self::assertSame(0, (int)find_poster($b)['is_public']);

        publish_motif_again($b);
        self::assertSame(['show', $b], array_slice(public_target(1, 2), 0, 2));
    }

    #[TestDox('Take the whole series down and publish it again: the same addresses come back')]
    public function testSeriesBackAgain(): void
    {
        [$a, $b] = self::publishedSeries(2);
        take_down_poster($a);
        self::assertSame(['gone'], public_target(1, null));
        self::assertSame(['gone'], public_target(1, 2));

        publish_poster($a);

        self::assertSame(['show', $b], array_slice(public_target(1, 2), 0, 2));
    }

    #[TestDox('Order changed after publishing: a motif keeps its number, and the series starts with the new first motif')]
    public function testOrderChanged(): void
    {
        [, , $c] = self::publishedSeries(3);

        move_motif_forward($c);
        move_motif_forward($c);

        self::assertSame(['show', $c], array_slice(public_target(1, 3), 0, 2));
        self::assertSame(['show', $c], array_slice(public_target(1, null), 0, 2));
    }

    #[TestDox('Motif found later: it gets the next free motif number, and the series keeps its number and place')]
    public function testMotifFoundLater(): void
    {
        [$a] = self::publishedSeries(2);
        db()->exec("UPDATE entries SET published_at = '2026-01-01 10:00:00'");
        $single = self::published();
        $late = self::givenReviewedPoster();
        link_posters($a, $late);

        publish_poster($a);

        self::assertSame([1, 3], self::numbers($late));
        self::assertSame([2, 1], self::numbers($single));
        self::assertSame('2026-01-01 10:00:00', db()->query('SELECT published_at FROM entries WHERE public_no = 1')->fetchColumn());
    }

    #[TestDox('Motif taken out: it becomes an entry with a new number, and its old address leads there')]
    public function testMotifTakenOut(): void
    {
        [, $b] = self::publishedSeries(3);

        remove_from_series($b);

        self::assertSame([2, 1], self::numbers($b));
        self::assertSame(['redirect', '/2', 301], public_target(1, 2));
        self::assertSame(['show', $b], array_slice(public_target(2, null), 0, 2));
    }

    #[TestDox('Unpublished motif taken out: it keeps no number, and its old address is gone')]
    public function testHiddenMotifTakenOut(): void
    {
        [, $b] = self::publishedSeries(3);
        take_down_motif($b);

        remove_from_series($b);

        self::assertSame([0, null], self::numbers($b));
        self::assertSame(['gone'], public_target(1, 2));
        publish_poster($b);
        self::assertSame(['redirect', '/2', 301], public_target(1, 2));
    }

    #[TestDox('Published series joined: the older number stays, the other motifs follow, and old addresses lead to them')]
    public function testSeriesJoined(): void
    {
        [$a1, $a2] = self::publishedSeries(2);
        [$b1, $b2] = self::publishedSeries(2);

        link_posters($b1, $a1);

        self::assertSame([[1, 1], [1, 2], [1, 3], [1, 4]], array_map(self::numbers(...), [$a1, $a2, $b1, $b2]));
        self::assertSame(['redirect', '/1', 301], public_target(2, null));
        self::assertSame(['redirect', '/1/4', 301], public_target(2, 2));
        self::assertSame(['redirect', '/1/3', 301], public_target(2, 1));
    }

    #[TestDox('Published poster joins a series: its address leads to its place in the series')]
    public function testPosterJoinsSeries(): void
    {
        $single = self::published();
        self::publishedSeries(3);

        link_posters($single, public_motifs(2)[0]);

        self::assertSame([2, 4], self::numbers($single));
        self::assertSame(['redirect', '/2/4', 301], public_target(1, null));
    }

    #[TestDox('Published posters become a series: it gets a new number, and both old addresses lead to their motifs')]
    public function testPostersBecomeSeries(): void
    {
        [$a, $b] = [self::published(), self::published()];

        link_posters($a, $b);

        self::assertSame([[3, 1], [3, 2]], array_map(self::numbers(...), [$a, $b]));
        self::assertSame(['redirect', '/3/1', 301], public_target(1, null));
        self::assertSame(['redirect', '/3/2', 301], public_target(2, null));
        self::assertSame(3, (int)db()->query('SELECT public_no FROM entries ORDER BY published_at DESC, public_no DESC LIMIT 1')->fetchColumn());
    }

    #[TestDox('Published poster with an unpublished one: the series has the number of the published poster')]
    public function testPublishedWithUnpublished(): void
    {
        $a = self::published();
        $b = self::givenReviewedPoster();
        link_posters($a, $b);

        publish_poster($b);

        self::assertSame([[1, 1], [1, 2]], array_map(self::numbers(...), [$a, $b]));
    }

    #[TestDox('One motif left: the number stays for this poster, and its motif address leads there')]
    public function testOneMotifLeft(): void
    {
        [$a, $b, $c] = self::publishedSeries(3);

        remove_from_series($a);
        remove_from_series($b);

        self::assertSame([1, 3], self::numbers($c));
        self::assertSame(['show', $c], array_slice(public_target(1, null), 0, 2));
        self::assertSame(['redirect', '/1', 301], public_target(1, 3));
        self::assertSame('/1', poster_path($c));
    }

    #[TestDox('Moved twice: both old addresses lead to the newest one in one step')]
    public function testMovedTwice(): void
    {
        [, $b] = self::publishedSeries(3);
        remove_from_series($b);
        [$d] = self::publishedSeries(2);

        link_posters($d, $b);

        self::assertSame([3, 3], self::numbers($b));
        self::assertSame(['redirect', '/3/3', 301], public_target(1, 2));
        self::assertSame(['redirect', '/3/3', 301], public_target(2, null));
    }

    #[TestDox('Unknown, deleted and single numbers: not found, gone, and one address only')]
    public function testOtherAddresses(): void
    {
        $poster = self::published();
        $gone = self::published();
        delete_poster($gone);

        self::assertSame(['missing'], public_target(3, null));
        self::assertSame(['gone'], public_target(2, null));
        self::assertSame(['redirect', '/1', 301], public_target(1, 1));
        self::assertSame(['missing'], public_target(1, 2));
        take_down_poster($poster);
        self::assertSame(['gone'], public_target(1, null));
    }

    #[TestDox('Deleted motif: its address leads to the series')]
    public function testDeletedMotif(): void
    {
        [, $b] = self::publishedSeries(3);
        delete_poster($b);
        self::assertSame(['redirect', '/1', 301], public_target(1, 2));
    }

    #[TestDox('First motif taken down: the address of the second leads to the number only for now, because the first may come back')]
    public function testFirstMotifTakenDown(): void
    {
        [$a] = self::publishedSeries(2);

        take_down_motif($a);
        self::assertSame(['redirect', '/1', 302], public_target(1, 2));

        publish_motif_again($a);
        self::assertSame('show', public_target(1, 2)[0]);
    }

    #[TestDox('Single poster taken out of a series that was never published together: it keeps its number')]
    public function testSinglePosterLeavesSeries(): void
    {
        $a = self::published();
        $b = self::givenReviewedPoster();
        link_series([$a, $b]);

        remove_from_series($a);

        self::assertSame([1, 1], self::numbers($a));
        self::assertSame('1', setting('last_public_no'));
    }

    #[TestDox('Numbers without an entry: one that was given answers "gone", the next one "missing"')]
    public function testGivenAndNeverGiven(): void
    {
        save_setting('last_public_no', '4');

        self::assertSame(['gone'], public_target(4, null));
        self::assertSame(['missing'], public_target(5, null));
    }

    #[TestDox('Put back only works for a motif that had a number')]
    public function testPutBackNeedsNumber(): void
    {
        $poster = self::givenReviewedPoster();

        publish_motif_again($poster);

        self::assertSame(0, (int)find_poster($poster)['is_public']);
    }

    #[TestDox('Neighbours: the newer number first, then the older one')]
    public function testNeighbours(): void
    {
        self::published();
        self::published();
        self::published();

        self::assertSame([3, 1], public_neighbours(2));
        self::assertSame([null, 2], public_neighbours(3));
    }

    #[TestDox('The stream shows a series with its first motif in series order, not in upload order')]
    public function testStreamShowsFirstMotif(): void
    {
        $a = self::givenReviewedPoster();
        $b = self::givenReviewedPoster();
        link_series([$a, $b]);
        save_series_order((int)find_poster($a)['series_id'], [$b, $a]);
        publish_poster($a);

        $stream = public_stream();
        self::assertCount(1, $stream);
        self::assertSame($b, (int)$stream[0]['id']);
        self::assertSame(2, (int)$stream[0]['motifs']);
    }
}
