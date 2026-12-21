<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
// The migration splitter must keep statements whole.

declare(strict_types=1);

if (!defined('APP_ROOT')) {
    define('APP_ROOT', APP_ROOT_TESTS);
}
require_once APP_ROOT_TESTS . '/src/config.php';
require_once APP_ROOT_TESTS . '/src/db.php';

$parts = split_sql("-- comment\nCREATE TABLE a (x INT);\n\nCREATE TABLE b (\n  y INT\n);\n");
check(count($parts) === 2, 'two statements found');
check(str_starts_with($parts[1], 'CREATE TABLE b'), 'second statement intact');
foreach (migration_files() as $v => $f) {
    check(count(split_sql((string)file_get_contents($f))) > 0, "migration $v has statements");
}
