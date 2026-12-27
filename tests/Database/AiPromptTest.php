<?php
// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace GeilePlakate\Tests\Database;

use GeilePlakate\Tests\Support\DatabaseTestCase;
use PHPUnit\Framework\Attributes\TestDox;

/** Spec: ai-tag-suggestions, the prompt */
final class AiPromptTest extends DatabaseTestCase
{
    #[TestDox('Describe before tagging: the answer starts with the texts, and tags must agree with the alt text')]
    public function testDescribeBeforeTagging(): void
    {
        $prompt = ai_prompt();
        $format = substr($prompt, (int)strpos($prompt, 'ANSWER FORMAT'));

        self::assertLessThan(strpos($format, '"occasion"'), strpos($format, '"alt_text"'));
        self::assertLessThan(strpos($format, '"occasion"'), strpos($format, '"poster_text"'));
        self::assertStringContainsString('must agree with your alt_text', $prompt);
    }

    #[TestDox('Photography: any photo counts, not only the main image')]
    public function testPhotography(): void
    {
        self::assertStringContainsString('img.photo - Any photograph', ai_prompt());
    }
}
