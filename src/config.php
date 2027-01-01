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

/** A short date in the interface: "28.12.2026" in German, "12/28/2026" in US English; without the year "28.12." or "12/28". */
function short_date(DateTimeInterface|int $time, bool $year = true): string
{
    $time = is_int($time) ? new DateTimeImmutable(date('Y-m-d H:i:s', $time)) : $time;
    return $time->format(lang() === 'en' ? ($year ? 'm/d/Y' : 'm/d') : ($year ? 'd.m.Y' : 'd.m.'));
}

/** Version for the owner to read, written at deploy by tools/version.sh; null without a deploy. */
function version_label(): ?string
{
    $file = defined('APP_VERSION_FILE') ? (string)constant('APP_VERSION_FILE') : APP_ROOT . '/VERSION';
    $text = is_file($file) ? trim((string)file_get_contents($file)) : '';
    if (!preg_match('~^([0-9a-f]+) (\d{4}-\d\d-\d\dT\d\d:\d\d:\d\dZ)$~', $text, $m)) {
        return null;
    }
    $time = new DateTimeImmutable($m[2]);
    $local = $time->setTimezone(new DateTimeZone('Europe/Berlin'));
    return $m[1] . ' · ' . short_date($local) . ', ' . $local->format('H:i');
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
