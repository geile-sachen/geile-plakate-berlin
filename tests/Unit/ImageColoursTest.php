<?php
// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace GeilePlakate\Tests\Unit;

use PHPUnit\Framework\Attributes\TestDox;
use PHPUnit\Framework\TestCase;

/** Spec: share-sheet-upload. Colours of copies that the server makes. */
final class ImageColoursTest extends TestCase
{
    // Red, green and blue of the iPhone's colour space "Display P3" as its profile states them.
    private const P3 = [[0.51512, 0.24120, -0.00105], [0.29198, 0.69225, 0.04189], [0.15710, 0.06657, 0.78407]];
    private const SRGB = [[0.43607, 0.22249, 0.01392], [0.38515, 0.71687, 0.09708], [0.14307, 0.06061, 0.71410]];

    #[TestDox('iPhone colours: a copy shows the same colour without the profile')]
    public function testIphoneColours(): void
    {
        // Display P3 (180, 60, 50) is sRGB (196, 47, 41).
        self::assertColour([196, 47, 41], self::copyOf(self::P3, [180, 60, 50]));
        self::assertColour([128, 128, 128], self::copyOf(self::P3, [128, 128, 128]));
        self::assertColour([255, 0, 0], self::copyOf(self::P3, [255, 0, 0]), 'more colourful than a copy can show');
    }

    #[TestDox('Ordinary colours: they stay as they are')]
    public function testOrdinaryColours(): void
    {
        self::assertColour([180, 60, 50], self::copyOf(self::SRGB, [180, 60, 50]));
        self::assertColour([180, 60, 50], self::copyOf(null, [180, 60, 50]));
    }

    private static function assertColour(array $expected, array $actual, string $message = ''): void
    {
        foreach ($expected as $i => $value) {
            self::assertEqualsWithDelta($value, $actual[$i], 4, $message . ' ' . implode(',', $actual));
        }
    }

    /** Makes a JPEG in one colour with a profile, and returns the colour of the copy made from it. */
    private static function copyOf(?array $primaries, array $rgb): array
    {
        $image = imagecreatetruecolor(64, 64);
        imagefill($image, 0, 0, imagecolorallocate($image, ...$rgb));
        $path = TEST_DIR . '/profile.jpg';
        imagejpeg($image, $path, 100);
        if ($primaries !== null) {
            $profile = self::profile($primaries);
            $jpeg = (string)file_get_contents($path);
            file_put_contents($path, "\xFF\xD8\xFF\xE2" . pack('n', strlen($profile) + 16) . "ICC_PROFILE\0\x01\x01" . $profile . substr($jpeg, 2));
        }
        gd_write_jpeg(gd_load($path, 'image/jpeg', 48), 48, TEST_DIR . '/copy.jpg');
        $copy = imagecreatefromjpeg(TEST_DIR . '/copy.jpg');
        return array_values(array_slice(imagecolorsforindex($copy, imagecolorat($copy, 20, 20)), 0, 3));
    }

    private static function profile(array $primaries): string
    {
        $table = pack('N', 3);
        $data = '';
        foreach (['rXYZ', 'gXYZ', 'bXYZ'] as $i => $tag) {
            $table .= $tag . pack('NN', 128 + 4 + 36 + strlen($data), 20);
            $data .= "XYZ \0\0\0\0" . implode('', array_map(static fn($v) => pack('N', (int)round($v * 65536) & 0xFFFFFFFF), $primaries[$i]));
        }
        return str_pad('', 128, "\0") . $table . $data;
    }

    #[TestDox('Phone held upright: the copy is turned the way the photo was taken')]
    public function testOrientation(): void
    {
        $image = imagecreatetruecolor(80, 40);
        ob_start();
        imagejpeg($image);
        $jpeg = (string)ob_get_clean();
        // A minimal EXIF block with the one entry Orientation (0x0112) = 6.
        $exif = "Exif\0\0MM\0*" . pack('NnnnNnnN', 8, 1, 0x0112, 3, 1, 6, 0, 0);
        $file = tempnam(sys_get_temp_dir(), 'gp');
        file_put_contents($file, substr($jpeg, 0, 2) . "\xFF\xE1" . pack('n', strlen($exif) + 2) . $exif . substr($jpeg, 2));

        $upright = gd_load($file, 'image/jpeg', 100);
        unlink($file);

        self::assertSame([40, 80], [imagesx($upright), imagesy($upright)]);
    }
}
