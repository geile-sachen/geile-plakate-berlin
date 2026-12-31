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

    #[TestDox('Tag groups: these ten, in this order')]
    public function testFamilies(): void
    {
        self::assertSame(
            ['occasion', 'typography', 'typesetting', 'layout', 'color_scheme', 'colors', 'imagery', 'mounting', 'site', 'condition'],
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

    #[TestDox('Schriftart: a poster without any text gets "Ohne Schrift", so the rule of one or two still holds')]
    public function testNoText(): void
    {
        $typography = array_column(vocabulary(), null, 'family_key')['typography'];
        self::assertSame([1, 2], [(int)$typography['min_tags'], (int)$typography['max_tags']]);
        self::assertContains('Ohne Schrift', array_column($typography['tags'], 'name_de'));
        self::assertStringContainsString('type.none', ai_prompt());
    }

    #[TestDox('Tags merged in the seed file: posters carry the new tag, confirmed as before')]
    public function testMergedTags(): void
    {
        $now = gmdate('Y-m-d H:i:s');
        $club = self::insert('tags', ['tag_key' => 'occasion.club', 'family_key' => 'occasion', 'name_de' => 'Clubnacht',
            'name_en' => 'Club night', 'definition' => '', 'sort' => 0, 'created_at' => $now, 'updated_at' => $now]);
        self::insert('families', ['family_key' => 'color_quality', 'name_de' => 'Farbcharakter', 'name_en' => 'Color quality',
            'rule_text' => '0 to 2', 'min_tags' => 0, 'max_tags' => 2, 'note' => '', 'sort' => 99, 'is_public' => 0]);
        $metallic = self::insert('tags', ['tag_key' => 'color.metallic', 'family_key' => 'color_quality', 'name_de' => 'Metallic',
            'name_en' => 'Metallic', 'definition' => '', 'sort' => 0, 'created_at' => $now, 'updated_at' => $now]);
        $poster = self::givenPoster(['status' => 'tagged']);
        self::givenTag($poster, 'occasion.club', confirmed: true);
        self::givenTag($poster, 'color.metallic', confirmed: false);
        save_setting('seed_vocabulary', 'older file');

        seed_vocabulary();

        self::assertSame([
            self::tagId('occasion.music') => ['source' => 'owner', 'confirmed' => true],
            self::tagId('color.effect') => ['source' => 'ai', 'confirmed' => false],
        ], poster_tag_state($poster));
        self::assertSame(self::tagId('occasion.music'), (int)find_tag($club)['merged_into']);
        self::assertSame(self::tagId('color.effect'), (int)find_tag($metallic)['merged_into']);
    }

    #[TestDox('A tag moved to another group in the seed file: it follows the file')]
    public function testMovedTag(): void
    {
        db()->prepare("UPDATE tags SET family_key = 'typography' WHERE tag_key = 'type.caps'")->execute();
        save_setting('seed_vocabulary', 'older file');

        seed_vocabulary();

        self::assertSame('typesetting', find_tag(self::tagId('type.caps'))['family_key']);
    }

    #[TestDox('Vocabulary file changed: names the owner edited stay, the others follow the file')]
    public function testEditedNamesStay(): void
    {
        $music = find_tag(self::tagId('occasion.music'));
        update_tag((int)$music['id'], 'Konzerte', 'Gigs', 'Eigene Definition', false);
        db()->prepare("UPDATE tags SET name_de = 'Alt' WHERE tag_key = 'occasion.art'")->execute();
        save_setting('seed_vocabulary', 'older file');

        seed_vocabulary();

        $edited = find_tag((int)$music['id']);
        self::assertSame(['Konzerte', 'Gigs', 'Eigene Definition'], [$edited['name_de'], $edited['name_en'], $edited['definition']]);
        self::assertNotSame('Alt', find_tag(self::tagId('occasion.art'))['name_de']);
    }

    #[TestDox('Merge two tags on one poster: it has the target once, confirmed if either was')]
    public function testMergeKeepsConfirmation(): void
    {
        $poster = self::givenPoster(['status' => 'tagged']);
        self::givenTag($poster, 'occasion.film', confirmed: true);
        self::givenTag($poster, 'occasion.art', confirmed: false);

        merge_tags(self::tagId('occasion.film'), self::tagId('occasion.art'));

        $state = poster_tag_state($poster);
        self::assertSame([self::tagId('occasion.art')], array_keys($state));
        self::assertTrue($state[self::tagId('occasion.art')]['confirmed']);
    }

    #[TestDox('Proposal accepted: its posters get the new tag as a suggestion to confirm')]
    public function testAcceptedProposalReachesPosters(): void
    {
        $poster = self::givenPoster();
        add_proposal('occasion: Zirkus - Manege im Bild', $poster);
        $tag = add_tag('occasion', 'Zirkus', 'Circus', '');

        resolve_proposal((int)open_proposals()[0]['id'], 'accept', $tag);

        self::assertSame([$tag => ['source' => 'ai', 'confirmed' => false]], poster_tag_state($poster));
        self::assertSame([], open_proposals());
    }

    #[TestDox('Keys renamed to US spelling: posters keep their tags, tags keep their numbers and nothing is added twice')]
    public function testKeysRenamedToUsSpelling(): void
    {
        $centered = self::tagId('layout.centered');
        $two = self::tagId('color.two');
        $pastel = self::tagId('color.pastel');
        $poster = self::givenPoster(['status' => 'tagged']);
        self::givenTag($poster, 'layout.centered', confirmed: true);
        self::givenTag($poster, 'color.two', confirmed: true);
        self::givenTag($poster, 'color.pastel', confirmed: false);
        add_proposal('colors: Gold - Goldfarbe', $poster);
        db()->exec("UPDATE families SET is_public = 1 WHERE family_key = 'colors'");
        $tags = self::countRows('tags');
        self::givenDatabaseBeforeUsSpelling();

        update_app(true);

        self::assertSame([
            $centered => ['source' => 'owner', 'confirmed' => true],
            $two => ['source' => 'owner', 'confirmed' => true],
            $pastel => ['source' => 'ai', 'confirmed' => false],
        ], poster_tag_state($poster));
        self::assertSame(['layout.centered', 'color.two', 'color.pastel'],
            [find_tag($centered)['tag_key'], find_tag($two)['tag_key'], find_tag($pastel)['tag_key']]);
        self::assertSame(['color_scheme', 'colors'], [find_tag($two)['family_key'], find_tag($pastel)['family_key']]);
        self::assertSame($tags, self::countRows('tags'), 'no tag added twice');
        self::assertSame(0, (int)db()->query("SELECT COUNT(*) FROM tags WHERE tag_key LIKE 'colour.%' OR tag_key = 'layout.centred'
            OR retired_at IS NOT NULL")->fetchColumn());
        self::assertSame(0, (int)db()->query("SELECT COUNT(*) FROM families WHERE family_key IN ('colour_scheme', 'colours')")->fetchColumn());
        self::assertSame(1, (int)db()->query("SELECT is_public FROM families WHERE family_key = 'colors'")->fetchColumn());
        self::assertSame('colors', (string)db()->query('SELECT family_key FROM tag_proposals')->fetchColumn());
    }

    #[TestDox("Owner's own wording during the rename: the German name stays, the English one reads Centered")]
    public function testOwnWordingDuringRename(): void
    {
        $centered = self::tagId('layout.centered');
        update_tag($centered, 'Mittig (eigen)', 'Centered', 'Eigene Definition', false);
        self::givenDatabaseBeforeUsSpelling();

        update_app(true);

        $tag = find_tag($centered);
        self::assertSame(['layout.centered', 'Mittig (eigen)', 'Centered', 'Eigene Definition'],
            [$tag['tag_key'], $tag['name_de'], $tag['name_en'], $tag['definition']]);
    }

    /** Turns the fresh install back into a database from before migration 010, with an older vocabulary file loaded. */
    private static function givenDatabaseBeforeUsSpelling(): void
    {
        db()->exec("UPDATE families SET family_key = 'colour_scheme', name_en = 'Colour scheme' WHERE family_key = 'color_scheme'");
        db()->exec("UPDATE families SET family_key = 'colours', name_en = 'Colours' WHERE family_key = 'colors'");
        db()->exec("UPDATE tag_proposals SET family_key = 'colours' WHERE family_key = 'colors'");
        db()->exec("UPDATE tags SET tag_key = CONCAT('colour.', SUBSTRING(tag_key, 7)) WHERE tag_key LIKE 'color.%'");
        db()->exec("UPDATE tags SET tag_key = 'layout.centred', name_en = 'Centred' WHERE tag_key = 'layout.centered'");
        db()->exec("DELETE FROM migrations WHERE version = '010'");
        save_setting('seed_vocabulary', 'older file');
    }
}
