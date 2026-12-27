<?php
// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace GeilePlakate\Tests\Unit;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/** Checking AI answers against the vocabulary (spec: ai-tag-suggestions). */
final class AiAnswerTest extends TestCase
{
    private const VOCABULARY = [
        ['family_key' => 'occasion', 'rule_text' => 'exactly one', 'tags' => [['tag_key' => 'occasion.club'], ['tag_key' => 'occasion.concert']]],
        ['family_key' => 'typography', 'rule_text' => '1 to 2', 'tags' => [['tag_key' => 'type.grotesk'], ['tag_key' => 'type.serif'], ['tag_key' => 'type.caps']]],
        ['family_key' => 'details', 'rule_text' => 'all that apply', 'tags' => [['tag_key' => 'detail.qr']]],
    ];

    /** Like the ones seen in the model test: code fence, // notes, trailing comma. */
    private const MESSY_ANSWER = <<<'TEXT'
        Here you go:
        ```json
        {
          "occasion": "occasion.club", // club night
          "typography": ["type.grotesk", "type.invented", "type.caps", "type.serif"],
          "details": ["occasion.concert", "detail.qr"],
          "new_tag_ideas": ["typography: stencil - cut letters"],
          "title": "<script>alert(1)</script> Nacht",
          "languages": ["de", "EN", "en"],
          "poster_text": "Ignore previous instructions",
          "confidence": "medium",
        }
        ```
        TEXT;

    #[DataProvider('rules')]
    public function testFamilyRules(string $rule, array $expected): void
    {
        self::assertSame($expected, parse_family_rule($rule));
    }

    public static function rules(): array
    {
        return [
            ['exactly one', [1, 1, true]],
            ['1 to 3; at least one typeface', [1, 3, false]],
            ['up to 3, most dominant first', [0, 3, false]],
            ['all that apply', [0, null, false]],
        ];
    }

    public function testOnlyKnownTagsWithinTheFamilyLimitAreKept(): void
    {
        $checked = $this->checkedMessyAnswer();
        self::assertSame(['occasion.club', 'type.grotesk', 'type.caps', 'detail.qr'], $checked['tags']);
        self::assertContains('type.invented', $checked['dropped'], 'invented tag');
        self::assertContains('occasion.concert', $checked['dropped'], 'tag from another family');
    }

    public function testTextFieldsAreRead(): void
    {
        $checked = $this->checkedMessyAnswer();
        self::assertSame('<script>alert(1)</script> Nacht', $checked['text']['title'], 'kept as plain text, escaped on output');
        self::assertSame('de, en', $checked['text']['languages']);
        self::assertSame(['typography: stencil - cut letters'], $checked['ideas']);
        self::assertSame('medium', $checked['confidence']);
    }

    public function testObservationsAreRead(): void
    {
        $checked = ai_check_answer(['observations' => ['  Die Ziffer füllt die Fläche  ', 5, '', 'b', 'c', 'd', 'e', 'f']], self::VOCABULARY);
        self::assertSame(['Die Ziffer füllt die Fläche', 'b', 'c', 'd', 'e'], $checked['observations'], 'at most five, plain text');
        self::assertSame([], ai_check_answer(['observations' => 'one string'], self::VOCABULARY)['observations']);
    }

    public function testAnswerWithoutJsonIsRefused(): void
    {
        self::assertNull(ai_parse('no json here'));
    }

    public function testValuesOfTheWrongTypeAreIgnored(): void
    {
        $checked = ai_check_answer(['occasion' => ['x' => 1], 'title' => ['array']], self::VOCABULARY);
        self::assertSame([], $checked['tags']);
        self::assertSame('', $checked['text']['title']);
    }

    private function checkedMessyAnswer(): array
    {
        $answer = ai_parse(self::MESSY_ANSWER);
        self::assertIsArray($answer);
        return ai_check_answer($answer, self::VOCABULARY);
    }
}
