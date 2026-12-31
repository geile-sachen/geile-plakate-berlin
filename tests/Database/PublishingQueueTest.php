<?php
// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace GeilePlakate\Tests\Database;

use DateTimeImmutable;
use DateTimeZone;
use GeilePlakate\Tests\Support\DatabaseTestCase;
use PHPUnit\Framework\Attributes\TestDox;

/** Spec: publishing-queue */
final class PublishingQueueTest extends DatabaseTestCase
{
    /** Monday, 5 January 2026, 12:00 in Berlin. */
    private static function monday(string $time = '12:00'): DateTimeImmutable
    {
        return new DateTimeImmutable("2026-01-05 $time", new DateTimeZone('Europe/Berlin'));
    }

    /** @return list<string> the keys of the queue in order */
    private static function order(?DateTimeImmutable $now = null): array
    {
        return array_column(queue_schedule($now ?? self::monday()), 'key');
    }

    /** @return list<string> the dates of the queue in Berlin time */
    private static function dates(?DateTimeImmutable $now = null): array
    {
        return array_map(static fn($item) => $item['slot']->setTimezone(new DateTimeZone('Europe/Berlin'))->format('D Y-m-d H:i'),
            queue_schedule($now ?? self::monday()));
    }

    #[TestDox('Poster finished: it is in the queue with a date')]
    public function testPosterFinished(): void
    {
        $poster = self::givenReviewedPoster();
        self::givenPoster(['status' => 'inbox']);

        self::assertSame(["p$poster"], self::order());
    }

    #[TestDox('Series not finished: a series with a motif in the Inbox is not in the queue')]
    public function testSeriesNotFinished(): void
    {
        $a = self::givenReviewedPoster();
        $b = self::givenPoster(['status' => 'inbox']);
        link_posters($a, $b);

        self::assertSame([], self::order());
    }

    #[TestDox('Series finished: three finished motifs take one place')]
    public function testSeriesFinished(): void
    {
        [$a, $b, $c] = [self::givenReviewedPoster(), self::givenReviewedPoster(), self::givenReviewedPoster()];
        link_posters($a, $b);
        link_posters($a, $c);

        $series = (int)find_poster($a)['series_id'];
        self::assertSame(["s$series"], self::order());
        self::assertSame($a, queue_schedule(self::monday())[0]['first']);
    }

    #[TestDox('Published by hand: the poster leaves the queue')]
    public function testPublishedByHand(): void
    {
        $poster = self::givenReviewedPoster();
        publish_poster($poster);

        self::assertSame([], self::order());
    }

    #[TestDox('Taken down: a poster that was online does not come back')]
    public function testTakenDown(): void
    {
        $poster = self::givenReviewedPoster();
        publish_poster($poster);
        take_down_poster($poster);

        self::assertSame([], self::order());
    }

    #[TestDox('Newest photo first: the June poster comes before the May poster')]
    public function testNewestPhotoFirst(): void
    {
        $may = self::givenReviewedPoster(['spotted_on' => '2025-05-10']);
        $june = self::givenReviewedPoster(['spotted_on' => '2025-06-10']);

        self::assertSame(["p$june", "p$may"], self::order());
    }

    #[TestDox('Dates: three posters on Monday get Tuesday 6, Thursday 8 and Tuesday 13 January at 18:30')]
    public function testDates(): void
    {
        self::givenReviewedPoster(['spotted_on' => '2025-06-03']);
        self::givenReviewedPoster(['spotted_on' => '2025-06-02']);
        self::givenReviewedPoster(['spotted_on' => '2025-06-01']);

        self::assertSame(['Tue 2026-01-06 18:30', 'Thu 2026-01-08 18:30', 'Tue 2026-01-13 18:30'], self::dates());
    }

    #[TestDox('Dates: summer time keeps 18:30 in Berlin')]
    public function testSummerTime(): void
    {
        self::givenReviewedPoster();
        $now = new DateTimeImmutable('2026-03-30 12:00', new DateTimeZone('Europe/Berlin'));

        self::assertSame(['Tue 2026-03-31 18:30'], self::dates($now));
        self::assertSame('16:30', queue_schedule($now)[0]['slot']->format('H:i'));
    }

    #[TestDox('Move to the top: the last entry gets the first date, the others move one date later')]
    public function testMoveToTheTop(): void
    {
        $a = self::givenReviewedPoster(['spotted_on' => '2025-06-03']);
        $b = self::givenReviewedPoster(['spotted_on' => '2025-06-02']);
        $c = self::givenReviewedPoster(['spotted_on' => '2025-06-01']);

        queue_move_to_top("p$c", self::monday());

        self::assertSame(["p$c", "p$a", "p$b"], self::order());
    }

    #[TestDox('Put on a date: the entry keeps its date when a newer poster is finished')]
    public function testPutOnADate(): void
    {
        $a = self::givenReviewedPoster(['spotted_on' => '2025-06-03']);
        $b = self::givenReviewedPoster(['spotted_on' => '2025-06-02']);
        $c = self::givenReviewedPoster(['spotted_on' => '2025-06-01']);
        $third = queue_schedule(self::monday())[2]['slot'];

        queue_move("p$a", $third, self::monday());
        $new = self::givenReviewedPoster(['spotted_on' => '2025-07-01']);

        self::assertSame(["p$new", "p$b", "p$a", "p$c"], self::order());
        self::assertEquals($third, queue_schedule(self::monday())[2]['slot']);
    }

    #[TestDox('Put on a date: a date that is not one of the dates is refused')]
    public function testPutOnAWrongDate(): void
    {
        $a = self::givenReviewedPoster();

        self::assertFalse(queue_move("p$a", self::monday('13:00'), self::monday()));
        self::assertFalse(queue_move('p999', queue_schedule(self::monday())[0]['slot'], self::monday()));
    }

    #[TestDox('Two on one date: the second one gets the date, the first goes back to the order by photo')]
    public function testTwoOnOneDate(): void
    {
        $a = self::givenReviewedPoster(['spotted_on' => '2025-06-03']);
        $b = self::givenReviewedPoster(['spotted_on' => '2025-06-02']);
        $c = self::givenReviewedPoster(['spotted_on' => '2025-06-01']);
        $first = queue_schedule(self::monday())[0]['slot'];

        queue_move("p$b", $first, self::monday());
        queue_move("p$c", $first, self::monday());

        self::assertSame(["p$c", "p$a", "p$b"], self::order());
    }

    #[TestDox('Take out and put back: listed without a date, then by its photo again')]
    public function testTakeOutAndPutBack(): void
    {
        $a = self::givenReviewedPoster(['spotted_on' => '2025-06-03']);
        $b = self::givenReviewedPoster(['spotted_on' => '2025-06-02']);
        queue_move("p$b", queue_schedule(self::monday())[0]['slot'], self::monday());

        queue_take_out("p$a");
        self::assertSame(["p$b"], self::order());
        self::assertSame(["p$a"], array_column(queue_taken_out(), 'key'));

        queue_put_back("p$a");
        self::assertSame(["p$b", "p$a"], self::order());
        self::assertSame([], queue_taken_out());
    }

    #[TestDox('Other dates: with only Wednesday at 12:00 every entry gets a Wednesday at 12:00')]
    public function testOtherDates(): void
    {
        self::givenReviewedPoster();
        self::givenReviewedPoster();
        save_queue_slots([['day' => 3, 'time' => '12:00']]);

        self::assertSame(['Wed 2026-01-07 12:00', 'Wed 2026-01-14 12:00'], self::dates());
    }

    #[TestDox('Overdue pin: an entry put on a date that passed comes first')]
    public function testOverduePin(): void
    {
        $a = self::givenReviewedPoster(['spotted_on' => '2025-06-03']);
        $b = self::givenReviewedPoster(['spotted_on' => '2025-06-02']);
        queue_move("p$b", queue_schedule(self::monday())[1]['slot'], self::monday());

        // Thursday has passed, automatic publishing was off.
        self::assertSame(["p$b", "p$a"], self::order(self::monday()->modify('+4 days')));
    }

    #[TestDox('Date has come: the first poster is online, the second stays queued')]
    public function testDateHasCome(): void
    {
        save_setting('queue_enabled', '1');
        $a = self::givenReviewedPoster(['spotted_on' => '2025-06-03']);
        $b = self::givenReviewedPoster(['spotted_on' => '2025-06-02']);

        run_queue(self::monday('18:31')->modify('+1 day'));

        self::assertSame(1, (int)find_poster($a)['is_public']);
        self::assertSame(0, (int)find_poster($b)['is_public']);
        self::assertSame(["p$b"], self::order(self::monday('19:00')->modify('+1 day')));
    }

    #[TestDox('Date has come: a series is published as a whole')]
    public function testSeriesAtADate(): void
    {
        save_setting('queue_enabled', '1');
        [$a, $b] = [self::givenReviewedPoster(), self::givenReviewedPoster()];
        link_posters($a, $b);

        run_queue(self::monday('18:31')->modify('+1 day'));

        self::assertSame(1, (int)find_poster($a)['is_public']);
        self::assertSame(1, (int)find_poster($b)['is_public']);
    }

    #[TestDox('Date has come: before 18:30 nothing happens')]
    public function testBeforeTheDate(): void
    {
        save_setting('queue_enabled', '1');
        $a = self::givenReviewedPoster();

        run_queue(self::monday('18:29')->modify('+1 day'));

        self::assertSame(0, (int)find_poster($a)['is_public']);
    }

    #[TestDox('Run twice: nothing more is published at 18:46')]
    public function testRunTwice(): void
    {
        save_setting('queue_enabled', '1');
        $a = self::givenReviewedPoster(['spotted_on' => '2025-06-03']);
        $b = self::givenReviewedPoster(['spotted_on' => '2025-06-02']);

        run_queue(self::monday('18:31')->modify('+1 day'));
        run_queue(self::monday('18:46')->modify('+1 day'));

        self::assertSame(1, (int)find_poster($a)['is_public']);
        self::assertSame(0, (int)find_poster($b)['is_public']);
    }

    #[TestDox('Switch off: nothing is published')]
    public function testSwitchOff(): void
    {
        $a = self::givenReviewedPoster();

        run_queue(self::monday('18:31')->modify('+1 day'));

        self::assertSame(0, (int)find_poster($a)['is_public']);
    }

    #[TestDox('Switch off: turning it on after the date does not publish for that date')]
    public function testSwitchOnLater(): void
    {
        $a = self::givenReviewedPoster();
        run_queue(self::monday('18:31')->modify('+1 day'));

        save_setting('queue_enabled', '1');
        run_queue(self::monday('18:46')->modify('+1 day'));

        self::assertSame(0, (int)find_poster($a)['is_public']);
    }

    #[TestDox('Timer missed the date: nothing is published for Tuesday on Wednesday')]
    public function testTimerMissedTheDate(): void
    {
        save_setting('queue_enabled', '1');
        $a = self::givenReviewedPoster();

        run_queue(self::monday('09:00')->modify('+2 days'));

        self::assertSame(0, (int)find_poster($a)['is_public']);
    }

    #[TestDox('Timer missed the date: caught up later the same day')]
    public function testCaughtUpTheSameDay(): void
    {
        save_setting('queue_enabled', '1');
        $a = self::givenReviewedPoster();

        run_queue(self::monday('22:00')->modify('+1 day'));

        self::assertSame(1, (int)find_poster($a)['is_public']);
    }

    #[TestDox('Entry cannot be published: the next one is published and the owner gets an email')]
    public function testEntryCannotBePublished(): void
    {
        save_setting('queue_enabled', '1');
        self::givenOwner();
        $broken = self::givenPoster(['status' => 'tagged', 'spotted_on' => '2025-06-03', 'title' => 'Kaputt']);
        $good = self::givenReviewedPoster(['spotted_on' => '2025-06-02']);

        run_queue(self::monday('18:31')->modify('+1 day'));

        self::assertSame(0, (int)find_poster($broken)['is_public']);
        self::assertSame(1, (int)find_poster($good)['is_public']);
        $mails = self::mails();
        self::assertCount(1, $mails);
        self::assertStringContainsString('Kaputt', $mails[0]);
    }

    #[TestDox('Two left: the owner gets one email')]
    public function testTwoLeft(): void
    {
        save_setting('queue_enabled', '1');
        self::givenOwner();
        foreach (['03', '02', '01'] as $day) {
            self::givenReviewedPoster(['spotted_on' => "2025-06-$day"]);
        }

        run_queue(self::monday('18:31')->modify('+1 day'));
        run_queue(self::monday('18:46')->modify('+1 day'));

        $mails = self::mails();
        self::assertCount(1, $mails);
        self::assertStringContainsString('2', $mails[0]);
    }

    #[TestDox('Empty: nothing is published and the owner gets one email that the date was skipped')]
    public function testEmpty(): void
    {
        save_setting('queue_enabled', '1');
        self::givenOwner();

        run_queue(self::monday('18:31')->modify('+1 day'));
        run_queue(self::monday('18:46')->modify('+1 day'));

        self::assertCount(1, self::mails());
        self::assertSame('0', setting('last_public_no', '0'));
    }

    #[TestDox('Empty: no email while automatic publishing is off')]
    public function testEmptyWhileOff(): void
    {
        self::givenOwner();

        run_queue(self::monday('18:31')->modify('+1 day'));

        self::assertSame([], self::mails());
    }

    private static function givenOwner(): void
    {
        self::insert('users', ['email' => 'owner@example.org', 'password_hash' => 'unused', 'totp_secret' => 'unused',
            'created_at' => gmdate('Y-m-d H:i:s')]);
    }

    /** @return list<string> the mails sent during this test */
    private static function mails(): array
    {
        $file = TEST_DIR . '/mail.log';
        $text = is_file($file) ? (string)file_get_contents($file) : '';
        return array_values(array_filter(explode("\n\x1e\n", $text)));
    }

    protected function setUp(): void
    {
        parent::setUp();
        @unlink(TEST_DIR . '/mail.log');
    }
}
