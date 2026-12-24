<?php
// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace GeilePlakate\Tests\Database;

use GeilePlakate\Tests\Support\DatabaseTestCase;
use PHPUnit\Framework\Attributes\TestDox;

/** Spec: poster-location */
final class PosterLocationTest extends DatabaseTestCase
{
    private const REUTERPLATZ = ['gps_lat' => 52.4895, 'gps_lng' => 13.4280];

    #[TestDox('Photo taken in Neukölln: the place is worked out')]
    public function testPhotoTakenInNeukoelln(): void
    {
        $poster = self::givenPoster(self::REUTERPLATZ);

        update_missing_places();

        self::assertSame('Reuterplatz, Neukölln', place_label(find_poster($poster)));
    }

    #[TestDox('No place: a cleared Kiez stays empty')]
    public function testClearedKiezStaysEmpty(): void
    {
        $poster = self::givenPoster(self::REUTERPLATZ);
        update_poster_place($poster);

        set_poster_place($poster, null);
        update_missing_places();
        update_poster_place($poster);

        self::assertNull(find_poster($poster)['place_id']);
    }

    #[TestDox('Wrong position: the chosen Kiez wins and the position is cleared')]
    public function testWrongPosition(): void
    {
        $poster = self::givenPoster(self::REUTERPLATZ);

        set_poster_place($poster, find_place_choice('boxhagener platz'));

        self::assertStringStartsWith('Boxhagener Platz', place_label(find_poster($poster)));
        self::assertNull(find_poster($poster)['gps_lat']);
    }

    #[TestDox('Kiez picker: every choice leads back to its Kiez, unknown text to none')]
    public function testKiezPicker(): void
    {
        $places = db()->query('SELECT id, name, ortsteil FROM places')->fetchAll();
        self::assertCount(count($places), array_unique(array_map(place_choice(...), $places)));
        foreach (array_slice($places, 0, 20) as $place) {
            self::assertSame((int)$place['id'], find_place_choice(place_choice($place)));
        }
        self::assertNull(find_place_choice('Atlantis'));
        self::assertNull(find_place_choice(''));
    }
}
