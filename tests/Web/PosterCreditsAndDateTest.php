<?php
// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace GeilePlakate\Tests\Web;

use GeilePlakate\Tests\Support\WebTestCase;
use PHPUnit\Framework\Attributes\TestDox;

/** Specs: designer-credits and poster-publishing (date photographed), on the review page */
final class PosterCreditsAndDateTest extends WebTestCase
{
    #[TestDox('Two designers: entered on the review page, shown there and before publishing')]
    public function testTwoDesigners(): void
    {
        $csrf = $this->signedInOwner();
        $poster = self::givenReviewedPoster();

        $this->post("/poster/$poster", ['csrf' => $csrf, 'designers[0]' => 'Zora <b>', 'designers[1]' => 'Studio Muster', 'save' => '1']);

        self::assertSame(['Zora <b>', 'Studio Muster'], array_column(poster_designers($poster), 'name'));
        self::assertStringContainsString('value="Zora &lt;b&gt;"', $this->get("/poster/$poster/edit")->body);
        self::assertStringContainsString('Zora &lt;b&gt;, Studio Muster', $this->get("/poster/$poster/publish")->body);
    }

    #[TestDox('AI suggestions arrive: the designer stays as it was')]
    public function testAiSuggestionsArrive(): void
    {
        $this->signedInOwner();
        $poster = self::givenPoster();
        save_poster_designers($poster, ['Zora Beispiel']);

        self::givenAiAnswer($poster, ['title' => 'Nacht', 'designer' => 'Jemand anders']);

        self::assertSame(['Zora Beispiel'], array_column(poster_designers($poster), 'name'));
        self::assertStringNotContainsString('Jemand anders', $this->get("/poster/$poster")->body);
    }

    #[TestDox('Corrected spelling: name and link are changed on the designer page')]
    public function testDesignerPage(): void
    {
        $csrf = $this->signedInOwner();
        save_poster_designers(self::givenPoster(), ['Zora Beispil']);
        $id = (int)find_designer_by_name('Zora Beispil')['id'];

        self::assertStringContainsString("/designers/$id", $this->get('/designers')->body);
        $refused = $this->post("/designers/$id", ['csrf' => $csrf, 'name' => 'Zora Beispiel', 'url' => 'javascript:alert(1)']);
        self::assertSame(422, $refused->status);
        self::assertStringContainsString('role="alert"', $refused->body);
        $this->post("/designers/$id", ['csrf' => $csrf, 'name' => 'Zora Beispiel', 'url' => 'https://example.org']);

        self::assertSame(['Zora Beispiel', 'https://example.org'], [find_designer($id)['name'], find_designer($id)['url']]);
    }

    #[TestDox('Visitor opens the designer pages: sent to sign-in')]
    public function testVisitor(): void
    {
        self::assertSame('/login', $this->get('/designers')->header('Location'));
        self::assertSame('/login', $this->get('/designers/1')->header('Location'));
    }

    #[TestDox('Enter a missing date: stored as the confirmed date')]
    public function testEnterAMissingDate(): void
    {
        $poster = self::givenPoster(['spotted_source' => 'upload']);

        $this->saveDate($poster, '2025-05-03');

        self::assertSame(['2025-05-03', 'owner'], self::date($poster));
    }

    #[TestDox('Save something else: the upload date stays unconfirmed')]
    public function testSaveSomethingElse(): void
    {
        $poster = self::givenPoster(['spotted_source' => 'upload']);

        $this->saveDate($poster, '');

        self::assertSame(['2026-12-01', 'upload'], self::date($poster));
        self::assertStringContainsString('name="spotted_on" value=""', $this->get("/poster/$poster")->body);
    }

    #[TestDox('Date from the photo unchanged: it stays the date of the photo')]
    public function testUnchangedDate(): void
    {
        $poster = self::givenPoster(['spotted_source' => 'photo']);

        $this->saveDate($poster, '2026-12-01');

        self::assertSame(['2026-12-01', 'photo'], self::date($poster));
    }

    #[TestDox('Clear a wrong date: the poster has no date')]
    public function testClearAWrongDate(): void
    {
        $poster = self::givenPoster(['spotted_source' => 'photo']);

        $this->saveDate($poster, '');

        self::assertSame([null, 'owner'], self::date($poster));
    }

    #[TestDox('Impossible date: nothing changes and the owner is told')]
    public function testImpossibleDate(): void
    {
        $poster = self::givenPoster(['spotted_source' => 'photo']);

        $this->saveDate($poster, '2099-02-31', done: true);

        self::assertSame(['2026-12-01', 'photo'], self::date($poster));
        self::assertSame('inbox', find_poster($poster)['status']);
        self::assertStringContainsString('class="flash"', $this->get("/poster/$poster")->body);
    }

    private function saveDate(int $poster, string $date, bool $done = false): void
    {
        $csrf = $this->signedInOwner();
        $this->post("/poster/$poster", ['csrf' => $csrf, 'title' => 'Nacht', 'spotted_on' => $date] + ($done ? ['done' => '1'] : []));
    }

    /** @return array{?string, string} */
    private static function date(int $poster): array
    {
        $p = find_poster($poster);
        return [$p['spotted_on'], $p['spotted_source']];
    }
}
