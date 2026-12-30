<?php
// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace GeilePlakate\Tests\Web;

use GeilePlakate\Tests\Support\WebTestCase;
use PHPUnit\Framework\Attributes\TestDox;

/** Spec: poster-tagging, the review page */
final class PosterReviewTest extends WebTestCase
{
    #[TestDox('Title field: a hint says to write the title in normal case, not in capitals')]
    public function testTitleHint(): void
    {
        $this->signedInOwner();
        $poster = self::givenPoster();

        self::assertMatchesRegularExpression('~<input name="title"[^>]*>(<small[^>]*>[^<]*(<button[^<]*</button>)?</small>)?<small class="meta">Kein Uppercase:[^<]*NACHT UND NEBEL[^<]*</small></label>~u', $this->get("/poster/$poster/edit")->body);
    }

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

    #[TestDox('Save a change at once: the tag the owner picked is kept, an untouched AI suggestion stays a suggestion')]
    public function testSaveAChangeAtOnce(): void
    {
        $csrf = $this->signedInOwner();
        $poster = self::givenPoster();
        self::givenTag($poster, 'occasion.music', confirmed: false);
        $film = self::tagId('occasion.film');

        $answer = $this->post("/poster/$poster/confirm", ['csrf' => $csrf, 'family' => 'occasion',
            'tags[0]' => (string)$film, 'keep[0]' => (string)self::tagId('occasion.music')]);

        self::assertSame(200, $answer->status);
        self::assertEquals([
            self::tagId('occasion.music') => ['source' => 'ai', 'confirmed' => false],
            $film => ['source' => 'owner', 'confirmed' => true],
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

        self::assertStringContainsString('name="clients[0]" value="SO36 &lt;Kreuzberg&gt;" checked>',
            $this->get("/poster/$poster")->body);

        $this->post("/poster/$poster", ['csrf' => $csrf, 'clients[1]' => 'HAU', 'done' => '1']);

        self::assertSame(['HAU'], array_column(poster_clients($poster), 'name'));
        $list = $this->get('/clients')->body;
        self::assertStringContainsString('>HAU</a>', $list);
        $id = (int)find_client_by_name('HAU')['id'];
        $this->post("/clients/$id", ['csrf' => $csrf, 'name' => 'HAU Hebbel am Ufer', 'links[0]' => 'hebbel-am-ufer.de']);
        self::assertSame('https://hebbel-am-ufer.de', find_credit('clients', $id)['url']);
        self::assertStringContainsString('HAU Hebbel am Ufer', $this->get("/poster/$poster")->body);
    }

    #[TestDox('Move on from the texts: title and sentence are saved, the poster stays in the Inbox')]
    public function testConfirmTexts(): void
    {
        $csrf = $this->signedInOwner();
        $poster = self::givenPoster();
        self::givenAiAnswer($poster, ['title' => 'Nackt', 'venue' => 'Kanal']);

        $texts = $this->post("/poster/$poster/confirm", ['csrf' => $csrf, 'title' => 'Nacht', 'venue' => 'Kanal']);
        $sentence = $this->post("/poster/$poster/confirm", ['csrf' => $csrf, 'note_de' => 'Ein Satz.', 'note_en' => '']);

        self::assertTrue($texts->json()['ok']);
        self::assertTrue($sentence->json()['ok']);
        $saved = find_poster($poster);
        self::assertSame(['Nacht', null, 'Ein Satz.', 'inbox', null],
            [$saved['title'], $saved['venue'], $saved['note_de'], $saved['status'], $saved['reviewed_at']]);
    }

    #[TestDox('Move on with an unknown Kiez: the answer says so, and the rest is saved')]
    public function testConfirmUnknownKiez(): void
    {
        $csrf = $this->signedInOwner();
        $poster = self::givenPoster();

        $answer = $this->post("/poster/$poster/confirm", ['csrf' => $csrf, 'place' => 'Atlantis', 'designers[0]' => 'Studio Nord']);

        self::assertSame(422, $answer->status);
        self::assertStringContainsString('Atlantis', $answer->json()['error']);
        self::assertSame(['Studio Nord'], array_column(poster_designers($poster), 'name'));
    }

    #[TestDox('AI answers while the poster is open, then Save: its texts and suggestions are kept, own entries too')]
    public function testSavedAfterTheAnswerArrived(): void
    {
        $csrf = $this->signedInOwner();
        $poster = self::givenPoster(['ai_status' => 'waiting']);
        $form = ['csrf' => $csrf, 'ai_run' => self::aiRunOf($this->get("/poster/$poster")->body), 'title' => '', 'venue' => 'Hof', 'alt_text' => ''];
        self::givenArrivedAnswer($poster);

        $this->post("/poster/$poster", $form + ['save' => '1']);

        $page = $this->get("/poster/$poster")->body;
        self::assertStringContainsString('name="title" value="Sommerfest"', $page);
        self::assertStringContainsString('name="venue" value="Hof"', $page);
        self::assertSame([self::tagId('occasion.music') => ['source' => 'ai', 'confirmed' => false]], poster_tag_state($poster));
    }

    #[TestDox('AI answers while the poster is open, then Done: the poster stays open and shows the new suggestions')]
    public function testDoneAfterTheAnswerArrived(): void
    {
        $csrf = $this->signedInOwner();
        $poster = self::givenPoster(['ai_status' => 'waiting']);
        $form = ['csrf' => $csrf, 'ai_run' => self::aiRunOf($this->get("/poster/$poster")->body), 'title' => ''];
        self::givenArrivedAnswer($poster);

        $answer = $this->post("/poster/$poster", $form + ['done' => '1']);

        self::assertSame("/poster/$poster", $answer->header('Location'));
        self::assertSame('inbox', find_poster($poster)['status']);
        $page = $this->get("/poster/$poster")->body;
        self::assertStringContainsString('Inzwischen sind KI-Vorschläge gekommen', $page);
        $this->post("/poster/$poster", ['ai_run' => self::aiRunOf($page), 'title' => 'Sommerfest'] + $form + ['done' => '1']);
        self::assertSame('tagged', find_poster($poster)['status'], 'once the suggestions were shown');
    }

    #[TestDox('AI answers while the poster is open, then move on: suggestions the page did not show are kept')]
    public function testMovedOnAfterTheAnswerArrived(): void
    {
        $csrf = $this->signedInOwner();
        $poster = self::givenPoster(['ai_status' => 'waiting']);
        $run = self::aiRunOf($this->get("/poster/$poster")->body);
        self::givenArrivedAnswer($poster);

        $this->post("/poster/$poster/confirm", ['csrf' => $csrf, 'ai_run' => $run, 'family' => 'occasion']);

        self::assertArrayHasKey(self::tagId('occasion.music'), poster_tag_state($poster));
    }

    #[TestDox('Organiser read by the AI, saved without Done: it stays a suggestion, so a better reading replaces it')]
    public function testOrganiserStaysASuggestion(): void
    {
        $csrf = $this->signedInOwner();
        $poster = self::givenPoster();
        self::givenAiAnswer($poster, ['organiser' => 'S036']);

        $this->post("/poster/$poster", ['csrf' => $csrf, 'suggested_client' => 'S036', 'clients[0]' => 'S036', 'clients[1]' => '']);
        self::givenAiAnswer($poster, ['organiser' => 'SO36']);

        self::assertSame(['SO36'], client_names($poster));
        self::assertSame(0, self::countRows('organisers'));
        $this->post("/poster/$poster", ['csrf' => $csrf, 'suggested_client' => 'SO36', 'clients[0]' => 'SO36', 'done' => '1']);
        self::assertSame(['SO36'], array_column(poster_clients($poster), 'name'), 'a record with Done');
    }

    #[TestDox('Organiser read by the AI, unticked and saved: it does not come back, but another reading is offered')]
    public function testUntickedOrganiserStaysAway(): void
    {
        $csrf = $this->signedInOwner();
        $poster = self::givenPoster();
        self::givenAiAnswer($poster, ['organiser' => 'S036']);
        self::assertStringContainsString('name="suggested_client" value="S036"', $this->get("/poster/$poster")->body);

        $this->post("/poster/$poster", ['csrf' => $csrf, 'suggested_client' => 'S036', 'clients[1]' => '']);

        self::assertSame([], client_names($poster));
        self::givenAiAnswer($poster, ['organiser' => 's036']);
        self::assertSame([], client_names($poster), 'read the same way again');
        self::givenAiAnswer($poster, ['organiser' => 'SO36']);
        self::assertSame(['SO36'], client_names($poster));
    }

    #[TestDox('Organiser corrected: the search finds the poster by the new name only')]
    public function testSearchAfterCorrection(): void
    {
        $csrf = $this->signedInOwner();
        $poster = self::givenPoster();
        self::givenAiAnswer($poster, ['organiser' => 'S036']);

        $this->post("/poster/$poster", ['csrf' => $csrf, 'suggested_client' => 'S036', 'clients[1]' => 'SO36', 'done' => '1']);

        self::assertSame(1, count_posters('tagged', [], 'SO36'));
        self::assertSame(0, count_posters('tagged', [], 'S036'));
    }

    private static function aiRunOf(string $page): string
    {
        self::assertSame(1, preg_match('~name="ai_run" value="(\d+)"~', $page, $m), 'The form does not say which answer it shows');
        return $m[1];
    }

    /** The AI answers for a poster, as the cron job stores it. */
    private static function givenArrivedAnswer(int $poster): void
    {
        self::givenImage($poster, 40, 50);
        $answer = json_encode(['occasion' => ['occasion.music'], 'title' => 'Sommerfest', 'venue' => 'Kanal']);
        self::assertNull(ai_suggest($poster, static fn() => ['raw' => $answer, 'ms' => 1, 'http' => 200, 'cost' => 0.01]));
    }

    #[TestDox('Finished without an occasion: it is saved, and the form points to the group')]
    public function testMissingOccasion(): void
    {
        $csrf = $this->signedInOwner();
        $poster = self::givenPoster();

        $this->post("/poster/$poster", ['csrf' => $csrf, 'done' => '1']);

        self::assertSame('tagged', find_poster($poster)['status']);
        self::assertSame(1, preg_match('~<p class="hint">[^<]*Anlass~', $this->get("/poster/$poster/edit")->body));
    }

    #[TestDox('Tag edited on its page: the new names are saved')]
    public function testEditTag(): void
    {
        $csrf = $this->signedInOwner();
        $tag = self::tagId('occasion.music');

        $this->post("/vocabulary/tag/$tag", ['csrf' => $csrf, 'name_de' => 'Konzerte', 'name_en' => 'Gigs', 'definition' => 'Livemusik']);

        self::assertSame(['Konzerte', 'Gigs', 'Livemusik', null],
            array_values(array_intersect_key(find_tag($tag), array_flip(['name_de', 'name_en', 'definition', 'retired_at']))));
    }

    #[TestDox('Finished poster: a button asks the AI again; confirmed tags stay, then the form opens')]
    public function testSuggestForAFinishedPoster(): void
    {
        $csrf = $this->signedInOwner();
        save_setting('ai_enabled', '0');
        $poster = self::givenPoster(['status' => 'tagged', 'reviewed_at' => gmdate('Y-m-d H:i:s'), 'title' => 'Nacht']);
        self::givenTag($poster, 'occasion.music', confirmed: true);

        $page = $this->get("/poster/$poster")->body;
        self::assertStringContainsString('<form method="post" action="/poster/' . $poster . '/suggest" id="suggest">', $page);
        self::assertStringContainsString('data-busy="Schlage vor …">KI-Vorschläge anfordern</button>', $page);

        $answer = $this->post("/poster/$poster/suggest", ['csrf' => $csrf]);

        self::assertSame("/poster/$poster/edit", $answer->header('Location'));
        self::assertTrue(poster_tag_state($poster)[self::tagId('occasion.music')]['confirmed']);
        self::assertSame('tagged', find_poster($poster)['status']);
        self::assertStringContainsString('KI-Vorschläge fehlgeschlagen', $this->get("/poster/$poster/edit")->body);
        self::assertSame(405, $this->get("/poster/$poster/suggest")->status);
        self::assertSame(400, $this->post("/poster/$poster/suggest", [])->status, 'without the form key');
    }

    #[TestDox('New AI suggestions for a finished poster: offered unticked, named at the top; a differing text can be taken over')]
    public function testNewSuggestionsAsAnOffer(): void
    {
        $this->signedInOwner();
        $poster = self::givenPoster(['status' => 'tagged', 'reviewed_at' => gmdate('Y-m-d H:i:s'), 'ai_status' => 'done', 'title' => 'Nacht']);
        self::givenTag($poster, 'occasion.music', confirmed: true);
        self::givenTag($poster, 'type.grotesk', confirmed: false);
        self::givenTag($poster, 'img.photo', confirmed: false);
        self::givenAiAnswer($poster, ['title' => 'Nachtschicht']);

        $page = $this->get("/poster/$poster/edit")->body;

        self::assertStringContainsString('<p class="hint">Neue KI-Vorschläge in: Schriftart, Bildsprache. Antippen, um sie zu übernehmen.</p>', $page);
        self::assertStringContainsString('value="' . self::tagId('type.grotesk') . '"><span>Serifenlos <i>AI</i>', $page, 'not ticked');
        self::assertStringContainsString('value="' . self::tagId('occasion.music') . '" checked>', $page);
        self::assertStringContainsString('<small>KI-Fassung: Nachtschicht <button type="button" class="link" data-take="title" data-text="Nachtschicht">Übernehmen</button></small>', $page);
        self::assertStringContainsString(asset('take.js'), $page);
        self::assertFileExists(dirname(__DIR__, 2) . '/public/assets/take.js');
    }
}
