<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
//
// Public numbers and addresses (specs: poster-publishing, poster-series). An
// entry is what the stream shows: a single poster or a series, under one
// number. Each published poster has a motif number within its entry. When a
// published series changes, the addresses it gives up lead on to the new ones.

declare(strict_types=1);

/** Next number of the running count. Call inside a transaction; the lock makes a second request wait. */
function next_public_no(): int
{
    $number = 1 + (int)db()->query("SELECT value FROM settings WHERE name = 'last_public_no' FOR UPDATE")->fetchColumn();
    save_setting('last_public_no', (string)$number);
    return $number;
}

/** A new entry with the next number, published now. */
function new_entry(): int
{
    db()->prepare('INSERT INTO entries (public_no, published_at) VALUES (?, UTC_TIMESTAMP())')->execute([next_public_no()]);
    return (int)db()->lastInsertId();
}

function find_entry(int $entryId): ?array
{
    $st = db()->prepare('SELECT * FROM entries WHERE id = ?');
    $st->execute([$entryId]);
    return $st->fetch() ?: null;
}

/** Puts a poster into an entry under the next free motif number. */
function add_to_entry(int $posterId, int $entryId): int
{
    db()->prepare('UPDATE entries SET last_motif_no = last_motif_no + 1 WHERE id = ?')->execute([$entryId]);
    $motif = (int)find_entry($entryId)['last_motif_no'];
    db()->prepare('UPDATE posters SET entry_id = ?, motif_no = ? WHERE id = ?')->execute([$entryId, $motif, $posterId]);
    return $motif;
}

/** Remembers that an address now stands for a poster, or for an entry. */
function remember_address(int $number, int $motif, ?int $posterId, ?int $entryId = null): void
{
    db()->prepare('REPLACE INTO moved_addresses (public_no, motif_no, poster_id, entry_id, created_at) VALUES (?, ?, ?, ?, UTC_TIMESTAMP())')
        ->execute([$number, $motif, $posterId, $entryId]);
}

/** @return list<int> posters of an entry, in the order of their series */
function entry_posters(int $entryId, bool $publicOnly = false): array
{
    $st = db()->prepare('SELECT id FROM posters WHERE entry_id = ?' . ($publicOnly ? ' AND is_public = 1' : '') . ' ORDER BY series_sort, id');
    $st->execute([$entryId]);
    return array_map(intval(...), $st->fetchAll(PDO::FETCH_COLUMN));
}

/** @return list<int> the public posters under a number, in order; empty when there are none */
function public_motifs(int $number): array
{
    $st = db()->prepare('SELECT id FROM entries WHERE public_no = ?');
    $st->execute([$number]);
    $entry = $st->fetchColumn();
    return $entry === false ? [] : entry_posters((int)$entry, true);
}

/**
 * After posters were linked: a series may hold posters of only one entry. Two
 * published series become one under the older number; a published poster joins
 * a published series; published single posters become a series with a new number.
 */
function join_entries(int $seriesId): void
{
    $st = db()->prepare('SELECT DISTINCT e.* FROM posters p JOIN entries e ON e.id = p.entry_id WHERE p.series_id = ? ORDER BY e.public_no');
    $st->execute([$seriesId]);
    $entries = $st->fetchAll();
    if (count($entries) < 2) {
        return;
    }
    $series = array_values(array_filter($entries, static fn($e) => (int)$e['last_motif_no'] > 1));
    $target = $series ? (int)$series[0]['id'] : new_entry();
    $motifs = db()->prepare('SELECT id, motif_no FROM posters WHERE series_id = ? AND entry_id = ? ORDER BY series_sort, id');
    foreach ($entries as $entry) {
        if ((int)$entry['id'] === $target) {
            continue;
        }
        $single = (int)$entry['last_motif_no'] <= 1;
        $motifs->execute([$seriesId, $entry['id']]);
        foreach ($motifs->fetchAll() as $m) {
            remember_address((int)$entry['public_no'], $single ? 0 : (int)$m['motif_no'], (int)$m['id']);
            add_to_entry((int)$m['id'], $target);
        }
        if (!$single) {
            remember_address((int)$entry['public_no'], 0, null, $target);
            db()->prepare('UPDATE moved_addresses SET entry_id = ? WHERE entry_id = ?')->execute([$target, $entry['id']]);
        }
        // A deleted motif may still point here; the number stays given up either way.
        if (!entry_posters((int)$entry['id'])) {
            db()->prepare('DELETE FROM entries WHERE id = ?')->execute([$entry['id']]);
        }
    }
}

/**
 * Before a poster leaves its series: if other posters stay in its entry, it
 * leaves the entry too. A public poster gets a number of its own at once.
 */
function leave_entry(int $posterId): void
{
    $poster = find_poster($posterId);
    if ($poster === null || $poster['entry_id'] === null || count(entry_posters((int)$poster['entry_id'])) < 2) {
        return;
    }
    remember_address((int)$poster['public_no'], (int)$poster['motif_no'], $posterId);
    db()->prepare('UPDATE posters SET entry_id = NULL, motif_no = NULL WHERE id = ?')->execute([$posterId]);
    if ($poster['is_public']) {
        add_to_entry($posterId, new_entry());
    }
}

/** Address of a published poster without language: "/12", or "/12/3" for a motif of a series visitors see. */
function poster_path(int $posterId): ?string
{
    $poster = find_poster($posterId);
    if ($poster === null || $poster['entry_id'] === null) {
        return null;
    }
    return '/' . $poster['public_no'] . (count(entry_posters((int)$poster['entry_id'], true)) > 1 ? '/' . $poster['motif_no'] : '');
}

/**
 * What an address shows.
 * @return array{0: 'show', 1: int, 2: int}|array{0: 'redirect', 1: string, 2: int}|array{0: 'gone'}|array{0: 'missing'}
 *   show: first poster to show and its entry; redirect: path and status; gone: 410; missing: 404
 */
function public_target(int $number, ?int $motif): array
{
    $st = db()->prepare('SELECT * FROM entries WHERE public_no = ?');
    $st->execute([$number]);
    $entry = $st->fetch();
    if ($entry === false) {
        return moved_target($number, $motif ?? 0) ?? moved_target($number, 0)
            ?? ($number >= 1 && $number <= (int)setting('last_public_no', '0') ? ['gone'] : ['missing']);
    }
    $visible = entry_posters((int)$entry['id'], true);
    if ($motif === null) {
        return $visible ? ['show', $visible[0], (int)$entry['id']] : ['gone'];
    }
    $st = db()->prepare('SELECT id, is_public FROM posters WHERE entry_id = ? AND motif_no = ?');
    $st->execute([$entry['id'], $motif]);
    $poster = $st->fetch();
    if ($poster === false) {
        $moved = moved_target($number, $motif);
        if ($moved !== null) {
            return $moved;
        }
        if ($motif < 1 || $motif > (int)$entry['last_motif_no']) {
            return ['missing'];
        }
        return $visible ? ['redirect', '/' . $number, 301] : ['gone'];
    }
    if (!$poster['is_public']) {
        // The motif may come back, so browsers must not remember this.
        return $visible ? ['redirect', '/' . $number, 302] : ['gone'];
    }
    $path = poster_path((int)$poster['id']);
    if ($path === "/$number/$motif") {
        return ['show', (int)$poster['id'], (int)$entry['id']];
    }
    // While a motif is taken down the address may come back, so browsers must not remember the way.
    return ['redirect', $path, count(entry_posters((int)$entry['id'])) > count($visible) ? 302 : 301];
}

/** Where a given-up address leads now, or null when it was never given up. */
function moved_target(int $number, int $motif): ?array
{
    $st = db()->prepare('SELECT * FROM moved_addresses WHERE public_no = ? AND motif_no = ?');
    $st->execute([$number, $motif]);
    $moved = $st->fetch();
    if ($moved === false) {
        return null;
    }
    if ($moved['entry_id'] !== null) {
        $entry = find_entry((int)$moved['entry_id']);
        return entry_posters((int)$entry['id'], true) ? ['redirect', '/' . $entry['public_no'], 301] : ['gone'];
    }
    $poster = $moved['poster_id'] !== null ? find_poster((int)$moved['poster_id']) : null;
    if ($poster === null || $poster['entry_id'] === null) {
        return ['gone'];
    }
    if ($poster['is_public']) {
        return ['redirect', poster_path((int)$poster['id']), 301];
    }
    return entry_posters((int)$poster['entry_id'], true) ? ['redirect', '/' . $poster['public_no'], 302] : ['gone'];
}
