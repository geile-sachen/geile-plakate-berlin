<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
//
// Reviewing a poster (spec: poster-tagging).

declare(strict_types=1);

/** Characters of the owner's sentence about a poster. */
const POSTER_NOTE_LENGTH = 300;
/** Text fields of the review form => longest text. The organiser the AI reads becomes a client record instead (designers.php). */
const REVIEW_TEXT_FIELDS = ['title' => 255, 'dates' => 255, 'venue' => 255, 'languages' => 100, 'poster_text' => 5000, 'alt_text' => 1000];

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

/**
 * family_key => retired tags still confirmed on a poster, so the owner can choose new ones. Only groups that
 * still offer tags, unless $withDropped: a tag of a dropped group has nothing to replace it and stays for the record.
 */
function retired_tags_on_poster(int $posterId, bool $withDropped = false): array
{
    $st = db()->prepare('SELECT t.* FROM poster_tags pt JOIN tags t ON t.id = pt.tag_id
        WHERE pt.poster_id = ? AND pt.confirmed = 1 AND t.retired_at IS NOT NULL AND t.merged_into IS NULL
          AND (? OR EXISTS (SELECT 1 FROM tags a WHERE a.family_key = t.family_key AND a.retired_at IS NULL AND a.merged_into IS NULL))
        ORDER BY t.sort, t.id');
    $st->execute([$posterId, (int)$withDropped]);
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
 * suggestions are dropped. $done moves the poster to the Collection and fixes all
 * texts as the owner's version, so a later AI run cannot change them. Before
 * that, only text that differs from the AI version is stored.
 *
 * $keepSuggestions is for saving before asking the AI again: until the first
 * review, suggestions still ticked stay suggestions, so new ones can replace
 * them.
 *
 * $shownRun is the AI answer the form showed (0: none yet). Suggestions and
 * texts of a newer one were never seen, so the form says nothing about them.
 */
function save_review(int $posterId, array $tagIds, array $text, bool $done, bool $keepSuggestions = false, ?int $shownRun = null): void
{
    $tagIds = array_values(array_unique(array_map('intval', $tagIds)));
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
    $confirm = $keepSuggestions ? array_diff($valid, $undecided) : $valid;
    $new = array_filter($confirm, static fn($id) => empty($state[$id]['confirmed']));
    $keep = [...$valid, ...unseen_suggestions($posterId, $shownRun), ...retired_tags_to_keep($posterId, $new)];
    foreach (array_diff(array_keys($state), $keep) as $tagId) {
        $pdo->prepare('DELETE FROM poster_tags WHERE poster_id = ? AND tag_id = ?')->execute([$posterId, $tagId]);
    }
    $up = $pdo->prepare("INSERT INTO poster_tags (poster_id, tag_id, source, confirmed, created_at)
        VALUES (?, ?, 'owner', 1, UTC_TIMESTAMP()) ON DUPLICATE KEY UPDATE confirmed = 1");
    foreach ($confirm as $tagId) {
        $up->execute([$posterId, $tagId]);
    }
    save_review_texts($poster, $text, $done || $poster['reviewed_at'] !== null, $shownRun);
    if ($done) {
        $pdo->prepare("UPDATE posters SET status = 'tagged', reviewed_at = UTC_TIMESTAMP() WHERE id = ?")->execute([$posterId]);
    }
    $pdo->commit();
}

/** Ids of suggestions that arrived after the AI answer a form showed. @return list<int> */
function unseen_suggestions(int $posterId, ?int $shownRun): array
{
    $st = db()->prepare("SELECT tag_id FROM poster_tags WHERE poster_id = ? AND source = 'ai' AND confirmed = 0 AND ai_run_id > ?");
    $st->execute([$posterId, $shownRun]);
    return array_map(intval(...), $st->fetchAll(PDO::FETCH_COLUMN));
}

/**
 * Ids of the retired tags that stay on a poster: those whose family has none of the newly chosen tags.
 * @param array<int> $chosen
 * @return list<int>
 */
function retired_tags_to_keep(int $posterId, array $chosen): array
{
    $families = $chosen ? db()->query('SELECT family_key FROM tags WHERE id IN (' . implode(',', $chosen) . ')')->fetchAll(PDO::FETCH_COLUMN) : [];
    $keep = array_diff_key(retired_tags_on_poster($posterId, true), array_flip($families));
    return array_map(intval(...), array_column(array_merge(...array_values($keep)), 'id'));
}

/**
 * Saves the text fields sent. Once $approved, all of them are stored; before that, only those that
 * differ from the AI's version. A field still as the form showed it (see save_review()) was not edited.
 */
function save_review_texts(array $poster, array $text, bool $approved, ?int $shownRun = null): void
{
    $id = (int)$poster['id'];
    $ai = ai_latest($id);
    $shown = $shownRun !== null ? ai_latest($id, $shownRun) : $ai;
    $sets = [];
    $vals = [];
    foreach (REVIEW_TEXT_FIELDS as $field => $length) {
        $v = array_key_exists($field, $text) ? trim(str_replace("\r\n", "\n", (string)$text[$field])) : null;
        if ($v === null || $v === trim(poster_text_value($poster, $shown, $field))) {
            if (!$approved) {
                continue;
            }
            $v = poster_text_value($poster, $ai, $field);
        }
        $v = mb_substr($v, 0, $length);
        $sets[] = "$field = ?";
        $vals[] = !$approved && $v === (string)($ai['checked']['text'][$field] ?? '') ? null : $v;
    }
    $sets[] = 'updated_at = UTC_TIMESTAMP()';
    db()->prepare('UPDATE posters SET ' . implode(', ', $sets) . ' WHERE id = ?')->execute([...$vals, $id]);
}

/**
 * Confirms one family of a poster: its given tags become confirmed, its other
 * tags are removed, except a retired one while nothing is chosen instead, and
 * suggestions the page did not show (see save_review()). Everything else about
 * the poster stays as it is.
 */
function confirm_family(int $posterId, string $familyKey, array $tagIds, ?int $shownRun = null, array $keep = []): void
{
    $pdo = db();
    $st = $pdo->prepare('SELECT id FROM tags WHERE family_key = ? AND merged_into IS NULL');
    $st->execute([$familyKey]);
    $family = array_map('intval', $st->fetchAll(PDO::FETCH_COLUMN));
    $chosen = array_intersect($family, array_map('intval', $tagIds));
    // $keep: suggestions the owner has not touched yet, when a change is saved before "Next". They stay as they are.
    $keep = [...$chosen, ...array_map('intval', $keep), ...unseen_suggestions($posterId, $shownRun), ...retired_tags_to_keep($posterId, $chosen)];
    $pdo->beginTransaction();
    $drop = $pdo->prepare('DELETE FROM poster_tags WHERE poster_id = ? AND tag_id = ?');
    foreach (array_diff($family, $keep) as $tagId) {
        $drop->execute([$posterId, $tagId]);
    }
    $confirm = $pdo->prepare("INSERT INTO poster_tags (poster_id, tag_id, source, confirmed, created_at)
        VALUES (?, ?, 'owner', 1, UTC_TIMESTAMP()) ON DUPLICATE KEY UPDATE confirmed = 1");
    foreach ($chosen as $tagId) {
        $confirm->execute([$posterId, $tagId]);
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
