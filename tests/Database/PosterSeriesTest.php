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

    #[TestDox('Shared facts: a motif without them takes over occasion, designers, venue and organisers')]
    public function testSharedFacts(): void
    {
        $a = self::givenPoster(['title' => 'A', 'venue' => 'Kino', 'organiser' => 'Verein', 'dates' => '1. Mai', 'poster_text' => 'x']);
        self::givenTag($a, 'occasion.music', confirmed: true);
        self::givenTag($a, 'type.grotesk', confirmed: true);
        save_poster_designers($a, ['Zora Beispiel', 'Studio Muster']);
        save_poster_organisers($a, ['Verein']);
        $b = self::givenPoster();
        self::givenTag($b, 'occasion.film', confirmed: false);

        self::assertSame(['occasion', 'designers', 'venue', 'organisers'], link_posters($a, $b));

        self::assertSame([self::tagId('occasion.music') => ['source' => 'owner', 'confirmed' => true]], poster_tag_state($b));
        self::assertSame(['Zora Beispiel', 'Studio Muster'], array_column(poster_designers($b), 'name'));
        $poster = find_poster($b);
        self::assertSame('Kino', $poster['venue']);
        self::assertSame(['Verein'], array_column(poster_organisers($b), 'name'));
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
        $a = self::givenPoster(['venue' => 'Kino']);
        save_poster_organisers($a, ['Verein']);
        self::givenTag($a, 'occasion.music', confirmed: true);
        save_poster_designers($a, ['Zora Beispiel']);
        $b = self::givenPoster(['venue' => 'Theater']);
        self::givenAiAnswer($b, ['organiser' => 'Bühne e.V.']);
        self::givenTag($b, 'occasion.film', confirmed: true);
        save_poster_designers($b, ['Studio Muster']);

        self::assertSame([], link_posters($a, $b));

        self::assertSame([self::tagId('occasion.film')], array_keys(poster_tag_state($b)));
        self::assertSame(['Studio Muster'], array_column(poster_designers($b), 'name'));
        self::assertSame('Theater', find_poster($b)['venue']);
        self::assertSame([], poster_organisers($b));
        self::assertSame(['Bühne e.V.'], organiser_names($b));
        self::assertSame('Kino', find_poster($a)['venue']);
    }

    #[TestDox('Shared facts: an organiser the AI read is not passed on until the owner saved it')]
    public function testOrganiserReadByTheAi(): void
    {
        [$a, $b] = [self::givenPoster(), self::givenPoster()];
        self::givenAiAnswer($a, ['organiser' => 'SO36']);

        self::assertSame([], link_posters($a, $b));

        self::assertSame([], organiser_names($b));
        self::assertSame(['SO36'], organiser_names($a));
    }

    #[TestDox('Shared facts: unconfirmed suggestions are not passed on')]
    public function testSuggestionsAreNotPassedOn(): void
    {
        [$a, $b] = [self::givenPoster(), self::givenPoster()];
        self::givenTag($a, 'occasion.music', confirmed: false);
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

    #[TestDox('Select several posters: one series in the order of upload')]
    public function testLinkSeveral(): void
    {
        $b = self::givenPoster(['created_at' => '2026-12-02 10:00:00', 'venue' => 'Kino']);
        $a = self::givenPoster(['created_at' => '2026-12-01 10:00:00']);
        $c = self::givenPoster(['created_at' => '2026-12-02 10:00:00']);

        $taken = link_series([$c, $b, $a, $a, 999999]);

        self::assertSame([$a, $b, $c], self::motifs($a));
        self::assertSame(['venue'], $taken);
        self::assertSame(['Kino', 'Kino'], [find_poster($a)['venue'], find_poster($c)['venue']]);
    }

    #[TestDox('Series in the Tagged list: one entry at its first finished motif, with its progress')]
    public function testOneEntryInTagged(): void
    {
        [$a, $b, $c] = self::givenSeriesOfThree();
        $single = self::givenPoster(['status' => 'tagged', 'created_at' => '2026-12-01 10:00:00']);
        self::assertSame([$single], self::tagged());

        self::finish($b);
        self::finish($c);

        self::assertSame([$b, $single], self::tagged());
        self::assertSame(2, count_posters('tagged'));
        $entry = list_posters('tagged')[0];
        self::assertSame([3, 2, 0], [(int)$entry['series_size'], (int)$entry['series_ready'], (int)$entry['series_public']]);
        self::assertSame([$a], array_map(intval(...), array_column(list_posters('inbox'), 'id')));
        self::assertSame([1, 3], [(int)list_posters('inbox')[0]['series_place'], (int)list_posters('inbox')[0]['series_size']]);
    }

    #[TestDox('Series and tag filter: listed once if any motif matches')]
    public function testFilter(): void
    {
        [$a, $b, $c] = self::givenSeriesOfThree();
        array_map(self::finish(...), [$a, $b, $c]);
        self::givenTag($b, 'type.grotesk', confirmed: true);
        self::givenTag($c, 'type.grotesk', confirmed: true);
        self::givenTag($a, 'occasion.music', confirmed: true);

        self::assertSame([$b], self::tagged([self::tagId('type.grotesk')]));
        self::assertSame(1, count_posters('tagged', [self::tagId('type.grotesk')]));
        self::assertSame([], self::tagged([self::tagId('type.grotesk'), self::tagId('occasion.music')]));
    }

    #[TestDox('Tag a series in one go: the next poster is the next unfinished motif')]
    public function testNextMotifFirst(): void
    {
        [$a, $b, $c] = self::givenSeriesOfThree();
        $other = self::givenPoster();

        self::finish($a);
        self::assertSame($b, next_inbox_poster($a));
        self::finish($b);
        self::assertSame($c, next_inbox_poster($b));
        self::finish($c);
        self::assertSame($other, next_inbox_poster($c));
    }

    private static function finish(int $poster): void
    {
        db()->prepare("UPDATE posters SET status = 'tagged' WHERE id = ?")->execute([$poster]);
    }

    /** @return list<int> */
    private static function tagged(array $tagIds = []): array
    {
        return array_map(intval(...), array_column(list_posters('tagged', $tagIds), 'id'));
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
