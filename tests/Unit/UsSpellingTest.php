<?php
// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace GeilePlakate\Tests\Unit;

use PHPUnit\Framework\Attributes\TestDox;
use PHPUnit\Framework\TestCase;

/** Spec: tag-vocabulary, "US English". */
final class UsSpellingTest extends TestCase
{
    /** British spellings and words that the English texts and keys must not use. */
    private const BRITISH = '~colour|centre|centred|neighbour|theatre|programme|\bgrey|aluminium|metre|organis|favour|behaviour|'
        . 'catalogue|pavement|hoarding|licence|travell|labell|modell~i';

    /** @return array<mixed> */
    private static function json(string $file): array
    {
        return json_decode((string) file_get_contents(APP_ROOT . '/data/' . $file), true, 512, JSON_THROW_ON_ERROR);
    }

    #[TestDox('British spelling in the vocabulary file: the test names it')]
    public function testVocabularyUsesUsSpelling(): void
    {
        $found = [];
        $check = static function (string $where, string $text) use (&$found): void {
            if (preg_match(self::BRITISH, $text, $m)) {
                $found[] = "$where: \"$m[0]\" in \"$text\"";
            }
        };
        foreach (self::json('vocabulary.json') as $family) {
            $check('family key', $family['key']);
            foreach (['en', 'rule', 'note'] as $field) {
                $check("family {$family['key']} $field", (string) ($family[$field] ?? ''));
            }
            foreach ($family['terms'] as $term) {
                $check('tag key', $term['id']);
                $check("{$term['id']} en", $term['en']);
                $check("{$term['id']} definition", $term['definition']);
            }
            foreach ([...array_keys($family['merged'] ?? []), ...array_values($family['merged'] ?? []), ...($family['retired'] ?? [])] as $key) {
                $check("old key in {$family['key']}", $key);
            }
        }
        foreach (self::json('hashtags.json')['rules'] as $i => $rule) {
            $check("hashtags.json rule $i", $rule);
        }
        foreach (array_keys(self::json('hashtags.json')['terms']) as $key) {
            $check('hashtags.json tag key', $key);
        }

        self::assertSame([], $found);
    }
}
