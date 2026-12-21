<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
//
// Upload, Inbox and Tagged lists, poster page, protected file delivery.

declare(strict_types=1);

function json_reply(array $data, int $status = 200): never
{
    http_response_code($status);
    header('Content-Type: application/json; charset=utf-8');
    header('Cache-Control: no-store');
    echo json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
}

function ini_bytes(string $key): int
{
    $v = trim((string)ini_get($key));
    $n = (int)$v;
    return match (strtolower(substr($v, -1))) {
        'g' => $n * 1024 ** 3, 'm' => $n * 1024 ** 2, 'k' => $n * 1024, default => $n,
    };
}

/** GET: the upload page. POST: one photo (JSON answer), sent by assets/upload.js. */
function page_upload(?int $replaceId = null): void
{
    require_login();
    if ($replaceId !== null && find_poster($replaceId) === null) {
        error_page(404, 'Not found');
    }
    if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
        $max = ini_bytes('post_max_size');
        if ($max > 0 && (int)($_SERVER['CONTENT_LENGTH'] ?? 0) > $max) {
            json_reply(['ok' => false, 'error' => t('upload_too_large')], 413);
        }
        if (!csrf_valid()) {
            json_reply(['ok' => false, 'error' => t('form_expired')], 400);
        }
        @set_time_limit(120);
        try {
            $r = $replaceId !== null ? replace_poster_image($replaceId, $_POST) : create_poster_from_upload($_POST);
        } catch (UploadError $e) {
            json_reply(['ok' => false, 'error' => $e->getMessage()], 422);
        }
        json_reply(['ok' => true, 'poster' => $r['poster'], 'duplicate' => $r['duplicate'], 'url' => '/poster/' . $r['poster']]);
    }
    $action = $replaceId !== null ? '/poster/' . $replaceId . '/replace' : '/upload';
    $title = $replaceId !== null ? t('replace_image') : t('upload');
    $body = '<h1>' . e($title) . '</h1>'
        . '<form id="upload" method="post" action="' . e($action) . '" enctype="multipart/form-data" class="stack"'
        . ' data-max="' . ini_bytes('upload_max_filesize') . '" data-texts="' . e(json_encode(array_combine(
            ['waiting', 'preparing', 'sending', 'done', 'duplicate', 'failed', 'retry', 'open', 'too_large'],
            array_map('t', ['upload_waiting', 'upload_preparing', 'upload_sending', 'upload_done', 'upload_duplicate', 'upload_failed', 'upload_retry', 'upload_open', 'upload_too_large'])
        ), JSON_UNESCAPED_UNICODE)) . '">'
        . csrf_field()
        . '<label class="drop">' . e(t($replaceId === null ? 'upload_pick' : 'upload_pick_one'))
        . '<input type="file" name="files" accept="image/*,.heic,.heif"' . ($replaceId === null ? ' multiple' : '') . '></label>'
        . '<noscript><p class="error">' . e(t('upload_needs_js')) . '</p></noscript>'
        . '</form><ul id="queue" class="queue"></ul>'
        . '<script src="/assets/vendor/exifr-lite-7.1.3.js"></script><script src="/assets/upload.js"></script>';
    page($title, $body);
}

function poster_grid(array $posters): string
{
    if (!$posters) {
        return '<p>' . e(t('list_empty')) . '</p>';
    }
    $o = '<ul class="grid">';
    foreach ($posters as $p) {
        $img = $p['thumb_key'] ? '<img src="/file/' . e($p['thumb_key']) . '" alt="" loading="lazy">' : '';
        $o .= '<li><a href="/poster/' . (int)$p['id'] . '">' . $img
            . '<span>' . e($p['title'] ?: ('#' . $p['id'])) . '</span></a></li>';
    }
    return $o . '</ul>';
}

function page_inbox(): void
{
    require_login();
    $posters = list_posters('inbox');
    page(t('inbox'), '<div class="head"><h1>' . e(t('inbox')) . ' (' . count($posters) . ')</h1>'
        . '<a class="button" href="/upload">' . e(t('upload')) . '</a></div>' . poster_grid($posters));
}

function page_tagged(): void
{
    require_login();
    $posters = list_posters('tagged');
    page(t('tagged'), '<h1>' . e(t('tagged')) . ' (' . count($posters) . ')</h1>' . poster_grid($posters));
}

function page_poster(int $id): void
{
    require_login();
    $p = find_poster($id) ?? error_page(404, 'Not found');
    $large = poster_file($id, 'large');
    $body = '<p><a href="/' . ($p['status'] === 'tagged' ? 'tagged' : 'inbox') . '">← '
        . e(t($p['status'] === 'tagged' ? 'tagged' : 'inbox')) . '</a></p>'
        . '<h1>' . e($p['title'] ?: ('#' . $id)) . '</h1>'
        . ($large ? '<img class="poster" src="/file/' . e($large['storage_key']) . '" alt="' . e($p['alt_text'] ?? '') . '">' : '')
        . '<dl class="facts"><dt>' . e(t('spotted_on')) . '</dt><dd>' . e($p['spotted_on'] ?? '–')
        . ($p['spotted_source'] === 'upload' ? ' <small>(' . e(t('date_from_upload')) . ')</small>' : '') . '</dd>'
        . '<dt>' . e(t('place')) . '</dt><dd>' . e(poster_place_label($p)) . '</dd></dl>'
        . '<p class="actions"><a class="button secondary" href="/poster/' . $id . '/replace">' . e(t('replace_image')) . '</a> '
        . '<a class="button secondary" href="/poster/' . $id . '/original">' . e(t('download_original')) . '</a></p>'
        . '<form method="post" action="/poster/' . $id . '/delete" class="danger">' . csrf_field()
        . '<label class="check"><input type="checkbox" name="confirm" value="1" required> ' . e(t('delete_confirm')) . '</label>'
        . '<button class="danger">' . e(t('delete')) . '</button></form>';
    page('#' . $id, $body);
}

function poster_place_label(array $p): string
{
    if (function_exists('place_label')) {
        return place_label($p);
    }
    return $p['gps_lat'] !== null ? t('place_pending') : t('place_missing');
}

function page_poster_delete(int $id): void
{
    require_login();
    if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'POST') {
        error_page(405, 'Method not allowed');
    }
    require_csrf();
    if (($_POST['confirm'] ?? '') !== '1') {
        redirect('/poster/' . $id);
    }
    find_poster($id) ?? error_page(404, 'Not found');
    delete_poster($id);
    redirect('/inbox');
}

/** Streams a stored file to the signed-in owner. */
function send_stored_file(array $f, bool $download = false): never
{
    $path = storage_path($f['storage_key']);
    if (!is_file($path)) {
        error_page(404, 'Not found');
    }
    header('Content-Type: ' . $f['mime']);
    header('Content-Length: ' . filesize($path));
    header('Cache-Control: private, max-age=86400');
    header("Content-Security-Policy: default-src 'none'; sandbox");
    if ($download) {
        header('Content-Disposition: attachment; filename="poster-' . (int)$f['poster_id'] . '-original.'
            . pathinfo($f['storage_key'], PATHINFO_EXTENSION) . '"');
    }
    readfile($path);
    exit;
}

/** Cleaned copies by storage key (originals only through page_original). */
function page_file(string $key): void
{
    require_login();
    $st = db()->prepare("SELECT * FROM poster_files WHERE storage_key = ? AND kind IN ('large','thumb')");
    $st->execute([$key]);
    $f = $st->fetch() ?: error_page(404, 'Not found');
    send_stored_file($f);
}

function page_original(int $id): void
{
    require_login();
    $f = poster_file($id, 'original') ?? error_page(404, 'Not found');
    send_stored_file($f, true);
}
