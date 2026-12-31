<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
//
// Loads the app for the tests, with its own config and a throw-away folder
// for files, so a test never touches the data of a locally running app.

declare(strict_types=1);

require dirname(__DIR__) . '/vendor/autoload.php';

$dir = sys_get_temp_dir() . '/geileplakate-tests-' . bin2hex(random_bytes(6));
mkdir($dir . '/storage', 0700, true);

$env = static fn(string $name, string $default): string => ($v = getenv($name)) === false ? $default : $v;
file_put_contents($dir . '/config.php', "<?php\nreturn " . var_export([
    'check_token' => str_repeat('c', 32),
    'setup_token' => str_repeat('s', 32),
    'storage_dir' => $dir . '/storage',
    'site_url' => 'https://example.org', // links in social posts (spec: publishing-channels)
    'openrouter_key' => '', // empty: tests never call the AI service
    'db' => [
        'host' => $env('TEST_DB_HOST', '127.0.0.1'),
        'name' => $env('TEST_DB_NAME', 'geileplakate_test'),
        'user' => $env('TEST_DB_USER', 'gp_test'),
        'pass' => $env('TEST_DB_PASS', 'gp_test'),
    ],
], true) . ";\n");

define('TEST_DIR', $dir);
define('APP_VAR_DIR', $dir);
define('APP_CONFIG_FILE', $dir . '/config.php');
define('APP_MAIL_LOG', $dir . '/mail.log');

register_shutdown_function(static function () use ($dir): void {
    $files = new RecursiveIteratorIterator(
        new RecursiveDirectoryIterator($dir, FilesystemIterator::SKIP_DOTS),
        RecursiveIteratorIterator::CHILD_FIRST
    );
    foreach ($files as $f) {
        $f->isDir() ? rmdir($f->getPathname()) : unlink($f->getPathname());
    }
    rmdir($dir);
});

require dirname(__DIR__) . '/src/bootstrap.php';
