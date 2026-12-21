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

/** Decodes an image GD can read, upright according to its EXIF orientation. */
function gd_load(string $path, string $mime): GdImage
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

/** Writes a JPEG copy no larger than $edge on its long side; returns [width, height, bytes]. */
function gd_write_jpeg(GdImage $im, int $edge, string $target): array
{
    $w = imagesx($im);
    $h = imagesy($im);
    $s = min(1, $edge / max($w, $h));
    $out = $s < 1 ? imagescale($im, max(1, (int)round($w * $s)), max(1, (int)round($h * $s)), IMG_BICUBIC) : $im;
    if ($out === false) {
        throw new RuntimeException('Could not scale image');
    }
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
