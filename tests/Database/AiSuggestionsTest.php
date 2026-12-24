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

    #[TestDox('Tagged before the AI answered: no request is sent any more')]
    public function testTaggedBeforeTheAiAnswered(): void
    {
        $waiting = self::givenPoster(['ai_status' => 'waiting']);
        self::givenPoster(['ai_status' => 'waiting', 'status' => 'tagged']);

        self::assertSame([$waiting], ai_due_posters());
    }
}
