<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
//
// Everything visitors may see (spec: public-website). Every query starts from
// published posters and names its columns; GPS, original files and AI runs
// are never read here.

declare(strict_types=1);

const STREAM_PAGE = 10;
const SITE_STATES = ['hidden', 'beta', 'live'];

function site_state(): string
{
    $state = setting('site_state', 'hidden');
    return in_array($state, SITE_STATES, true) ? $state : 'hidden';
}

/** True when this visitor may see the public pages: always once the site is open, before that only the owner. */
function site_open_to_visitor(): bool
{
    return site_state() !== 'hidden' || owner_visits_site();
}

/**
 * True when the signed-in owner is looking at a public page. Only looks for a
 * session when its cookie came along, so visitors never get one, and never
 * renews it, so no public answer sets a cookie.
 */
function owner_visits_site(): bool
{
    return isset($_COOKIE[session_cookie_name()]) && current_user(false) !== null;
}

/**
 * Absolute address of a public path. The site's own address comes from the
 * configuration (site_url, set at deploy), never from the request; without it
 * the path stays relative.
 */
function public_address(string $path): string
{
    return site_address((string)config('site_url', ''), $path);
}

/** $path behind the site address $site, or $path alone when $site is not a plain web address. */
function site_address(string $site, string $path): string
{
    $site = rtrim($site, '/');
    return preg_match('~^https?://[a-z0-9.-]+(:\d+)?$~iD', $site) ? $site . $path : $path;
}

/** Columns of a poster that public pages may use. */
const PUBLIC_POSTER_COLUMNS = 'p.id, p.title, p.alt_text, p.note_de, p.note_en, p.place_id, p.spotted_on, p.spotted_source,
    p.series_id, p.series_sort, p.entry_id, p.motif_no, p.is_public, e.public_no';

/** A published poster, or null. */
function public_poster(int $posterId): ?array
{
    $st = db()->prepare('SELECT ' . PUBLIC_POSTER_COLUMNS . ' FROM posters p JOIN entries e ON e.id = p.entry_id WHERE p.id = ? AND p.is_public = 1');
    $st->execute([$posterId]);
    return $st->fetch() ?: null;
}

/**
 * One page of the stream or of a list: entries with at least one public motif that matches, newest number first.
 *
 * $filter narrows the posters of a list: a condition with {p} for the table's alias, and its values.
 * @param ?array{0: string, 1: list<int>} $filter
 * @return list<array> the first matching public motif of each entry, with motifs = number of public motifs
 */
function public_stream(?int $before = null, int $limit = STREAM_PAGE, ?array $filter = null): array
{
    [$condition, $values] = $filter ?? ['1 = 1', []];
    $match = static fn(string $alias): string => str_replace('{p}', $alias, $condition);
    $st = db()->prepare('SELECT ' . PUBLIC_POSTER_COLUMNS . ', (SELECT COUNT(*) FROM posters m WHERE m.entry_id = p.entry_id AND m.is_public = 1) AS motifs
        FROM posters p JOIN entries e ON e.id = p.entry_id
        WHERE p.is_public = 1 AND ' . $match('p') . ' AND e.public_no < ? AND NOT EXISTS (SELECT 1 FROM posters o WHERE o.entry_id = p.entry_id
            AND o.is_public = 1 AND ' . $match('o') . ' AND (o.series_sort, o.id) < (p.series_sort, p.id))
        ORDER BY e.public_no DESC LIMIT ' . ($limit + 1));
    $st->execute([...$values, $before ?? PHP_INT_MAX, ...$values]);
    return $st->fetchAll();
}

/** Number of stream entries in a list. @param array{0: string, 1: list<int>} $filter */
function public_count(array $filter): int
{
    $st = db()->prepare('SELECT COUNT(DISTINCT p.entry_id) FROM posters p WHERE p.is_public = 1 AND ' . str_replace('{p}', 'p', $filter[0]));
    $st->execute($filter[1]);
    return (int)$st->fetchColumn();
}

/**
 * The list of a tag: ['show', name, filter], ['merged', key of the tag it went into] or ['gone'];
 * null when visitors know no such tag. Tags of hidden groups are unknown to them.
 */
function public_tag(string $key, string $lang): ?array
{
    $sql = 'SELECT t.id, t.tag_key, t.name_de, t.name_en, t.retired_at, t.merged_into, f.is_public FROM tags t
        JOIN families f ON f.family_key = t.family_key WHERE ';
    $st = db()->prepare($sql . 't.tag_key = ?');
    $st->execute([$key]);
    $tag = $st->fetch();
    if (!$tag) {
        return null;
    }
    // Follow merges to the tag that holds the posters now.
    $target = $tag;
    for ($step = 0; $target['merged_into'] !== null && $step < 20; $step++) {
        $st = db()->prepare($sql . 't.id = ?');
        $st->execute([$target['merged_into']]);
        $target = $st->fetch() ?: $target;
    }
    if (!$target['is_public']) {
        return null;
    }
    if ($target['retired_at'] !== null) {
        return ['gone'];
    }
    if ($target['id'] !== $tag['id']) {
        return ['merged', $target['tag_key']];
    }
    return ['show', $tag[$lang === 'en' ? 'name_en' : 'name_de'],
        ['EXISTS (SELECT 1 FROM poster_tags pt WHERE pt.poster_id = {p}.id AND pt.confirmed = 1 AND pt.tag_id = ?)', [(int)$tag['id']]]];
}

/** A Kiez by its LOR code: [name, filter], or null. */
function public_kiez(string $code): ?array
{
    $st = db()->prepare('SELECT id, name FROM places WHERE code = ?');
    $st->execute([$code]);
    $place = $st->fetch();
    return $place ? [$place['name'], ['{p}.place_id = ?', [(int)$place['id']]]] : null;
}

/** An Ortsteil by its name in an address: [name, filter over all its Kieze], or null. */
function public_ortsteil(string $slug): ?array
{
    foreach (db()->query("SELECT DISTINCT ortsteil FROM places WHERE ortsteil <> ''")->fetchAll(PDO::FETCH_COLUMN) as $name) {
        if (address_slug($name) === $slug) {
            $st = db()->prepare('SELECT id FROM places WHERE ortsteil = ?');
            $st->execute([$name]);
            $ids = array_map(intval(...), $st->fetchAll(PDO::FETCH_COLUMN));
            return [$name, ['{p}.place_id IN (' . implode(',', array_fill(0, count($ids), '?')) . ')', $ids]];
        }
    }
    return null;
}

/** A name as it stands in an address: small letters and hyphens, German letters written out. */
function address_slug(string $name): string
{
    $plain = strtr(mb_strtolower($name), ['ä' => 'ae', 'ö' => 'oe', 'ü' => 'ue', 'ß' => 'ss', 'é' => 'e']);
    return trim((string)preg_replace('~[^a-z0-9]+~', '-', $plain), '-');
}

/** Numbers of the next newer and the next older public entry. @return array{0: ?int, 1: ?int} */
function public_neighbours(int $number): array
{
    $public = 'EXISTS (SELECT 1 FROM posters p WHERE p.entry_id = e.id AND p.is_public = 1)';
    $newer = db()->prepare("SELECT MIN(public_no) FROM entries e WHERE public_no > ? AND $public");
    $older = db()->prepare("SELECT MAX(public_no) FROM entries e WHERE public_no < ? AND $public");
    $newer->execute([$number]);
    $older->execute([$number]);
    $n = $newer->fetchColumn();
    $o = $older->fetchColumn();
    return [$n === null ? null : (int)$n, $o === null ? null : (int)$o];
}

/** The website copies of a published poster: kind => storage key, width, height. */
function public_images(int $posterId): array
{
    $st = db()->prepare("SELECT kind, storage_key, width, height FROM poster_files
        WHERE poster_id = ? AND kind IN ('web_s', 'web_l') AND replaced_at IS NULL ORDER BY id");
    $st->execute([$posterId]);
    $images = [];
    foreach ($st->fetchAll() as $f) {
        $images[$f['kind']] = $f;
    }
    return $images;
}

/** A website copy that visitors may load, or null. The owner may also see copies of posters not yet public. */
function public_image_file(string $key, bool $owner): ?array
{
    $st = db()->prepare("SELECT f.storage_key, f.mime FROM poster_files f JOIN posters p ON p.id = f.poster_id
        WHERE f.storage_key = ? AND f.kind IN ('web_s', 'web_l') AND f.replaced_at IS NULL" . ($owner ? '' : ' AND p.is_public = 1'));
    $st->execute([$key]);
    return $st->fetch() ?: null;
}
