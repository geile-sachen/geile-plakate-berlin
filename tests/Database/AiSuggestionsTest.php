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

    #[TestDox('Occasion confirmed already: the AI suggests no second one')]
    public function testNoSecondTagInAGroupForOne(): void
    {
        $poster = self::givenPoster();
        self::givenImage($poster);
        self::givenTag($poster, 'occasion.club', confirmed: true);

        self::assertNull(ai_suggest($poster, self::answer(['occasion.concert', 'type.grotesk'], 'Nacht')));

        self::assertEqualsCanonicalizing([self::tagId('occasion.club'), self::tagId('type.grotesk')], array_keys(poster_tag_state($poster)));
    }

    #[TestDox('Unsaved changes before asking again: added tags and changed texts are still there with the new answer')]
    public function testChangesSurviveNewSuggestions(): void
    {
        $poster = $this->posterWithSuggestions();

        save_review($poster, [self::tagId('occasion.club'), self::tagId('type.serif')], ['title' => 'Nacht'], done: false, keepSuggestions: true);
        $error = ai_suggest($poster, self::answer(['occasion.concert'], 'Macht'), [self::tagId('type.grotesk')]);

        self::assertNull($error);
        self::assertSame(['source' => 'owner', 'confirmed' => true], poster_tag_state($poster)[self::tagId('type.serif')]);
        self::assertSame('Nacht', poster_text_value(find_poster($poster), ai_latest($poster), 'title'));
    }

    #[TestDox('Suggestions nobody has decided on: ticked ones are replaced, unticked ones do not come back')]
    public function testUndecidedSuggestions(): void
    {
        $poster = $this->posterWithSuggestions();

        save_review($poster, [self::tagId('occasion.club')], [], done: false, keepSuggestions: true);
        ai_suggest($poster, self::answer(['occasion.concert', 'type.grotesk'], 'Nacht'), [self::tagId('type.grotesk')]);

        self::assertSame(
            [self::tagId('occasion.concert') => ['source' => 'ai', 'confirmed' => false]],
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
        self::givenTag($poster, 'occasion.club', confirmed: false);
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
}
