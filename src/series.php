<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
//
// Posters whose motifs belong together (spec: poster-series). Each motif stays
// a poster of its own; a series is only the link between them and their order.

declare(strict_types=1);

/** What belongs to the campaign, not to the single motif or photo. */
const SHARED_FACTS = ['occasion', 'designers', 'venue', 'clients'];

/** All motifs of the poster's series in order, with their thumbnail key; empty for a single poster. */
function series_motifs(array $poster): array
{
    if ($poster['series_id'] === null) {
        return [];
    }
    $st = db()->prepare("SELECT p.*, e.public_no, f.storage_key AS thumb_key FROM posters p LEFT JOIN entries e ON e.id = p.entry_id
        LEFT JOIN poster_files f ON f.poster_id = p.id AND f.kind = 'thumb' AND f.replaced_at IS NULL
        WHERE p.series_id = ? ORDER BY p.series_sort, p.id");
    $st->execute([$poster['series_id']]);
    return $st->fetchAll();
}

/**
 * Links two posters. If one or both are in a series already, everything ends
 * up in one series. Both sides take over shared facts the other one has.
 * @return list<string> names of the facts taken over, see SHARED_FACTS
 */
function link_posters(int $posterId, int $otherId): array
{
    $poster = find_poster($posterId);
    $other = find_poster($otherId);
    if ($poster === null || $other === null || $posterId === $otherId
        || ($poster['series_id'] !== null && $poster['series_id'] === $other['series_id'])) {
        return [];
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
    [$ids, $otherIds] = [motif_ids($poster), motif_ids($other)];
    save_series_order((int)$seriesId, [...$ids, ...$otherIds]);
    if ($other['series_id'] !== null) {
        $pdo->prepare('DELETE FROM series WHERE id = ?')->execute([$other['series_id']]);
    }
    join_entries((int)$seriesId);
    $pdo->commit();
    // Read both sides before writing: within one side, a field may be empty on purpose.
    [$facts, $otherFacts] = [shared_facts($ids), shared_facts($otherIds)];
    $taken = [...take_over_facts($otherIds, $facts), ...take_over_facts($ids, $otherFacts)];
    return array_values(array_intersect(SHARED_FACTS, $taken));
}

/**
 * Links several posters to one series, in the order they were uploaded.
 * @param list<int> $posterIds
 * @return list<string> names of the facts taken over, see SHARED_FACTS
 */
function link_series(array $posterIds): array
{
    $posters = array_filter(array_map(find_poster(...), array_values(array_unique($posterIds))));
    usort($posters, static fn($a, $b) => [$a['created_at'], (int)$a['id']] <=> [$b['created_at'], (int)$b['id']]);
    $ids = array_map(intval(...), array_column($posters, 'id'));
    $taken = [];
    foreach (array_slice($ids, 1) as $id) {
        $taken = [...$taken, ...link_posters($ids[0], $id)];
    }
    return array_values(array_intersect(SHARED_FACTS, $taken));
}

/**
 * The approved shared facts of these posters; for each fact the first poster
 * that has it counts. AI suggestions the owner has not approved are left out.
 * @param list<int> $posterIds
 */
function shared_facts(array $posterIds): array
{
    $facts = [];
    $tags = db()->prepare("SELECT t.id FROM poster_tags pt JOIN tags t ON t.id = pt.tag_id
        WHERE pt.poster_id = ? AND pt.confirmed = 1 AND t.family_key = 'occasion' AND t.retired_at IS NULL AND t.merged_into IS NULL");
    foreach ($posterIds as $id) {
        $poster = find_poster($id);
        $tags->execute([$id]);
        $facts += array_filter([
            'occasion' => $tags->fetchAll(PDO::FETCH_COLUMN),
            'designers' => array_column(poster_designers($id), 'name'),
            'venue' => (string)$poster['venue'],
            'clients' => array_column(poster_clients($id), 'name'),
        ]);
    }
    return $facts;
}

/**
 * Gives posters the facts they lack. What a poster has stays, except an
 * occasion that is only a suggestion.
 * @param list<int> $posterIds
 * @return list<string> names of the facts that at least one poster took over
 */
function take_over_facts(array $posterIds, array $facts): array
{
    $taken = [];
    foreach ($posterIds as $id) {
        $poster = find_poster($id);
        $ai = ai_latest($id);
        $missing = array_diff_key($facts, shared_facts([$id]));
        foreach ($missing as $name => $value) {
            if ($name === 'occasion') {
                confirm_family($id, 'occasion', $value);
            } elseif ($name === 'designers') {
                save_poster_designers($id, $value);
            } elseif ($name === 'clients') {
                // What the AI read stays as the suggestion for this motif.
                if (client_names($id)) {
                    continue;
                }
                save_poster_clients($id, $value);
            } elseif (poster_text_value($poster, $ai, $name) === '') {
                db()->prepare("UPDATE posters SET $name = ?, updated_at = UTC_TIMESTAMP() WHERE id = ?")->execute([$value, $id]);
            } else {
                continue;
            }
            $taken[] = $name;
        }
    }
    return $taken;
}

/** Passes the shared facts of a poster on to the other motifs of its series. */
function pass_facts_on(int $posterId): void
{
    $others = array_values(array_diff(motif_ids(find_poster($posterId)), [$posterId]));
    take_over_facts($others, shared_facts([$posterId]));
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
        leave_entry($posterId);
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
