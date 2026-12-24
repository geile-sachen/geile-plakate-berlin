<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
//
// Read-only access to config/config.php (generated at deploy, never in Git).

declare(strict_types=1);

/**
 * Folder for generated files: logs, markers, the storage fallback. The tests
 * define APP_VAR_DIR and APP_CONFIG_FILE to stay away from the app's own data.
 */
function var_dir(): string
{
    return defined('APP_VAR_DIR') ? (string)constant('APP_VAR_DIR') : APP_ROOT . '/var';
}

/** A config value by dotted key, e.g. config('db.host'). */
function config(string $key, mixed $default = null): mixed
{
    static $config = null;
    if ($config === null) {
        $file = defined('APP_CONFIG_FILE') ? (string)constant('APP_CONFIG_FILE') : APP_ROOT . '/config/config.php';
        $config = is_file($file) ? (require $file) : [];
        if (!is_array($config)) {
            $config = [];
        }
    }
    $value = $config;
    foreach (explode('.', $key) as $part) {
        if (!is_array($value) || !array_key_exists($part, $value)) {
            return $default;
        }
        $value = $value[$part];
    }
    return $value;
}

/** Writes a line to var/log/app.log (outside the web folder, locked). */
function app_log(string $message): void
{
    $dir = var_dir() . '/log';
    if (!is_dir($dir)) {
        @mkdir($dir, 0750, true);
    }
    @file_put_contents($dir . '/app.log', date('c') . ' ' . $message . "\n", FILE_APPEND | LOCK_EX);
}
