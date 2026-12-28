<?php
// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace GeilePlakate\Tests\Database;

use GeilePlakate\Tests\Support\DatabaseTestCase;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\TestDox;

/** Spec: designer-credits */
final class DesignerCreditsTest extends DatabaseTestCase
{
    #[TestDox('Two designers: both are credited in the chosen order')]
    public function testTwoDesigners(): void
    {
        $poster = self::givenPoster();

        save_poster_designers($poster, ['Zora Beispiel', ' Studio  Muster ', '', 'zora beispiel']);
        self::assertSame(['Zora Beispiel', 'Studio Muster'], self::credits($poster));

        save_poster_designers($poster, ['Studio Muster', 'Zora Beispiel']);
        self::assertSame(['Studio Muster', 'Zora Beispiel'], self::credits($poster));
        self::assertSame(2, self::countRows('designers'));
    }

    #[TestDox('Remove a designer: only the other one is credited')]
    public function testRemoveADesigner(): void
    {
        $poster = self::givenPoster();
        save_poster_designers($poster, ['Zora Beispiel', 'Studio Muster']);

        save_poster_designers($poster, ['', 'Studio Muster']);

        self::assertSame(['Studio Muster'], self::credits($poster));
        self::assertNull(find_credit_by_name('designers', 'Zora Beispiel'), 'a record without posters and link is removed');
    }

    #[TestDox('Remove a designer who has a link: the record stays')]
    public function testRecordWithLinkStays(): void
    {
        $poster = self::givenPoster();
        save_poster_designers($poster, ['Zora Beispiel']);
        update_credit('designers', (int)find_credit_by_name('designers', 'Zora Beispiel')['id'], 'Zora Beispiel', 'https://example.org');

        save_poster_designers($poster, []);

        self::assertSame([], self::credits($poster));
        self::assertNotNull(find_credit_by_name('designers', 'Zora Beispiel'));
    }

    #[TestDox('Known name: the existing designer is credited, accents make a difference')]
    public function testKnownName(): void
    {
        save_poster_designers(self::givenPoster(), ['Müller']);
        $poster = self::givenPoster();

        save_poster_designers($poster, ['MÜLLER']);
        self::assertSame(['Müller'], self::credits($poster));
        self::assertSame(1, self::countRows('designers'));

        save_poster_designers($poster, ['Muller']);
        self::assertSame(['Muller'], self::credits($poster));
        self::assertSame(2, self::countRows('designers'));
    }

    #[TestDox('Credit added later: the public facts show it without publishing again')]
    public function testCreditAddedLater(): void
    {
        $poster = self::givenReviewedPoster();
        publish_poster($poster);

        save_poster_designers($poster, ['Zora Beispiel']);

        self::assertSame([['name' => 'Zora Beispiel', 'url' => '', 'links' => []]], poster_public_facts(find_poster($poster), 'de')['designers']);
        update_credit('designers', (int)find_credit_by_name('designers', 'Zora Beispiel')['id'], 'Zora Beispiel', ['zora.example', 'instagram.com/zora']);
        self::assertSame([['name' => 'Zora Beispiel', 'url' => 'https://zora.example', 'links' => ['https://zora.example', 'https://instagram.com/zora']]],
            poster_public_facts(find_poster($poster), 'de')['designers'], 'url is the first link');
    }

    #[TestDox('Corrected spelling: all posters show the new name')]
    public function testCorrectedSpelling(): void
    {
        $posters = [self::givenPoster(), self::givenPoster()];
        foreach ($posters as $poster) {
            save_poster_designers($poster, ['Zora Beispil']);
        }

        self::assertNull(update_credit('designers', (int)find_credit_by_name('designers', 'Zora Beispil')['id'], 'Zora Beispiel', 'example.org/zora'));

        foreach ($posters as $poster) {
            self::assertSame(['Zora Beispiel'], self::credits($poster));
        }
        self::assertSame('https://example.org/zora', poster_designers($posters[0])[0]['url']);
    }

    #[TestDox('Name already taken: refused, both records stay')]
    public function testNameAlreadyTaken(): void
    {
        $poster = self::givenPoster();
        save_poster_designers($poster, ['Zora Beispiel', 'Studio Muster']);

        self::assertNotNull(update_credit('designers', (int)find_credit_by_name('designers', 'Studio Muster')['id'], 'zora beispiel', ''));

        self::assertSame(['Zora Beispiel', 'Studio Muster'], self::credits($poster));
    }

    #[DataProvider('unsafeLinks')]
    #[TestDox('Unsafe link: "$link" is refused')]
    public function testUnsafeLink(string $link): void
    {
        save_poster_designers(self::givenPoster(), ['Zora Beispiel']);
        $id = (int)find_credit_by_name('designers', 'Zora Beispiel')['id'];

        self::assertNotNull(update_credit('designers', $id, 'Zora Beispiel', $link));

        self::assertSame('', find_credit('designers', $id)['url']);
    }

    /** @return list<array{string}> */
    public static function unsafeLinks(): array
    {
        return [['javascript:alert(1)'], ['data:text/html,x'], ['ftp://example.org'], ['https://'], ['https://exa mple.org'], ["https://example.org/\nx"]];
    }

    /** @return list<string> */
    private static function credits(int $poster): array
    {
        return array_column(poster_designers($poster), 'name');
    }
}
