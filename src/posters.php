<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
//
// Posters and their files (spec: poster-intake).

declare(strict_types=1);

final class UploadError extends RuntimeException
{
}

/** Checks one entry of $_FILES and returns its temporary path. */
function uploaded_file(string $field, bool $required): ?string
{
    $f = $_FILES[$field] ?? null;
    if (!is_array($f) || ($f['error'] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_NO_FILE) {
        if ($required) {
            throw new UploadError(t('upload_no_file'));
        }
        return null;
    }
    if (is_array($f['error'])) {
        throw new UploadError(t('upload_incomplete'));
    }
    if ($f['error'] !== UPLOAD_ERR_OK) {
        throw new UploadError(in_array($f['error'], [UPLOAD_ERR_INI_SIZE, UPLOAD_ERR_FORM_SIZE], true)
            ? t('upload_too_large') : t('upload_incomplete'));
    }
    if (!is_uploaded_file($f['tmp_name'])) {
        throw new UploadError(t('upload_incomplete'));
    }
    return $f['tmp_name'];
}

/** Valid "spotted on" date from the browser, or null. */
function clean_date(mixed $v): ?string
{
    $v = (string)$v;
    if (!preg_match('~^(\d{4})-(\d{2})-(\d{2})$~', $v, $m) || !checkdate((int)$m[2], (int)$m[3], (int)$m[1])) {
        return null;
    }
    return ((int)$m[1] >= 1990 && $v <= date('Y-m-d', time() + 86400)) ? $v : null;
}

function clean_coord(mixed $v, float $limit): ?float
{
    if (!is_numeric($v)) {
        return null;
    }
    $f = round((float)$v, 6);
    return ($f >= -$limit && $f <= $limit && $f != 0.0) ? $f : null;
}

/**
 * Stores original and cleaned copies. Returns the new file rows (not yet
 * linked to a poster) as [kind => [key, mime, bytes, w, h, sha]]. $jpeg is a
 * full-size JPEG version, used where GD cannot read the original (HEIC).
 * @throws UploadError
 */
function store_upload_files(string $original, ?string $large, ?string $thumb, ?string $jpeg = null): array
{
    $mime = detect_image_type($original);
    if ($mime === null) {
        throw new UploadError(t('upload_not_image'));
    }
    $written = [];
    try {
        $key = storage_new_key(ORIGINAL_TYPES[$mime]);
        @mkdir(dirname(storage_path($key)), 0750, true);
        if (!copy($original, storage_path($key))) {
            throw new UploadError(t('upload_not_stored'));
        }
        $written['original'] = [$key, $mime, (int)filesize($original), null, null, hash_file('sha256', $original)];

        $source = null;
        $heic = $mime === 'image/heic' || $mime === 'image/heif';
        foreach (['large' => [$large, LARGE_EDGE], 'thumb' => [$thumb, THUMB_EDGE]] as $kind => [$copy, $edge]) {
            $k = storage_new_key('jpg');
            @mkdir(dirname(storage_path($k)), 0750, true);
            if ($copy !== null) {
                [$w, $h, $b] = reencode_copy($copy, $edge, storage_path($k));
            } else {
                // The browser could not make a copy: make it here if GD can read the original.
                try {
                    $source ??= $heic && $jpeg !== null ? gd_load($jpeg, 'image/jpeg', LARGE_EDGE) : gd_load($original, $mime, LARGE_EDGE);
                } catch (RuntimeException) {
                    throw new UploadError($heic ? t('upload_heic') : t('upload_not_image'));
                }
                [$w, $h, $b] = gd_write_jpeg($source, $edge, storage_path($k));
            }
            $written[$kind] = [$k, 'image/jpeg', $b, $w, $h, null];
        }
        return $written;
    } catch (Throwable $e) {
        delete_stored_files($written);
        throw $e instanceof UploadError ? $e : new UploadError(t('upload_not_processed'));
    }
}

function insert_file_rows(int $posterId, array $files): void
{
    $st = db()->prepare('INSERT INTO poster_files (poster_id, kind, storage_key, mime, bytes, width, height, sha256, created_at)
        VALUES (?, ?, ?, ?, ?, ?, ?, ?, UTC_TIMESTAMP())');
    foreach ($files as $kind => [$key, $mime, $bytes, $w, $h, $sha]) {
        $st->execute([$posterId, $kind, $key, $mime, $bytes, $w, $h, $sha]);
    }
}

/** Poster id with the same original (current or replaced), or null. */
function find_duplicate(string $sha, int $exceptPoster = 0): ?int
{
    $st = db()->prepare("SELECT poster_id FROM poster_files WHERE kind = 'original' AND sha256 = ? AND poster_id <> ? LIMIT 1");
    $st->execute([$sha, $exceptPoster]);
    $id = $st->fetchColumn();
    return $id === false ? null : (int)$id;
}

/** Name of the database lock for one photo (MySQL allows 64 characters). */
function upload_lock(string $sha): string
{
    return 'geileplakate_upload_' . substr($sha, 0, 40);
}

/**
 * Handles one uploaded photo. A page that is left while sending makes the next
 * page send the photo again, maybe while the first request is still at work, so
 * requests for the same photo wait for each other. Returns ['poster' => id, 'duplicate' => bool].
 * @throws UploadError
 */
function create_poster_from_upload(array $post): array
{
    $original = (string)uploaded_file('original', true);
    $sha = hash_file('sha256', $original);
    $lock = db()->quote(upload_lock($sha));
    if ((int)db()->query("SELECT GET_LOCK($lock, 60)")->fetchColumn() !== 1) {
        throw new RuntimeException('The same photo is still being processed');
    }
    try {
        return create_poster_from_file($original, $sha, $post);
    } finally {
        db()->query("SELECT RELEASE_LOCK($lock)")->fetchColumn();
    }
}

/** @throws UploadError */
function create_poster_from_file(string $original, string $sha, array $post): array
{
    if (($dup = find_duplicate($sha)) !== null) {
        return ['poster' => $dup, 'duplicate' => true];
    }
    $jpeg = uploaded_file('jpeg', false);
    $files = store_upload_files($original, uploaded_file('large', false), uploaded_file('thumb', false), $jpeg);

    $server = exif_facts($original, $files['original'][1]) + ($jpeg !== null ? exif_facts($jpeg, 'image/jpeg') : []);
    $date = clean_date($post['taken'] ?? '') ?? ($server['date'] ?? null);
    $lat = clean_coord($post['lat'] ?? null, 90) ?? ($server['lat'] ?? null);
    $lng = clean_coord($post['lng'] ?? null, 180) ?? ($server['lng'] ?? null);

    $pdo = db();
    $pdo->beginTransaction();
    try {
        $pdo->prepare('INSERT INTO posters (status, spotted_on, spotted_source, gps_lat, gps_lng, ai_status, created_at, updated_at)
            VALUES (\'inbox\', ?, ?, ?, ?, ?, UTC_TIMESTAMP(), UTC_TIMESTAMP())')
            ->execute([$date ?? date('Y-m-d'), $date !== null ? 'photo' : 'upload',
                $lat !== null && $lng !== null ? $lat : null, $lat !== null && $lng !== null ? $lng : null,
                setting('ai_enabled', '1') === '1' ? 'waiting' : 'off']);
        $id = (int)$pdo->lastInsertId();
        insert_file_rows($id, $files);
        $pdo->commit();
    } catch (Throwable $e) {
        $pdo->rollBack();
        delete_stored_files($files);
        throw $e;
    }
    update_poster_place($id);
    return ['poster' => $id, 'duplicate' => false];
}

/** Swaps in a re-edited photo; tags and text stay, old files are kept privately. */
function replace_poster_image(int $posterId, array $post): array
{
    $original = (string)uploaded_file('original', true);
    $sha = hash_file('sha256', $original);
    // An earlier version of this poster may come back; the current one or another poster's photo may not.
    $dup = (poster_file($posterId, 'original')['sha256'] ?? null) === $sha ? $posterId : find_duplicate($sha, $posterId);
    if ($dup !== null) {
        return ['poster' => $dup, 'duplicate' => true];
    }
    $files = store_upload_files($original, uploaded_file('large', false), uploaded_file('thumb', false));
    // A poster that was ever published also needs new copies for the website.
    if (find_poster($posterId)['public_no'] !== null) {
        try {
            $files += make_web_images($files['large'][0]);
        } catch (PublishError $e) {
            delete_stored_files($files);
            throw new UploadError($e->getMessage());
        }
    }
    $pdo = db();
    $pdo->beginTransaction();
    $pdo->prepare('UPDATE poster_files SET replaced_at = UTC_TIMESTAMP() WHERE poster_id = ? AND replaced_at IS NULL')->execute([$posterId]);
    insert_file_rows($posterId, $files);
    $pdo->prepare('UPDATE posters SET updated_at = UTC_TIMESTAMP() WHERE id = ?')->execute([$posterId]);
    $pdo->commit();
    return ['poster' => $posterId, 'duplicate' => false];
}

function delete_poster(int $posterId): void
{
    $st = db()->prepare('SELECT storage_key FROM poster_files WHERE poster_id = ?');
    $st->execute([$posterId]);
    $keys = $st->fetchAll(PDO::FETCH_COLUMN);
    // The AI runs stay for the monthly costs, without their content.
    db()->prepare('UPDATE ai_runs SET raw = NULL, parsed = NULL WHERE poster_id = ?')->execute([$posterId]);
    // Its address leads to the rest of its series, if any.
    db()->prepare('UPDATE posters SET entry_id = NULL, motif_no = NULL WHERE id = ?')->execute([$posterId]);
    remove_from_series($posterId);
    db()->prepare('DELETE FROM posters WHERE id = ?')->execute([$posterId]);
    foreach ($keys as $k) {
        @unlink(storage_path($k));
    }
}

function find_poster(int $id): ?array
{
    $st = db()->prepare('SELECT p.*, e.public_no FROM posters p LEFT JOIN entries e ON e.id = p.entry_id WHERE p.id = ?');
    $st->execute([$id]);
    $p = $st->fetch();
    return $p ?: null;
}

/** Current file of a kind for a poster. */
function poster_file(int $posterId, string $kind): ?array
{
    $st = db()->prepare('SELECT * FROM poster_files WHERE poster_id = ? AND kind = ? AND replaced_at IS NULL ORDER BY id DESC LIMIT 1');
    $st->execute([$posterId, $kind]);
    $f = $st->fetch();
    return $f ?: null;
}

const LIST_PAGE = 60;

/** States of a finished entry (spec: poster-collection) => SQL that finds them. A series has one state. */
const POSTER_STATES = [
    'done' => 'NOT EXISTS (SELECT 1 FROM posters m WHERE (m.id = p.id OR m.series_id = p.series_id) AND m.entry_id IS NOT NULL)',
    'online' => 'EXISTS (SELECT 1 FROM posters m WHERE (m.id = p.id OR m.series_id = p.series_id) AND m.is_public = 1)',
    'offline' => 'EXISTS (SELECT 1 FROM posters m WHERE (m.id = p.id OR m.series_id = p.series_id) AND m.entry_id IS NOT NULL)
        AND NOT EXISTS (SELECT 1 FROM posters m WHERE (m.id = p.id OR m.series_id = p.series_id) AND m.is_public = 1)',
];

function posters_where(string $status, array $tagIds, string $search = '', string $state = ''): string
{
    $tagIds = array_values(array_unique(array_filter(array_map('intval', $tagIds))));
    $where = ['p.status = ' . db()->quote($status)];
    if ($tagIds) {
        $where[] = '(SELECT COUNT(*) FROM poster_tags pt WHERE pt.poster_id = p.id
            AND pt.confirmed = 1 AND pt.tag_id IN (' . implode(',', $tagIds) . ')) = ' . count($tagIds);
    }
    if (isset(POSTER_STATES[$state])) {
        $where[] = POSTER_STATES[$state];
    }
    return implode(' AND ', [...$where, ...search_conditions($search)]);
}

/** @return list<string> one SQL condition per word; each word has to be found somewhere */
function search_conditions(string $search): array
{
    // "Nr. 12" means the number 12.
    $search = preg_replace('~\b(nr|no)\.?\s*(?=\d)~iu', '', mb_substr($search, 0, 200)) ?? '';
    $conditions = [];
    foreach (preg_split('~\s+~u', $search, -1, PREG_SPLIT_NO_EMPTY) ?: [] as $word) {
        $like = 'LIKE ' . db()->quote('%' . preg_replace('~[|%_]~', '|$0', $word) . '%') . " ESCAPE '|'";
        if (preg_match('~^\d{1,9}$~', $word)) {
            // Dates on posters would match almost every number.
            $conditions[] = '(EXISTS (SELECT 1 FROM entries e WHERE e.id = p.entry_id AND e.public_no = ' . (int)$word . ") OR p.title $like)";
            continue;
        }
        $conditions[] = "(p.title $like OR p.venue $like OR p.poster_text $like
            OR EXISTS (SELECT 1 FROM places pl WHERE pl.id = p.place_id AND (pl.name $like OR pl.ortsteil $like))
            OR EXISTS (SELECT 1 FROM poster_designers pd JOIN designers d ON d.id = pd.designer_id WHERE pd.poster_id = p.id AND d.name $like)
            OR EXISTS (SELECT 1 FROM poster_organisers po JOIN organisers o ON o.id = po.organiser_id WHERE po.poster_id = p.id AND o.name $like))";
    }
    return $conditions;
}

/** State of a finished entry; $public and $everPublic count the motifs. */
function poster_state(int $public, int $everPublic): string
{
    return $public > 0 ? 'online' : ($everPublic > 0 ? 'offline' : 'done');
}

/**
 * SQL for what makes one entry of a list. A series is one entry once it is
 * tagged, because it is published as one; in the Inbox each motif is tagged by itself.
 */
function list_entry(string $status): string
{
    return $status === 'tagged' ? "COALESCE(CONCAT('series ', p.series_id), p.id)" : 'p.id';
}

function count_posters(string $status, array $tagIds = [], string $search = '', string $state = ''): int
{
    return (int)db()->query('SELECT COUNT(DISTINCT ' . list_entry($status) . ') FROM posters p WHERE ' . posters_where($status, $tagIds, $search, $state))->fetchColumn();
}

/**
 * One page of entries with their thumbnail key: the Inbox by upload, the
 * Collection by the day of the photo, newest first. A series is
 * represented by its first motif that matches. For motifs, series_place,
 * series_size, series_ready and series_public tell about the whole series.
 */
function list_posters(string $status, array $tagIds = [], int $page = 1, string $search = '', string $state = ''): array
{
    $entry = list_entry($status);
    $age = $status === 'tagged' ? 'COALESCE(p.spotted_on, DATE(p.created_at))' : 'p.created_at';
    $motifs = 'SELECT COUNT(*) FROM posters m WHERE m.series_id = p.series_id';
    return db()->query("SELECT p.*, e.public_no, f.storage_key AS thumb_key, ($motifs) AS series_size,
            ($motifs AND (m.series_sort, m.id) <= (p.series_sort, p.id)) AS series_place,
            ($motifs AND m.status = 'tagged') AS series_ready, ($motifs AND m.is_public = 1) AS series_public
        FROM (SELECT p.*, ROW_NUMBER() OVER (PARTITION BY $entry ORDER BY p.series_sort, p.id) AS nth,
                MAX($age) OVER (PARTITION BY $entry) AS newest,
                MAX(p.created_at) OVER (PARTITION BY $entry) AS uploaded
            FROM posters p WHERE " . posters_where($status, $tagIds, $search, $state) . ") p
        LEFT JOIN poster_files f ON f.poster_id = p.id AND f.kind = 'thumb' AND f.replaced_at IS NULL
        LEFT JOIN entries e ON e.id = p.entry_id
        WHERE p.nth = 1 ORDER BY p.newest DESC, p.uploaded DESC, p.id DESC
        LIMIT " . LIST_PAGE . ' OFFSET ' . (max(1, $page) - 1) * LIST_PAGE)->fetchAll();
}

/** What the owner's pages call a poster. */
function poster_name(array $poster): string
{
    return $poster['title'] ?: '#' . $poster['id'];
}
