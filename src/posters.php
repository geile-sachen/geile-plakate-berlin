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
            throw new UploadError('No file received');
        }
        return null;
    }
    if (is_array($f['error'])) {
        throw new UploadError('One file per field');
    }
    if ($f['error'] !== UPLOAD_ERR_OK) {
        throw new UploadError(in_array($f['error'], [UPLOAD_ERR_INI_SIZE, UPLOAD_ERR_FORM_SIZE], true)
            ? 'File is larger than the upload limit' : 'Upload incomplete');
    }
    if (!is_uploaded_file($f['tmp_name'])) {
        throw new UploadError('Upload incomplete');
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
 * linked to a poster) as [kind => [key, mime, bytes, w, h, sha]].
 * @throws UploadError
 */
function store_upload_files(string $original, ?string $large, ?string $thumb): array
{
    $mime = detect_image_type($original);
    if ($mime === null) {
        throw new UploadError('Not a supported image (JPEG, PNG, WebP or HEIC)');
    }
    $written = [];
    try {
        $key = storage_new_key(ORIGINAL_TYPES[$mime]);
        @mkdir(dirname(storage_path($key)), 0750, true);
        if (!copy($original, storage_path($key))) {
            throw new UploadError('Could not store the file');
        }
        $written['original'] = [$key, $mime, (int)filesize($original), null, null, hash_file('sha256', $original)];

        $source = null;
        foreach (['large' => [$large, LARGE_EDGE], 'thumb' => [$thumb, THUMB_EDGE]] as $kind => [$copy, $edge]) {
            $k = storage_new_key('jpg');
            @mkdir(dirname(storage_path($k)), 0750, true);
            if ($copy !== null) {
                [$w, $h, $b] = reencode_copy($copy, $edge, storage_path($k));
            } else {
                // The browser could not make a copy: make it here if GD can read the original.
                try {
                    $source ??= gd_load($original, $mime);
                } catch (RuntimeException) {
                    throw new UploadError($mime === 'image/heic' || $mime === 'image/heif'
                        ? 'HEIC photos need the upload page to make a copy; please use a current browser'
                        : 'Not a readable image');
                }
                [$w, $h, $b] = gd_write_jpeg($source, $edge, storage_path($k));
            }
            $written[$kind] = [$k, 'image/jpeg', $b, $w, $h, null];
        }
        return $written;
    } catch (Throwable $e) {
        foreach ($written as [$k]) {
            @unlink(storage_path($k));
        }
        throw $e instanceof UploadError ? $e : new UploadError('Image could not be processed');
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
function find_duplicate(string $sha): ?int
{
    $st = db()->prepare("SELECT poster_id FROM poster_files WHERE kind = 'original' AND sha256 = ? LIMIT 1");
    $st->execute([$sha]);
    $id = $st->fetchColumn();
    return $id === false ? null : (int)$id;
}

/**
 * Handles one uploaded photo. Returns ['poster' => id, 'duplicate' => bool].
 * @throws UploadError
 */
function create_poster_from_upload(array $post): array
{
    $original = (string)uploaded_file('original', true);
    $sha = hash_file('sha256', $original);
    if (($dup = find_duplicate($sha)) !== null) {
        return ['poster' => $dup, 'duplicate' => true];
    }
    $files = store_upload_files($original, uploaded_file('large', false), uploaded_file('thumb', false));

    $server = exif_facts($original, $files['original'][1]);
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
        foreach ($files as [$k]) {
            @unlink(storage_path($k));
        }
        throw $e;
    }
    poster_after_location_change($id);
    return ['poster' => $id, 'duplicate' => false];
}

/** Swaps in a re-edited photo; tags and text stay, old files are kept privately. */
function replace_poster_image(int $posterId, array $post): array
{
    $original = (string)uploaded_file('original', true);
    $sha = hash_file('sha256', $original);
    if (($dup = find_duplicate($sha)) !== null) {
        return ['poster' => $dup, 'duplicate' => true];
    }
    $files = store_upload_files($original, uploaded_file('large', false), uploaded_file('thumb', false));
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
    db()->prepare('DELETE FROM posters WHERE id = ?')->execute([$posterId]);
    foreach ($keys as $k) {
        @unlink(storage_path($k));
    }
}

function find_poster(int $id): ?array
{
    $st = db()->prepare('SELECT * FROM posters WHERE id = ?');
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

/** Posters of a status, newest first, with their thumbnail key. */
function list_posters(string $status, int $limit = 200): array
{
    $st = db()->prepare("SELECT p.*, f.storage_key AS thumb_key FROM posters p
        LEFT JOIN poster_files f ON f.poster_id = p.id AND f.kind = 'thumb' AND f.replaced_at IS NULL
        WHERE p.status = ? ORDER BY p.created_at DESC, p.id DESC LIMIT " . max(1, min(1000, $limit)));
    $st->execute([$status]);
    return $st->fetchAll();
}

function setting(string $name, string $default = ''): string
{
    $st = db()->prepare('SELECT value FROM settings WHERE name = ?');
    $st->execute([$name]);
    $v = $st->fetchColumn();
    return $v === false ? $default : (string)$v;
}

/** Hook for the place lookup (task group 7). */
function poster_after_location_change(int $posterId): void
{
    if (function_exists('update_poster_place')) {
        update_poster_place($posterId);
    }
}
