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
        self::assertStringContainsString('value="Reuterplatz (Neukölln)"><small>', $this->get("/poster/$poster")->body);
    }

    #[TestDox('Tagged before the AI answered: no request is promised')]
    public function testTaggedBeforeTheAi(): void
    {
        $this->signedInOwner();
        $poster = self::givenPoster(['status' => 'tagged', 'ai_status' => 'waiting']);

        self::assertStringContainsString('Ohne KI-Vorschläge getaggt', $this->get("/poster/$poster")->body);
    }

    #[TestDox('Waiting for the answer: the suggest button carries its waiting text and the page loads the spinner script')]
    public function testWaitingForTheAnswer(): void
    {
        $this->signedInOwner();
        $page = $this->get('/poster/' . self::givenPoster())->body;

        self::assertStringContainsString('data-busy="Schlage vor …"', $page);
        self::assertStringContainsString('<script src="/assets/busy.js" defer></script>', $page);
        self::assertFileExists(dirname(__DIR__, 2) . '/public/assets/busy.js');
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

        $page = $this->get("/poster/$poster")->body;

        self::assertStringContainsString('name="title" value="Sommerfest"', $page);
        self::assertStringContainsString('KI-Fassung: &lt;b&gt;Sommerfeld', $page);
    }

    #[TestDox('Second page of a filtered list: the filter stays')]
    public function testSecondPageOfAFilteredList(): void
    {
        $this->signedInOwner();
        $tag = self::tagId('occasion.club');
        for ($i = 0; $i <= LIST_PAGE; $i++) {
            self::givenTag(self::givenPoster(['status' => 'tagged']), 'occasion.club', confirmed: true);
        }

        $first = $this->get("/tagged?tag%5B%5D=$tag")->body;
        self::assertStringContainsString('(' . (LIST_PAGE + 1) . ')', $first);
        self::assertSame(1, preg_match('~href="(/tagged\?tag[^"]*page=2)"~', $first, $m));

        self::assertSame(1, substr_count($this->get(html_entity_decode($m[1]))->body, '<li><a href="/poster/'));
    }
}
