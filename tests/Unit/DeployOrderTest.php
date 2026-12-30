<?php
// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace GeilePlakate\Tests\Unit;

use PHPUnit\Framework\TestCase;

/** The deploy brings the database up to date before the code that needs it arrives. */
final class DeployOrderTest extends TestCase
{
    public function testMigrationsAndDataAreUploadedBeforeTheCode(): void
    {
        $lines = array_values(array_filter(
            file(APP_ROOT . '/tools/deploy.lftp', FILE_IGNORE_NEW_LINES) ?: [],
            static fn(string $l): bool => preg_match('~^\s*(mirror|source|put)\b~', $l) === 1,
        ));
        $first = static function (string $pattern) use ($lines): int {
            foreach ($lines as $i => $line) {
                if (preg_match($pattern, $line)) {
                    return $i;
                }
            }
            self::fail("No upload matches $pattern");
        };

        $code = min($first('~build/ \./~'), $first('~^\s*source changed~'));
        self::assertLessThan($code, $first('~build/migrations/ \./migrations/~'));
        self::assertLessThan($code, $first('~build/data/ \./data/~'));
    }
}
