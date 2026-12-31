<?php
// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace GeilePlakate\Tests\Unit;

use PHPUnit\Framework\TestCase;

/** The hashtag table only names tags and Ortsteile that exist, and every hashtag is valid. */
final class HashtagTableTest extends TestCase
{
    /** @return array<string, mixed> */
    private static function json(string $file): array
    {
        $data = json_decode((string) file_get_contents(APP_ROOT . '/data/' . $file), true, 512, JSON_THROW_ON_ERROR);
        self::assertIsArray($data);
        return $data;
    }

    public function testEveryTermExistsInTheVocabulary(): void
    {
        $ids = [];
        foreach (self::json('vocabulary.json') as $family) {
            foreach ($family['terms'] as $term) {
                $ids[$term['id']] = true;
            }
        }
        foreach (array_keys(self::json('hashtags.json')['terms']) as $id) {
            self::assertArrayHasKey($id, $ids, "Unknown tag $id in hashtags.json");
        }
    }

    public function testEveryPlaceIsAnOrtsteil(): void
    {
        $ortsteile = [];
        foreach (self::json('berlin-places.json')['places'] as $place) {
            $ortsteile[$place['ortsteil']] = true;
        }
        foreach (array_keys(self::json('hashtags.json')['places']) as $name) {
            self::assertArrayHasKey($name, $ortsteile, "Unknown Ortsteil $name in hashtags.json");
        }
    }

    public function testHashtagsAreSingleWordsAndFitTheLimit(): void
    {
        $table = self::json('hashtags.json');
        $all = array_merge(
            $table['fixed'],
            array_column($table['terms'], 'hashtag'),
            array_column($table['places'], 'hashtag'),
        );
        foreach ($all as $tag) {
            self::assertMatchesRegularExpression('~^\p{L}[\p{L}\p{N}]*$~u', $tag, "Bad hashtag $tag");
        }
        self::assertLessThan($table['max_total'], count($table['fixed']));
    }
}
