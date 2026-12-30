<?php
// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace GeilePlakate\Tests\Database;

use GeilePlakate\Tests\Support\DatabaseTestCase;
use PHPUnit\Framework\Attributes\TestDox;

/** Spec: designer-credits, organisers (replace the tag group Absender) */
final class ClientCreditsTest extends DatabaseTestCase
{
    #[TestDox('Organisers are records: the same name on two posters is one organiser, shown to visitors')]
    public function testOrganisersAreRecords(): void
    {
        [$a, $b] = [self::givenPoster(), self::givenPoster()];

        save_poster_clients($a, ['HAU', ' Verein  Süd ']);
        save_poster_clients($b, ['hau']);

        self::assertSame(['HAU', 'Verein Süd'], array_column(poster_clients($a), 'name'));
        self::assertSame(['HAU'], array_column(poster_clients($b), 'name'));
        self::assertSame(2, self::countRows('organisers'));
        self::assertSame([['name' => 'HAU', 'url' => '', 'links' => []]], poster_public_facts(find_poster($b), 'de')['clients']);
        self::assertSame(0, self::countRows('designers'), 'designers are kept apart');
    }

    #[TestDox('What the AI read is the starting point until the first review')]
    public function testAiReadingIsTheStart(): void
    {
        $inbox = self::givenPoster();
        self::givenAiAnswer($inbox, ['organiser' => 'SO36']);
        $reviewed = self::givenPoster(['status' => 'tagged', 'reviewed_at' => gmdate('Y-m-d H:i:s')]);
        self::givenAiAnswer($reviewed, ['organiser' => 'SO36']);

        self::assertSame(['SO36'], client_names($inbox));
        self::assertSame([], client_names($reviewed), 'removed by the owner');
        save_poster_clients($inbox, ['Club SO36']);
        self::assertSame(['Club SO36'], client_names($inbox));
    }

    #[TestDox('Organisers typed in earlier become records, once')]
    public function testEarlierTextsBecomeRecords(): void
    {
        $a = self::givenPoster(['organiser' => 'SO36']);
        $b = self::givenPoster(['organiser' => ' so36 ']);
        $none = self::givenPoster(['organiser' => '']);

        foreach ([1, 2] as $run) {
            db()->exec("DELETE FROM migrations WHERE version = '007'");
            migrate();
        }

        self::assertSame(['SO36'], array_column(poster_clients($a), 'name'));
        self::assertSame(['SO36'], array_column(poster_clients($b), 'name'));
        self::assertSame([], poster_clients($none));
        self::assertSame(1, self::countRows('organisers'));
    }

    #[TestDox('Search finds a poster by its organiser')]
    public function testSearch(): void
    {
        $poster = self::givenPoster(['status' => 'tagged', 'reviewed_at' => gmdate('Y-m-d H:i:s')]);
        self::givenPoster(['status' => 'tagged', 'reviewed_at' => gmdate('Y-m-d H:i:s')]);
        save_poster_clients($poster, ['Plattenladen Nord']);

        self::assertSame([$poster], array_map(intval(...), array_column(list_posters('tagged', [], 1, 'plattenladen'), 'id')));
    }

    #[TestDox('Merge two spellings: every poster gets the remaining record once, links are combined')]
    public function testMergeTwoSpellings(): void
    {
        [$a, $b, $c] = [self::givenPoster(), self::givenPoster(), self::givenPoster()];
        save_poster_clients($a, ['SO 36', 'HAU']);
        save_poster_clients($b, ['SO36']);
        save_poster_clients($c, ['SO36', 'SO 36']);
        $from = (int)find_client_by_name('SO 36')['id'];
        $into = (int)find_client_by_name('SO36')['id'];
        update_credit('clients', $from, 'SO 36', ['https://so36.de', 'instagram.com/so36']);
        update_credit('clients', $into, 'SO36', ['instagram.com/so36']);

        self::assertNull(merge_credit('clients', $from, $into));

        self::assertSame(['SO36', 'HAU'], array_column(poster_clients($a), 'name'), 'same place in the order');
        self::assertSame(['SO36'], array_column(poster_clients($b), 'name'));
        self::assertSame(['SO36'], array_column(poster_clients($c), 'name'), 'credited once');
        self::assertNull(find_credit('clients', $from));
        self::assertSame(['https://instagram.com/so36', 'https://so36.de'], credit_links(find_credit('clients', $into)));
    }

    #[TestDox('Merge with itself or with an unknown record: refused, nothing changes')]
    public function testMergeRefused(): void
    {
        $poster = self::givenPoster();
        save_poster_clients($poster, ['SO36']);
        $id = (int)find_client_by_name('SO36')['id'];

        self::assertNotNull(merge_credit('clients', $id, $id));
        self::assertNotNull(merge_credit('clients', $id, $id + 1000));
        self::assertSame(['SO36'], array_column(poster_clients($poster), 'name'));
    }
}
