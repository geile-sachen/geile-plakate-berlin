<?php
// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace GeilePlakate\Tests\Database;

use GeilePlakate\Tests\Support\DatabaseTestCase;
use PHPUnit\Framework\Attributes\TestDox;

/** Spec: poster-collection, and which poster is next (admin-interface) */
final class PosterCollectionTest extends DatabaseTestCase
{
    private static function givenDone(array $columns = []): int
    {
        return self::givenPoster($columns + ['status' => 'tagged']);
    }

    /** @return list<int> */
    private static function found(string $search, string $state = ''): array
    {
        $ids = array_map(intval(...), array_column(list_posters('tagged', search: $search, state: $state), 'id'));
        sort($ids);
        self::assertSame(count($ids), count_posters('tagged', search: $search, state: $state));
        return $ids;
    }

    #[TestDox('The three states: done, online and offline')]
    public function testStates(): void
    {
        $done = self::givenDone();
        $online = self::givenDone(['is_public' => 1, 'public_no' => 1]);
        $offline = self::givenDone(['is_public' => 0, 'public_no' => 2]);

        self::assertSame([$done], self::found('', 'done'));
        self::assertSame([$online], self::found('', 'online'));
        self::assertSame([$offline], self::found('', 'offline'));
        self::assertCount(3, self::found('', 'nonsense'));
    }

    #[TestDox('Series with a later motif: online as a whole, and in no other state')]
    public function testSeriesState(): void
    {
        [$a, $b] = [self::givenDone(['is_public' => 1, 'public_no' => 1]), self::givenDone()];
        link_posters($a, $b);

        self::assertCount(1, self::found('', 'online'));
        self::assertSame([], self::found('', 'done'));
        self::assertSame([], self::found('', 'offline'));
    }

    #[TestDox('Newest photo first: the Collection goes by the day of the photo, not of the upload or the tagging')]
    public function testNewestPhotoFirst(): void
    {
        $old = self::givenDone(['spotted_on' => '2024-05-01', 'created_at' => '2026-12-03 10:00:00', 'reviewed_at' => '2026-12-09 10:00:00']);
        $new = self::givenDone(['spotted_on' => '2026-11-20', 'created_at' => '2026-12-01 10:00:00', 'reviewed_at' => '2026-12-04 10:00:00']);
        $undated = self::givenDone(['spotted_on' => null, 'created_at' => '2025-06-01 10:00:00']);
        [$a, $b] = [self::givenDone(['spotted_on' => '2023-01-01']), self::givenDone(['spotted_on' => '2026-11-25'])];
        link_posters($a, $b);

        $ids = array_map(intval(...), array_column(list_posters('tagged'), 'id'));

        self::assertContains($ids[0], [$a, $b]);
        self::assertSame([$new, $undated, $old], array_slice($ids, 1));
    }

    #[TestDox('Find by designer, venue, text or Kiez')]
    public function testSearchFields(): void
    {
        $place = db()->query('SELECT id, name, ortsteil FROM places ORDER BY id LIMIT 1')->fetch();
        $credited = self::givenDone();
        save_poster_designers($credited, ['Zora Beispiel']);
        $venue = self::givenDone(['venue' => 'Kino Zukunft']);
        $text = self::givenDone(['poster_text' => "Einlass\nHinterhof"]);
        $kiez = self::givenDone(['place_id' => $place['id']]);

        self::assertSame([$credited], self::found('zora'));
        self::assertSame([$venue], self::found('zukunft'));
        self::assertSame([$text], self::found('Hinterhof'));
        self::assertSame([$kiez], self::found($place['name']));
        self::assertSame([$kiez], self::found($place['ortsteil']));
    }

    #[TestDox('Find by number: the public number counts, small print does not')]
    public function testSearchNumber(): void
    {
        $twelve = self::givenDone(['public_no' => 12, 'is_public' => 1]);
        self::givenDone(['public_no' => 112, 'is_public' => 1]);
        self::givenDone(['poster_text' => 'Am 12. Mai, Haus 12']);
        $title = self::givenDone(['title' => 'Nacht 12']);

        self::assertSame([$twelve, $title], self::found('Nr. 12'));
        self::assertSame([$twelve, $title], self::found('12'));
        self::assertSame([$twelve, $title], self::found('No.12'));
    }

    #[TestDox('Several words: all of them have to be found')]
    public function testSeveralWords(): void
    {
        $both = self::givenDone(['title' => 'Lange Nacht', 'venue' => 'Kino']);
        self::givenDone(['title' => 'Nacht']);
        self::givenDone(['venue' => 'Kino']);

        self::assertSame([$both], self::found(' nacht   kino '));
    }

    #[TestDox('Special characters: they are searched for like any other')]
    public function testSpecialCharacters(): void
    {
        $percent = self::givenDone(['title' => '100% Techno']);
        $quote = self::givenDone(['title' => "Rock'n'Roll_1"]);
        self::givenDone(['title' => 'Nacht']);

        self::assertSame([$percent], self::found('%'));
        self::assertSame([$quote], self::found('_'));
        self::assertSame([$quote], self::found("rock'n"));
        self::assertSame([], self::found('\\'));
    }

    #[TestDox('Search and series: a match in a later motif finds the series once')]
    public function testSearchSeries(): void
    {
        [$a, $b] = [self::givenDone(['title' => 'Eins']), self::givenDone(['title' => 'Zwei'])];
        link_posters($a, $b);

        self::assertCount(1, self::found('Zwei'));
    }

    #[TestDox('Suggestions still on their way: posters that are ready come first')]
    public function testNextToReview(): void
    {
        $ready = self::givenPoster(['created_at' => '2026-12-01 10:00:00']);
        $waiting = self::givenPoster(['created_at' => '2026-12-02 10:00:00', 'ai_status' => 'waiting']);

        self::assertSame($ready, next_inbox_poster());
        self::assertSame($waiting, next_inbox_poster($ready));
    }
}
