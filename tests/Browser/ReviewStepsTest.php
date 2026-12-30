<?php
// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace GeilePlakate\Tests\Browser;

use GeilePlakate\Tests\Support\BrowserTestCase;
use PHPUnit\Framework\Attributes\TestDox;

/** Spec: poster-tagging, review one category at a time (public/assets/review.js) */
final class ReviewStepsTest extends BrowserTestCase
{
    private function givenPosterToReview(): int
    {
        $this->signedInOwner();
        $poster = self::givenPoster();
        self::givenImage($poster, 400, 500);
        self::givenTag($poster, 'occasion.music', confirmed: false);
        $families = vocabulary();
        self::givenTag($poster, end($families)['tags'][0]['tag_key'], confirmed: false);
        self::givenAiAnswer($poster, ['title' => 'Nackt', 'venue' => 'Kanal', 'organiser' => 'SO36']);
        return $poster;
    }

    private function stepNumber(string $field): int
    {
        return (int)$this->script("return Array.from(document.querySelectorAll('form.review section')).indexOf(document.querySelector('[name=$field]').closest('section'));");
    }

    private function jumpTo(int $step): void
    {
        $this->script("const s = document.querySelector('.where select'); s.value = '$step'; s.dispatchEvent(new Event('change'));");
    }

    private function waitForTick(int $step): void
    {
        $this->waitFor("document.querySelector('.where select').options[$step].textContent.startsWith('✓')", "Step $step was not saved");
    }

    #[TestDox('A whole poster step by step: what each step holds is saved on the way, and Done finishes the poster')]
    public function testWholePoster(): void
    {
        $poster = $this->givenPosterToReview();
        $this->visit("/poster/$poster");
        $texts = $this->stepNumber('title');
        $sentence = $this->stepNumber('note_de');

        for ($step = 0; $step < $texts; $step++) {
            $this->click('.savebar .next');
        }
        $this->type('[name=title]', 'Nacht');
        $this->click('.savebar .next');
        $this->type('[name=note_de]', 'Ein Satz.');
        $this->click('.savebar .next');
        $this->waitForTick($texts);
        $this->waitForTick($sentence);

        // Leaving the page now loses nothing.
        $this->visit("/poster/$poster");
        self::assertSame(['Nacht', 'Ein Satz.'], $this->script("return ['title', 'note_de'].map(n => document.querySelector('[name=' + n + ']').value);"));
        self::assertTrue(poster_tag_state($poster)[self::tagId('occasion.music')]['confirmed']);
        self::assertSame((string)$texts, $this->script("return document.querySelector('.where select').value;"), 'goes on after the categories');

        $this->click('.savebar .next');
        $this->click('.savebar .next');
        $this->click('[name=done]');
        $this->waitFor("location.pathname === '/inbox'", 'Done did not finish the poster');
        self::assertSame('tagged', find_poster($poster)['status']);
        self::assertSame('Nacht', find_poster($poster)['title']);
        self::assertSame(['SO36'], array_column(poster_clients($poster), 'name'));
    }

    #[TestDox('Going back or jumping after a change: the step is saved as well')]
    public function testLeftByJumping(): void
    {
        $poster = $this->givenPosterToReview();
        $this->visit("/poster/$poster");
        $texts = $this->stepNumber('title');

        $this->jumpTo($texts);
        $this->type('[name=title]', 'Nacht');
        $this->click('.savebar .back');

        $this->waitForTick($texts);
        self::assertSame('Nacht', find_poster($poster)['title']);
        self::assertFalse(poster_tag_state($poster)[self::tagId('occasion.music')]['confirmed'], 'a category only passed over stays open');
    }

    #[TestDox('Leaving without Next: a tapped tag and a typed text are already saved, untouched suggestions stay open')]
    public function testChangesAreSavedAtOnce(): void
    {
        $poster = $this->givenPosterToReview();
        $film = self::tagId('occasion.film');
        $this->visit("/poster/$poster");

        $this->click('.where .mode'); // all categories on one page, so that no step is left
        $this->click('input[name="tags[]"][value="' . $film . '"]');
        $this->type('[name=title]', 'Nacht');
        $this->waitUntil(static fn(): bool => find_poster($poster)['title'] === 'Nacht'
            && (poster_tag_state($poster)[$film]['confirmed'] ?? false), 'The changes were not saved without Next');

        $this->visit("/poster/$poster");
        self::assertTrue($this->script("return document.querySelector('input[name=\"tags[]\"][value=\"$film\"]').checked;"));
        self::assertFalse(poster_tag_state($poster)[self::tagId('occasion.music')]['confirmed'], 'the AI suggestion beside it was not looked at');
        self::assertStringNotContainsString('✓', $this->script("return document.querySelector('.where select').options[0].textContent;"), 'the tick only comes with Next');
    }

    private function waitUntil(callable $check, string $message): void
    {
        for ($i = 0; $i < 50; $i++) {
            if ($check()) {
                return;
            }
            usleep(100_000);
        }
        self::fail($message);
    }

    #[TestDox('Saving a step fails: no tick, a message names the step, and it goes away once saving works')]
    public function testSavingFails(): void
    {
        $poster = $this->givenPosterToReview();
        $this->visit("/poster/$poster");
        $this->script("window.realFetch = window.fetch; window.fetch = () => Promise.reject(new TypeError('offline'));");

        $this->click('.savebar .next');

        $this->waitFor("!document.querySelector('.not-saved').hidden", 'No message');
        self::assertStringContainsString('Anlass', $this->script("return document.querySelector('.not-saved').textContent;"));
        self::assertStringNotContainsString('✓', $this->script("return document.querySelector('.where select').options[0].textContent;"));

        $this->script('window.fetch = window.realFetch;');
        $this->click('.savebar .back');
        $this->click('.savebar .next');
        $this->waitForTick(0);
        self::assertTrue($this->script("return document.querySelector('.not-saved').hidden;"));
    }
}
