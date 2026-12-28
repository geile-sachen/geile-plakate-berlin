<?php
// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace GeilePlakate\Tests\Web;

use CURLFile;
use GeilePlakate\Tests\Support\WebTestCase;
use PHPUnit\Framework\Attributes\TestDox;

/** Spec: poster-publishing, the pages of the owner */
final class PosterPublishingPageTest extends WebTestCase
{
    #[TestDox('Publish: the owner checks the poster, publishes it and sees its number')]
    public function testPublish(): void
    {
        $csrf = $this->signedInOwner();
        $poster = self::givenReviewedPoster();

        self::assertStringContainsString("/poster/$poster/publish", $this->get("/poster/$poster")->body);
        self::assertStringContainsString('Nacht', $this->get("/poster/$poster/publish")->body);
        $answer = $this->post("/poster/$poster/publish", ['csrf' => $csrf]);

        self::assertSame("/poster/$poster", $answer->header('Location'));
        $page = $this->get("/poster/$poster")->body;
        self::assertStringContainsString('Nr. 1', $page);
        self::assertStringContainsString("/poster/$poster/take-down", $page);
        self::assertStringContainsString('Nr. 1', $this->get('/collection')->body);
    }

    #[TestDox('Take down: the poster is no longer public')]
    public function testTakeDown(): void
    {
        $csrf = $this->signedInOwner();
        $poster = self::givenReviewedPoster();
        publish_poster($poster);

        $this->post("/poster/$poster/take-down", ['csrf' => $csrf]);

        self::assertSame(0, (int)find_poster($poster)['is_public']);
        self::assertStringContainsString("/poster/$poster/publish", $this->get("/poster/$poster")->body);
    }

    #[TestDox('Still in the Inbox: no button, and a direct request is refused')]
    public function testStillInTheInbox(): void
    {
        $csrf = $this->signedInOwner();
        $poster = self::givenPoster();
        self::givenImage($poster, 400, 500);

        self::assertStringNotContainsString("/poster/$poster/publish", $this->get("/poster/$poster")->body);
        self::assertSame(422, $this->post("/poster/$poster/publish", ['csrf' => $csrf])->status);
        self::assertSame(0, (int)find_poster($poster)['is_public']);
    }

    #[TestDox('Check before publishing: organisers and the sentence in both languages are shown, their absence is no gap')]
    public function testPreviewShowsOrganisersAndSentence(): void
    {
        $this->signedInOwner();
        $poster = self::givenReviewedPoster(['note_de' => 'Ein <Satz>.', 'note_en' => 'One sentence.']);
        save_poster_organisers($poster, ['HAU']);

        $page = $this->get("/poster/$poster/publish")->body;
        self::assertStringContainsString('<dd>HAU</dd>', $page);
        self::assertStringContainsString('<dd>Ein &lt;Satz&gt;.</dd>', $page);
        self::assertStringContainsString('<dd>One sentence.</dd>', $page);

        self::assertStringNotContainsString('Veranstalter</li>', $this->get('/poster/' . self::givenReviewedPoster() . '/publish')->body);
    }

    #[TestDox('Missing facts: they are listed and publishing is still possible')]
    public function testMissingFacts(): void
    {
        $this->signedInOwner();
        $poster = self::givenReviewedPoster(['title' => '', 'spotted_source' => 'upload']);

        $page = $this->get("/poster/$poster/publish")->body;

        self::assertSame(1, preg_match('~<ul class="missing">(.*?)</ul>~', $page, $m));
        foreach (['Titel', 'Ort', 'Aufnahmedatum'] as $fact) {
            self::assertStringContainsString("<li>$fact</li>", $m[1]);
        }
        self::assertStringContainsString('Ohne Titel', $page);
        self::assertStringContainsString('<button>', $page);
    }

    #[TestDox('Very recent photo: the owner is reminded, but not for an older one')]
    public function testVeryRecentPhoto(): void
    {
        $this->signedInOwner();
        $recent = self::givenReviewedPoster(['spotted_on' => date('Y-m-d', strtotime('-1 day'))]);
        $older = self::givenReviewedPoster(['spotted_on' => date('Y-m-d', strtotime('-4 days'))]);

        self::assertStringContainsString('class="hint recent"', $this->get("/poster/$recent/publish")->body);
        self::assertStringNotContainsString('class="hint recent"', $this->get("/poster/$older/publish")->body);
    }

    #[TestDox('Without session or form token: refused, nothing changes')]
    public function testWithoutSessionOrToken(): void
    {
        $poster = self::givenReviewedPoster();
        self::assertSame(403, $this->post("/poster/$poster/publish")->status);

        $this->signedInOwner();
        self::assertSame(400, $this->post("/poster/$poster/publish")->status);
        self::assertSame(400, $this->post("/poster/$poster/take-down")->status);
        self::assertSame(0, (int)find_poster($poster)['is_public']);
    }

    #[TestDox('Image replaced after publishing: new web images are made')]
    public function testImageReplaced(): void
    {
        $csrf = $this->signedInOwner();
        $poster = self::givenReviewedPoster();
        publish_poster($poster);
        $before = poster_file($poster, 'web_l')['storage_key'];
        $image = imagecreatetruecolor(800, 600);
        $path = TEST_DIR . '/new.jpg';
        imagejpeg($image, $path);

        $answer = $this->post("/poster/$poster/replace", ['csrf' => $csrf, 'original' => new CURLFile($path, 'image/jpeg')])->json();

        self::assertTrue($answer['ok']);
        self::assertNotSame($before, poster_file($poster, 'web_l')['storage_key']);
        self::assertSame(800, (int)poster_file($poster, 'web_l')['width']);
        self::assertNotNull(poster_file($poster, 'web_s'));
    }
}
