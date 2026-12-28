<?php
// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace GeilePlakate\Tests\Unit;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\TestDox;
use PHPUnit\Framework\TestCase;

/** Spec: admin-interface, "Version and reload". */
final class VersionTest extends TestCase
{
    /** @return array<string, array{list<string>, string}> */
    public static function histories(): array
    {
        return [
            'merged pull request' => [['Start', 'Merge pull request #52 from someone/branch', 'Small fix'], '52'],
            'squashed pull request' => [['Merge pull request #52 from someone/branch', 'Add a list (#53)'], '53'],
            'no pull request' => [['Start'], '[0-9a-f]{7,}'],
        ];
    }

    /** @param list<string> $subjects */
    #[DataProvider('histories')]
    #[TestDox('See the version: number after $_dataName')]
    public function testNumber(array $subjects, string $number): void
    {
        $dir = sys_get_temp_dir() . '/gp-version-' . bin2hex(random_bytes(6));
        $git = 'git -C ' . escapeshellarg($dir) . ' -c user.name=Test -c user.email=test@example.org -c commit.gpgsign=false ';
        exec('git init -q ' . escapeshellarg($dir));
        foreach ($subjects as $subject) {
            exec($git . 'commit -q --allow-empty -m ' . escapeshellarg($subject));
        }
        $out = (string)shell_exec('cd ' . escapeshellarg($dir) . ' && ' . escapeshellarg(dirname(__DIR__, 2) . '/tools/version.sh'));
        exec('rm -rf ' . escapeshellarg($dir));
        self::assertMatchesRegularExpression('~^' . $number . ' \d{4}-\d\d-\d\dT\d\d:\d\d:\d\dZ\n$~', $out);
    }

    #[TestDox('Load the page again: an address with two slashes does not lead to another website')]
    public function testReloadStaysHere(): void
    {
        self::assertSame('/evil.example/x', reload_address('//evil.example/x'));
    }
}
