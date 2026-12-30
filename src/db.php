<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
//
// Database access (MariaDB through PDO, prepared statements only) and
// updates after a deploy: numbered SQL files in migrations/, the vocabulary and
// the places. The first request after a deploy applies what is missing.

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
        // Newer MariaDB refuses a locking read of a row that changed since the transaction's first read
        // (error 1020, innodb_snapshot_isolation), so a second press of Publish failed instead of waiting.
        // Every transaction here locks what it changes, so it only needs to see the newest committed rows.
        $pdo->exec('SET SESSION TRANSACTION ISOLATION LEVEL READ COMMITTED');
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
 * Brings the database up to date after a deploy: migrations, vocabulary and
 * places. A marker file remembers the state of those files, so normal
 * requests skip this. The cron job always checks ($force), which also covers a
 * database that was restored from a backup.
 */
function update_app(bool $force = false): void
{
    $version = update_key();
    $marker = var_dir() . '/updated-to';
    if (!$force && is_file($marker) && trim((string)file_get_contents($marker)) === $version) {
        return;
    }
    $pdo = db();
    if ((int)$pdo->query("SELECT GET_LOCK('geileplakate_migrate', 30)")->fetchColumn() !== 1) {
        throw new RuntimeException('Could not get the migration lock');
    }
    try {
        migrate();
        seed_vocabulary();
        seed_places();
    } finally {
        $pdo->query("SELECT RELEASE_LOCK('geileplakate_migrate')");
    }
    @mkdir(dirname($marker), 0750, true);
    @file_put_contents($marker, $version, LOCK_EX);
}

/**
 * Changes as soon as a migration or a seed file changes. Not the revision: a deploy uploads that
 * last, and the migrations first, so that the next request brings the database up to date before
 * the new code that needs it arrives (tools/deploy.lftp).
 */
function update_key(): string
{
    clearstatcache();
    $files = [...array_values(migration_files()), APP_ROOT . VOCAB_SEED, APP_ROOT . PLACES_FILE];
    return md5(implode('|', array_map(static fn($f) => basename($f) . '@' . (int)@filemtime($f) . ':' . (int)@filesize($f), $files)));
}

/**
 * Applies missing migrations. When one stops halfway, the next call runs it
 * again from the start, so every migration must be safe to repeat.
 * @return list<string> versions applied in this call
 */
function migrate(): array
{
    $pdo = db();
    $pdo->exec('CREATE TABLE IF NOT EXISTS migrations (
        version VARCHAR(20) NOT NULL PRIMARY KEY,
        applied_at DATETIME NOT NULL
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci');
    $done = $pdo->query('SELECT version FROM migrations')->fetchAll(PDO::FETCH_COLUMN);
    $applied = [];
    foreach (migration_files() as $version => $file) {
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
    return $applied;
}

/** Splits a migration file into statements: separated by ";" at line end, "--" comments dropped. */
function split_sql(string $sql): array
{
    $sql = (string)preg_replace('~^\s*--.*$~m', '', $sql);
    $parts = preg_split('~;\s*$~m', $sql) ?: [];
    return array_values(array_filter(array_map('trim', $parts), fn($s) => $s !== ''));
}

function setting(string $name, string $default = ''): string
{
    $st = db()->prepare('SELECT value FROM settings WHERE name = ?');
    $st->execute([$name]);
    $v = $st->fetchColumn();
    return $v === false ? $default : (string)$v;
}

function save_setting(string $name, string $value): void
{
    db()->prepare('REPLACE INTO settings (name, value, updated_at) VALUES (?, ?, UTC_TIMESTAMP())')->execute([$name, $value]);
}
