<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
//
// Entry point for PHP's built-in web server, started by WebTestCase. Does what
// public/.htaccess does on the real server: files as they are, the rest to
// index.php.

declare(strict_types=1);

$dir = (string)getenv('GEILEPLAKATE_TEST_DIR');
if (PHP_SAPI !== 'cli-server' || $dir === '') {
    exit(1);
}
define('APP_VAR_DIR', $dir);
define('APP_CONFIG_FILE', $dir . '/config.php');
define('APP_VERSION_FILE', $dir . '/VERSION');
define('APP_MAIL_LOG', $dir . '/mail.log');

$public = dirname(__DIR__, 2) . '/public';
$path = (string)parse_url((string)$_SERVER['REQUEST_URI'], PHP_URL_PATH);
if ($path !== '/' && is_file($public . $path)) {
    return false;
}
require $public . '/index.php';
