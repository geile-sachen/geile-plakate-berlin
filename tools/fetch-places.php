<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
//
// Builds data/berlin-places.json from Berlin's official open data:
// - LOR Planungsräume 2021 (542 areas, "Kiez"), Amt für Statistik Berlin-Brandenburg, CC BY 3.0 DE
// - ALKIS Ortsteile (Ortsteil and Bezirk names), dl-de/zero-2-0
// Run by the "Update place data" workflow (or by hand: php tools/fetch-places.php).
// The geometry is simplified to about 3 m, which is plenty for finding the Kiez.

declare(strict_types=1);

const LOR_WFS = 'https://gdi.berlin.de/services/wfs/lor_2021';
const ORTSTEILE_WFS = 'https://gdi.berlin.de/services/wfs/alkis_ortsteile';
// The 12 Bezirke; the first two digits of every LOR code name the Bezirk.
const BEZIRKE = ['01' => 'Mitte', '02' => 'Friedrichshain-Kreuzberg', '03' => 'Pankow', '04' => 'Charlottenburg-Wilmersdorf',
    '05' => 'Spandau', '06' => 'Steglitz-Zehlendorf', '07' => 'Tempelhof-Schöneberg', '08' => 'Neukölln',
    '09' => 'Treptow-Köpenick', '10' => 'Marzahn-Hellersdorf', '11' => 'Lichtenberg', '12' => 'Reinickendorf'];
const TOLERANCE = 0.00003; // degrees, about 2-3 m in Berlin

function http_get(string $url): string
{
    $ch = curl_init($url);
    curl_setopt_array($ch, [CURLOPT_RETURNTRANSFER => true, CURLOPT_FOLLOWLOCATION => true, CURLOPT_TIMEOUT => 300,
        CURLOPT_USERAGENT => 'geileplakate place data script']);
    $body = curl_exec($ch);
    $code = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
    if ($body === false || $code !== 200) {
        fwrite(STDERR, "Download failed ($code): $url\n");
        exit(1);
    }
    return (string)$body;
}

/** Feature type names offered by a WFS. */
function feature_types(string $wfs): array
{
    $xml = http_get($wfs . '?service=WFS&request=GetCapabilities&version=2.0.0');
    // Read the XML properly: services differ in namespace prefixes and attributes.
    $doc = new DOMDocument();
    $names = [];
    if (@$doc->loadXML($xml, LIBXML_NONET)) {
        foreach ($doc->getElementsByTagNameNS('*', 'FeatureType') as $ft) {
            foreach ($ft->childNodes as $child) {
                if ($child instanceof DOMElement && $child->localName === 'Name') {
                    $names[] = trim($child->textContent);
                }
            }
        }
    }
    if (!$names) {
        fwrite(STDERR, "No feature types in the answer from $wfs. It begins with:\n"
            . substr(preg_replace('~\s+~', ' ', $xml), 0, 600) . "\n");
    }
    return $names;
}

function features(string $wfs, string $type): array
{
    $url = $wfs . '?service=WFS&version=2.0.0&request=GetFeature&typeNames=' . rawurlencode($type)
        . '&outputFormat=' . rawurlencode('application/json') . '&srsName=EPSG:4326';
    $d = json_decode(http_get($url), true);
    if (!is_array($d) || empty($d['features'])) {
        fwrite(STDERR, "No features in $type\n");
        exit(1);
    }
    return $d['features'];
}

/** Picks the first property whose name matches one of the patterns. */
function prop(array $props, array $patterns): string
{
    foreach ($patterns as $re) {
        foreach ($props as $k => $v) {
            if (is_scalar($v) && preg_match($re, (string)$k)) {
                return trim((string)$v);
            }
        }
    }
    return '';
}

/** GeoJSON geometry → list of polygons, each a list of rings of [lng, lat]. */
function polygons(array $geom): array
{
    $polys = match ($geom['type'] ?? '') {
        'Polygon' => [$geom['coordinates']],
        'MultiPolygon' => $geom['coordinates'],
        default => [],
    };
    // Axis order: Berlin has lng ≈ 13, lat ≈ 52. Swap when the service answered lat, lng.
    $swap = isset($polys[0][0][0]) && $polys[0][0][0][0] > 40;
    foreach ($polys as &$poly) {
        foreach ($poly as &$ring) {
            $ring = array_map(fn($p) => $swap ? [(float)$p[1], (float)$p[0]] : [(float)$p[0], (float)$p[1]], $ring);
        }
    }
    return $polys;
}

function simplify(array $pts, float $tol): array
{
    if (count($pts) < 4) {
        return $pts;
    }
    $keep = array_fill(0, count($pts), false);
    $keep[0] = $keep[count($pts) - 1] = true;
    $stack = [[0, count($pts) - 1]];
    while ($stack) {
        [$a, $b] = array_pop($stack);
        $max = 0.0;
        $idx = -1;
        [$x1, $y1] = $pts[$a];
        [$x2, $y2] = $pts[$b];
        $dx = $x2 - $x1;
        $dy = $y2 - $y1;
        $len = sqrt($dx * $dx + $dy * $dy) ?: 1e-12;
        for ($i = $a + 1; $i < $b; $i++) {
            $d = abs($dy * $pts[$i][0] - $dx * $pts[$i][1] + $x2 * $y1 - $y2 * $x1) / $len;
            if ($d > $max) {
                $max = $d;
                $idx = $i;
            }
        }
        if ($max > $tol && $idx > 0) {
            $keep[$idx] = true;
            $stack[] = [$a, $idx];
            $stack[] = [$idx, $b];
        }
    }
    $out = [];
    foreach ($pts as $i => $p) {
        if ($keep[$i]) {
            $out[] = [round($p[0], 6), round($p[1], 6)];
        }
    }
    return count($out) >= 4 ? $out : array_map(fn($p) => [round($p[0], 6), round($p[1], 6)], $pts);
}

require __DIR__ . '/../src/location.php';

/** A point inside the largest polygon: the vertex average, else the first vertex nudged inwards. */
function inner_point(array $polys): array
{
    usort($polys, fn($a, $b) => count($b[0]) <=> count($a[0]));
    $ring = $polys[0][0];
    $x = array_sum(array_column($ring, 0)) / count($ring);
    $y = array_sum(array_column($ring, 1)) / count($ring);
    if (point_in_polygons($x, $y, [$polys[0]])) {
        return [$x, $y];
    }
    foreach ($ring as $i => $p) {
        $q = $ring[($i + 2) % count($ring)];
        $m = [($p[0] + $q[0]) / 2, ($p[1] + $q[1]) / 2];
        if (point_in_polygons($m[0], $m[1], [$polys[0]])) {
            return $m;
        }
    }
    return $ring[0];
}

$lorTypes = feature_types(LOR_WFS);
$plrType = current(array_filter($lorTypes, fn($t) => stripos($t, 'plr') !== false)) ?: null;
$otTypes = feature_types(ORTSTEILE_WFS);
$otType = $otTypes[0] ?? null;
if ($plrType === null || $otType === null) {
    fwrite(STDERR, 'Feature types not found. LOR: ' . implode(', ', $lorTypes) . ' / Ortsteile: ' . implode(', ', $otTypes) . "\n");
    exit(1);
}
fwrite(STDERR, "Using $plrType and $otType\n");

$ortsteile = [];
foreach (features(ORTSTEILE_WFS, $otType) as $f) {
    $p = $f['properties'] ?? [];
    $ortsteile[] = [
        'name' => prop($p, ['~^(nam|name|ortsteil|ortsteilname|otl_name)$~i', '~ortsteil~i', '~nam~i']),
        'bezirk' => prop($p, ['~^(bezname|bezirk|bez_name|bezirksname)$~i', '~bez.*nam~i']),
        'polygons' => polygons($f['geometry'] ?? []),
    ];
}
fwrite(STDERR, count($ortsteile) . " Ortsteile, first: " . json_encode(array_keys($f['properties'] ?? [])) . "\n");

$places = [];
foreach (features(LOR_WFS, $plrType) as $f) {
    $p = $f['properties'] ?? [];
    $polys = polygons($f['geometry'] ?? []);
    $simple = [];
    foreach ($polys as $poly) {
        $simple[] = array_map(fn($ring) => simplify($ring, TOLERANCE), $poly);
    }
    [$x, $y] = inner_point($polys);
    $ot = ['name' => '', 'bezirk' => ''];
    foreach ($ortsteile as $o) {
        if (point_in_polygons($x, $y, $o['polygons'])) {
            $ot = $o;
            break;
        }
    }
    $code = prop($p, ['~^plr_id$~i', '~^(schluessel|plr)$~i', '~id$~i']);
    $places[] = [
        'code' => $code,
        'name' => prop($p, ['~^plr_name$~i', '~^(name|plrname)$~i', '~name~i']),
        'ortsteil' => $ot['name'],
        'bezirk' => $ot['bezirk'] ?: (BEZIRKE[substr($code, 0, 2)] ?? ''),
        'polygons' => $simple,
    ];
}
fwrite(STDERR, count($places) . " Planungsräume, properties: " . json_encode(array_keys($f['properties'] ?? [])) . "\n");
if (count($places) < 500 || in_array('', array_column($places, 'code'), true) || in_array('', array_column($places, 'name'), true)
    || in_array('', array_column($places, 'bezirk'), true) || in_array('', array_column($places, 'ortsteil'), true)) {
    fwrite(STDERR, "Unexpected data (count, codes, names, Ortsteile or Bezirke missing); not writing.\n");
    exit(1);
}
usort($places, fn($a, $b) => strcmp($a['code'], $b['code']));
$out = [
    'source' => 'Amt für Statistik Berlin-Brandenburg / Lebensweltlich orientierte Räume (LOR) (01.01.2021), CC BY 3.0 DE; '
        . 'Geoportal Berlin / ALKIS Berlin Ortsteile, dl-de/zero-2-0',
    'fetched' => gmdate('Y-m-d'),
    'places' => $places,
];
file_put_contents(__DIR__ . '/../data/berlin-places.json', json_encode($out, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) . "\n");
fwrite(STDERR, "Wrote data/berlin-places.json\n");
