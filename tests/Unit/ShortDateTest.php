<?php
// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace GeilePlakate\Tests\Unit;

use PHPUnit\Framework\Attributes\TestDox;
use PHPUnit\Framework\TestCase;

final class ShortDateTest extends TestCase
{
    protected function tearDown(): void
    {
        unset_page_language();
    }

    #[TestDox('US English: short dates in the interface are month first in English, day first in German')]
    public function testShortDate(): void
    {
        $day = new \DateTimeImmutable('2026-03-05 12:00');

        set_page_language('en');
        self::assertSame(['03/05/2026', '03/05'], [short_date($day), short_date($day, false)]);
        set_page_language('de');
        self::assertSame(['05.03.2026', '05.03.'], [short_date($day), short_date($day, false)]);
    }
}
