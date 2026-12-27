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

    #[TestDox('Tag groups after the research: eleven, in this order')]
    public function testFamilies(): void
    {
        self::assertSame(
            ['occasion', 'typography', 'typesetting', 'layout', 'colour_scheme', 'colours', 'imagery', 'mounting', 'site', 'condition'],
            array_column(vocabulary(), 'family_key')
        );
    }

    #[TestDox('Anlass: one or two, the main one first')]
    public function testOneOrTwoOccasions(): void
    {
        $occasion = array_column(vocabulary(), null, 'family_key')['occasion'];
        self::assertSame([1, 2], [(int)$occasion['min_tags'], (int)$occasion['max_tags']]);
        self::assertStringContainsString('"occasion": []', ai_prompt(), 'a list, no longer a single id');
    }

    #[TestDox('Tags merged in the seed file: posters carry the new tag, confirmed as before')]
    public function testMergedTags(): void
    {
        $now = gmdate('Y-m-d H:i:s');
        $club = self::insert('tags', ['tag_key' => 'occasion.club', 'family_key' => 'occasion', 'name_de' => 'Clubnacht',
            'name_en' => 'Club night', 'definition' => '', 'sort' => 0, 'created_at' => $now, 'updated_at' => $now]);
        self::insert('families', ['family_key' => 'colour_quality', 'name_de' => 'Farbcharakter', 'name_en' => 'Colour quality',
            'rule_text' => '0 to 2', 'min_tags' => 0, 'max_tags' => 2, 'note' => '', 'sort' => 99, 'is_public' => 0]);
        $metallic = self::insert('tags', ['tag_key' => 'colour.metallic', 'family_key' => 'colour_quality', 'name_de' => 'Metallic',
            'name_en' => 'Metallic', 'definition' => '', 'sort' => 0, 'created_at' => $now, 'updated_at' => $now]);
        $poster = self::givenPoster(['status' => 'tagged']);
        self::givenTag($poster, 'occasion.club', confirmed: true);
        self::givenTag($poster, 'colour.metallic', confirmed: false);
        save_setting('seed_vocabulary', 'older file');

        seed_vocabulary();

        self::assertSame([
            self::tagId('occasion.music') => ['source' => 'owner', 'confirmed' => true],
            self::tagId('colour.effect') => ['source' => 'ai', 'confirmed' => false],
        ], poster_tag_state($poster));
        self::assertSame(self::tagId('occasion.music'), (int)find_tag($club)['merged_into']);
        self::assertSame(self::tagId('colour.effect'), (int)find_tag($metallic)['merged_into']);
    }

    #[TestDox('A tag moved to another group in the seed file: it follows the file')]
    public function testMovedTag(): void
    {
        db()->prepare("UPDATE tags SET family_key = 'typography' WHERE tag_key = 'type.caps'")->execute();
        save_setting('seed_vocabulary', 'older file');

        seed_vocabulary();

        self::assertSame('typesetting', find_tag(self::tagId('type.caps'))['family_key']);
    }

    #[TestDox('Clip mounting: only Klapprahmen; Kabelbinder from the earlier list is retired')]
    public function testOnlySnapFrames(): void
    {
        $ties = self::insert('tags', ['tag_key' => 'mount.cable_tie', 'family_key' => 'mounting', 'name_de' => 'Kabelbinder',
            'name_en' => 'Cable ties', 'definition' => '', 'sort' => 0,
            'created_at' => gmdate('Y-m-d H:i:s'), 'updated_at' => gmdate('Y-m-d H:i:s')]);
        save_setting('seed_vocabulary', 'older file');

        seed_vocabulary();

        self::assertNotNull(find_tag($ties)['retired_at']);
        self::assertSame(['Kleister', 'Klebeband', 'Klapprahmen'], array_column(array_column(vocabulary(), 'tags', 'family_key')['mounting'], 'name_de'));
    }

    #[TestDox('No "Typo" for type: German tag and group names say "Schrift"')]
    public function testNoTypo(): void
    {
        foreach (vocabulary() as $f) {
            self::assertStringNotContainsString('Typo', $f['name_de']);
            foreach ($f['tags'] as $t) {
                self::assertStringNotContainsString('Typo', $t['name_de'], $t['tag_key']);
            }
        }
    }
}
