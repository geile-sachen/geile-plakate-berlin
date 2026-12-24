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

        $found = list_tagged_with([self::tagId('occasion.club'), self::tagId('type.grotesk')]);

        self::assertSame([$both], array_map(intval(...), array_column($found, 'id')));
    }
}
