<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
//
// Reviewing a poster (spec: poster-tagging).

declare(strict_types=1);

/** Characters of the owner's sentence about a poster. */
const POSTER_NOTE_LENGTH = 300;

/** tag_id => ['source' => ai|owner, 'confirmed' => bool] for a poster. */
function poster_tag_state(int $posterId): array
{
    $st = db()->prepare('SELECT tag_id, source, confirmed FROM poster_tags WHERE poster_id = ?');
    $st->execute([$posterId]);
    $out = [];
    foreach ($st->fetchAll() as $r) {
        $out[(int)$r['tag_id']] = ['source' => $r['source'], 'confirmed' => (bool)$r['confirmed']];
    }
    return $out;
}

/** family_key => retired tags still confirmed on a poster, so the owner can choose new ones. */
function retired_tags_on_poster(int $posterId): array
{
    $st = db()->prepare('SELECT t.* FROM poster_tags pt JOIN tags t ON t.id = pt.tag_id
        WHERE pt.poster_id = ? AND pt.confirmed = 1 AND t.retired_at IS NOT NULL AND t.merged_into IS NULL ORDER BY t.sort, t.id');
    $st->execute([$posterId]);
    $out = [];
    foreach ($st->fetchAll() as $t) {
        $out[$t['family_key']][] = $t;
    }
    return $out;
}

/** Saves the owner's optional sentence about the poster, in the languages sent. Empty means none. */
function save_poster_note(int $posterId, array $given): void
{
    foreach (['note_de', 'note_en'] as $field) {
        if (array_key_exists($field, $given) && is_string($given[$field])) {
            $v = mb_substr(trim(str_replace("\r\n", "\n", $given[$field])), 0, POSTER_NOTE_LENGTH);
            db()->prepare("UPDATE posters SET $field = ? WHERE id = ?")->execute([$v === '' ? null : $v, $posterId]);
        }
    }
}

/** A text field as shown: the owner's version if set, else the AI's. */
function poster_text_value(array $poster, ?array $ai, string $field): string
{
    if ($poster[$field] !== null) {
        return (string)$poster[$field];
    }
    return (string)($ai['checked']['text'][$field] ?? '');
}

/**
 * Saves a review: the checked tags become confirmed, the rest of the AI
 * suggestions are dropped. $done moves the poster to Tagged and fixes all
 * texts as the owner's version, so a later AI run cannot change them. Before
 * that, only text that differs from the AI version is stored.
 *
 * $keepSuggestions is for saving before asking the AI again: until the first
 * review, suggestions still ticked stay suggestions, so new ones can replace
 * them.
 */
function save_review(int $posterId, array $tagIds, array $text, bool $done, bool $keepSuggestions = false): void
{
    $tagIds = array_values(array_unique(array_map('intval', $tagIds)));
    $ai = ai_latest($posterId);
    $pdo = db();
    $pdo->beginTransaction();
    $state = poster_tag_state($posterId);
    $valid = $tagIds ? $pdo->query('SELECT id FROM tags WHERE merged_into IS NULL AND id IN (' . implode(',', $tagIds) . ')')
        ->fetchAll(PDO::FETCH_COLUMN) : [];
    $valid = array_map('intval', $valid);
    $poster = find_poster($posterId);
    // Suggestions start ticked only before the first review; after it, unticked says nothing.
    $undecided = $poster['reviewed_at'] === null
        ? array_keys(array_filter($state, static fn($s) => $s['source'] === 'ai' && !$s['confirmed'])) : [];
    foreach ($state as $tagId => $s) {
        if (!in_array($tagId, $valid, true)) {
            $pdo->prepare('DELETE FROM poster_tags WHERE poster_id = ? AND tag_id = ?')->execute([$posterId, $tagId]);
        }
    }
    $up = $pdo->prepare("INSERT INTO poster_tags (poster_id, tag_id, source, confirmed, created_at)
        VALUES (?, ?, 'owner', 1, UTC_TIMESTAMP()) ON DUPLICATE KEY UPDATE confirmed = 1");
    foreach ($keepSuggestions ? array_diff($valid, $undecided) : $valid as $tagId) {
        $up->execute([$posterId, $tagId]);
    }
    $approved = $done || $poster['reviewed_at'] !== null;
    $sets = [];
    $vals = [];
    foreach (AI_TEXT_FIELDS + ['languages' => 100] as $field => $length) {
        $given = array_key_exists($field, $text);
        if (!$given && !$approved) {
            continue;
        }
        $v = $given ? trim(str_replace("\r\n", "\n", (string)$text[$field])) : poster_text_value($poster, $ai, $field);
        $v = mb_substr($v, 0, $length);
        $sets[] = "$field = ?";
        $vals[] = !$approved && $v === (string)($ai['checked']['text'][$field] ?? '') ? null : $v;
    }
    $sets[] = 'updated_at = UTC_TIMESTAMP()';
    if ($done) {
        $sets[] = "status = 'tagged'";
        $sets[] = 'reviewed_at = UTC_TIMESTAMP()';
    }
    $vals[] = $posterId;
    $pdo->prepare('UPDATE posters SET ' . implode(', ', $sets) . ' WHERE id = ?')->execute($vals);
    $pdo->commit();
}

/**
 * Confirms one family of a poster: its given tags become confirmed, its other
 * tags are removed. Everything else about the poster stays as it is.
 */
function confirm_family(int $posterId, string $familyKey, array $tagIds): void
{
    $tagIds = array_map('intval', $tagIds);
    $pdo = db();
    $st = $pdo->prepare('SELECT id FROM tags WHERE family_key = ? AND merged_into IS NULL');
    $st->execute([$familyKey]);
    $family = array_map('intval', $st->fetchAll(PDO::FETCH_COLUMN));
    $pdo->beginTransaction();
    $drop = $pdo->prepare('DELETE FROM poster_tags WHERE poster_id = ? AND tag_id = ?');
    $keep = $pdo->prepare("INSERT INTO poster_tags (poster_id, tag_id, source, confirmed, created_at)
        VALUES (?, ?, 'owner', 1, UTC_TIMESTAMP()) ON DUPLICATE KEY UPDATE confirmed = 1");
    foreach ($family as $tagId) {
        (in_array($tagId, $tagIds, true) ? $keep : $drop)->execute([$posterId, $tagId]);
    }
    $pdo->prepare('UPDATE posters SET updated_at = UTC_TIMESTAMP() WHERE id = ?')->execute([$posterId]);
    $pdo->commit();
}

/**
 * Saves the date photographed from the review form; empty means none. The
 * upload date is not offered in the form, so an empty field leaves it alone.
 * Returns false when the text is not a possible date.
 */
function save_photo_date(array $poster, string $date): bool
{
    $shown = $poster['spotted_source'] === 'upload' ? '' : (string)$poster['spotted_on'];
    if ($date === $shown) {
        return true;
    }
    if ($date !== '' && clean_date($date) === null) {
        return false;
    }
    db()->prepare("UPDATE posters SET spotted_on = ?, spotted_source = 'owner', updated_at = UTC_TIMESTAMP() WHERE id = ?")
        ->execute([$date !== '' ? $date : null, $poster['id']]);
    return true;
}

/** Families whose rule a poster's confirmed tags break (e.g. no occasion). */
function rule_hints(int $posterId, array $vocab): array
{
    $state = poster_tag_state($posterId);
    $hints = [];
    foreach ($vocab as $f) {
        $n = 0;
        foreach ($f['tags'] as $t) {
            if (!empty($state[(int)$t['id']]['confirmed'])) {
                $n++;
            }
        }
        if ($n < (int)$f['min_tags'] || ($f['max_tags'] !== null && $n > (int)$f['max_tags'])) {
            $hints[] = $f;
        }
    }
    return $hints;
}

/** The newest other poster in the Inbox, or null. */
function next_inbox_poster(int $afterId = 0): ?int
{
    // The rest of the series comes first, so that a series is finished in one go. Then those that are ready.
    $seriesId = (int)(find_poster($afterId)['series_id'] ?? 0);
    $st = db()->prepare("SELECT id FROM posters WHERE status = 'inbox' AND id <> ?
        ORDER BY IF(series_id = ?, series_sort, 65535), ai_status IN ('waiting', 'running'), created_at DESC, id DESC LIMIT 1");
    $st->execute([$afterId, $seriesId]);
    $id = $st->fetchColumn();
    return $id === false ? null : (int)$id;
}
