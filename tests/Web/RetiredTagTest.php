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

    #[TestDox('Tagged filter: tags of a dropped group are not offered')]
    public function testDroppedGroup(): void
    {
        $this->signedInOwner();
        $now = gmdate('Y-m-d H:i:s');
        self::insert('families', ['family_key' => 'print_look', 'name_de' => 'Drucklook', 'name_en' => 'Print look',
            'rule_text' => '0 to 1', 'min_tags' => 0, 'max_tags' => 1, 'note' => '', 'sort' => 99, 'is_public' => 0]);
        $id = self::insert('tags', ['tag_key' => 'print.riso', 'family_key' => 'print_look', 'name_de' => 'Risografie',
            'name_en' => 'Risograph', 'definition' => '', 'sort' => 0, 'retired_at' => $now, 'created_at' => $now, 'updated_at' => $now]);
        self::givenTag(self::givenPoster(['status' => 'tagged']), 'print.riso', confirmed: true);

        self::assertStringNotContainsString('name="tag[]" value="' . $id . '"', $this->get('/collection')->body);
    }

    #[TestDox('A tag of a dropped group is not asked to be chosen again, and stays on the poster for the record')]
    public function testDroppedGroupOnAPoster(): void
    {
        $csrf = $this->signedInOwner();
        $now = gmdate('Y-m-d H:i:s');
        self::insert('families', ['family_key' => 'sender', 'name_de' => 'Absender', 'name_en' => 'Sender',
            'rule_text' => '0 to 1', 'min_tags' => 0, 'max_tags' => 1, 'note' => '', 'sort' => 99, 'is_public' => 0]);
        self::insert('tags', ['tag_key' => 'sender.commercial', 'family_key' => 'sender', 'name_de' => 'Kommerziell',
            'name_en' => 'Commercial', 'definition' => '', 'sort' => 0, 'retired_at' => $now, 'created_at' => $now, 'updated_at' => $now]);
        $poster = self::givenPoster(['status' => 'tagged', 'reviewed_at' => '2026-12-22 10:00:00']);
        $commercial = self::tagId('sender.commercial');
        self::givenTag($poster, 'sender.commercial', confirmed: true);
        self::givenTag($poster, 'site.wall', confirmed: true);
        $wall = self::tagId('site.wall');

        self::assertStringNotContainsString('Kommerziell', $this->get("/poster/$poster")->body);
        self::assertStringNotContainsString('Kommerziell', $this->get("/poster/$poster/edit")->body);

        $this->post("/poster/$poster", ['csrf' => $csrf, 'tags[0]' => (string)$wall, 'save' => '1']);
        self::assertEqualsCanonicalizing([$commercial, $wall], array_keys(poster_tag_state($poster)));
    }

    #[TestDox('Saving something else: the retired tag stays; choosing a new tag of its group replaces it')]
    public function testStaysUntilANewOneIsChosen(): void
    {
        $csrf = $this->signedInOwner();
        $poster = self::givenPoster(['status' => 'tagged', 'reviewed_at' => '2026-12-22 10:00:00']);
        $retired = self::givenRetiredTagOn($poster);
        self::givenTag($poster, 'site.wall', confirmed: true);
        $wall = self::tagId('site.wall');

        $this->post("/poster/$poster", ['csrf' => $csrf, 'title' => 'Nacht', 'tags[0]' => (string)$wall, 'save' => '1']);
        self::assertEqualsCanonicalizing([$retired, $wall], array_keys(poster_tag_state($poster)));

        $new = self::tagId('site.ad_column');
        $this->post("/poster/$poster", ['csrf' => $csrf, 'tags[0]' => (string)$wall, 'tags[1]' => (string)$new, 'save' => '1']);
        self::assertEqualsCanonicalizing([$wall, $new], array_keys(poster_tag_state($poster)));
    }

    #[TestDox('Confirming a category with a retired tag: it stays when nothing is ticked, and goes with a new choice')]
    public function testConfirmCategory(): void
    {
        $csrf = $this->signedInOwner();
        $poster = self::givenPoster();
        $retired = self::givenRetiredTagOn($poster);

        $this->post("/poster/$poster/confirm", ['csrf' => $csrf, 'family' => 'site']);
        self::assertSame([$retired], array_keys(poster_tag_state($poster)));

        $new = self::tagId('site.ad_column');
        $this->post("/poster/$poster/confirm", ['csrf' => $csrf, 'family' => 'site', 'tags[0]' => (string)$new]);
        self::assertSame([$new], array_keys(poster_tag_state($poster)));
    }

    #[TestDox('Vocabulary page: a dropped group is shown for the record and takes no new tags')]
    public function testDroppedGroupTakesNoTags(): void
    {
        $csrf = $this->signedInOwner();
        $now = gmdate('Y-m-d H:i:s');
        self::insert('families', ['family_key' => 'print_look', 'name_de' => 'Drucklook', 'name_en' => 'Print look',
            'rule_text' => '0 to 1', 'min_tags' => 0, 'max_tags' => 1, 'note' => '', 'sort' => 99, 'is_public' => 0]);
        self::insert('tags', ['tag_key' => 'print.riso', 'family_key' => 'print_look', 'name_de' => 'Risografie',
            'name_en' => 'Risograph', 'definition' => '', 'sort' => 0, 'retired_at' => $now, 'created_at' => $now, 'updated_at' => $now]);

        $page = $this->get('/vocabulary')->body;
        self::assertStringContainsString('print.riso', $page);
        self::assertStringNotContainsString('name="family" value="print_look"', $page);
        self::assertStringContainsString('name="family" value="site"', $page);

        $new = ['csrf' => $csrf, 'name_de' => 'Neu', 'name_en' => 'New'];
        $this->post('/vocabulary', $new + ['family' => 'print_look']);
        self::assertNotContains('print_look', array_column(vocabulary(), 'family_key'));
        $this->post('/vocabulary', $new + ['family' => 'site']);
        self::assertContains('Neu', array_column(array_column(vocabulary(), 'tags', 'family_key')['site'], 'name_de'));
    }
}
