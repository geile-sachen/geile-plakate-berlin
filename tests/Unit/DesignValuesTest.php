<?php
// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace GeilePlakate\Tests\Unit;

use PHPUnit\Framework\Attributes\TestDox;
use PHPUnit\Framework\TestCase;

/** Spec: admin-interface. Keeps the private app's stylesheet on its base values. */
final class DesignValuesTest extends TestCase
{
    /** @return list<array{string, string}> property and value of every rule outside the :root blocks */
    private static function declarations(): array
    {
        $css = (string)file_get_contents(dirname(__DIR__, 2) . '/public/assets/app.css');
        $css = preg_replace(['~/\*.*?\*/~s', '~:root\s*\{[^}]*\}~'], '', $css);
        preg_match_all('~\{([^{}]*)\}~', $css, $blocks);
        $found = [];
        foreach ($blocks[1] as $block) {
            foreach (array_filter(array_map('trim', explode(';', $block))) as $line) {
                $found[] = array_map('trim', explode(':', $line, 2));
            }
        }
        self::assertGreaterThan(100, count($found));
        return $found;
    }

    #[TestDox('Typeface: the app is set in Nimbus Sans, regular and bold, from its own files')]
    public function testTypeface(): void
    {
        $root = dirname(__DIR__, 2) . '/public/assets/';
        $css = (string)file_get_contents($root . 'app.css');
        self::assertMatchesRegularExpression('~--font: "Nimbus Sans",~', $css);
        foreach (['regular' => 400, 'bold' => 700] as $file => $weight) {
            self::assertMatchesRegularExpression('~@font-face \{ font-family: "Nimbus Sans"; src: url\("vendor/nimbus-sans-' . $file . '\.woff2"\) format\("woff2"\); font-weight: ' . $weight . ';~', $css);
            self::assertFileExists($root . 'vendor/nimbus-sans-' . $file . '.woff2');
        }
        $own = array_filter(self::declarations(), static fn($d) => in_array($d[0], ['font', 'font-family'], true)
            && !str_contains($d[1], 'var(--font)') && !str_contains($d[1], 'inherit') && !str_contains($d[1], 'Nimbus Sans'));
        self::assertSame([], array_values($own));
    }

    #[TestDox('A colour outside the base values: the test names it')]
    public function testColours(): void
    {
        $own = array_filter(self::declarations(), static fn($d) => $d[0] !== 'content'
            && preg_match('~#[0-9a-f]{3,8}\b|\b(rgb|hsl|oklch|color-mix)a?\(|\b(white|black|green|red|gr[ae]y)\b~i', $d[1]) === 1);
        self::assertSame([], array_values($own));
    }

    #[TestDox('A font size, corner or distance outside the base values: the test names it')]
    public function testSizes(): void
    {
        $own = array_filter(self::declarations(), static function (array $d): bool {
            if (preg_match('~^(font-size|border-radius|gap|(row|column)-gap|(margin|padding)(-\w+)*)$~', $d[0]) !== 1) {
                return false;
            }
            // -1px lets a line sit on top of another line; every other length must be a base value.
            return $d[1] !== '-1px' && preg_match('~\d(px|rem|em|vw|vh)~', $d[1]) === 1;
        });
        self::assertSame([], array_values($own));
    }
}
