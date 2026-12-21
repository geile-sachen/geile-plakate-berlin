<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
//
// Sign-in, sign-out, first-time setup and the language switch.

declare(strict_types=1);

function page_login(): void
{
    if (!owner_exists()) {
        error_page(404, 'Not found');
    }
    if (current_user() !== null) {
        redirect('/inbox');
    }
    $error = '';
    if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
        if (!csrf_valid()) {
            $error = t('form_expired');
        } else {
            $result = attempt_login((string)($_POST['email'] ?? ''), (string)($_POST['password'] ?? ''), (string)($_POST['code'] ?? ''));
            if ($result === 'ok') {
                redirect('/inbox');
            }
            $error = $result === 'locked' ? t('locked') : t('sign_in_failed');
            http_response_code($result === 'locked' ? 429 : 401);
        }
    }
    $body = '<h1>' . e(t('sign_in')) . '</h1>'
        . ($error !== '' ? '<p class="error" role="alert">' . e($error) . '</p>' : '')
        . '<form method="post" action="/login" class="stack">' . csrf_field()
        . '<label>' . e(t('email')) . '<input type="email" name="email" autocomplete="username" required></label>'
        . '<label>' . e(t('password')) . '<input type="password" name="password" autocomplete="current-password" required></label>'
        . '<label>' . e(t('code')) . '<input name="code" inputmode="numeric" autocomplete="one-time-code" required>'
        . '<small>' . e(t('code_hint')) . '</small></label>'
        . '<button>' . e(t('sign_in')) . '</button></form>';
    page(t('sign_in'), $body, false);
}

function page_logout(): void
{
    if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'POST') {
        error_page(405, 'Method not allowed');
    }
    require_csrf();
    end_session();
    redirect('/login');
}

function page_setup(): void
{
    $expected = (string)config('setup_token', '');
    $given = (string)($_REQUEST['token'] ?? '');
    if (owner_exists() || strlen($expected) < 24 || !hash_equals($expected, $given)) {
        error_page(404, 'Not found');
    }
    $error = '';
    $secret = (string)($_POST['secret'] ?? '');
    $email = trim((string)($_POST['email'] ?? ''));
    if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
        $password = (string)($_POST['password'] ?? '');
        if (!csrf_valid()) {
            $error = t('form_expired');
        } elseif (!preg_match('~^[A-Z2-7]{32}$~', $secret)) {
            $error = t('form_expired');
            $secret = '';
        } elseif (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
            $error = t('setup_error_email');
        } elseif (mb_strlen($password) < 12 || $password !== (string)($_POST['password2'] ?? '')) {
            $error = t('setup_error_password');
        } elseif (($step = totp_verify($secret, (string)($_POST['code'] ?? ''))) === null) {
            $error = t('setup_error_code');
        } else {
            $codes = create_owner($email, $password, $secret, $step);
            $list = '<ol class="codes">' . implode('', array_map(fn($c) => '<li><code>' . e($c) . '</code></li>', $codes)) . '</ol>';
            page(t('setup_done'), '<h1>' . e(t('setup_done')) . '</h1><p>' . e(t('setup_recovery')) . '</p>' . $list
                . '<p><a class="button" href="/login">' . e(t('continue')) . '</a></p>', false);
            return;
        }
    }
    if ($secret === '') {
        $secret = totp_new_secret();
    }
    $uri = totp_uri($secret, $email !== '' ? $email : 'owner');
    $body = '<h1>' . e(t('setup')) . '</h1><p>' . e(t('setup_intro')) . '</p>'
        . ($error !== '' ? '<p class="error" role="alert">' . e($error) . '</p>' : '')
        . '<form method="post" action="/setup" class="stack">' . csrf_field()
        . '<input type="hidden" name="token" value="' . e($given) . '">'
        . '<input type="hidden" name="secret" value="' . e($secret) . '">'
        . '<label>' . e(t('email')) . '<input type="email" name="email" value="' . e($email) . '" autocomplete="username" required></label>'
        . '<label>' . e(t('password')) . '<input type="password" name="password" autocomplete="new-password" minlength="12" required>'
        . '<small>' . e(t('setup_password_rule')) . '</small></label>'
        . '<label>' . e(t('password_repeat')) . '<input type="password" name="password2" autocomplete="new-password" minlength="12" required></label>'
        . '<p>' . e(t('setup_step_app')) . '</p>'
        . '<p><a class="button secondary" href="' . e($uri) . '">' . e(t('setup_open_app')) . '</a></p>'
        . '<p>' . e(t('setup_key')) . ': <code class="key">' . e(trim(chunk_split($secret, 4, ' '))) . '</code></p>'
        . '<label>' . e(t('code')) . '<input name="code" inputmode="numeric" autocomplete="one-time-code" required></label>'
        . '<button>' . e(t('setup_create')) . '</button></form>';
    page(t('setup'), $body, false);
}

function page_lang(): void
{
    $to = (string)($_GET['to'] ?? 'de');
    if (in_array($to, ['de', 'en'], true)) {
        setcookie('gp_lang', $to, ['expires' => time() + 365 * 86400, 'path' => '/', 'secure' => is_https(), 'httponly' => true, 'samesite' => 'Lax']);
    }
    $back = (string)parse_url((string)($_SERVER['HTTP_REFERER'] ?? '/'), PHP_URL_PATH);
    redirect($back !== '' ? $back : '/');
}

function page_inbox(): void
{
    require_login();
    page(t('inbox'), '<h1>' . e(t('inbox')) . '</h1><p>' . e(t('inbox_empty')) . '</p>');
}
