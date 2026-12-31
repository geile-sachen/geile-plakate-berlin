<?php
// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace GeilePlakate\Tests\Browser;

use DateTimeImmutable;
use GeilePlakate\Tests\Support\BrowserTestCase;
use PHPUnit\Framework\Attributes\TestDox;

/** Spec: publishing-queue, drag to reorder (public/assets/planned.js) */
final class PlannedDragTest extends BrowserTestCase
{
    /** @return list<int> three queued posters, newest photo first */
    private function givenThreePlanned(): array
    {
        $this->signedInOwner();
        return [self::givenReviewedPoster(['spotted_on' => '2025-06-03']), self::givenReviewedPoster(['spotted_on' => '2025-06-02']),
            self::givenReviewedPoster(['spotted_on' => '2025-06-01'])];
    }

    /** @return list<string> */
    private function shownOrder(): array
    {
        return $this->script("return Array.from(document.querySelectorAll('ol.planned:first-of-type > li')).map(li => li.dataset.item);");
    }

    #[TestDox('Drag down: the first entry dragged onto the third place is third after the reload, with the third date')]
    public function testDragDown(): void
    {
        [$a, $b, $c] = $this->givenThreePlanned();
        $third = queue_schedule(new DateTimeImmutable())[2]['slot'];
        $this->visit('/planned');

        $this->drag('li[data-item="p' . $a . '"] .handle', 'li[data-item="p' . $c . '"]');

        $this->waitFor("document.querySelector('ol.planned > li:last-child').dataset.item === 'p$a' && !document.querySelector('.dragging, .busy')", 'The list did not reload in the new order');
        self::assertSame(["p$b", "p$c", "p$a"], array_column(queue_schedule(new DateTimeImmutable()), 'key'));
        self::assertEquals($third, queue_schedule(new DateTimeImmutable())[2]['slot']);
    }

    #[TestDox('Finger: dragging with a finger moves the entry up')]
    public function testDragWithAFinger(): void
    {
        [$a, $b, $c] = $this->givenThreePlanned();
        $this->visit('/planned');

        $this->drag('li[data-item="p' . $c . '"] .handle', 'li[data-item="p' . $a . '"]', 'touch');

        $this->waitFor("document.querySelector('ol.planned > li').dataset.item === 'p$c'", 'The list did not change');
        $this->waitFor('!document.querySelector(".busy")', 'The change was not saved');
        self::assertSame("p$c", queue_schedule(new DateTimeImmutable())[0]['key']);
    }

    #[TestDox('Without JavaScript the handles stay hidden; the buttons do the work')]
    public function testHandleNeedsScript(): void
    {
        $this->givenThreePlanned();

        self::assertMatchesRegularExpression('~<button type="button" class="handle"[^>]* hidden~', $this->get('/planned')->body);
    }
}
