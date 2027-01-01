<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
//
// The iPhone shortcut: setup page for the owner, and the address it sends to.

declare(strict_types=1);

/** Ends the request with a short text, which the shortcut shows as it is. */
function text_reply(string $text, int $status = 200): never
{
    http_response_code($status);
    header('Content-Type: text/plain; charset=utf-8');
    header('Cache-Control: no-store');
    echo $text;
    exit;
}

/** Field names as typed on a phone: capital letters and spaces around them do not matter. */
function forgiving_names(array $fields): array
{
    $clean = [];
    foreach ($fields as $name => $value) {
        // PHP itself turns spaces in names into "_".
        $clean[strtolower(trim((string)$name, " _\u{A0}"))] = $value;
    }
    return $clean;
}

/** What is wrong with the field "original", or null when a file arrived in it. */
function shortcut_file_problem(): ?string
{
    $file = $_FILES['original'] ?? null;
    if (isset($_POST['original'])) {
        return t($_POST['original'] === '' ? 'shortcut_answer_empty' : 'shortcut_answer_text');
    }
    if ($file === null) {
        $names = array_map(strval(...), array_keys($_POST + $_FILES));
        // A variable put into the name instead of the value arrives as "originalBild IMG_0412".
        if (array_filter($names, fn(string $name) => str_starts_with($name, 'original')) !== []) {
            return t('shortcut_answer_in_name');
        }
        return t('shortcut_answer_missing', ['names' => mb_strimwidth(implode(', ', $names), 0, 100, '…')]);
    }
    $empty = $file['error'] === UPLOAD_ERR_NO_FILE || ($file['error'] === UPLOAD_ERR_OK && $file['size'] === 0);
    return $empty ? t('shortcut_answer_empty') : null;
}

/** The hint for a HEIC photo without a JPEG version, or null when the photo can be used. */
function shortcut_heic_problem(): ?string
{
    $type = detect_image_type((string)uploaded_file('original', true));
    $jpeg = uploaded_file('jpeg', false);
    return in_array($type, ['image/heic', 'image/heif'], true) && ($jpeg === null || detect_image_type($jpeg) !== 'image/jpeg')
        ? t('shortcut_answer_heic') : null;
}

/** Type and size of the file that arrived, for the list of attempts. */
function shortcut_received(): string
{
    $file = $_FILES['original'] ?? null;
    if ($file === null || $file['error'] !== UPLOAD_ERR_OK) {
        return t('shortcut_no_file');
    }
    $type = (string)(new finfo(FILEINFO_MIME_TYPE))->file($file['tmp_name']);
    return $type . ', ' . number_format($file['size'] / 1024 ** 2, 1, lang() === 'de' ? ',' : '.', '') . ' MB';
}

/** The last attempts, so that a problem shows here even if the shortcut shows no answer. */
function shortcut_attempts(): string
{
    $o = '';
    foreach (shortcut_log() as $entry) {
        $poster = $entry['poster'] !== null && find_poster((int)$entry['poster']) !== null
            ? ' · <a href="/poster/' . (int)$entry['poster'] . '">' . e(t('shortcut_open')) . '</a>' : '';
        $o .= '<dt>' . short_date((int)$entry['at'], false) . ' ' . date('H:i', (int)$entry['at']) . '</dt><dd>' . e($entry['answer']) . $poster . '<br><small>' . e($entry['received']) . '</small></dd>';
    }
    return $o === '' ? '' : '<h2>' . e(t('shortcut_attempts')) . '</h2><dl class="facts">' . $o . '</dl>';
}

/** One photo from the shortcut. The key replaces session and CSRF token: no browser sends it by itself. */
function page_shortcut_upload(): void
{
    if (!is_post()) {
        text_reply(t('shortcut_answer_method'), 405);
    }
    $max = ini_bytes('post_max_size');
    if ($max > 0 && (int)($_SERVER['CONTENT_LENGTH'] ?? 0) > $max) {
        text_reply(t('upload_too_large'), 413);
    }
    $_POST = forgiving_names($_POST);
    $_FILES = forgiving_names($_FILES);
    $key = $_POST['key'] ?? '';
    if (!is_string($key) || !use_upload_key(trim($key))) {
        text_reply(t('shortcut_answer_key'), 403);
    }
    $attempt = bin2hex(random_bytes(6));
    $received = shortcut_received();
    // Stays if the app breaks off before it has an answer.
    log_shortcut($attempt, $received, t('shortcut_answer_broken'));
    $poster = null;
    $status = 422;
    try {
        $answer = shortcut_file_problem() ?? shortcut_heic_problem();
        if ($answer === null) {
            @set_time_limit(120);
            $r = create_poster_from_upload([]);
            $poster = $r['poster'];
            $status = 200;
            $answer = t($r['duplicate'] ? 'shortcut_answer_duplicate' : 'shortcut_answer_done');
        }
    } catch (UploadError $e) {
        $answer = $e->getMessage();
    }
    log_shortcut($attempt, $received, $answer, $poster);
    text_reply($answer, $status);
}

/** Address of the upload for the shortcut. */
function shortcut_address(): string
{
    $host = (string)($_SERVER['HTTP_HOST'] ?? '');
    $local = preg_match('~^(localhost|127\.0\.0\.1)(:\d+)?$~', $host) === 1;
    return ($local ? 'http://' : 'https://') . $host . '/shortcut/upload';
}

function page_shortcut(): void
{
    $user = require_login();
    $id = (int)$user['id'];
    $key = null;
    if (is_post()) {
        require_csrf();
        if (($_POST['action'] ?? '') === 'create') {
            $key = new_upload_key($id);
        } else {
            block_upload_key($id);
            flash(t('shortcut_blocked'));
            redirect('/shortcut');
        }
    }
    $info = upload_key_info($id);
    $time = static fn(string $utc): string => short_date((int)strtotime($utc . ' UTC')) . ' ' . date('H:i', (int)strtotime($utc . ' UTC'));
    $copy = static fn(string $from): string => '<p><button type="button" class="secondary small" data-copy="' . $from
        . '" data-copied="' . e(t('shortcut_copied')) . '">' . e(t('shortcut_copy')) . '</button></p>';
    $button = static fn(string $action, string $text, string $class): string => '<form method="post" action="/shortcut">' . csrf_field()
        . '<input type="hidden" name="action" value="' . $action . '"><button class="' . $class . '">' . e($text) . '</button></form>';

    $o = flash() . '<p class="back-link"><a href="/settings">← ' . e(t('settings')) . '</a></p><h1>' . e(t('shortcut')) . '</h1><p>' . e(t('shortcut_intro')) . '</p>'
        . '<h2>' . e(t('shortcut_key')) . '</h2><p>' . e(t('shortcut_key_hint')) . '</p>';
    if ($key !== null) {
        $o .= '<p class="hint">' . e(t('shortcut_key_once')) . '</p><p><code class="key" id="key">' . $key . '</code></p>' . $copy('key');
    } elseif ($info !== null) {
        $o .= '<dl class="facts"><dt>' . e(t('shortcut_created')) . '</dt><dd>' . e($time($info['created_at'])) . '</dd>'
            . '<dt>' . e(t('shortcut_used')) . '</dt><dd>' . e($info['last_used_at'] !== null ? $time($info['last_used_at']) : t('shortcut_never')) . '</dd></dl>'
            . '<div class="actions">' . $button('create', t('shortcut_renew'), 'secondary') . $button('block', t('shortcut_block'), 'danger') . '</div>'
            . '<p class="meta">' . e(t('shortcut_renew_hint')) . '</p>';
    } else {
        $o .= $button('create', t('shortcut_create'), '');
    }
    $o .= shortcut_attempts();
    $step = static fn(string $name, string $more = ''): string => '<li><p>' . e(t('shortcut_step_' . $name)) . '</p>' . $more . '</li>';
    $fields = '<dl class="facts">';
    foreach (['key', 'original'] as $field) {
        $fields .= '<dt><code>' . $field . '</code></dt><dd>' . e(t('shortcut_field_' . $field)) . '</dd>';
    }
    $o .= '<h2>' . e(t('shortcut_build')) . '</h2><p class="meta">' . e(t('shortcut_build_hint')) . '</p><ol>'
        . $step('new') . $step('share') . $step('repeat') . $step('convert')
        . $step('send', '<p><code id="address">' . e(shortcut_address()) . '</code></p>' . $copy('address'))
        . $step('form', $fields . '</dl>') . $step('notify') . '</ol>'
        . '<h2>' . e(t('shortcut_try')) . '</h2><p>' . e(t('shortcut_try_text')) . '</p>'
        . '<script src="' . e(asset('copy.js')) . '" defer></script>';
    page(t('shortcut'), $o);
}
