<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
//
// Making posters public (spec: poster-publishing). Only reviewed posters can
// be published; their texts are already fixed as the owner's version.

declare(strict_types=1);

/** Copies for the website: kind => longest edge in pixels. */
const WEB_IMAGES = ['web_s' => 900, 'web_l' => 1800];
const RECENT_PHOTO_DAYS = 3;

final class PublishError extends RuntimeException
{
}

/**
 * Makes a poster public, together with its whole series, and returns its
 * number. Either all motifs become public or none. Safe to repeat: numbers and
 * time of the first publication never change. When the entry is public
 * already, only motifs without a number join it; a motif taken down on its
 * own stays down (see publish_motif_again()).
 * @throws PublishError
 */
function publish_poster(int $posterId): int
{
    $pdo = db();
    $files = [];
    $pdo->beginTransaction();
    try {
        $motifs = lock_entry($posterId);
        if (!in_array($posterId, array_map(intval(...), array_column($motifs, 'id')), true)) {
            throw new PublishError(t('publish_not_reviewed'));
        }
        foreach ($motifs as $poster) {
            if ($poster['status'] !== 'tagged') {
                throw new PublishError(t($poster['series_id'] === null ? 'publish_not_reviewed' : 'publish_series_unfinished'));
            }
        }
        $entries = array_values(array_filter(array_column($motifs, 'entry_id')));
        $entryId = $entries ? (int)$entries[0] : new_entry();
        $onlyNew = (bool)array_filter(array_column($motifs, 'is_public'));
        foreach ($motifs as $poster) {
            $id = (int)$poster['id'];
            if ($onlyNew && $poster['entry_id'] !== null) {
                continue;
            }
            $name = $poster['series_id'] === null ? '' : poster_name($poster) . ': ';
            $large = poster_file($id, 'large') ?? throw new PublishError($name . t('publish_no_image'));
            if (poster_file($id, 'web_l') === null) {
                $new = make_web_images($large['storage_key']);
                $files = [...$files, ...array_values($new)];
                insert_file_rows($id, $new);
            }
            if ($poster['entry_id'] === null) {
                add_to_entry($id, $entryId);
            }
            $pdo->prepare('UPDATE posters SET is_public = 1, published_at = COALESCE(published_at, UTC_TIMESTAMP()) WHERE id = ?')->execute([$id]);
        }
        $pdo->commit();
        return (int)find_entry($entryId)['public_no'];
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
            delete_stored_files($files);
        }
        throw $e;
    }
}

/** Shows a motif again that was taken down on its own. */
function publish_motif_again(int $posterId): void
{
    db()->prepare('UPDATE posters SET is_public = 1 WHERE id = ? AND entry_id IS NOT NULL')->execute([$posterId]);
}

/** Hides one motif of a series; the others stay public and its address leads to them. */
function take_down_motif(int $posterId): void
{
    db()->prepare('UPDATE posters SET is_public = 0 WHERE id = ?')->execute([$posterId]);
}

/** The poster or all motifs of its series in order. The lock makes a second press wait for the first one. */
function lock_entry(int $posterId): array
{
    $st = db()->prepare('SELECT * FROM posters WHERE id = ? OR series_id = (SELECT series_id FROM posters WHERE id = ?)
        ORDER BY series_sort, id FOR UPDATE');
    $st->execute([$posterId, $posterId]);
    return $st->fetchAll();
}

/** Hides a poster and the other motifs of its series from visitors. Their numbers stay reserved for them. */
function take_down_poster(int $posterId): void
{
    $ids = implode(',', motif_ids(find_poster($posterId) ?? ['id' => $posterId, 'series_id' => null]));
    db()->exec("UPDATE posters SET is_public = 0 WHERE id IN ($ids)");
}

/**
 * Makes the website copies of a cleaned large copy, in the form insert_file_rows() takes.
 * @throws PublishError
 */
function make_web_images(string $largeKey): array
{
    $files = [];
    try {
        $image = gd_load(storage_path($largeKey), 'image/jpeg', LARGE_EDGE);
        foreach (WEB_IMAGES as $kind => $edge) {
            $key = storage_new_key('jpg');
            $files[$kind] = [$key, 'image/jpeg', 0, null, null, null];
            @mkdir(dirname(storage_path($key)), 0750, true);
            [$width, $height, $bytes] = gd_write_jpeg($image, $edge, storage_path($key));
            $files[$kind] = [$key, 'image/jpeg', $bytes, $width, $height, null];
        }
        return $files;
    } catch (Throwable $e) {
        delete_stored_files($files);
        app_log('Web images failed: ' . $e->getMessage());
        throw new PublishError(t('publish_image_failed'));
    }
}

/** What visitors see of a poster, in one language. The poster page and social captions both use this. */
function poster_public_facts(array $poster, string $lang): array
{
    $en = $lang === 'en';
    $st = db()->prepare('SELECT code, name, ortsteil FROM places WHERE id = ?');
    $st->execute([$poster['place_id']]);
    $place = $st->fetch() ?: null;
    $st = db()->prepare('SELECT t.tag_key AS `key`, ' . ($en ? 't.name_en' : 't.name_de') . ' AS name
        FROM poster_tags pt JOIN tags t ON t.id = pt.tag_id JOIN families f ON f.family_key = t.family_key
        WHERE pt.poster_id = ? AND pt.confirmed = 1 AND f.is_public = 1 AND t.retired_at IS NULL
        ORDER BY f.sort, t.sort, t.id');
    $st->execute([$poster['id']]);
    return [
        'title' => (string)$poster['title'],
        'alt_text' => (string)$poster['alt_text'],
        'note' => (string)($en ? $poster['note_en'] : $poster['note_de']),
        'designers' => array_map(public_credit(...), poster_designers((int)$poster['id'])),
        'clients' => array_map(public_credit(...), poster_clients((int)$poster['id'])),
        'place' => $place,
        // A date that only comes from the upload is not when the photo was taken.
        'date' => $poster['spotted_on'] !== null && $poster['spotted_source'] !== 'upload'
            ? format_month($poster['spotted_on'], $lang) : null,
        'tags' => $st->fetchAll(),
    ];
}

/** "März 2026" or "March 2026" from "2026-03-05": visitors see the month a photo was taken, never the day. */
function format_month(string $date, string $lang): string
{
    return preg_replace('~^(\d+\. )|( \d+,)~', '', format_date($date, $lang));
}

/** "5. März 2026" or "March 5, 2026" (US English) from "2026-03-05". */
function format_date(string $date, string $lang): string
{
    $months = $lang === 'en'
        ? ['January', 'February', 'March', 'April', 'May', 'June', 'July', 'August', 'September', 'October', 'November', 'December']
        : ['Januar', 'Februar', 'März', 'April', 'Mai', 'Juni', 'Juli', 'August', 'September', 'Oktober', 'November', 'Dezember'];
    [$year, $month, $day] = array_map(intval(...), explode('-', $date));
    return $lang === 'en' ? $months[$month - 1] . " $day, $year" : "$day. " . $months[$month - 1] . " $year";
}

/** True when date and Kiez together would show where the photographer was in the last days. */
function is_recent_photo(array $poster): bool
{
    return $poster['spotted_on'] !== null && $poster['spotted_source'] !== 'upload'
        && $poster['spotted_on'] > date('Y-m-d', strtotime('-' . RECENT_PHOTO_DAYS . ' days'));
}
