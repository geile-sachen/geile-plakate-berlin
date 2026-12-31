<?php
// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace GeilePlakate\Tests\Web;

use DateTimeImmutable;
use DateTimeZone;
use GeilePlakate\Tests\Support\WebTestCase;
use PHPUnit\Framework\Attributes\TestDox;

/** Spec: publishing-channels, against a stand-in for Pixelfed */
final class PixelfedChannelTest extends WebTestCase
{
    private static ?string $fake = null;

    protected function setUp(): void
    {
        parent::setUp();
        if (self::$fake === null) {
            [$address, $process] = self::startOnFreePort(static fn($host, $port) => [PHP_BINARY, '-S', "$host:$port",
                dirname(__DIR__) . '/Support/fake-pixelfed.php'], TEST_DIR . '/fake-pixelfed.log');
            register_shutdown_function(static function () use ($process): void {
                proc_terminate($process);
                proc_close($process);
            });
            self::$fake = "http://$address";
        }
        @unlink(TEST_DIR . '/pixelfed-requests.json');
        @unlink(TEST_DIR . '/pixelfed-mode.txt');
        @unlink(TEST_DIR . '/mail.log');
    }

    private static function connect(): void
    {
        save_setting('pixelfed_server', (string)self::$fake);
        save_setting('pixelfed_token', 'secret-token');
        save_setting('pixelfed_account', 'geileplakate');
    }

    private static function switchOn(): void
    {
        self::connect();
        save_setting('pixelfed_enabled', '1');
        save_setting('queue_enabled', '1');
    }

    /** @return list<array<string, mixed>> */
    private static function requests(): array
    {
        $file = TEST_DIR . '/pixelfed-requests.json';
        return is_file($file) ? json_decode((string)file_get_contents($file), true) : [];
    }

    private static function tuesday(string $time): DateTimeImmutable
    {
        return new DateTimeImmutable("2026-01-06 $time", new DateTimeZone('Europe/Berlin'));
    }

    #[TestDox('Not connected: the Pixelfed row says so and its switch cannot be turned on')]
    public function testNotConnected(): void
    {
        $csrf = $this->signedInOwner();

        $page = $this->get('/settings/channels')->body;
        self::assertStringContainsString('Nicht verbunden', $page);
        self::assertMatchesRegularExpression('~name="pixelfed_enabled"[^>]* disabled~', $page);

        $this->post('/settings/channels', ['csrf' => $csrf, 'days[0]' => '2', 'time' => '18:30', 'pixelfed_enabled' => '1']);
        self::assertFalse(channel_enabled('pixelfed'));
    }

    #[TestDox('Website address missing: the page says so and Pixelfed cannot be switched on')]
    public function testWebsiteAddressMissing(): void
    {
        $this->signedInOwner();
        self::connect();
        save_setting('pixelfed_enabled', '1');

        self::assertTrue(channel_enabled('pixelfed', 'https://example.org'));
        // The test server runs on http, which does not count as the website's address.
        $page = $this->get('/settings/channels')->body;
        self::assertStringContainsString('Die Adresse der Website fehlt', $page);
        self::assertMatchesRegularExpression('~name="pixelfed_enabled"[^>]*disabled~', $page);
        self::assertFalse(channel_enabled('pixelfed', ''));
        self::assertFalse(channel_enabled('pixelfed', 'http://example.org'));
    }

    #[TestDox('Connected: the switch can be turned on and off')]
    public function testConnected(): void
    {
        $csrf = $this->signedInOwner();
        self::connect();

        self::assertStringContainsString('geileplakate', $this->get('/settings/channels')->body);
        $this->post('/settings/channels', ['csrf' => $csrf, 'days[0]' => '2', 'time' => '18:30', 'pixelfed_enabled' => '1']);
        self::assertTrue(channel_enabled('pixelfed'));
        $this->post('/settings/channels', ['csrf' => $csrf, 'days[0]' => '2', 'time' => '18:30']);
        self::assertFalse(channel_enabled('pixelfed'));
    }

    #[TestDox('Pixelfed on: the poster is online, a post with its caption and image is made, and its address is stored')]
    public function testPixelfedOn(): void
    {
        self::switchOn();
        $poster = self::givenReviewedPoster(['title' => 'Nachtfalter', 'alt_text' => 'A moth made of letters.']);

        run_queue(self::tuesday('18:31'));

        self::assertSame(1, (int)find_poster($poster)['is_public']);
        $requests = self::requests();
        self::assertSame(['/api/v2/media', '/api/v1/statuses'], array_column($requests, 'path'));
        self::assertSame('Bearer secret-token', $requests[0]['auth']);
        self::assertSame('A moth made of letters.', $requests[0]['post']['description']);
        self::assertGreaterThan(0, $requests[0]['files']['file']['size']);
        self::assertStringStartsWith("Nachtfalter\n", $requests[1]['post']['status']);
        self::assertSame(['m1'], $requests[1]['post']['media_ids']);
        self::assertNotSame('', $requests[1]['idempotency']);
        $post = channel_post((int)find_poster($poster)['entry_id'], 'pixelfed');
        self::assertSame('posted', $post['state']);
        self::assertStringStartsWith('https://pixelfed.example/p/geileplakate/', $post['url']);
    }

    #[TestDox('Pixelfed on: a series becomes one post with one image per motif')]
    public function testSeries(): void
    {
        self::switchOn();
        [$a, $b] = [self::givenReviewedPoster(), self::givenReviewedPoster()];
        link_posters($a, $b);

        run_queue(self::tuesday('18:31'));

        self::assertSame(['/api/v2/media', '/api/v2/media', '/api/v1/statuses'], array_column(self::requests(), 'path'));
        self::assertSame(['m1', 'm2'], self::requests()[2]['post']['media_ids']);
    }

    #[TestDox('Pixelfed on: a repeated run posts once')]
    public function testPostsOnce(): void
    {
        self::switchOn();
        self::givenReviewedPoster();

        run_queue(self::tuesday('18:31'));
        run_queue(self::tuesday('18:46'));
        process_channel_posts(self::tuesday('18:46'));

        self::assertCount(1, array_filter(self::requests(), static fn($r) => $r['path'] === '/api/v1/statuses'));
    }

    #[TestDox('Network does not answer: the poster stays online, the post is tried again, and after an hour the owner gets one email')]
    public function testNetworkDoesNotAnswer(): void
    {
        self::switchOn();
        $this->signedInOwner();
        $poster = self::givenReviewedPoster();
        file_put_contents(TEST_DIR . '/pixelfed-mode.txt', 'down');

        run_queue(self::tuesday('18:31'));
        $entry = (int)find_poster($poster)['entry_id'];
        self::assertSame(1, (int)find_poster($poster)['is_public']);
        self::assertSame('waiting', channel_post($entry, 'pixelfed')['state']);
        process_channel_posts(self::tuesday('18:46'));
        self::assertFileDoesNotExist(TEST_DIR . '/mail.log');

        process_channel_posts(self::tuesday('19:46'));
        process_channel_posts(self::tuesday('20:01'));
        self::assertSame(1, substr_count((string)file_get_contents(TEST_DIR . '/mail.log'), 'Subject:'));

        unlink(TEST_DIR . '/pixelfed-mode.txt');
        process_channel_posts(self::tuesday('20:16'));
        self::assertSame('posted', channel_post($entry, 'pixelfed')['state']);
    }

    #[TestDox('Network does not answer: after midnight the post is given up')]
    public function testGivenUpAfterMidnight(): void
    {
        self::switchOn();
        $poster = self::givenReviewedPoster();
        file_put_contents(TEST_DIR . '/pixelfed-mode.txt', 'down');
        run_queue(self::tuesday('18:31'));
        unlink(TEST_DIR . '/pixelfed-mode.txt');
        $before = count(self::requests());

        process_channel_posts(self::tuesday('18:31')->modify('+1 day'));

        self::assertSame('failed', channel_post((int)find_poster($poster)['entry_id'], 'pixelfed')['state']);
        self::assertCount($before, self::requests());
    }

    #[TestDox('Pixelfed off: only the website is filled')]
    public function testPixelfedOff(): void
    {
        self::connect();
        save_setting('queue_enabled', '1');
        $poster = self::givenReviewedPoster();

        run_queue(self::tuesday('18:31'));

        self::assertSame(1, (int)find_poster($poster)['is_public']);
        self::assertSame([], self::requests());
    }

    #[TestDox('Take down a posted poster: after confirming, the poster is offline and the post is deleted')]
    public function testTakeDownAPostedPoster(): void
    {
        self::switchOn();
        $csrf = $this->signedInOwner();
        $poster = self::givenReviewedPoster();
        run_queue(self::tuesday('18:31'));
        $entry = (int)find_poster($poster)['entry_id'];
        $remote = channel_post($entry, 'pixelfed')['remote_id'];

        self::assertStringContainsString('name="confirm_posts"', $this->get("/poster/$poster")->body);
        self::assertSame(422, $this->post("/poster/$poster/take-down", ['csrf' => $csrf])->status);
        self::assertSame(1, (int)find_poster($poster)['is_public']);

        $this->post("/poster/$poster/take-down", ['csrf' => $csrf, 'confirm_posts' => '1']);

        self::assertSame(0, (int)find_poster($poster)['is_public']);
        $requests = self::requests();
        $last = end($requests);
        self::assertSame('DELETE', $last['method']);
        self::assertSame("/api/v1/statuses/$remote", $last['path']);
        self::assertSame('deleted', channel_post($entry, 'pixelfed')['state']);
    }

    #[TestDox('Network unreachable while taking down: offline at once, the cron job deletes the post later')]
    public function testUnreachableWhileTakingDown(): void
    {
        self::switchOn();
        $csrf = $this->signedInOwner();
        $poster = self::givenReviewedPoster();
        run_queue(self::tuesday('18:31'));
        $entry = (int)find_poster($poster)['entry_id'];
        file_put_contents(TEST_DIR . '/pixelfed-mode.txt', 'down');

        $this->post("/poster/$poster/take-down", ['csrf' => $csrf, 'confirm_posts' => '1']);
        self::assertSame(0, (int)find_poster($poster)['is_public']);
        self::assertSame('delete', channel_post($entry, 'pixelfed')['state']);

        unlink(TEST_DIR . '/pixelfed-mode.txt');
        process_channel_posts(new DateTimeImmutable());
        self::assertSame('deleted', channel_post($entry, 'pixelfed')['state']);
    }

    #[TestDox('Take down without a post: no question is asked')]
    public function testTakeDownWithoutAPost(): void
    {
        $csrf = $this->signedInOwner();
        $poster = self::givenReviewedPoster();
        publish_poster($poster);

        self::assertStringNotContainsString('name="confirm_posts"', $this->get("/poster/$poster")->body);
        $this->post("/poster/$poster/take-down", ['csrf' => $csrf]);
        self::assertSame(0, (int)find_poster($poster)['is_public']);
    }
}
