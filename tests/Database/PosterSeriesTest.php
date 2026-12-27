<?php
// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace GeilePlakate\Tests\Database;

use GeilePlakate\Tests\Support\DatabaseTestCase;
use PHPUnit\Framework\Attributes\TestDox;

/** Spec: poster-series */
final class PosterSeriesTest extends DatabaseTestCase
{
    #[TestDox('Link two posters: both form a series and keep their own facts')]
    public function testLinkTwoPosters(): void
    {
        [$a, $b] = [self::givenPoster(['title' => 'A']), self::givenPoster(['title' => 'B'])];
        self::givenTag($a, 'type.grotesk', confirmed: true);

        link_posters($a, $b);
        link_posters($a, $b);

        self::assertSame([$a, $b], self::motifs($a));
        self::assertSame([$a, $b], self::motifs($b));
        self::assertSame(['A', 'B'], [find_poster($a)['title'], find_poster($b)['title']]);
        self::assertSame([1, 0], [count(poster_tag_state($a)), count(poster_tag_state($b))]);
    }

    #[TestDox('Link a poster to itself: nothing happens')]
    public function testLinkToItself(): void
    {
        $a = self::givenPoster();

        link_posters($a, $a);

        self::assertSame([], self::motifs($a));
        self::assertSame(0, self::countRows('series'));
    }

    #[TestDox('Third motif: joins at the end, from either side')]
    public function testThirdMotif(): void
    {
        [$a, $b, $c, $d] = [self::givenPoster(), self::givenPoster(), self::givenPoster(), self::givenPoster()];
        link_posters($a, $b);

        link_posters($b, $c);
        link_posters($d, $a);

        self::assertSame([$a, $b, $c, $d], self::motifs($a));
    }

    #[TestDox('Link two series: they become one')]
    public function testLinkTwoSeries(): void
    {
        [$a, $b, $c, $d] = [self::givenPoster(), self::givenPoster(), self::givenPoster(), self::givenPoster()];
        link_posters($a, $b);
        link_posters($c, $d);

        link_posters($a, $d);

        self::assertSame([$a, $b, $c, $d], self::motifs($c));
        self::assertSame(1, self::countRows('series'));
    }

    #[TestDox('Change the order: the series starts with the motif moved to the front')]
    public function testChangeTheOrder(): void
    {
        [$a, $b, $c] = self::givenSeriesOfThree();

        move_motif_forward($c);
        self::assertSame([$a, $c, $b], self::motifs($a));
        move_motif_forward($c);
        self::assertSame([$c, $a, $b], self::motifs($a));
        move_motif_forward($c);
        self::assertSame([$c, $a, $b], self::motifs($a));
    }

    #[TestDox('Remove a motif: it stands alone, the other two stay linked')]
    public function testRemoveAMotif(): void
    {
        [$a, $b, $c] = self::givenSeriesOfThree();

        remove_from_series($a);

        self::assertSame([], self::motifs($a));
        self::assertSame([$b, $c], self::motifs($b));
    }

    #[TestDox('Last motif left: the series ends')]
    public function testLastMotifLeft(): void
    {
        [$a, $b, $c] = self::givenSeriesOfThree();

        remove_from_series($a);
        remove_from_series($b);

        self::assertNull(find_poster($c)['series_id']);
        self::assertSame(0, self::countRows('series'));
    }

    #[TestDox('Poster deleted: the other motifs and their order stay')]
    public function testPosterDeleted(): void
    {
        [$a, $b, $c] = self::givenSeriesOfThree();

        delete_poster($b);
        self::assertSame([$a, $c], self::motifs($a));

        delete_poster($a);
        self::assertNull(find_poster($c)['series_id']);
        self::assertSame(0, self::countRows('series'));
    }

    #[TestDox('Shared facts: a motif without them takes over occasion, designers, venue and organiser')]
    public function testSharedFacts(): void
    {
        $a = self::givenPoster(['title' => 'A', 'venue' => 'Kino', 'organiser' => 'Verein', 'dates' => '1. Mai', 'poster_text' => 'x']);
        self::givenTag($a, 'occasion.club', confirmed: true);
        self::givenTag($a, 'type.grotesk', confirmed: true);
        save_poster_designers($a, ['Zora Beispiel', 'Studio Muster']);
        $b = self::givenPoster();
        self::givenTag($b, 'occasion.festival', confirmed: false);

        self::assertSame(['occasion', 'designers', 'venue', 'organiser'], link_posters($a, $b));

        self::assertSame([self::tagId('occasion.club') => ['source' => 'owner', 'confirmed' => true]], poster_tag_state($b));
        self::assertSame(['Zora Beispiel', 'Studio Muster'], array_column(poster_designers($b), 'name'));
        $poster = find_poster($b);
        self::assertSame(['Kino', 'Verein'], [$poster['venue'], $poster['organiser']]);
        self::assertSame([null, null, null], [$poster['title'], $poster['dates'], $poster['poster_text']]);
    }

    #[TestDox('Shared facts: they also go from the added motif to the series')]
    public function testSharedFactsFromTheAddedMotif(): void
    {
        [$a, $b] = [self::givenPoster(), self::givenPoster(['venue' => 'Kino'])];

        self::assertSame(['venue'], link_posters($a, $b));

        self::assertSame('Kino', find_poster($a)['venue']);
    }

    #[TestDox('Shared facts: what a motif has already stays, also what the AI read')]
    public function testOwnFactsStay(): void
    {
        $a = self::givenPoster(['venue' => 'Kino', 'organiser' => 'Verein']);
        self::givenTag($a, 'occasion.club', confirmed: true);
        save_poster_designers($a, ['Zora Beispiel']);
        $b = self::givenPoster(['venue' => 'Theater']);
        self::givenAiAnswer($b, ['organiser' => 'Bühne e.V.']);
        self::givenTag($b, 'occasion.festival', confirmed: true);
        save_poster_designers($b, ['Studio Muster']);

        self::assertSame([], link_posters($a, $b));

        self::assertSame([self::tagId('occasion.festival')], array_keys(poster_tag_state($b)));
        self::assertSame(['Studio Muster'], array_column(poster_designers($b), 'name'));
        self::assertSame(['Theater', null], [find_poster($b)['venue'], find_poster($b)['organiser']]);
        self::assertSame('Kino', find_poster($a)['venue']);
    }

    #[TestDox('Shared facts: unconfirmed suggestions are not passed on')]
    public function testSuggestionsAreNotPassedOn(): void
    {
        [$a, $b] = [self::givenPoster(), self::givenPoster()];
        self::givenTag($a, 'occasion.club', confirmed: false);
        self::givenAiAnswer($a, ['venue' => 'Kino']);

        self::assertSame([], link_posters($a, $b));

        self::assertSame([], poster_tag_state($b));
        self::assertNull(find_poster($b)['venue']);
    }

    #[TestDox('Field emptied on purpose: adding another motif fills it only from that motif')]
    public function testEmptiedFieldStaysEmpty(): void
    {
        $a = self::givenPoster(['venue' => 'Kino']);
        $b = self::givenPoster();
        link_posters($a, $b);
        db()->prepare("UPDATE posters SET venue = '' WHERE id = ?")->execute([$b]);

        link_posters($a, self::givenPoster());

        self::assertSame('', find_poster($b)['venue']);
    }

    /** @return array{int, int, int} */
    private static function givenSeriesOfThree(): array
    {
        [$a, $b, $c] = [self::givenPoster(), self::givenPoster(), self::givenPoster()];
        link_posters($a, $b);
        link_posters($a, $c);
        return [$a, $b, $c];
    }

    /** @return list<int> */
    private static function motifs(int $poster): array
    {
        return array_map(intval(...), array_column(series_motifs(find_poster($poster)), 'id'));
    }
}
