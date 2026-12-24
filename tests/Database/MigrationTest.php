<?php
// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace GeilePlakate\Tests\Database;

use GeilePlakate\Tests\Support\DatabaseTestCase;
use PDO;

final class MigrationTest extends DatabaseTestCase
{
    public function testSecondRunChangesNothing(): void
    {
        self::assertSame(count(migration_files()), self::countRows('migrations'));
        self::assertSame([], migrate());
    }

    /** What happens after a migration stopped halfway: it runs again on a database it already changed. */
    public function testEveryMigrationCanRunAgainOnAFilledDatabase(): void
    {
        $poster = self::givenPoster(['title' => 'Nacht']);
        self::givenTag($poster, 'occasion.club', confirmed: true);
        self::givenAiAnswer($poster, ['title' => 'Macht']);
        publish_poster(self::givenReviewedPoster());
        db()->exec('DELETE FROM migrations');

        self::assertSame(array_map(strval(...), array_keys(migration_files())), migrate());

        self::assertSame('Nacht', find_poster($poster)['title']);
        self::assertCount(1, poster_tag_state($poster));
        self::assertNotNull(ai_latest($poster));
        self::assertSame(2, publish_poster(self::givenReviewedPoster()), 'the number counter goes on');
    }

    public function testVisibleTagGroupsAtTheStart(): void
    {
        $public = static fn(): array => db()->query('SELECT family_key FROM families WHERE is_public = 1 ORDER BY family_key')
            ->fetchAll(PDO::FETCH_COLUMN);
        $expected = ['imagery', 'occasion', 'style', 'typography'];
        self::assertSame($expected, $public(), 'fresh install');

        // A database from before migration 003, with the vocabulary already loaded.
        db()->exec('ALTER TABLE families DROP COLUMN is_public');
        db()->exec("DELETE FROM migrations WHERE version = '003'");
        migrate();
        self::assertSame($expected, $public(), 'existing database');
    }

    public function testPostersReviewedEarlierGetTheirTextsFixed(): void
    {
        $reviewed = self::givenPoster(['status' => 'tagged', 'reviewed_at' => '2026-12-22 10:00:00', 'venue' => 'SO36']);
        self::givenAiAnswer($reviewed, ['title' => 'Älter', 'venue' => 'S036']);
        self::givenAiAnswer($reviewed, ['title' => "Straße \"Süd\"\nzwei", 'venue' => 'S036']);
        $noAi = self::givenPoster(['status' => 'tagged', 'reviewed_at' => '2026-12-22 10:00:00']);
        $inbox = self::givenPoster();
        db()->exec("DELETE FROM migrations WHERE version = '002'");

        migrate();

        self::assertSame("Straße \"Süd\"\nzwei", find_poster($reviewed)['title']);
        self::assertSame('SO36', find_poster($reviewed)['venue']);
        self::assertSame('', find_poster($noAi)['title']);
        self::assertNull(find_poster($inbox)['title'], 'still follows the AI');
    }

    public function testRestoredDatabaseIsBroughtUpToDate(): void
    {
        update_app();
        db()->exec("DELETE FROM migrations WHERE version = '002'");
        db()->exec("DELETE FROM settings WHERE name = 'seed_vocabulary'");
        db()->exec("UPDATE families SET name_de = 'alt'");

        update_app(true);

        self::assertSame([], migrate());
        self::assertNotContains('alt', array_column(vocabulary(), 'name_de'));
    }
}
