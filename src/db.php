<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
//
// Database access (MariaDB through PDO, prepared statements only) and
// schema migrations. Migrations are numbered SQL files in migrations/; the
// app applies missing ones on the first request after a deploy.

declare(strict_types=1);

function db_configured(): bool
{
    return (string)config('db.name', '') !== '' && (string)config('db.user', '') !== '';
}

function db(): PDO
{
    static $pdo = null;
    if ($pdo === null) {
        $dsn = sprintf('mysql:host=%s;dbname=%s;charset=utf8mb4', config('db.host', 'localhost'), config('db.name'));
        $pdo = new PDO($dsn, (string)config('db.user'), (string)config('db.pass'), [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_EMULATE_PREPARES => false,
        ]);
        $pdo->exec("SET time_zone = '+00:00'");
    }
    return $pdo;
}

/** @return array<string,string> version => file path, sorted */
function migration_files(): array
{
    $files = [];
    foreach (glob(APP_ROOT . '/migrations/*.sql') ?: [] as $f) {
        if (preg_match('~/(\d{3,})_[a-z0-9_]+\.sql$~', $f, $m)) {
            $files[$m[1]] = $f;
        }
    }
    ksort($files, SORT_STRING);
    return $files;
}

/**
 * Applies missing migrations. A marker file remembers the newest applied
 * version, so normal requests do not touch the database for this.
 * @return list<string> versions applied in this call
 */
function migrate(bool $force = false): array
{
    $files = migration_files();
    if (!$files) {
        return [];
    }
    $latest = (string)array_key_last($files);
    $marker = APP_ROOT . '/var/schema-version';
    if (!$force && is_file($marker) && trim((string)file_get_contents($marker)) === $latest) {
        return [];
    }

    $pdo = db();
    $got = (int)$pdo->query("SELECT GET_LOCK('geileplakate_migrate', 30)")->fetchColumn();
    if ($got !== 1) {
        throw new RuntimeException('Could not get the migration lock');
    }
    $applied = [];
    try {
        $pdo->exec('CREATE TABLE IF NOT EXISTS migrations (
            version VARCHAR(20) NOT NULL PRIMARY KEY,
            applied_at DATETIME NOT NULL
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci');
        $done = $pdo->query('SELECT version FROM migrations')->fetchAll(PDO::FETCH_COLUMN);
        foreach ($files as $version => $file) {
            if (in_array((string)$version, $done, true)) {
                continue;
            }
            foreach (split_sql((string)file_get_contents($file)) as $statement) {
                $pdo->exec($statement);
            }
            $pdo->prepare('INSERT INTO migrations (version, applied_at) VALUES (?, UTC_TIMESTAMP())')->execute([(string)$version]);
            $applied[] = (string)$version;
            app_log("Migration $version applied");
        }
    } finally {
        $pdo->query("SELECT RELEASE_LOCK('geileplakate_migrate')");
    }
    @mkdir(dirname($marker), 0750, true);
    @file_put_contents($marker, $latest, LOCK_EX);
    return $applied;
}

/** Splits a migration file into statements: separated by ";" at line end, "--" comments dropped. */
function split_sql(string $sql): array
{
    $sql = (string)preg_replace('~^\s*--.*$~m', '', $sql);
    $parts = preg_split('~;\s*$~m', $sql) ?: [];
    return array_values(array_filter(array_map('trim', $parts), fn($s) => $s !== ''));
}
