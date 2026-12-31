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
 * One page of the stream: entries with at least one public motif, newest number first.
 * @return list<array> the first public motif of each entry, with motifs = number of public motifs
 */
function public_stream(?int $before = null, int $limit = STREAM_PAGE): array
{
    $st = db()->prepare('SELECT ' . PUBLIC_POSTER_COLUMNS . ', (SELECT COUNT(*) FROM posters m WHERE m.entry_id = p.entry_id AND m.is_public = 1) AS motifs
        FROM posters p JOIN entries e ON e.id = p.entry_id
        WHERE p.is_public = 1 AND e.public_no < ? AND NOT EXISTS (SELECT 1 FROM posters o WHERE o.entry_id = p.entry_id AND o.is_public = 1
            AND (o.series_sort, o.id) < (p.series_sort, p.id))
        ORDER BY e.public_no DESC LIMIT ' . ($limit + 1));
    $st->execute([$before ?? PHP_INT_MAX]);
    return $st->fetchAll();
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
