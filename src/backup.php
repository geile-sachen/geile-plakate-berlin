<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
//
// Backup export (spec: backup-export): the database as an SQL file and the
// photos as ZIP files, to keep in a second place. Restoring: docs/setup.md.

declare(strict_types=1);

// Sign-in data stays out of the file. After a restore, /setup makes a new account.
const BACKUP_SKIPPED_TABLES = ['users', 'recovery_codes', 'sessions', 'login_attempts', 'upload_keys'];
const BACKUP_PART_BYTES = 400 * 1024 * 1024; // one ZIP must be made and sent within the script time limit
const BACKUP_REMINDER_DAYS = 31;

/** Writes the database as SQL, one statement at a time, so that memory use stays small. */
function backup_database(callable $write): void
{
    $pdo = db();
    $write("-- geileplakate database backup, " . gmdate('Y-m-d H:i') . " UTC\nSET NAMES utf8mb4;\nSET FOREIGN_KEY_CHECKS = 0;\n");
    // One consistent state, even when a photo is uploaded meanwhile.
    $pdo->exec('START TRANSACTION WITH CONSISTENT SNAPSHOT');
    try {
        foreach ($pdo->query("SHOW FULL TABLES WHERE Table_type = 'BASE TABLE'")->fetchAll(PDO::FETCH_COLUMN) as $table) {
            $create = $pdo->query("SHOW CREATE TABLE `$table`")->fetch(PDO::FETCH_NUM)[1];
            $write("\nDROP TABLE IF EXISTS `$table`;\n$create;\n");
            if (in_array($table, BACKUP_SKIPPED_TABLES, true)) {
                continue;
            }
            foreach ($pdo->query("SELECT * FROM `$table`") as $row) {
                $values = array_map(static fn($v) => match (true) {
                    $v === null => 'NULL',
                    is_int($v), is_float($v) => (string)$v,
                    default => $pdo->quote($v),
                }, array_values($row));
                $write("INSERT INTO `$table` (`" . implode('`, `', array_keys($row)) . '`) VALUES (' . implode(', ', $values) . ");\n");
            }
        }
    } finally {
        $pdo->exec('COMMIT');
    }
    $write("\nSET FOREIGN_KEY_CHECKS = 1;\n");
}

/**
 * The photo downloads: one per month of upload, split when a month is large.
 * Past months only change when a poster is deleted, so each month needs saving once.
 * @return array<string, array{files: list<string>, bytes: int}> name like "2026-12" or "2026-12-2" => storage keys
 */
function backup_photo_parts(int $limit = BACKUP_PART_BYTES): array
{
    $parts = [];
    $month = '';
    $n = 1;
    foreach (db()->query("SELECT storage_key, bytes, DATE_FORMAT(created_at, '%Y-%m') AS month FROM poster_files ORDER BY id")->fetchAll() as $f) {
        if ($f['month'] !== $month) {
            $month = $f['month'];
            $n = 1;
        }
        $name = $month . ($n > 1 ? "-$n" : '');
        if (isset($parts[$name]) && $parts[$name]['bytes'] + (int)$f['bytes'] > $limit) {
            $n++;
            $name = "$month-$n";
        }
        $parts[$name] ??= ['files' => [], 'bytes' => 0];
        $parts[$name]['files'][] = $f['storage_key'];
        $parts[$name]['bytes'] += (int)$f['bytes'];
    }
    return $parts;
}

/** Packs stored files into a ZIP with the folder layout of the storage folder. Returns the temporary file. */
function backup_zip(array $keys): string
{
    $file = storage_dir() . '/backup-' . bin2hex(random_bytes(8)) . '.tmp';
    $zip = new ZipArchive();
    $ok = $zip->open($file, ZipArchive::CREATE | ZipArchive::EXCL) === true;
    foreach ($keys as $key) {
        if (!is_file(storage_path($key))) {
            app_log("Backup: file $key is missing");
            continue;
        }
        // Photos are compressed already.
        $ok = $ok && $zip->addFile(storage_path($key), $key) && $zip->setCompressionName($key, ZipArchive::CM_STORE);
    }
    if (!$ok || !$zip->close() || !is_file($file)) {
        @unlink($file);
        throw new RuntimeException('The ZIP file could not be made');
    }
    return $file;
}

/** Cron step: one email a month when the last database download is too old. Also removes leftovers of broken downloads. */
function backup_remind(?callable $send = null): void
{
    foreach (glob(storage_dir() . '/backup-*.tmp') ?: [] as $file) {
        if ((int)@filemtime($file) < time() - 86400) {
            @unlink($file);
        }
    }
    $limit = time() - BACKUP_REMINDER_DAYS * 86400;
    $oldest = db()->query('SELECT UNIX_TIMESTAMP(MIN(created_at)) FROM posters')->fetchColumn();
    if ($oldest === null || (int)$oldest > $limit
        || (int)setting('backup_downloaded_at') > $limit || (int)setting('backup_reminded_at') > $limit) {
        return;
    }
    $email = db()->query('SELECT email FROM users ORDER BY id LIMIT 1')->fetchColumn();
    if ($email !== false) {
        ($send ?? 'send_mail')((string)$email, t('backup_mail_subject'), t('backup_mail_body'));
        save_setting('backup_reminded_at', (string)time());
    }
}
