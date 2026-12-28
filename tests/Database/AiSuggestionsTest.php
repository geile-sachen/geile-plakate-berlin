<?php
// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace GeilePlakate\Tests\Database;

use GeilePlakate\Tests\Support\DatabaseTestCase;
use PHPUnit\Framework\Attributes\TestDox;

/** Spec: ai-tag-suggestions and tag-vocabulary (proposals) */
final class AiSuggestionsTest extends DatabaseTestCase
{
    #[TestDox('Third request broke off: the poster shows the error instead of waiting forever')]
    public function testThirdRequestBrokeOff(): void
    {
        $long = ['ai_status' => 'running', 'updated_at' => '2026-12-01 10:00:00'];
        $third = self::givenPoster($long + ['ai_tries' => 3]);
        $first = self::givenPoster($long + ['ai_tries' => 1]);

        ai_process_queue();

        self::assertSame('failed', find_poster($third)['ai_status']);
        self::assertNotEmpty(find_poster($third)['ai_error']);
        self::assertSame('waiting', find_poster($first)['ai_status']);
    }

    #[TestDox('Poster deleted: its AI costs still count towards the monthly stop')]
    public function testCostsOfDeletedPosters(): void
    {
        $poster = self::givenPoster();
        $run = self::givenAiAnswer($poster, ['title' => 'Nacht'], cost: 1.5);

        delete_poster($poster);

        self::assertSame(1.5, ai_month_cost());
        self::assertNull(db()->query("SELECT parsed FROM ai_runs WHERE id = $run")->fetchColumn(), 'content is gone');
    }

    #[TestDox('Rejected idea: it is not proposed again')]
    public function testRejectedIdea(): void
    {
        add_proposal('imagery: fish - seen twice', self::givenPoster());
        resolve_proposal((int)open_proposals()[0]['id'], 'reject', null);

        add_proposal('imagery: fish - seen twice', self::givenPoster());

        self::assertSame([], open_proposals());
    }

    #[TestDox('Same idea for two posters: one proposal with both')]
    public function testSameIdeaTwice(): void
    {
        add_proposal('imagery: fish', self::givenPoster());
        add_proposal('imagery: fish', self::givenPoster());

        self::assertSame([2], array_map(intval(...), array_column(open_proposals(), 'posters')));
    }

    #[TestDox('Colour scheme confirmed already: the AI suggests no second one')]
    public function testNoSecondTagInAGroupForOne(): void
    {
        $poster = self::givenPoster();
        self::givenImage($poster);
        self::givenTag($poster, 'colour.two', confirmed: true);

        self::assertNull(ai_suggest($poster, self::answer(['colour.one', 'type.grotesk'], 'Nacht')));

        self::assertEqualsCanonicalizing([self::tagId('colour.two'), self::tagId('type.grotesk')], array_keys(poster_tag_state($poster)));
    }

    #[TestDox('Unsaved changes before asking again: added tags and changed texts are still there with the new answer')]
    public function testChangesSurviveNewSuggestions(): void
    {
        $poster = $this->posterWithSuggestions();

        save_review($poster, [self::tagId('occasion.music'), self::tagId('type.serif')], ['title' => 'Nacht'], done: false, keepSuggestions: true);
        $error = ai_suggest($poster, self::answer(['occasion.art'], 'Macht'), [self::tagId('type.grotesk')]);

        self::assertNull($error);
        self::assertSame(['source' => 'owner', 'confirmed' => true], poster_tag_state($poster)[self::tagId('type.serif')]);
        self::assertSame('Nacht', poster_text_value(find_poster($poster), ai_latest($poster), 'title'));
    }

    #[TestDox('Suggestions nobody has decided on: ticked ones are replaced, unticked ones do not come back')]
    public function testUndecidedSuggestions(): void
    {
        $poster = $this->posterWithSuggestions();

        save_review($poster, [self::tagId('occasion.music')], [], done: false, keepSuggestions: true);
        ai_suggest($poster, self::answer(['occasion.art', 'type.grotesk'], 'Nacht'), [self::tagId('type.grotesk')]);

        self::assertSame(
            [self::tagId('occasion.art') => ['source' => 'ai', 'confirmed' => false]],
            poster_tag_state($poster)
        );
    }

    /** Stands in for the AI service: answers with these tags and this title. */
    private static function answer(array $tagKeys, string $title): callable
    {
        $answer = ['title' => $title];
        foreach ($tagKeys as $key) {
            $answer[find_tag(self::tagId($key))['family_key']][] = $key;
        }
        return static fn(): array => ['raw' => json_encode($answer)];
    }

    /** In the Inbox, with the suggestions "club" and "grotesk". */
    private function posterWithSuggestions(): int
    {
        $poster = self::givenPoster();
        self::givenImage($poster, 40, 50);
        self::givenAiAnswer($poster, ['title' => 'Nackt']);
        self::givenTag($poster, 'occasion.music', confirmed: false);
        self::givenTag($poster, 'type.grotesk', confirmed: false);
        return $poster;
    }

    #[TestDox('Tagged before the AI answered: no request is sent any more')]
    public function testTaggedBeforeTheAiAnswered(): void
    {
        $waiting = self::givenPoster(['ai_status' => 'waiting']);
        self::givenPoster(['ai_status' => 'waiting', 'status' => 'tagged']);

        self::assertSame([$waiting], ai_due_posters());
    }

    #[TestDox('Many uploads at once: one run works through all of them, a few at a time')]
    public function testManyUploads(): void
    {
        for ($i = 0; $i < 12; $i++) {
            $this->waitingPoster();
        }
        $sizes = [];

        self::assertSame(12, ai_process_queue(null, self::service($sizes)));

        self::assertSame([5, 5, 2], $sizes);
        self::assertSame(12, self::countPosters('done'));
    }

    #[TestDox('Run nearly out of time: no further requests start, the rest waits for the next run')]
    public function testOutOfTime(): void
    {
        $this->waitingPoster();
        $sizes = [];

        self::assertSame(0, ai_process_queue(microtime(true) - AI_QUEUE_SECONDS - 1, self::service($sizes)));

        self::assertSame([], $sizes);
        self::assertSame(1, self::countPosters('waiting'));
    }

    #[TestDox('Previous run still at work: the next one sends nothing')]
    public function testRunsDoNotOverlap(): void
    {
        $this->waitingPoster();
        $sizes = [];
        $other = new \PDO('mysql:host=' . config('db.host') . ';dbname=' . config('db.name'), config('db.user'), config('db.pass'));
        self::assertSame(1, (int)$other->query("SELECT GET_LOCK('" . AI_QUEUE_LOCK . "', 0)")->fetchColumn());

        self::assertSame(0, ai_process_queue(null, self::service($sizes)));
        $other->query("SELECT RELEASE_LOCK('" . AI_QUEUE_LOCK . "')")->fetchColumn();

        self::assertSame([], $sizes);
        self::assertSame(1, ai_process_queue(null, self::service($sizes)), 'the lock is free again');
    }

    #[TestDox('Spending limit close: only as many requests start as the rest of the money covers')]
    public function testLimitWithinARun(): void
    {
        self::givenAiAnswer(self::givenPoster(), [], cost: 0.02);
        save_setting('ai_monthly_limit', '0.10');
        for ($i = 0; $i < 8; $i++) {
            $this->waitingPoster();
        }
        $sizes = [];

        ai_process_queue(null, self::service($sizes, cost: 0.02));

        self::assertSame([4], $sizes);
        self::assertSame(4, self::countPosters('waiting'));
        self::assertLessThanOrEqual(0.1001, ai_month_cost());
    }

    #[TestDox('AI service down: the run stops after the first group and leaves the other posters untouched')]
    public function testServiceDown(): void
    {
        for ($i = 0; $i < 7; $i++) {
            $this->waitingPoster();
        }
        $calls = 0;

        ai_process_queue(null, static function (array $jpegs) use (&$calls): array {
            $calls++;
            return array_map(static fn(): array => ['error' => 'HTTP 503', 'http' => 503], $jpegs);
        });

        self::assertSame(1, $calls);
        self::assertSame(2, (int)db()->query('SELECT COUNT(*) FROM posters WHERE ai_tries = 0')->fetchColumn());
    }

    #[TestDox('One request fails: the others keep their suggestions, the failed one is tried again later')]
    public function testOneOfManyFails(): void
    {
        $bad = $this->waitingPoster();
        $good = $this->waitingPoster();

        ai_process_queue(null, static fn(array $jpegs): array => [$bad => ['error' => 'HTTP 503'], $good => ['raw' => '{"title":"Nacht"}']]);

        self::assertSame('done', find_poster($good)['ai_status']);
        self::assertSame('waiting', find_poster($bad)['ai_status']);
        self::assertGreaterThan(gmdate('Y-m-d H:i:s'), find_poster($bad)['ai_next_try_at']);
    }

    #[TestDox('Poster without an image file: it shows the reason and does not hold up the others')]
    public function testMissingImage(): void
    {
        $missing = self::givenPoster(['ai_status' => 'waiting']);
        $lost = $this->waitingPoster();
        unlink(storage_path(poster_file($lost, 'large')['storage_key']));
        $good = $this->waitingPoster();
        $sizes = [];

        ai_process_queue(null, self::service($sizes));

        self::assertSame([1], $sizes);
        self::assertSame(['failed', t('ai_no_image')], [find_poster($missing)['ai_status'], find_poster($missing)['ai_error']]);
        self::assertSame('failed', find_poster($lost)['ai_status']);
        self::assertSame('done', find_poster($good)['ai_status']);
    }

    #[TestDox('Many posters ahead: the page names their number and a wait that matches')]
    public function testWaitWithManyAhead(): void
    {
        $first = self::givenPoster(['ai_status' => 'waiting']);
        for ($i = 1; $i <= AI_PER_RUN; $i++) {
            $last = self::givenPoster(['ai_status' => 'waiting']);
        }

        self::assertSame(t('ai_queued', ['ahead' => 0, 'minutes' => 15]), ai_wait_text(find_poster($first), null));
        self::assertSame(t('ai_queued', ['ahead' => AI_PER_RUN, 'minutes' => 30]), ai_wait_text(find_poster($last), null));
    }

    #[TestDox('Requests on hold: the page gives the reason instead of a time')]
    public function testWaitOnHold(): void
    {
        $text = ai_wait_text(find_poster(self::givenPoster(['ai_status' => 'waiting'])), t('ai_limit_reached'));

        self::assertStringContainsString(t('ai_limit_reached'), $text);
        self::assertStringNotContainsString('15', $text);
    }

    #[TestDox('Waiting after an error: the page shows the error and the time of the next try')]
    public function testWaitAfterError(): void
    {
        $next = time() + 3600;
        $poster = self::givenPoster(['ai_status' => 'waiting', 'ai_tries' => 1, 'ai_error' => 'HTTP 503',
            'ai_next_try_at' => gmdate('Y-m-d H:i:s', $next)]);

        self::assertSame(t('ai_retry_at', ['error' => 'HTTP 503', 'time' => date('H:i', $next)]), ai_wait_text(find_poster($poster), null));
    }

    #[TestDox('Request under way or broken off: the page says which')]
    public function testWaitWhileRunning(): void
    {
        $now = self::givenPoster(['ai_status' => 'running']);
        $broken = self::givenPoster(['ai_status' => 'running', 'updated_at' => '2026-12-01 10:00:00']);

        self::assertSame(t('ai_running'), ai_wait_text(find_poster($now), null));
        self::assertSame(t('ai_interrupted'), ai_wait_text(find_poster($broken), null));
    }

    #[TestDox('Cron job stopped: the page says since when instead of promising a time')]
    public function testWaitWithoutCron(): void
    {
        $poster = find_poster(self::givenPoster(['ai_status' => 'waiting']));
        $last = time() - 3 * 3600;
        file_put_contents(var_dir() . '/cron-heartbeat.json', json_encode(['last' => $last]));
        try {
            self::assertSame(t('ai_cron_stopped', ['time' => date('d.m. H:i', $last)]), ai_wait_text($poster, null));
        } finally {
            unlink(var_dir() . '/cron-heartbeat.json');
        }
    }

    private function waitingPoster(): int
    {
        $poster = self::givenPoster(['ai_status' => 'waiting']);
        self::givenImage($poster, 40, 50);
        return $poster;
    }

    /** Stands in for the AI service in a run; notes how many requests were sent together. */
    private static function service(array &$sizes, float $cost = 0.02): callable
    {
        return static function (array $jpegs) use (&$sizes, $cost): array {
            $sizes[] = count($jpegs);
            return array_map(static fn(): array => ['raw' => '{"title":"Nacht"}', 'cost' => $cost], $jpegs);
        };
    }

    private static function countPosters(string $aiStatus): int
    {
        return (int)db()->query("SELECT COUNT(*) FROM posters WHERE ai_status = '$aiStatus' AND id IN (SELECT poster_id FROM poster_files)")->fetchColumn();
    }

    #[TestDox('AI switched off: the cron run sends nothing')]
    public function testSwitchedOff(): void
    {
        self::givenImage(self::givenPoster(['ai_status' => 'waiting']), 40, 50);
        save_setting('ai_enabled', '0');

        self::assertSame(0, ai_process_queue(null, static fn() => self::fail('a request was sent')));
    }

    #[TestDox('Model withdrawn: it is paused until the owner chooses another one')]
    public function testModelWithdrawn(): void
    {
        $poster = self::givenPoster(['ai_status' => 'waiting']);
        self::givenImage($poster, 40, 50);

        ai_suggest($poster, static fn() => ['error' => 'No endpoints found', 'http' => 404, 'model_gone' => true]);

        self::assertStringContainsString(ai_model(), (string)ai_blocked_reason(false));
        save_setting('ai_model', 'test/other');
        self::assertNull(ai_blocked_reason(false));
    }

    #[TestDox('Cron job: it looks after the AI queue')]
    public function testCronJob(): void
    {
        // Without a key nothing is sent, but a request that broke off is put back in the queue.
        $poster = self::givenPoster(['ai_status' => 'running', 'ai_tries' => 1, 'updated_at' => gmdate('Y-m-d H:i:s', time() - 3600)]);
        $setup = TEST_DIR . '/cron-setup.php';
        file_put_contents($setup, "<?php define('APP_VAR_DIR', " . var_export(TEST_DIR, true) . "); define('APP_CONFIG_FILE', APP_VAR_DIR . '/config.php');");

        exec(implode(' ', array_map(escapeshellarg(...), [PHP_BINARY, '-d', "auto_prepend_file=$setup", dirname(__DIR__, 2) . '/cron/heartbeat.php'])) . ' 2>&1', $output, $status);

        self::assertSame([0, []], [$status, $output], 'cron mails everything that is printed');
        self::assertSame('waiting', find_poster($poster)['ai_status']);
        self::assertNotNull(ai_last_cron_run());
    }
}
