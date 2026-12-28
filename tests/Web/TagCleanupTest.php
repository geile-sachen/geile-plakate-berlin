<?php
// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace GeilePlakate\Tests\Web;

use GeilePlakate\Tests\Support\WebTestCase;
use PHPUnit\Framework\Attributes\TestDox;

/** Spec: tag-vocabulary, clean up retired tags before the beta */
final class TagCleanupTest extends WebTestCase
{
    private static function givenOldTag(string $key, string $family, string $name, ?int $mergedInto = null): int
    {
        $now = gmdate('Y-m-d H:i:s');
        return self::insert('tags', ['tag_key' => $key, 'family_key' => $family, 'name_de' => $name, 'name_en' => $name,
            'definition' => '', 'sort' => 0, 'retired_at' => $now, 'merged_into' => $mergedInto, 'created_at' => $now, 'updated_at' => $now]);
    }

    private static function givenDroppedGroup(): void
    {
        self::insert('families', ['family_key' => 'sender', 'name_de' => 'Absender', 'name_en' => 'Sender',
            'rule_text' => '0 to 1', 'min_tags' => 0, 'max_tags' => 1, 'note' => '', 'sort' => 99, 'is_public' => 0]);
    }

    #[TestDox('While a poster still waits for a new choice, the vocabulary page names it and offers no clean-up')]
    public function testWaitsForNewChoices(): void
    {
        $csrf = $this->signedInOwner();
        $custom = self::givenOldTag('type.custom', 'typography', 'Eigene Display-Schrift');
        self::givenTag(self::givenPoster(['status' => 'tagged']), 'type.custom', confirmed: true);

        $page = $this->get('/vocabulary')->body;

        self::assertStringContainsString('Noch 1 Plakat braucht eine neue Wahl: Eigene Display-Schrift', $page);
        self::assertStringNotContainsString('action="/vocabulary/cleanup"', $page);
        $this->post('/vocabulary/cleanup', ['csrf' => $csrf, 'confirm' => '1']);
        self::assertNotNull(find_tag($custom));
    }

    #[TestDox('Clean-up deletes retired and merged tags and dropped groups; no tag of an active group is lost')]
    public function testCleanUp(): void
    {
        $csrf = $this->signedInOwner();
        self::givenDroppedGroup();
        $commercial = self::givenOldTag('sender.commercial', 'sender', 'Kommerziell');
        $music = self::tagId('occasion.music');
        $club = self::givenOldTag('occasion.club', 'occasion', 'Clubnacht', $music);
        self::insert('tag_merges', ['from_tag_id' => $club, 'from_tag_key' => 'occasion.club', 'to_tag_id' => $music,
            'posters_moved' => 1, 'merged_at' => gmdate('Y-m-d H:i:s')]);
        $poster = self::givenPoster(['status' => 'tagged', 'reviewed_at' => '2026-12-22 10:00:00']);
        self::givenTag($poster, 'sender.commercial', confirmed: true);
        self::givenTag($poster, 'occasion.music', confirmed: true);
        self::givenTag($poster, 'site.wall', confirmed: false);
        $active = count(vocabulary()[0]['tags']);

        $page = $this->get('/vocabulary')->body;
        self::assertStringContainsString('2 stillgelegte Tags löschen', $page);

        $this->post('/vocabulary/cleanup', ['csrf' => $csrf]);
        self::assertNotNull(find_tag($commercial), 'nothing happens without the tick');

        $this->post('/vocabulary/cleanup', ['csrf' => $csrf, 'confirm' => '1']);

        self::assertNull(find_tag($commercial));
        self::assertNull(find_tag($club));
        self::assertNotContains('sender', array_column(vocabulary(true), 'family_key'));
        self::assertSame([$music, self::tagId('site.wall')], array_keys(poster_tag_state($poster)));
        self::assertTrue(poster_tag_state($poster)[$music]['confirmed']);
        self::assertSame($active, count(vocabulary()[0]['tags']));
        self::assertSame(['occasion.club'], array_column(merge_history(), 'from_tag_key'), 'the merge history stays');
        self::assertStringNotContainsString('stillgelegte Tags löschen', $this->get('/vocabulary')->body);
    }
}
