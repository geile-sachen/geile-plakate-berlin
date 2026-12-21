<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
//
// Reviewing a poster (spec: poster-tagging).

declare(strict_types=1);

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
 * suggestions are dropped. Text that differs from the AI version is stored
 * as the owner's version. $done moves the poster to Tagged.
 */
function save_review(int $posterId, array $tagIds, array $text, bool $done): void
{
    $tagIds = array_values(array_unique(array_map('intval', $tagIds)));
    $ai = ai_latest($posterId);
    $pdo = db();
    $pdo->beginTransaction();
    $state = poster_tag_state($posterId);
    $valid = $tagIds ? $pdo->query('SELECT id FROM tags WHERE merged_into IS NULL AND id IN (' . implode(',', $tagIds) . ')')
        ->fetchAll(PDO::FETCH_COLUMN) : [];
    $valid = array_map('intval', $valid);
    foreach ($state as $tagId => $s) {
        if (!in_array($tagId, $valid, true)) {
            $pdo->prepare('DELETE FROM poster_tags WHERE poster_id = ? AND tag_id = ?')->execute([$posterId, $tagId]);
        }
    }
    $up = $pdo->prepare("INSERT INTO poster_tags (poster_id, tag_id, source, confirmed, created_at)
        VALUES (?, ?, 'owner', 1, UTC_TIMESTAMP()) ON DUPLICATE KEY UPDATE confirmed = 1");
    foreach ($valid as $tagId) {
        $up->execute([$posterId, $tagId]);
    }
    $sets = [];
    $vals = [];
    foreach (array_merge(array_keys(AI_TEXT_FIELDS), ['languages']) as $field) {
        if (!array_key_exists($field, $text)) {
            continue;
        }
        $v = trim(str_replace("\r\n", "\n", (string)$text[$field]));
        $len = AI_TEXT_FIELDS[$field] ?? 100;
        $v = mb_substr($v, 0, $len);
        $aiV = (string)($ai['checked']['text'][$field] ?? '');
        $sets[] = "$field = ?";
        $vals[] = ($v === $aiV) ? null : $v;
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

/** Next poster in the Inbox after this one (oldest first), or null. */
function next_inbox_poster(int $afterId): ?int
{
    $st = db()->prepare("SELECT id FROM posters WHERE status = 'inbox' AND id <> ? ORDER BY created_at DESC, id DESC LIMIT 1");
    $st->execute([$afterId]);
    $id = $st->fetchColumn();
    return $id === false ? null : (int)$id;
}

/** Tagged posters that have all given confirmed tags. */
function list_tagged_with(array $tagIds): array
{
    $tagIds = array_values(array_unique(array_filter(array_map('intval', $tagIds))));
    if (!$tagIds) {
        return list_posters('tagged');
    }
    $in = implode(',', $tagIds);
    return db()->query("SELECT p.*, f.storage_key AS thumb_key FROM posters p
        LEFT JOIN poster_files f ON f.poster_id = p.id AND f.kind = 'thumb' AND f.replaced_at IS NULL
        WHERE p.status = 'tagged' AND (SELECT COUNT(*) FROM poster_tags pt WHERE pt.poster_id = p.id
          AND pt.confirmed = 1 AND pt.tag_id IN ($in)) = " . count($tagIds) . '
        ORDER BY p.created_at DESC LIMIT 500')->fetchAll();
}
