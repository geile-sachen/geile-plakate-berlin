<?php
// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace GeilePlakate\Tests\Web;

use GeilePlakate\Tests\Support\WebTestCase;
use PHPUnit\Framework\Attributes\TestDox;

/** Spec: backup-export */
final class BackupPageTest extends WebTestCase
{
    #[TestDox('Restore the database: everything is as it was at the download')]
    public function testRestoreTheDatabase(): void
    {
        $this->signedInOwner();
        $poster = self::givenPoster(['title' => "It's \"laut\"; \\ 100 %\nzweite Zeile 🎉;\n-- kein Kommentar", 'gps_lat' => 52.4895, 'gps_lng' => 13.4280]);
        update_poster_place($poster);
        self::givenTag($poster, 'occasion.music', confirmed: true);
        self::givenAiAnswer($poster, ['title' => 'Laut']);
        $before = self::contents();

        $sql = gzdecode($this->get('/backup/database')->body);
        delete_poster($poster);
        db()->exec('DELETE FROM tags');
        self::import($sql);

        // Remembering the download itself is the only change since.
        unset($before['settings']);
        $after = self::contents();
        unset($after['settings']);
        self::assertSame($before, $after);
        self::assertSame('', (string)db()->query('SELECT GROUP_CONCAT(email) FROM users')->fetchColumn());
        self::assertSame([], migrate(), 'the app takes over the restored database');
    }

    #[TestDox('Sign-in data: it is not in the file')]
    public function testSignInData(): void
    {
        $secret = totp_new_secret();
        create_owner('owner@example.org', 'a long password', $secret, 0);
        $user = db()->query('SELECT * FROM users')->fetch();
        $this->signedInAs((int)$user['id']);

        $sql = gzdecode($this->get('/backup/database')->body);

        foreach ([$secret, $user['password_hash'], 'owner@example.org', 'INTO `recovery_codes`', 'INTO `sessions`'] as $private) {
            self::assertStringNotContainsString($private, $sql);
        }
        self::assertStringEndsWith("SET FOREIGN_KEY_CHECKS = 1;\n", $sql, 'the file is complete');
    }

    #[TestDox('Photos of a month: every file, unchanged')]
    public function testPhotosOfAMonth(): void
    {
        $this->signedInOwner();
        $poster = self::givenPoster();
        $contents = [];
        foreach (['original', 'large', 'thumb'] as $kind) {
            $key = storage_new_key('jpg');
            $contents[$key] = random_bytes(5000);
            @mkdir(dirname(storage_path($key)), 0700, true);
            file_put_contents(storage_path($key), $contents[$key]);
            self::insert('poster_files', ['poster_id' => $poster, 'kind' => $kind, 'storage_key' => $key,
                'mime' => 'image/jpeg', 'bytes' => 5000, 'created_at' => '2026-12-05 12:00:00']);
        }
        self::assertStringContainsString('href="/backup/photos/2026-12"', $this->get('/backup')->body);

        $file = TEST_DIR . '/download.zip';
        file_put_contents($file, $this->get('/backup/photos/2026-12')->body);

        $zip = new \ZipArchive();
        self::assertTrue($zip->open($file));
        self::assertSame(3, $zip->numFiles);
        foreach ($contents as $key => $content) {
            self::assertSame($content, $zip->getFromName($key));
        }
        self::assertSame([], glob(storage_dir() . '/backup-*'), 'nothing is left on the server');
        self::assertSame(404, $this->get('/backup/photos/2020-01')->status);
    }

    #[TestDox('Visitor asks for a backup: the sign-in page is shown')]
    public function testVisitorAsksForABackup(): void
    {
        foreach (['/backup', '/backup/database', '/backup/photos/2026-12'] as $path) {
            self::assertSame('/login', $this->get($path)->header('Location'));
        }
    }

    private static function contents(): array
    {
        $all = [];
        foreach (db()->query('SHOW TABLES')->fetchAll(\PDO::FETCH_COLUMN) as $table) {
            if (!in_array($table, BACKUP_SKIPPED_TABLES, true)) {
                $all[$table] = db()->query("SELECT * FROM `$table` ORDER BY 1, 2")->fetchAll();
            }
        }
        return $all;
    }

    /** Statements end with ";" at a line end; line ends inside texts are escaped. */
    private static function import(string $sql): void
    {
        foreach (preg_split('~;\n~', $sql, -1, PREG_SPLIT_NO_EMPTY) as $statement) {
            if (trim($statement) !== '') {
                db()->exec($statement);
            }
        }
    }
}
