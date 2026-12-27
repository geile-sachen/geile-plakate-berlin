<?php
// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace GeilePlakate\Tests\Database;

use GeilePlakate\Tests\Support\DatabaseTestCase;
use PHPUnit\Framework\Attributes\TestDox;

/** Spec: tag-vocabulary */
final class TagVocabularyTest extends DatabaseTestCase
{
    #[TestDox('Site tags: seven places, a plain wall and indoors included')]
    public function testSiteTags(): void
    {
        $site = array_values(array_filter(vocabulary(), static fn($f) => $f['family_key'] === 'site'))[0];

        self::assertSame(
            ['site.wall', 'site.ad_column', 'site.utility_box', 'site.post', 'site.fence', 'site.window', 'site.indoors'],
            array_column($site['tags'], 'tag_key')
        );
        self::assertSame([0, 1], [(int)$site['min_tags'], (int)$site['max_tags']]);
    }

    #[TestDox('A tag split in the seed file: the old tag is retired and stays on its posters')]
    public function testSplitTag(): void
    {
        $old = self::insert('tags', ['tag_key' => 'site.column', 'family_key' => 'site', 'name_de' => 'Säule & Kasten',
            'name_en' => 'Column & utility box', 'definition' => '', 'sort' => 0,
            'created_at' => gmdate('Y-m-d H:i:s'), 'updated_at' => gmdate('Y-m-d H:i:s')]);
        $poster = self::givenPoster(['status' => 'tagged']);
        self::givenTag($poster, 'site.column', confirmed: true);
        save_setting('seed_vocabulary', 'older file');

        seed_vocabulary();

        self::assertNotNull(find_tag($old)['retired_at']);
        self::assertTrue(poster_tag_state($poster)[$old]['confirmed']);
        self::assertSame([$poster], array_map(intval(...), array_column(list_posters('tagged', [$old]), 'id')));
        self::assertSame(['site' => ['Säule & Kasten']], array_map(
            static fn($tags) => array_column($tags, 'name_de'), retired_tags_on_poster($poster)));
    }
}
