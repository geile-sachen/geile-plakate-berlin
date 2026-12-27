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
        . '<form id="upload" method="post" action="' . e($action) . '" enctype="multipart/form-data" class="stack">'
        . csrf_field()
        . '<label class="drop">' . e(t($replaceId === null ? 'upload_pick' : 'upload_pick_one'))
        . '<input type="file" name="files" accept="image/*,.heic,.heif"' . ($replaceId === null ? ' multiple' : '') . '></label>'
        . '<noscript><p class="error">' . e(t('upload_needs_js')) . '</p></noscript>'
        . '</form><ul id="queue" class="queue"></ul>'
        . ($replaceId === null ? '<p class="meta">' . e(t('shortcut_teaser')) . ' <a href="/shortcut">' . e(t('shortcut')) . '</a></p>' : '');
    page($title, $body, true, $replaceId !== null ? poster_area(find_poster($replaceId)) : '');
}

/** Tells assets/upload.js by checksum whether a photo is here already, before it is sent. */
function page_upload_known(): void
{
    require_login();
    $id = find_duplicate(strtolower((string)($_GET['sha256'] ?? '')));
    json_reply(['poster' => $id, 'url' => $id !== null ? '/poster/' . $id : null]);
}

/** Total progress of the uploads and the script that goes on with them; part of every page. */
function upload_bar(): string
{
    $keys = ['waiting', 'preparing', 'sending', 'done', 'duplicate', 'failed', 'retry', 'remove', 'open', 'too_large', 'network',
        'signed_out', 'unreadable', 'total', 'finished', 'some_failed', 'saving', 'stay', 'leave', 'details', 'inbox'];
    $texts = array_combine($keys, array_map(static fn(string $k): string => t('upload_' . $k), $keys));
    return '<div id="uploads" class="uploads" hidden data-max="' . ini_bytes('upload_max_filesize')
        . '" data-texts="' . e(json_encode($texts, JSON_UNESCAPED_UNICODE)) . '">'
        . '<progress max="1" value="0" aria-label="' . e(t('upload_progress')) . '"></progress>'
        . '<p class="text" role="status"></p></div>'
        . '<script src="' . e(asset('upload.js')) . '" defer></script>';
}

/** Posters with a link each, or with a checkbox each to select some of them. */
function poster_grid(array $posters, bool $select = false): string
{
    if (!$posters) {
        return '<p>' . e(t('list_empty')) . '</p>';
    }
    $o = '<ul class="grid">';
    foreach ($posters as $p) {
        $id = (int)$p['id'];
        $tile = $p['thumb_key'] ? '<img src="/file/' . e($p['thumb_key']) . '" alt="" loading="lazy">' : '';
        $finished = $p['status'] === 'tagged';
        $asEntry = $p['series_id'] !== null && $finished;
        if ($asEntry) {
            $note = '<span>' . e(series_progress((int)$p['series_size'], (int)$p['series_ready'], (int)$p['series_public'])
                . ($p['public_no'] !== null && !$p['series_public'] ? ' · ' . mb_strtolower(t('state_offline')) : '')) . '</span>';
        } else {
            $tile .= $p['series_id'] !== null ? '<b class="badge">' . e(t('series') . ' ' . $p['series_place'] . '/' . $p['series_size']) . '</b>' : '';
            $state = mb_strtolower(t('state_' . poster_state((int)$p['is_public'], (int)$p['public_no'])));
            $note = $finished ? '<span>' . ($p['public_no'] !== null ? e(t('public_number', ['n' => $p['public_no']])) . ' · ' : '') . e($state) . '</span>' : '';
        }
        $tile .= '<span>' . e(poster_name($p)) . '</span>' . $note;
        $o .= $select
            ? '<li><label class="select"><input type="checkbox" name="posters[]" value="' . $id . '">' . $tile . '</label></li>'
            : '<li' . ($asEntry ? ' class="stacked"' : '') . '><a href="/poster/' . $id . ($asEntry ? '/series' : '') . '">' . $tile . '</a></li>';
    }
    return $o . '</ul>';
}

/** Links to newer and older posters of a list that has several pages. */
function pager(string $path, array $query, int $page, int $total): string
{
    $pages = (int)ceil($total / LIST_PAGE);
    if ($pages < 2) {
        return '';
    }
    $link = static fn(int $to, string $text): string => '<a class="button secondary" href="'
        . e($path . '?' . http_build_query($query + ['page' => $to])) . '">' . e($text) . '</a>';
    return '<p class="actions pager">' . ($page > 1 ? $link($page - 1, t('newer')) : '') . '<span>' . $page . ' / ' . $pages . '</span>'
        . ($page < $pages ? $link($page + 1, t('older')) : '') . '</p>';
}

/** The page number from the address, kept within what exists. */
function list_page(int $total): int
{
    return max(1, min((int)ceil($total / LIST_PAGE), (int)($_GET['page'] ?? 1)));
}

function page_inbox(): void
{
    require_login();
    $total = count_posters('inbox');
    $page = list_page($total);
    $posters = list_posters('inbox', [], $page);
    if (isset($_GET['select'])) {
        page(t('series_define'), flash() . '<h1>' . e(t('series_define')) . '</h1><p>' . e(t('series_define_intro')) . '</p>'
            . '<form method="post" action="/series">' . csrf_field() . poster_grid($posters, true)
            . '<div class="savebar"><a class="button secondary" href="/inbox?page=' . $page . '">' . e(t('cancel')) . '</a>'
            . '<button>' . e(t('series_define_link')) . '</button></div></form>' . pager('/inbox', ['select' => 1], $page, $total));
        return;
    }
    page(t('inbox'), '<div class="head"><h1>' . e(t('inbox')) . ' (' . $total . ')</h1>'
        . ($total > 1 ? '<a class="button secondary small" href="/inbox?select=1&amp;page=' . $page . '">' . e(t('series_define')) . '</a>' : '') . '</div>'
        . ($total > 0 ? '<a class="button wide" href="/poster/' . next_inbox_poster() . '">' . e(t('continue_tagging')) . '</a>' : '')
        . poster_grid($posters) . ($total > 0 ? '' : '<p><a class="button" href="/upload">' . e(t('upload')) . '</a></p>') . pager('/inbox', [], $page, $total));
}

/** The menu entry a poster belongs to. */
function poster_area(array $poster): string
{
    return $poster['status'] === 'tagged' ? '/collection' : '/inbox';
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
    $area = poster_area(find_poster($id) ?? error_page(404, 'Not found'));
    delete_poster($id);
    redirect($area);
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
