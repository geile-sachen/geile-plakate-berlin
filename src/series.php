<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
//
// Posters whose motifs belong together (spec: poster-series). Each motif stays
// a poster of its own; a series is only the link between them and their order.

declare(strict_types=1);

/** All motifs of the poster's series in order, with their thumbnail key; empty for a single poster. */
function series_motifs(array $poster): array
{
    if ($poster['series_id'] === null) {
        return [];
    }
    $st = db()->prepare("SELECT p.*, f.storage_key AS thumb_key FROM posters p
        LEFT JOIN poster_files f ON f.poster_id = p.id AND f.kind = 'thumb' AND f.replaced_at IS NULL
        WHERE p.series_id = ? ORDER BY p.series_sort, p.id");
    $st->execute([$poster['series_id']]);
    return $st->fetchAll();
}

/** Links two posters. If one or both are in a series already, everything ends up in one series. */
function link_posters(int $posterId, int $otherId): void
{
    $poster = find_poster($posterId);
    $other = find_poster($otherId);
    if ($poster === null || $other === null || $posterId === $otherId
        || ($poster['series_id'] !== null && $poster['series_id'] === $other['series_id'])) {
        return;
    }
    // A poster without a series joins at the end of an existing one.
    if ($poster['series_id'] === null && $other['series_id'] !== null) {
        [$poster, $other] = [$other, $poster];
    }
    $pdo = db();
    $pdo->beginTransaction();
    $seriesId = $poster['series_id'];
    if ($seriesId === null) {
        $pdo->exec('INSERT INTO series (created_at) VALUES (UTC_TIMESTAMP())');
        $seriesId = $pdo->lastInsertId();
    }
    save_series_order((int)$seriesId, [...motif_ids($poster), ...motif_ids($other)]);
    if ($other['series_id'] !== null) {
        $pdo->prepare('DELETE FROM series WHERE id = ?')->execute([$other['series_id']]);
    }
    $pdo->commit();
}

/** Moves a motif one place towards the start of its series. */
function move_motif_forward(int $posterId): void
{
    $poster = find_poster($posterId);
    $ids = $poster !== null ? motif_ids($poster) : [];
    $at = (int)array_search($posterId, $ids, true);
    if ($at > 0) {
        [$ids[$at - 1], $ids[$at]] = [$ids[$at], $ids[$at - 1]];
        save_series_order((int)$poster['series_id'], $ids);
    }
}

/** Takes a poster out of its series. */
function remove_from_series(int $posterId): void
{
    $seriesId = find_poster($posterId)['series_id'] ?? null;
    if ($seriesId !== null) {
        db()->prepare('UPDATE posters SET series_id = NULL, series_sort = 0 WHERE id = ?')->execute([$posterId]);
        end_small_series((int)$seriesId);
    }
}

/** A series with fewer than two motifs is none. */
function end_small_series(int $seriesId): void
{
    $st = db()->prepare('SELECT COUNT(*) FROM posters WHERE series_id = ?');
    $st->execute([$seriesId]);
    if ((int)$st->fetchColumn() < 2) {
        db()->prepare('UPDATE posters SET series_id = NULL, series_sort = 0 WHERE series_id = ?')->execute([$seriesId]);
        db()->prepare('DELETE FROM series WHERE id = ?')->execute([$seriesId]);
    }
}

/** @return list<int> the poster's series in order, or only the poster itself */
function motif_ids(array $poster): array
{
    return array_map(intval(...), array_column(series_motifs($poster) ?: [$poster], 'id'));
}

/** @param list<int> $posterIds */
function save_series_order(int $seriesId, array $posterIds): void
{
    $st = db()->prepare('UPDATE posters SET series_id = ?, series_sort = ? WHERE id = ?');
    foreach ($posterIds as $sort => $id) {
        $st->execute([$seriesId, $sort, $id]);
    }
}
