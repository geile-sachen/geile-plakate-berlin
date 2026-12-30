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
        self::assertStringContainsString('<input type="checkbox" name="designers[0]" value="Zora &lt;b&gt;" checked>', $this->get("/poster/$poster/edit")->body);
        self::assertStringContainsString('Zora &lt;b&gt;, Studio Muster', $this->get("/poster/$poster/publish")->body);
    }

    #[TestDox('No designer yet: only a button to add one, which opens a field with the known names')]
    public function testAddButton(): void
    {
        $this->signedInOwner();
        save_poster_designers(self::givenPoster(), ['Zora Beispiel']);
        $poster = self::givenPoster();

        $page = $this->get("/poster/$poster")->body;

        self::assertStringContainsString('<details class="add"><summary>+ Gestalter hinzufügen</summary>'
            . '<input name="designers[0]" list="designers" autocomplete="off" maxlength="190" aria-label="Gestalter hinzufügen">', $page);
        self::assertStringContainsString('<option value="Zora Beispiel">', $page);
        self::assertStringNotContainsString('type="checkbox" name="designers', $page);
    }

    #[TestDox('Designer unticked: removed; a name in the add field is added behind the others')]
    public function testUntickAndAdd(): void
    {
        $csrf = $this->signedInOwner();
        $poster = self::givenPoster();
        save_poster_designers($poster, ['Zora Beispiel', 'Studio Muster']);

        $this->post("/poster/$poster", ['csrf' => $csrf, 'designers[1]' => 'Studio Muster', 'designers[2]' => 'Neu', 'save' => '1']);

        self::assertSame(['Studio Muster', 'Neu'], array_column(poster_designers($poster), 'name'));
        self::assertStringContainsString('<input name="designers[2]"', $this->get("/poster/$poster")->body, 'the add field comes after the two names');
    }

    #[TestDox('Organiser read by the AI: offered ticked and marked AI, as the known record if there is one')]
    public function testOrganiserFromTheAi(): void
    {
        $this->signedInOwner();
        save_poster_clients(self::givenPoster(), ['SO36']);
        $poster = self::givenPoster(['ai_status' => 'done']);
        self::givenAiAnswer($poster, ['organiser' => 'so36']);
        $unknown = self::givenPoster(['ai_status' => 'done']);
        self::givenAiAnswer($unknown, ['organiser' => 'Neuer Verein']);

        self::assertStringContainsString('<label class="chip ai"><input type="checkbox" name="clients[0]" value="SO36" checked><span>SO36 <i>AI</i></span></label>',
            $this->get("/poster/$poster")->body);
        self::assertStringContainsString('value="Neuer Verein" checked><span>Neuer Verein <i>AI</i></span>', $this->get("/poster/$unknown")->body);
        self::assertStringContainsString('<summary>+ Auftraggeber hinzufügen</summary>', $this->get("/poster/$unknown")->body);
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
        $id = (int)find_credit_by_name('designers', 'Zora Beispil')['id'];

        self::assertStringContainsString("/designers/$id", $this->get('/designers')->body);
        $refused = $this->post("/designers/$id", ['csrf' => $csrf, 'name' => 'Zora Beispiel', 'links[0]' => 'example.org', 'links[1]' => 'javascript:alert(1)']);
        self::assertSame(422, $refused->status);
        self::assertStringContainsString('role="alert"', $refused->body);
        self::assertSame('', find_credit('designers', $id)['url'], 'nothing is saved');
        $this->post("/designers/$id", ['csrf' => $csrf, 'name' => 'Zora Beispiel', 'links[0]' => 'https://example.org', 'links[1]' => '', 'links[2]' => 'instagram.com/zora']);

        self::assertSame('Zora Beispiel', find_credit('designers', $id)['name']);
        self::assertSame(['https://example.org', 'https://instagram.com/zora'], credit_links(find_credit('designers', $id)));
        $form = $this->get("/designers/$id")->body;
        self::assertStringContainsString('name="links[1]" inputmode="url" maxlength="500" value="https://instagram.com/zora"', $form);
        self::assertStringContainsString('name="links[2]" inputmode="url" maxlength="500" value=""', $form, 'one empty field for another link');
    }

    #[TestDox('Merge a duplicate on its page: its posters move to the chosen record')]
    public function testMergeOnTheDesignerPage(): void
    {
        $csrf = $this->signedInOwner();
        $poster = self::givenPoster();
        save_poster_designers($poster, ['Zora Beispil']);
        save_poster_designers(self::givenPoster(), ['Zora Beispiel']);
        $from = (int)find_credit_by_name('designers', 'Zora Beispil')['id'];
        $into = (int)find_credit_by_name('designers', 'Zora Beispiel')['id'];

        $taken = $this->post("/designers/$from", ['csrf' => $csrf, 'name' => 'Zora Beispiel']);
        self::assertSame(422, $taken->status);
        self::assertStringContainsString('Zusammenlegen', $taken->body, 'says how to merge');
        $page = $this->get("/designers/$from")->body;
        self::assertStringContainsString('action="/designers/' . $from . '/merge"', $page);
        self::assertStringContainsString('<option value="' . $into . '">Zora Beispiel</option>', $page);

        $merged = $this->post("/designers/$from/merge", ['csrf' => $csrf, 'into' => (string)$into]);

        self::assertSame("/designers/$into", $merged->header('Location'));
        self::assertSame(['Zora Beispiel'], array_column(poster_designers($poster), 'name'));
        self::assertNull(find_credit('designers', $from));
        $this->signOut();
        self::assertSame(403, $this->post("/designers/$into/merge", ['into' => '1'])->status, 'not signed in');
        self::assertNotNull(find_credit('designers', $into));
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

    #[TestDox('Organiser page: lists its posters, each opens full screen to check, and links to the poster')]
    public function testOrganiserPosters(): void
    {
        $this->signedInOwner();
        [$a, $b, $other] = [self::givenPoster(['title' => 'Nacht']), self::givenPoster(['title' => 'Tag']), self::givenPoster(['title' => 'Fremd'])];
        $keyA = self::givenImage($a, 400, 500);
        $keyB = self::givenImage($b, 400, 500);
        save_poster_clients($a, ['SO36']);
        save_poster_clients($b, ['SO36', 'HAU']);
        save_poster_clients($other, ['HAU']);

        $page = $this->get('/clients/' . find_client_by_name('SO36')['id'])->body;

        self::assertStringContainsString('<h2>Plakate (2)</h2>', $page);
        self::assertStringContainsString('<a class="enlarge" href="/file/' . $keyA . '" title="Plakat groß zeigen"><img src="/file/' . $keyA . '"', $page);
        self::assertStringContainsString('<a class="enlarge" href="/file/' . $keyB . '"', $page);
        self::assertStringContainsString('<a href="/poster/' . $a . '">Nacht</a>', $page);
        self::assertStringNotContainsString('Fremd', $page);
        self::assertStringContainsString('<dialog class="viewer"', $page);
    }

    #[TestDox('Designer page: lists their posters the same way')]
    public function testDesignerPosters(): void
    {
        $this->signedInOwner();
        $poster = self::givenPoster(['title' => 'Nacht']);
        self::givenImage($poster, 400, 500);
        save_poster_designers($poster, ['Zora Beispiel']);

        $page = $this->get('/designers/' . find_credit_by_name('designers', 'Zora Beispiel')['id'])->body;

        self::assertStringContainsString('<h2>Plakate (1)</h2>', $page);
        self::assertStringContainsString('<a href="/poster/' . $poster . '">Nacht</a>', $page);
    }

    #[TestDox('Full-screen view: works for every poster on a page, not only the first')]
    public function testViewerForEveryPoster(): void
    {
        self::assertStringContainsString("closest('.enlarge')", (string)file_get_contents(dirname(__DIR__, 2) . '/public/assets/viewer.js'));
    }
}
