<?php
// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace GeilePlakate\Tests\Database;

use GeilePlakate\Tests\Support\DatabaseTestCase;

final class MigrationTest extends DatabaseTestCase
{
    public function testSecondRunChangesNothing(): void
    {
        self::assertSame(count(migration_files()), self::countRows('migrations'));
        self::assertSame([], migrate(true));
    }
}
