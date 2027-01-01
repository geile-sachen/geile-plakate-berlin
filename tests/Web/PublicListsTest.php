<?php
// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace GeilePlakate\Tests\Web;

use GeilePlakate\Tests\Support\WebTestCase;
use PHPUnit\Framework\Attributes\TestDox;

/** Spec: public-website, "Lists by tag and place". */
final class PublicListsTest extends WebTestCase
{
    private static function site(): void
    {
        foreach (['operator', 'privacy_de', 'privacy_en'] as $name) {
            save_setting($name, 'Text');
        }
        save_setting('site_state', 'beta');
        set_visible_families(['typography'], ['typography']);
    }

    private static function published(string $title, array $columns = []): int
    {
        $poster = self::givenReviewedPoster($columns + ['title' => $title]);
        publish_poster($poster);
        return $poster;
    }

    /** Two keys of the visible group. */
    private static function tags(): array
    {
        return db()->query("SELECT tag_key FROM tags WHERE family_key = 'typography' AND retired_at IS NULL ORDER BY sort, id LIMIT 2")
            ->fetchAll(\PDO::FETCH_COLUMN);
    }

    /** Two places of one Ortsteil. */
    private static function places(string $ortsteil): array
    {
        $st = db()->prepare('SELECT id, code, name FROM places WHERE ortsteil = ? AND name <> ortsteil ORDER BY code LIMIT 2');
        $st->execute([$ortsteil]);
        return $st->fetchAll();
    }

    #[TestDox('Browse by tag: only published posters with that confirmed tag, newest publication first')]
    public function testBrowseByTag(): void
    {
        self::site();
        [$tag] = self::tags();
        $first = self::published('Erstes');
        $second = self::published('Zweites');
        self::givenTag(self::published('Nur vorgeschlagen'), $tag, false);
        self::published('Ohne Tag');
        self::givenTag(self::givenReviewedPoster(['title' => 'Unveröffentlicht']), $tag, true);
        self::givenTag($first, $tag, true);
        self::givenTag($second, $tag, true);

        $page = $this->get("/de/tag/$tag");

        self::assertSame(200, $page->status);
        self::assertStringContainsString('2 Plakate', $page->body);
        self::assertLessThan(strpos($page->body, 'Erstes'), strpos($page->body, 'Zweites'));
        foreach (['Nur vorgeschlagen', 'Ohne Tag', 'Unveröffentlicht'] as $title) {
            self::assertStringNotContainsString($title, $page->body);
        }
        self::assertStringContainsString("href=\"/en/tag/$tag\"", $page->body, 'the other language');
        self::assertStringContainsString("href=\"/de/tag/$tag?view=list\"", $page->body, 'the views stay in the list');
        self::assertStringContainsString('class="liste"', $this->get("/de/tag/$tag?view=list")->body);
        self::assertStringContainsString("<a href=\"/de/tag/$tag\" class=\"marke\">", $this->get('/de/1')->body, 'the poster page links the tag');
    }

    #[TestDox('Browse by tag: a series is one entry and leads to its first matching motif')]
    public function testSeriesInAList(): void
    {
        self::site();
        [$tag] = self::tags();
        [$a, $b] = [self::published('Reihe A'), self::published('Reihe B')];
        link_posters($a, $b);
        self::givenTag($b, $tag, true);

        $page = $this->get("/en/tag/$tag")->body;

        self::assertStringContainsString('1 poster<', $page);
        self::assertStringContainsString('href="/en' . poster_path($b) . '"', $page);
        self::assertStringNotContainsString('Reihe A', $page);
    }

    #[TestDox('Browse by Ortsteil: posters from all its Kieze; a Kiez lists its own; both are linked from the poster page')]
    public function testBrowseByPlace(): void
    {
        self::site();
        [$one, $two] = self::places('Neukölln');
        self::published('Aus eins', ['place_id' => $one['id']]);
        self::published('Aus zwei', ['place_id' => $two['id']]);
        self::published('Woanders', ['place_id' => self::places('Wedding')[0]['id']]);

        $district = $this->get('/de/stadtteil/neukoelln');
        $kiez = $this->get("/de/kiez/{$one['code']}")->body;
        $poster = $this->get('/de/1')->body;

        self::assertSame(200, $district->status);
        self::assertStringContainsString('Aus eins', $district->body);
        self::assertStringContainsString('Aus zwei', $district->body);
        self::assertStringNotContainsString('Woanders', $district->body);
        self::assertStringContainsString('Aus eins', $kiez);
        self::assertStringNotContainsString('Aus zwei', $kiez);
        self::assertStringContainsString("<a href=\"/de/kiez/{$one['code']}\">" . e($one['name']) . '</a>', $poster);
        self::assertStringContainsString('<a href="/de/stadtteil/neukoelln">Neukölln</a>', $poster);
    }

    #[TestDox('District in both languages, and more than one spelling leads permanently to the correct one')]
    public function testDistrictAddresses(): void
    {
        self::site();
        self::published('Aus eins', ['place_id' => self::places('Neukölln')[0]['id']]);

        self::assertStringContainsString('href="/en/district/neukoelln"', $this->get('/de/stadtteil/neukoelln')->body);
        self::assertStringContainsString('href="/de/stadtteil/neukoelln"', $this->get('/en/district/neukoelln')->body);
        $other = $this->get('/de/Stadtteil/Neukoelln/');
        self::assertSame([301, '/de/stadtteil/neukoelln'], [$other->status, $other->header('Location')]);
        self::assertSame(404, $this->get('/en/stadtteil/neukoelln')->status);
    }

    #[TestDox('Merged tag: its list leads permanently to the list of the other tag')]
    public function testMergedTag(): void
    {
        self::site();
        [$from, $to] = self::tags();
        merge_tags(self::tagId($from), self::tagId($to));

        $page = $this->get("/en/tag/$from");

        self::assertSame([301, "/en/tag/$to"], [$page->status, $page->header('Location')]);
    }

    #[TestDox('Retired tag: its list answers "gone"')]
    public function testRetiredTag(): void
    {
        self::site();
        [$tag] = self::tags();
        self::givenTag(self::published('Nacht'), $tag, true);
        db()->prepare('UPDATE tags SET retired_at = UTC_TIMESTAMP() WHERE tag_key = ?')->execute([$tag]);

        self::assertSame(410, $this->get("/de/tag/$tag")->status);
        self::assertStringNotContainsString('/tag/', $this->get('/de/1')->body);
    }

    #[TestDox('Empty or hidden list: "not found" without a published poster, for an unknown name and for a hidden group')]
    public function testEmptyOrHidden(): void
    {
        self::site();
        [$tag] = self::tags();
        $hidden = (string)db()->query("SELECT tag_key FROM tags WHERE family_key = 'layout' AND retired_at IS NULL LIMIT 1")->fetchColumn();
        self::givenTag(self::published('Nacht'), $hidden, true);
        self::givenTag(self::givenReviewedPoster(), $tag, true);

        foreach (["/de/tag/$tag", "/de/tag/$hidden", '/de/tag/gibt.es_nicht', '/de/kiez/99999999',
            '/de/kiez/' . self::places('Wedding')[0]['code'], '/de/stadtteil/wedding', '/de/stadtteil/atlantis'] as $path) {
            self::assertSame(404, $this->get($path)->status, $path);
        }
    }

    #[TestDox('Older posters of a list stay in the list')]
    public function testPaging(): void
    {
        self::site();
        [$tag] = self::tags();
        for ($i = 1; $i <= 11; $i++) {
            self::givenTag(self::published("Nummer $i"), $tag, true);
        }

        $page = $this->get("/de/tag/$tag?view=feed")->body;

        self::assertStringContainsString('11 Plakate', $page);
        self::assertStringContainsString("href=\"/de/tag/$tag?view=feed&amp;before=2\"", $page);
        self::assertStringContainsString('11 Plakate', $this->get("/de/tag/$tag?view=feed&before=2")->body);
    }
}
