<?php
// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace GeilePlakate\Tests\Support;

use PDO;
use PHPUnit\Framework\TestCase;
use RuntimeException;

/**
 * Base for tests that need the database. The schema is built from the real
 * migrations once per run; before every test all tables go back to how a
 * fresh install looks (vocabulary and places loaded, no posters, no owner).
 */
abstract class DatabaseTestCase extends TestCase
{
    /** Never changed by the app after loading, and slow to restore. */
    private const KEEP = ['migrations', 'places'];

    /** @var array<string, list<array<string, mixed>>>|null table => rows of a fresh install */
    private static ?array $fresh = null;

    protected function setUp(): void
    {
        parent::setUp();
        if (self::$fresh === null) {
            self::install();
        } else {
            self::reset();
        }
    }

    private static function install(): void
    {
        $name = (string)config('db.name');
        if (!str_ends_with($name, '_test')) {
            throw new RuntimeException("The tests empty the database, so its name must end in _test, not \"$name\"");
        }
        self::withoutForeignKeys(static function (): void {
            foreach (self::tables() as $table) {
                db()->exec("DROP TABLE `$table`");
            }
        });
        migrate();
        seed_vocabulary();
        seed_places();
        $fresh = [];
        foreach (array_diff(self::tables(), self::KEEP) as $table) {
            $fresh[$table] = db()->query("SELECT * FROM `$table`")->fetchAll();
        }
        self::$fresh = $fresh;
    }

    private static function reset(): void
    {
        if (db()->inTransaction()) {
            db()->rollBack();
        }
        self::withoutForeignKeys(static function (): void {
            db()->beginTransaction();
            foreach (self::$fresh ?? [] as $table => $rows) {
                db()->exec("DELETE FROM `$table`");
                foreach ($rows as $row) {
                    self::insert($table, $row);
                }
            }
            db()->commit();
        });
    }

    /** @return list<string> */
    private static function tables(): array
    {
        return db()->query('SHOW TABLES')->fetchAll(PDO::FETCH_COLUMN);
    }

    private static function withoutForeignKeys(callable $work): void
    {
        db()->exec('SET FOREIGN_KEY_CHECKS = 0');
        try {
            $work();
        } finally {
            db()->exec('SET FOREIGN_KEY_CHECKS = 1');
        }
    }

    /** Adds a row and returns its id. */
    protected static function insert(string $table, array $row): int
    {
        $columns = implode(', ', array_map(static fn($c) => "`$c`", array_keys($row)));
        $marks = implode(', ', array_fill(0, count($row), '?'));
        db()->prepare("INSERT INTO `$table` ($columns) VALUES ($marks)")->execute(array_values($row));
        return (int)db()->lastInsertId();
    }

    protected static function countRows(string $table): int
    {
        return (int)db()->query("SELECT COUNT(*) FROM `$table`")->fetchColumn();
    }

    /** A poster without image files; pass columns to override the defaults. */
    /** A poster; with 'public_no' it is the only poster of an entry with that number. */
    protected static function givenPoster(array $columns = []): int
    {
        $now = gmdate('Y-m-d H:i:s');
        $number = $columns['public_no'] ?? null;
        unset($columns['public_no']);
        if ($number !== null) {
            $columns += ['entry_id' => self::insert('entries', ['public_no' => $number, 'published_at' => $now, 'last_motif_no' => 1]), 'motif_no' => 1];
        }
        return self::insert('posters', $columns + [
            'status' => 'inbox', 'spotted_on' => '2026-12-01', 'ai_status' => 'done',
            'created_at' => $now, 'updated_at' => $now,
        ]);
    }

    /** Gives a poster its large copy, as an upload does. Returns the storage key. */
    protected static function givenImage(int $posterId, int $width = 2000, int $height = 2500): string
    {
        $key = storage_new_key('jpg');
        @mkdir(dirname(storage_path($key)), 0750, true);
        $image = imagecreatetruecolor($width, $height);
        imagefill($image, 0, 0, imagecolorallocate($image, 200, 40, 40));
        imagejpeg($image, storage_path($key), 60);
        insert_file_rows($posterId, ['large' => [$key, 'image/jpeg', filesize(storage_path($key)), $width, $height, null]]);
        return $key;
    }

    /** A reviewed poster with an image, ready to be published. */
    protected static function givenReviewedPoster(array $columns = []): int
    {
        $poster = self::givenPoster($columns + ['status' => 'tagged', 'reviewed_at' => gmdate('Y-m-d H:i:s'),
            'spotted_source' => 'photo', 'title' => 'Nacht', 'alt_text' => '']);
        self::givenImage($poster, 400, 500);
        return $poster;
    }

    protected static function tagId(string $key): int
    {
        $st = db()->prepare('SELECT id FROM tags WHERE tag_key = ?');
        $st->execute([$key]);
        $id = $st->fetchColumn();
        self::assertNotFalse($id, "Tag $key is not in the vocabulary");
        return (int)$id;
    }

    protected static function givenTag(int $posterId, string $key, bool $confirmed): void
    {
        self::insert('poster_tags', ['poster_id' => $posterId, 'tag_id' => self::tagId($key),
            'source' => $confirmed ? 'owner' : 'ai', 'confirmed' => (int)$confirmed, 'created_at' => gmdate('Y-m-d H:i:s')]);
    }

    /** A successful AI answer with these texts, as ai_suggest() stores it. */
    protected static function givenAiAnswer(int $posterId, array $text, float $cost = 0.02): int
    {
        return self::insert('ai_runs', ['poster_id' => $posterId, 'model' => 'test/model', 'prompt_version' => 'test',
            'started_at' => gmdate('Y-m-d H:i:s'), 'cost' => $cost,
            'parsed' => json_encode(['tags' => [], 'text' => $text], JSON_UNESCAPED_UNICODE)]);
    }
}
