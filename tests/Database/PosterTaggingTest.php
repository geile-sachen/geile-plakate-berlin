<?php
// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace GeilePlakate\Tests\Database;

use GeilePlakate\Tests\Support\DatabaseTestCase;
use PHPUnit\Framework\Attributes\TestDox;

/** Spec: poster-tagging */
final class PosterTaggingTest extends DatabaseTestCase
{
    #[TestDox('Correct one tag: only the chosen tag is confirmed')]
    public function testCorrectOneTag(): void
    {
        $poster = self::givenPoster();
        self::givenTag($poster, 'occasion.club', confirmed: false);

        save_review($poster, [self::tagId('occasion.concert')], [], done: true);

        self::assertSame(
            [self::tagId('occasion.concert') => ['source' => 'owner', 'confirmed' => true]],
            poster_tag_state($poster)
        );
        self::assertSame('tagged', find_poster($poster)['status']);
    }

    #[TestDox('Filter by tag: only posters with both confirmed tags are listed')]
    public function testFilterByTag(): void
    {
        $both = self::givenPoster(['status' => 'tagged']);
        self::givenTag($both, 'occasion.club', confirmed: true);
        self::givenTag($both, 'type.grotesk', confirmed: true);
        $onlySuggested = self::givenPoster(['status' => 'tagged']);
        self::givenTag($onlySuggested, 'occasion.club', confirmed: true);
        self::givenTag($onlySuggested, 'type.grotesk', confirmed: false);

        $found = list_posters('tagged', [self::tagId('occasion.club'), self::tagId('type.grotesk')]);

        self::assertSame([$both], array_map(intval(...), array_column($found, 'id')));
    }

    #[TestDox('New suggestions after Done: the approved texts stay')]
    public function testNewSuggestionsAfterDone(): void
    {
        $poster = self::givenPoster();
        self::givenAiAnswer($poster, ['title' => 'Sommerfest', 'venue' => 'Kanal']);
        save_review($poster, [], ['title' => 'Sommerfest'], done: true);

        self::givenAiAnswer($poster, ['title' => 'Sommerfeld', 'venue' => 'Kanne']);

        self::assertSame('Sommerfest', self::shownText($poster, 'title'));
        self::assertSame('Kanal', self::shownText($poster, 'venue'));
    }

    #[TestDox('Saved but not done: untouched texts still follow the AI')]
    public function testSavedButNotDone(): void
    {
        $poster = self::givenPoster();
        self::givenAiAnswer($poster, ['title' => 'Sommerfeld', 'venue' => 'Kanal']);
        save_review($poster, [], ['title' => 'Sommerfest', 'venue' => 'Kanal'], done: false);

        self::givenAiAnswer($poster, ['title' => 'Winterfeld', 'venue' => 'Kanne']);

        self::assertSame('Sommerfest', self::shownText($poster, 'title'));
        self::assertSame('Kanne', self::shownText($poster, 'venue'));
    }

    #[TestDox('Many posters: the list has pages and the count is complete')]
    public function testManyPosters(): void
    {
        for ($i = 0; $i < LIST_PAGE + 5; $i++) {
            self::givenPoster(['status' => 'tagged']);
        }

        self::assertSame(LIST_PAGE + 5, count_posters('tagged'));
        self::assertCount(LIST_PAGE, list_posters('tagged'));
        self::assertCount(5, list_posters('tagged', [], 2));
    }

    private static function shownText(int $poster, string $field): string
    {
        return poster_text_value(find_poster($poster), ai_latest($poster), $field);
    }
}
