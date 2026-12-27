<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
//
// Image handling with GD (spec: poster-intake, design: Images).
// Every copy that is shown or sent to the AI is decoded and encoded again,
// which also drops all metadata. Originals are stored unchanged and private.

declare(strict_types=1);

const LARGE_EDGE = 2500;
const THUMB_EDGE = 480;
const ORIGINAL_TYPES = [
    'image/jpeg' => 'jpg',
    'image/png' => 'png',
    'image/webp' => 'webp',
    'image/heic' => 'heic',
    'image/heif' => 'heif',
];

/** Detects the real file type from its content; null when not an accepted image. */
function detect_image_type(string $path): ?string
{
    $mime = (string)(new finfo(FILEINFO_MIME_TYPE))->file($path);
    if ($mime === 'image/heic-sequence' || $mime === 'image/heif-sequence') {
        $mime = 'image/heic';
    }
    if (!isset(ORIGINAL_TYPES[$mime]) && ($mime === 'application/octet-stream' || $mime === '')) {
        // Older finfo databases do not know HEIC: check the ftyp box.
        $head = (string)file_get_contents($path, false, null, 4, 8);
        if (preg_match('~^ftyp(heic|heix|mif1|msf1|hevc)~', $head)) {
            $mime = 'image/heic';
        }
    }
    return isset(ORIGINAL_TYPES[$mime]) ? $mime : null;
}

/**
 * Decodes an image GD can read, no larger than $edge on its long side, upright
 * according to its EXIF orientation and with its colours converted to sRGB.
 */
function gd_load(string $path, string $mime, int $edge): GdImage
{
    if (!in_array($mime, ['image/jpeg', 'image/png', 'image/webp'], true)) {
        throw new RuntimeException('GD cannot read ' . $mime);
    }
    $info = @getimagesize($path);
    if ($info === false || $info[0] < 1 || $info[1] < 1 || $info[0] * $info[1] > 60_000_000) {
        throw new RuntimeException('Not a readable image or too large');
    }
    $im = @imagecreatefromstring((string)file_get_contents($path));
    if ($im === false) {
        throw new RuntimeException('Not a readable image');
    }
    // Shrinking first keeps memory use low for the steps after it.
    $im = gd_shrink($im, $edge);
    if ($mime === 'image/jpeg') {
        $im = gd_to_srgb($im, jpeg_primaries($path));
    }
    if ($mime === 'image/jpeg' && function_exists('exif_read_data')) {
        $o = (int)(@exif_read_data($path)['Orientation'] ?? 1);
        $rotated = match ($o) {
            3 => imagerotate($im, 180, 0),
            6 => imagerotate($im, -90, 0),
            8 => imagerotate($im, 90, 0),
            default => $im,
        };
        if ($rotated !== false) {
            $im = $rotated;
        }
    }
    return $im;
}

function gd_shrink(GdImage $im, int $edge): GdImage
{
    $w = imagesx($im);
    $h = imagesy($im);
    $s = min(1, $edge / max($w, $h));
    $out = $s < 1 ? imagescale($im, max(1, (int)round($w * $s)), max(1, (int)round($h * $s)), IMG_BICUBIC) : $im;
    if ($out === false) {
        throw new RuntimeException('Could not scale image');
    }
    return $out;
}

/**
 * Red, green and blue of the colour profile in a JPEG, as three XYZ values
 * each; null without such a profile. GD ignores profiles, but iPhone photos use
 * the larger colour space Display P3 and would look pale without theirs.
 */
function jpeg_primaries(string $path): ?array
{
    $head = (string)file_get_contents($path, false, null, 0, 1_000_000);
    $start = strpos($head, "ICC_PROFILE\0\x01");
    if ($start === false) {
        return null;
    }
    $profile = substr($head, $start + 14);
    $tags = [];
    $count = min(100, unpack('N', substr($profile, 128, 4) ?: "\0\0\0\0")[1]);
    for ($i = 0; $i < $count; $i++) {
        $entry = substr($profile, 132 + 12 * $i, 12);
        if (strlen($entry) === 12) {
            $tags[substr($entry, 0, 4)] = unpack('N', $entry, 4)[1];
        }
    }
    $primaries = [];
    foreach (['rXYZ', 'gXYZ', 'bXYZ'] as $tag) {
        $value = isset($tags[$tag]) ? substr($profile, $tags[$tag] + 8, 12) : '';
        if (strlen($value) !== 12) {
            return null;
        }
        // Signed numbers with 16 binary places.
        $primaries[] = array_map(static fn(int $v): float => ($v >= 2 ** 31 ? $v - 2 ** 32 : $v) / 65536, array_values(unpack('N3', $value)));
    }
    return $primaries;
}

/** Converts the colours to sRGB, which every screen assumes for a picture without a profile. Changes $im. */
function gd_to_srgb(GdImage $im, ?array $primaries): GdImage
{
    if ($primaries === null) {
        return $im;
    }
    // XYZ (white point D50, as in profiles) to linear sRGB.
    $toSrgb = [[3.13386, -1.61687, -0.49061], [-0.97877, 1.91614, 0.03345], [0.07195, -0.22899, 1.40524]];
    $linear = [];
    for ($i = 0; $i < 256; $i++) {
        $v = $i / 255;
        $linear[$i] = $v <= 0.04045 ? $v / 12.92 : (($v + 0.055) / 1.055) ** 2.4;
    }
    // $part[to][from][value]: what a channel value adds to each new channel, in steps of 1/4095.
    $part = [];
    $same = true;
    foreach ($toSrgb as $to => $row) {
        foreach ($primaries as $from => $xyz) {
            $factor = $row[0] * $xyz[0] + $row[1] * $xyz[1] + $row[2] * $xyz[2];
            $same = $same && abs($factor - ($to === $from ? 1 : 0)) < 0.01;
            $part[$to][$from] = array_map(static fn(float $v): int => (int)round($factor * $v * 4095), $linear);
        }
    }
    if ($same) {
        return $im;
    }
    $encoded = [];
    for ($i = 0; $i < 4096; $i++) {
        $v = $i / 4095;
        $encoded[$i] = (int)round(255 * ($v <= 0.0031308 ? 12.92 * $v : 1.055 * $v ** (1 / 2.4) - 0.055));
    }
    [[$rr, $rg, $rb], [$gr, $gg, $gb], [$br, $bg, $bb]] = $part;
    $w = imagesx($im);
    $h = imagesy($im);
    for ($y = 0; $y < $h; $y++) {
        for ($x = 0; $x < $w; $x++) {
            $p = imagecolorat($im, $x, $y);
            $r = $p >> 16 & 255;
            $g = $p >> 8 & 255;
            $b = $p & 255;
            $red = $rr[$r] + $rg[$g] + $rb[$b];
            $green = $gr[$r] + $gg[$g] + $gb[$b];
            $blue = $br[$r] + $bg[$g] + $bb[$b];
            imagesetpixel($im, $x, $y, $encoded[$red < 0 ? 0 : ($red > 4095 ? 4095 : $red)] << 16
                | $encoded[$green < 0 ? 0 : ($green > 4095 ? 4095 : $green)] << 8
                | $encoded[$blue < 0 ? 0 : ($blue > 4095 ? 4095 : $blue)]);
        }
    }
    return $im;
}

/** Writes a JPEG copy no larger than $edge on its long side; returns [width, height, bytes]. */
function gd_write_jpeg(GdImage $im, int $edge, string $target): array
{
    $out = gd_shrink($im, $edge);
    imageinterlace($out, true);
    if (!imagejpeg($out, $target, 85)) {
        throw new RuntimeException('Could not write image');
    }
    return [imagesx($out), imagesy($out), (int)filesize($target)];
}

/**
 * Re-encodes a browser-made JPEG copy. It must be a JPEG no larger than
 * $edge (plus a little rounding), else it is refused.
 */
function reencode_copy(string $path, int $edge, string $target): array
{
    if (detect_image_type($path) !== 'image/jpeg') {
        throw new RuntimeException('Copy is not a JPEG');
    }
    $info = @getimagesize($path);
    if ($info === false || max($info[0], $info[1]) > $edge + 2) {
        throw new RuntimeException('Copy has the wrong size');
    }
    $im = @imagecreatefromstring((string)file_get_contents($path));
    if ($im === false) {
        throw new RuntimeException('Copy is not readable');
    }
    return gd_write_jpeg($im, $edge, $target);
}

/** Date taken and GPS from a JPEG original, read on the server as a cross-check. */
function exif_facts(string $path, string $mime): array
{
    if ($mime !== 'image/jpeg' || !function_exists('exif_read_data')) {
        return [];
    }
    $x = @exif_read_data($path);
    if (!is_array($x)) {
        return [];
    }
    $facts = [];
    $dt = (string)($x['DateTimeOriginal'] ?? $x['DateTime'] ?? '');
    if (preg_match('~^(\d{4}):(\d{2}):(\d{2})~', $dt, $m)) {
        $facts['date'] = "$m[1]-$m[2]-$m[3]";
    }
    $lat = gps_decimal($x['GPSLatitude'] ?? null, (string)($x['GPSLatitudeRef'] ?? 'N'));
    $lng = gps_decimal($x['GPSLongitude'] ?? null, (string)($x['GPSLongitudeRef'] ?? 'E'));
    if ($lat !== null && $lng !== null) {
        $facts['lat'] = $lat;
        $facts['lng'] = $lng;
    }
    return $facts;
}

function gps_decimal(mixed $parts, string $ref): ?float
{
    if (!is_array($parts) || count($parts) < 3) {
        return null;
    }
    $f = static function ($v): float {
        if (is_string($v) && str_contains($v, '/')) {
            [$a, $b] = explode('/', $v, 2);
            return (float)$b != 0.0 ? (float)$a / (float)$b : 0.0;
        }
        return (float)$v;
    };
    $d = $f($parts[0]) + $f($parts[1]) / 60 + $f($parts[2]) / 3600;
    if (in_array(strtoupper($ref), ['S', 'W'], true)) {
        $d = -$d;
    }
    return ($d >= -180 && $d <= 180) ? round($d, 6) : null;
}
