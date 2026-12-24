<?php
// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace GeilePlakate\Tests\Unit;

use PHPUnit\Framework\TestCase;

/** Migration files are cut into whole statements. */
final class SplitSqlTest extends TestCase
{
    public function testStatementsStayWhole(): void
    {
        self::assertSame(
            ['CREATE TABLE a (x INT)', "CREATE TABLE b (\n  y INT\n)"],
            split_sql("-- comment\nCREATE TABLE a (x INT);\n\nCREATE TABLE b (\n  y INT\n);\n")
        );
    }

    public function testEveryMigrationHasStatements(): void
    {
        self::assertNotEmpty(migration_files());
        foreach (migration_files() as $version => $file) {
            self::assertNotEmpty(split_sql((string)file_get_contents($file)), "migration $version");
        }
    }
}
