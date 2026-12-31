<?php
// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace GeilePlakate\Tests\Web;

use DateTimeImmutable;
use GeilePlakate\Tests\Support\WebTestCase;
use PHPUnit\Framework\Attributes\TestDox;

/** Spec: publishing-queue, the page "Geplant" and the settings of the dates */
final class PlannedPageTest extends WebTestCase
{
    #[TestDox('Poster finished: "Geplant" lists it with its date, and the menu leads there')]
    public function testListsEntriesWithDates(): void
    {
        $this->signedInOwner();
        $poster = self::givenReviewedPoster(['title' => 'Nachtfalter']);
        $date = queue_date(queue_schedule(new DateTimeImmutable())[0]['slot'], 'de');

        $page = $this->get('/planned');

        self::assertSame(200, $page->status);
        self::assertStringContainsString('Nachtfalter', $page->body);
        self::assertStringContainsString(e($date), $page->body);
        self::assertStringContainsString("/poster/$poster", $page->body);
        self::assertStringContainsString('href="/planned" aria-current="page"', $page->body);
        self::assertStringContainsString('href="/planned"', $this->get('/inbox')->body);
    }

    #[TestDox('Switch off: the page says that automatic publishing is off and links to the switch')]
    public function testSaysWhenOff(): void
    {
        $this->signedInOwner();

        self::assertStringContainsString('/settings/channels', $this->get('/planned')->body);
        self::assertStringContainsString('ist aus', $this->get('/planned')->body);
        save_setting('queue_enabled', '1');
        self::assertStringNotContainsString('ist aus', $this->get('/planned')->body);
    }

    #[TestDox('Move to the top: the button puts the last entry first')]
    public function testMoveToTheTop(): void
    {
        $csrf = $this->signedInOwner();
        $a = self::givenReviewedPoster(['spotted_on' => '2025-06-03']);
        $b = self::givenReviewedPoster(['spotted_on' => '2025-06-02']);

        $answer = $this->post('/planned/move', ['csrf' => $csrf, 'item' => "p$b", 'slot' => 'top']);

        self::assertSame('/planned', $answer->header('Location'));
        self::assertSame(["p$b", "p$a"], array_column(queue_schedule(new DateTimeImmutable()), 'key'));
    }

    #[TestDox('Put on a date: the choice of dates moves the entry')]
    public function testPutOnADate(): void
    {
        $csrf = $this->signedInOwner();
        $a = self::givenReviewedPoster(['spotted_on' => '2025-06-03']);
        $b = self::givenReviewedPoster(['spotted_on' => '2025-06-02']);
        $second = queue_schedule(new DateTimeImmutable())[1]['slot']->format('c');
        self::assertStringContainsString('value="' . e($second) . '"', $this->get('/planned')->body);

        $this->post('/planned/move', ['csrf' => $csrf, 'item' => "p$a", 'slot' => $second]);

        self::assertSame(["p$b", "p$a"], array_column(queue_schedule(new DateTimeImmutable()), 'key'));
    }

    #[TestDox('Put on a date: an unknown date is refused')]
    public function testWrongDate(): void
    {
        $csrf = $this->signedInOwner();
        $a = self::givenReviewedPoster();

        self::assertSame(422, $this->post('/planned/move', ['csrf' => $csrf, 'item' => "p$a", 'slot' => 'yesterday'])->status);
        self::assertSame(422, $this->post('/planned/move', ['csrf' => $csrf, 'item' => "p$a", 'slot' => '2020-01-01T17:30:00+00:00'])->status);
    }

    #[TestDox('Take out and put back: listed under "Herausgenommen", then planned again')]
    public function testTakeOutAndPutBack(): void
    {
        $csrf = $this->signedInOwner();
        $a = self::givenReviewedPoster(['title' => 'Nachtfalter']);

        $this->post('/planned/out', ['csrf' => $csrf, 'item' => "p$a"]);
        $page = $this->get('/planned')->body;
        self::assertSame([], queue_schedule(new DateTimeImmutable()));
        self::assertStringContainsString('Herausgenommen', $page);
        self::assertStringContainsString('Nachtfalter', $page);

        $this->post('/planned/back', ['csrf' => $csrf, 'item' => "p$a"]);
        self::assertSame(["p$a"], array_column(queue_schedule(new DateTimeImmutable()), 'key'));
    }

    #[TestDox('Caption: each entry shows the text of its post, with the number it will get')]
    public function testShowsTheCaption(): void
    {
        $this->signedInOwner();
        $poster = self::givenReviewedPoster(['title' => 'Nachtfalter']);
        self::givenTag($poster, 'occasion.music', confirmed: true);
        save_setting('last_public_no', '41');

        $page = $this->get('/planned')->body;

        self::assertStringContainsString('Beitragstext', $page);
        // The test server's own address is http, so the link stays a path here; SocialCaptionTest covers the full link.
        self::assertStringContainsString('Know the designer? Let us know: /en/42', $page);
        self::assertStringContainsString('#GigPoster', $page);
    }

    #[TestDox('Nothing planned: the page says so')]
    public function testEmpty(): void
    {
        $this->signedInOwner();

        self::assertStringContainsString('Nichts geplant', $this->get('/planned')->body);
    }

    #[TestDox('Other dates: the owner sets only Wednesday at 12:00 and turns automatic publishing on')]
    public function testSettings(): void
    {
        $csrf = $this->signedInOwner();
        self::assertStringContainsString('/settings/channels', $this->get('/settings')->body);
        self::assertSame(200, $this->get('/settings/channels')->status);

        $this->post('/settings/channels', ['csrf' => $csrf, 'queue_enabled' => '1', 'days[0]' => '3', 'time' => '12:00']);

        self::assertTrue(queue_enabled());
        self::assertSame([['day' => 3, 'time' => '12:00']], queue_slots());
        $this->post('/settings/channels', ['csrf' => $csrf, 'days[0]' => '2', 'days[1]' => '4', 'time' => '18:30']);
        self::assertFalse(queue_enabled());
        self::assertSame(QUEUE_DEFAULT_SLOTS, queue_slots());
    }

    #[TestDox('Other dates: no day or a wrong time is refused and changes nothing')]
    public function testSettingsRefused(): void
    {
        $csrf = $this->signedInOwner();

        self::assertSame(422, $this->post('/settings/channels', ['csrf' => $csrf, 'time' => '18:30'])->status);
        self::assertSame(422, $this->post('/settings/channels', ['csrf' => $csrf, 'days[0]' => '2', 'time' => '25:00'])->status);
        self::assertSame(QUEUE_DEFAULT_SLOTS, queue_slots());
    }

    #[TestDox('Signed out: the page and its buttons need the owner')]
    public function testNeedsOwner(): void
    {
        self::assertSame('/login', $this->get('/planned')->header('Location'));
        self::assertSame(403, $this->post('/planned/move', ['item' => 'p1', 'slot' => 'top'])->status);
    }
}
