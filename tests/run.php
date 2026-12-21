<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
//
// Minimal test runner without dependencies: php tests/run.php
// Each tests/*_test.php file calls check() for its assertions.

declare(strict_types=1);

define('APP_ROOT_TESTS', dirname(__DIR__));
$failed = 0;
$passed = 0;

function check(bool $ok, string $what): void
{
    global $failed, $passed;
    if ($ok) {
        $passed++;
    } else {
        $failed++;
        echo "FAIL: $what\n";
    }
}

foreach (glob(__DIR__ . '/*_test.php') ?: [] as $file) {
    require $file;
}
echo "$passed passed, $failed failed\n";
exit($failed > 0 ? 1 : 0);
