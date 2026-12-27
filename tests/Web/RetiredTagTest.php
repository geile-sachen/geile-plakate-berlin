<?php
// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace GeilePlakate\Tests\Web;

use GeilePlakate\Tests\Support\WebTestCase;
use PHPUnit\Framework\Attributes\TestDox;

/** Spec: tag-vocabulary, retired tags that are still on posters */
final class RetiredTagTest extends WebTestCase
{
    private static function givenRetiredTagOn(int $poster): int
    {
        $now = gmdate('Y-m-d H:i:s');
        $id = self::insert('tags', ['tag_key' => 'site.column', 'family_key' => 'site', 'name_de' => 'Säule & Kasten',
            'name_en' => 'Column & utility box', 'definition' => '', 'sort' => 0, 'retired_at' => $now,
            'created_at' => $now, 'updated_at' => $now]);
        self::givenTag($poster, 'site.column', confirmed: true);
        return $id;
    }

    #[TestDox('Tagged filter: a retired tag still on posters is offered and marked as retired')]
    public function testTaggedFilter(): void
    {
        $this->signedInOwner();
        $id = self::givenRetiredTagOn(self::givenPoster(['status' => 'tagged']));

        $page = $this->get('/collection')->body;

        self::assertStringContainsString('name="tag[]" value="' . $id . '"', $page);
        self::assertStringContainsString('Säule &amp; Kasten <em>(stillgelegt)</em>', $page);
    }

    #[TestDox('Review of a poster with a retired tag: the page names it so a new one can be chosen')]
    public function testReview(): void
    {
        $this->signedInOwner();
        $poster = self::givenPoster(['status' => 'tagged']);
        self::givenRetiredTagOn($poster);

        $page = $this->get("/poster/$poster/edit")->body;

        self::assertStringContainsString('Stillgelegt, bitte neu wählen: Säule &amp; Kasten', $page);
        self::assertStringNotContainsString('name="tags[]" value="' . self::tagId('site.column') . '"', $page);
    }
}
