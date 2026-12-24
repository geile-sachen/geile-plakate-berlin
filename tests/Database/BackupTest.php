<?php
// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace GeilePlakate\Tests\Database;

use GeilePlakate\Tests\Support\DatabaseTestCase;
use PHPUnit\Framework\Attributes\TestDox;

/** Spec: backup-export */
final class BackupTest extends DatabaseTestCase
{
    #[TestDox('Large month: several files that together hold every photo once')]
    public function testLargeMonth(): void
    {
        $poster = self::givenPoster();
        foreach (['2026-11-30', '2026-12-01', '2026-12-02', '2026-12-03', '2026-12-31'] as $i => $day) {
            self::insert('poster_files', ['poster_id' => $poster, 'kind' => 'original', 'storage_key' => "aa/file$i.jpg",
                'mime' => 'image/jpeg', 'bytes' => 40, 'created_at' => "$day 12:00:00"]);
        }

        $parts = backup_photo_parts(limit: 100);

        self::assertSame(['2026-11', '2026-12', '2026-12-2'], array_keys($parts));
        self::assertSame(['aa/file1.jpg', 'aa/file2.jpg'], $parts['2026-12']['files']);
        self::assertCount(5, array_unique(array_merge(...array_column(array_values($parts), 'files'))));
    }

    #[TestDox('Backup forgotten: one email a month')]
    public function testBackupForgotten(): void
    {
        $this->givenOwnerWithAnOldPoster();
        save_setting('backup_downloaded_at', (string)(time() - 32 * 86400));

        self::assertSame(['owner@example.org'], self::remindedOwners());

        save_setting('backup_reminded_at', (string)(time() - 86400));
        self::assertSame([], self::remindedOwners(), 'no second email the next day');

        save_setting('backup_reminded_at', (string)(time() - 32 * 86400));
        self::assertCount(1, self::remindedOwners(), 'but one after another month');
    }

    #[TestDox('Backup made recently: no email')]
    public function testBackupMadeRecently(): void
    {
        $this->givenOwnerWithAnOldPoster();
        save_setting('backup_downloaded_at', (string)(time() - 86400));

        self::assertSame([], self::remindedOwners());
    }

    /** @return list<string> addresses that got an email */
    private static function remindedOwners(): array
    {
        $to = [];
        backup_remind(static function (string $email) use (&$to): void {
            $to[] = $email;
        });
        return $to;
    }

    private function givenOwnerWithAnOldPoster(): void
    {
        self::insert('users', ['email' => 'owner@example.org', 'password_hash' => 'x', 'totp_secret' => 'x', 'created_at' => '2026-01-01 00:00:00']);
        self::givenPoster(['created_at' => '2026-01-01 00:00:00']);
    }
}
