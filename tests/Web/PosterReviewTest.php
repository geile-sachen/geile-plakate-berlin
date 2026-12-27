<?php
// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace GeilePlakate\Tests\Web;

use GeilePlakate\Tests\Support\WebTestCase;
use PHPUnit\Framework\Attributes\TestDox;

/** Spec: poster-tagging, the review page */
final class PosterReviewTest extends WebTestCase
{
    #[TestDox('Unknown Kiez: the rest is saved and the poster stays open')]
    public function testUnknownKiez(): void
    {
        $csrf = $this->signedInOwner();
        $poster = self::givenPoster();

        $answer = $this->post("/poster/$poster", ['csrf' => $csrf, 'title' => 'Nacht', 'place' => 'Atlantis', 'done' => '1']);

        self::assertSame("/poster/$poster", $answer->header('Location'));
        self::assertStringContainsString('Atlantis', $this->get("/poster/$poster")->body);
        self::assertSame('inbox', find_poster($poster)['status']);
        self::assertSame('Nacht', find_poster($poster)['title']);
    }

    #[TestDox('Kiez chosen from the list: it is saved')]
    public function testKiezChosen(): void
    {
        $csrf = $this->signedInOwner();
        $poster = self::givenPoster();

        $this->post("/poster/$poster", ['csrf' => $csrf, 'place' => 'Reuterplatz (Neukölln)', 'done' => '1']);

        self::assertSame('tagged', find_poster($poster)['status']);
        self::assertStringContainsString('value="Reuterplatz (Neukölln)"><small>', $this->get("/poster/$poster/edit")->body);
    }

    #[TestDox('Tagged before the AI answered: no request is promised')]
    public function testTaggedBeforeTheAi(): void
    {
        $this->signedInOwner();
        $poster = self::givenPoster(['status' => 'tagged', 'ai_status' => 'waiting']);

        self::assertStringContainsString('Ohne KI-Vorschläge getaggt', $this->get("/poster/$poster/edit")->body);
    }

    #[TestDox('Waiting for the answer: the suggest button carries its waiting text and the page loads the spinner script')]
    public function testWaitingForTheAnswer(): void
    {
        $this->signedInOwner();
        $page = $this->get('/poster/' . self::givenPoster())->body;

        self::assertStringContainsString('data-busy="Schlage vor …"', $page);
        self::assertStringContainsString('<script src="' . asset('busy.js') . '" defer></script>', $page);
        self::assertFileExists(dirname(__DIR__, 2) . '/public/assets/busy.js');
    }

    #[TestDox('Unsaved changes before asking again: they are saved, and suggestions left ticked stay suggestions')]
    public function testSavedBeforeSuggesting(): void
    {
        $csrf = $this->signedInOwner();
        save_setting('ai_enabled', '0');
        $poster = self::givenPoster();
        self::givenTag($poster, 'occasion.music', confirmed: false);

        $answer = $this->post("/poster/$poster", ['csrf' => $csrf, 'title' => 'Nacht', 'suggest' => '1',
            'tags[0]' => (string)self::tagId('occasion.music'), 'tags[1]' => (string)self::tagId('type.grotesk')]);

        self::assertSame("/poster/$poster", $answer->header('Location'));
        self::assertSame('Nacht', find_poster($poster)['title']);
        self::assertSame('inbox', find_poster($poster)['status']);
        self::assertFalse(poster_tag_state($poster)[self::tagId('occasion.music')]['confirmed']);
        self::assertTrue(poster_tag_state($poster)[self::tagId('type.grotesk')]['confirmed']);
        self::assertStringContainsString('KI-Vorschläge fehlgeschlagen', $this->get("/poster/$poster")->body);
    }

    #[TestDox('Unusable entry before asking again: the rest is saved and no request is sent')]
    public function testUnusableEntryBeforeSuggesting(): void
    {
        $csrf = $this->signedInOwner();
        save_setting('ai_enabled', '0');
        $poster = self::givenPoster();

        $this->post("/poster/$poster", ['csrf' => $csrf, 'title' => 'Nacht', 'place' => 'Atlantis', 'suggest' => '1']);
        $page = $this->get("/poster/$poster")->body;

        self::assertSame('Nacht', find_poster($poster)['title']);
        self::assertStringContainsString('Atlantis', $page);
        self::assertStringNotContainsString('KI-Vorschläge fehlgeschlagen', $page);
    }

    #[TestDox('German interface: the tag rules are in German')]
    public function testGermanRules(): void
    {
        $this->signedInOwner();
        $page = $this->get('/poster/' . self::givenPoster())->body;

        self::assertStringContainsString('genau 1', $page);
        self::assertStringNotContainsString('exactly one', $page);
    }

    #[TestDox('AI reads something else than the approved text: both are shown')]
    public function testAiReadsSomethingElse(): void
    {
        $this->signedInOwner();
        $poster = self::givenPoster(['status' => 'tagged', 'reviewed_at' => '2026-12-22 10:00:00', 'title' => 'Sommerfest']);
        self::givenAiAnswer($poster, ['title' => '<b>Sommerfeld']);

        $page = $this->get("/poster/$poster/edit")->body;

        self::assertStringContainsString('name="title" value="Sommerfest"', $page);
        self::assertStringContainsString('KI-Fassung: &lt;b&gt;Sommerfeld', $page);
    }

    #[TestDox('Second page of a filtered list: the filter stays')]
    public function testSecondPageOfAFilteredList(): void
    {
        $this->signedInOwner();
        $tag = self::tagId('occasion.music');
        for ($i = 0; $i <= LIST_PAGE; $i++) {
            self::givenTag(self::givenPoster(['status' => 'tagged']), 'occasion.music', confirmed: true);
        }

        $first = $this->get("/collection?tag%5B%5D=$tag")->body;
        self::assertStringContainsString('(' . (LIST_PAGE + 1) . ')', $first);
        self::assertSame(1, preg_match('~href="(/collection\?tag[^"]*page=2)"~', $first, $m));

        self::assertSame(1, substr_count($this->get(html_entity_decode($m[1]))->body, '<li><a href="/poster/'));
    }

    #[TestDox('Confirm one category: its ticked tags are confirmed, other categories stay suggestions')]
    public function testConfirmOneCategory(): void
    {
        $csrf = $this->signedInOwner();
        $poster = self::givenPoster();
        self::givenTag($poster, 'occasion.music', confirmed: false);
        self::givenTag($poster, self::otherFamilyTag(), confirmed: false);
        $festival = self::tagId('occasion.film');

        $answer = $this->post("/poster/$poster/confirm", ['csrf' => $csrf, 'family' => 'occasion',
            'tags[0]' => (string)$festival, 'tags[1]' => (string)self::tagId(self::otherFamilyTag())]);

        self::assertSame(200, $answer->status);
        self::assertEquals([
            $festival => ['source' => 'owner', 'confirmed' => true],
            self::tagId(self::otherFamilyTag()) => ['source' => 'ai', 'confirmed' => false],
        ], poster_tag_state($poster));
    }

    #[TestDox('Confirm a category of a poster in the Inbox: it stays in the Inbox')]
    public function testConfirmKeepsPosterInInbox(): void
    {
        $csrf = $this->signedInOwner();
        $poster = self::givenPoster();
        self::givenTag($poster, 'occasion.music', confirmed: false);

        $this->post("/poster/$poster/confirm", ['csrf' => $csrf, 'family' => 'occasion', 'tags[0]' => (string)self::tagId('occasion.music')]);

        self::assertTrue(poster_tag_state($poster)[self::tagId('occasion.music')]['confirmed']);
        self::assertSame('inbox', find_poster($poster)['status']);
        self::assertNull(find_poster($poster)['reviewed_at']);
    }

    #[TestDox('Confirm without the form token, or an unknown category: nothing changes')]
    public function testConfirmRefused(): void
    {
        $csrf = $this->signedInOwner();
        $poster = self::givenPoster();
        self::givenTag($poster, 'occasion.music', confirmed: false);

        self::assertSame(400, $this->post("/poster/$poster/confirm", ['family' => 'occasion'])->status);
        self::assertSame(404, $this->post("/poster/$poster/confirm", ['csrf' => $csrf, 'family' => 'nonsense'])->status);
        self::assertCount(1, poster_tag_state($poster));
    }

    #[TestDox('Poster not reviewed yet: it opens step by step; a reviewed one shows all categories')]
    public function testStepsOnlyBeforeTheFirstReview(): void
    {
        $this->signedInOwner();

        self::assertStringContainsString(' data-steps>', $this->get('/poster/' . self::givenPoster())->body);
        self::assertStringNotContainsString(' data-steps>', $this->get('/poster/' . self::givenReviewedPoster())->body);
    }

    private static function otherFamilyTag(): string
    {
        return (string)db()->query("SELECT tag_key FROM tags WHERE family_key <> 'occasion' ORDER BY id LIMIT 1")->fetchColumn();
    }

    #[TestDox('Observations from the AI: shown on the review page, with an empty field for the sentence')]
    public function testObservationsShown(): void
    {
        $this->signedInOwner();
        $poster = self::givenPoster(['ai_status' => 'done']);
        self::insert('ai_runs', ['poster_id' => $poster, 'model' => 'test/model', 'prompt_version' => 'test', 'started_at' => gmdate('Y-m-d H:i:s'),
            'parsed' => json_encode(['tags' => [], 'text' => [], 'observations' => ['Die Ziffer füllt die Fläche', 'Gelb auf <Grau>']])]);

        $page = $this->get("/poster/$poster")->body;

        self::assertStringContainsString('<li>Die Ziffer füllt die Fläche</li>', $page);
        self::assertStringContainsString('<li>Gelb auf &lt;Grau&gt;</li>', $page);
        self::assertStringContainsString('<textarea name="note_de"', $page);
        self::assertStringContainsString('<textarea name="note_en"', $page);
    }

    #[TestDox('Sentence written: saved in both languages and shown to visitors; left empty, there is none')]
    public function testSentenceSaved(): void
    {
        $csrf = $this->signedInOwner();
        $poster = self::givenPoster();
        $empty = self::givenPoster();

        $this->post("/poster/$poster", ['csrf' => $csrf, 'note_de' => "  Ein Satz.\r\n", 'note_en' => 'One sentence.', 'done' => '1']);
        $this->post("/poster/$empty", ['csrf' => $csrf, 'note_de' => '', 'done' => '1']);

        self::assertSame('Ein Satz.', poster_public_facts(find_poster($poster), 'de')['note']);
        self::assertSame('One sentence.', poster_public_facts(find_poster($poster), 'en')['note']);
        self::assertSame('', poster_public_facts(find_poster($empty), 'de')['note']);
        self::assertStringContainsString('Ein Satz.', $this->get("/poster/$poster")->body, 'on the finished poster page');
    }

    #[TestDox('Organisers on the review page: what the AI read comes first; saved names become records with their own page')]
    public function testOrganisers(): void
    {
        $csrf = $this->signedInOwner();
        $poster = self::givenPoster(['ai_status' => 'done']);
        self::givenAiAnswer($poster, ['organiser' => 'SO36 <Kreuzberg>']);

        self::assertStringContainsString('name="organisers[0]" list="organisers" autocomplete="off" maxlength="190" aria-label="Veranstalter 1" value="SO36 &lt;Kreuzberg&gt;"',
            $this->get("/poster/$poster")->body);

        $this->post("/poster/$poster", ['csrf' => $csrf, 'organisers[0]' => 'HAU', 'organisers[1]' => '', 'done' => '1']);

        self::assertSame(['HAU'], array_column(poster_organisers($poster), 'name'));
        $list = $this->get('/organisers')->body;
        self::assertStringContainsString('>HAU</a>', $list);
        $id = (int)find_organiser_by_name('HAU')['id'];
        $this->post("/organisers/$id", ['csrf' => $csrf, 'name' => 'HAU Hebbel am Ufer', 'url' => 'hebbel-am-ufer.de']);
        self::assertSame('https://hebbel-am-ufer.de', find_organiser($id)['url']);
        self::assertStringContainsString('HAU Hebbel am Ufer', $this->get("/poster/$poster")->body);
    }
}
