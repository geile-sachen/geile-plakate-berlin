<?php
// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace GeilePlakate\Tests\Unit;

use PHPUnit\Framework\TestCase;

/**
 * Two branches can pick the same migration number. migration_files() keys files by number, so one
 * of them would be skipped without a word (it happened with 010 on 2026-12-31).
 */
final class MigrationFilesTest extends TestCase
{
    public function testEveryMigrationHasItsOwnNumber(): void
    {
        $numbers = [];
        foreach (glob(APP_ROOT . '/migrations/*.sql') ?: [] as $file) {
            self::assertMatchesRegularExpression('~^\d{3,}_[a-z0-9_]+\.sql$~', basename($file));
            $numbers[] = explode('_', basename($file), 2)[0];
        }
        self::assertSame(array_values(array_unique($numbers)), $numbers, 'two migrations share a number');
        self::assertSame(count($numbers), count(migration_files()), 'every file is applied');
    }
}
