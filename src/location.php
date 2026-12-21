<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
//
// Place of a poster (spec: poster-location, ADR-0011). The Kiez is the Berlin
// planning area (LOR Planungsraum) that contains the photo's position, worked
// out locally from bundled open data. The exact position is never published.

declare(strict_types=1);

const PLACES_FILE = '/data/berlin-places.json';

/** Loads data/berlin-places.json into the places table when the file changed. */
function seed_places(): void
{
    $file = APP_ROOT . PLACES_FILE;
    if (!is_file($file)) {
        return;
    }
    $hash = substr(hash_file('sha256', $file), 0, 16);
    $marker = APP_ROOT . '/var/places-seed';
    if (is_file($marker) && trim((string)file_get_contents($marker)) === $hash) {
        return;
    }
    $data = json_decode((string)file_get_contents($file), true, 512, JSON_THROW_ON_ERROR);
    $pdo = db();
    $pdo->beginTransaction();
    $st = $pdo->prepare('INSERT INTO places (code, name, ortsteil, bezirk, min_lat, max_lat, min_lng, max_lng, geometry)
        VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)
        ON DUPLICATE KEY UPDATE name = VALUES(name), ortsteil = VALUES(ortsteil), bezirk = VALUES(bezirk),
          min_lat = VALUES(min_lat), max_lat = VALUES(max_lat), min_lng = VALUES(min_lng), max_lng = VALUES(max_lng),
          geometry = VALUES(geometry)');
    foreach ($data['places'] as $p) {
        [$minLng, $minLat, $maxLng, $maxLat] = bbox_of($p['polygons']);
        $st->execute([$p['code'], $p['name'], $p['ortsteil'] ?? '', $p['bezirk'] ?? '', $minLat, $maxLat, $minLng, $maxLng,
            json_encode($p['polygons'])]);
    }
    $pdo->commit();
    @file_put_contents($marker, $hash, LOCK_EX);
    app_log('Places loaded: ' . count($data['places']));
}

/** [minLng, minLat, maxLng, maxLat] of a list of polygons (each a list of rings of [lng, lat]). */
function bbox_of(array $polygons): array
{
    $b = [INF, INF, -INF, -INF];
    foreach ($polygons as $poly) {
        foreach ($poly[0] as [$x, $y]) {
            $b = [min($b[0], $x), min($b[1], $y), max($b[2], $x), max($b[3], $y)];
        }
    }
    return $b;
}

/** Ray casting; the first ring is the outline, further rings are holes. */
function point_in_polygons(float $lng, float $lat, array $polygons): bool
{
    foreach ($polygons as $rings) {
        $inside = false;
        foreach ($rings as $i => $ring) {
            $in = false;
            $n = count($ring);
            for ($a = 0, $b = $n - 1; $a < $n; $b = $a++) {
                [$xa, $ya] = $ring[$a];
                [$xb, $yb] = $ring[$b];
                if (($ya > $lat) !== ($yb > $lat) && $lng < ($xb - $xa) * ($lat - $ya) / (($yb - $ya) ?: 1e-12) + $xa) {
                    $in = !$in;
                }
            }
            if ($i === 0) {
                $inside = $in;
            } elseif ($in) {
                $inside = false;
            }
        }
        if ($inside) {
            return true;
        }
    }
    return false;
}

/** Place id containing the position, or null. */
function find_place(float $lat, float $lng): ?int
{
    $st = db()->prepare('SELECT id, geometry FROM places WHERE ? BETWEEN min_lat AND max_lat AND ? BETWEEN min_lng AND max_lng');
    $st->execute([$lat, $lng]);
    foreach ($st->fetchAll() as $row) {
        if (point_in_polygons($lng, $lat, json_decode($row['geometry'], true) ?: [])) {
            return (int)$row['id'];
        }
    }
    return null;
}

function places_loaded(): bool
{
    return (int)db()->query('SELECT COUNT(*) FROM places')->fetchColumn() > 0;
}

/** Works out the Kiez from the stored position, unless the owner set the place. */
function update_poster_place(int $posterId): void
{
    $p = find_poster($posterId);
    if ($p === null || $p['place_source'] === 'owner' || $p['gps_lat'] === null || !places_loaded()) {
        return;
    }
    $id = find_place((float)$p['gps_lat'], (float)$p['gps_lng']);
    db()->prepare('UPDATE posters SET place_id = ?, place_source = ? WHERE id = ?')
        ->execute([$id, $id === null ? 'outside' : 'gps', $posterId]);
}

/** Fills in places for posters with a position but no place yet (after the data arrives). */
function update_missing_places(): void
{
    if (!places_loaded()) {
        return;
    }
    foreach (db()->query("SELECT id FROM posters WHERE place_source = 'none' AND gps_lat IS NOT NULL LIMIT 200")->fetchAll(PDO::FETCH_COLUMN) as $id) {
        update_poster_place((int)$id);
    }
}

/** "Reuterkiez, Neukölln"-style label for the private area. */
function place_label(array $p): string
{
    if ($p['place_id'] !== null) {
        $st = db()->prepare('SELECT name, ortsteil FROM places WHERE id = ?');
        $st->execute([$p['place_id']]);
        $pl = $st->fetch();
        if ($pl) {
            return $pl['name'] . ($pl['ortsteil'] !== '' ? ', ' . $pl['ortsteil'] : '');
        }
    }
    return match ($p['place_source']) {
        'outside' => t('place_outside'),
        default => $p['gps_lat'] !== null && !places_loaded() ? t('place_pending') : t('place_missing'),
    };
}

/** The owner picks a Kiez; a position that does not lie in it is cleared. */
function set_poster_place(int $posterId, ?int $placeId): void
{
    $p = find_poster($posterId);
    if ($p === null) {
        return;
    }
    $clearGps = false;
    if ($placeId !== null && $p['gps_lat'] !== null) {
        $clearGps = find_place((float)$p['gps_lat'], (float)$p['gps_lng']) !== $placeId;
    }
    db()->prepare('UPDATE posters SET place_id = ?, place_source = ?, gps_lat = IF(?, NULL, gps_lat), gps_lng = IF(?, NULL, gps_lng),
        updated_at = UTC_TIMESTAMP() WHERE id = ?')
        ->execute([$placeId, $placeId === null ? 'none' : 'owner', $clearGps ? 1 : 0, $clearGps ? 1 : 0, $posterId]);
}

/** Options for the place picker, grouped by Bezirk. */
function place_options(?int $selected): string
{
    $rows = db()->query('SELECT id, name, ortsteil, bezirk FROM places ORDER BY bezirk, ortsteil, name')->fetchAll();
    $o = '<option value="">–</option>';
    $group = null;
    foreach ($rows as $r) {
        if ($r['bezirk'] !== $group) {
            $o .= ($group !== null ? '</optgroup>' : '') . '<optgroup label="' . e($r['bezirk'] ?: '?') . '">';
            $group = $r['bezirk'];
        }
        $o .= '<option value="' . (int)$r['id'] . '"' . ((int)$r['id'] === $selected ? ' selected' : '') . '>'
            . e($r['name'] . ($r['ortsteil'] !== '' ? ' (' . $r['ortsteil'] . ')' : '')) . '</option>';
    }
    return $o . ($group !== null ? '</optgroup>' : '');
}
