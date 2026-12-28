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
            page(t('setup_done'), '<h1>' . e(t('setup_done')) . '</h1><p>' . e(t('setup_recovery')) . '</p>' . recovery_code_list($codes)
                . '<p><a class="button" href="/login">' . e(t('continue')) . '</a></p>', false);
            return;
        }
    }
    if ($secret === '') {
        $secret = totp_new_secret();
    }
    $body = '<h1>' . e(t('setup')) . '</h1><p>' . e(t('setup_intro')) . '</p>'
        . ($error !== '' ? '<p class="error" role="alert">' . e($error) . '</p>' : '')
        . '<form method="post" action="/setup" class="stack">' . csrf_field()
        . '<input type="hidden" name="token" value="' . e($given) . '">'
        . '<label>' . e(t('email')) . '<input type="email" name="email" value="' . e($email) . '" autocomplete="username" required></label>'
        . '<label>' . e(t('password')) . '<input type="password" name="password" autocomplete="new-password" minlength="12" required>'
        . '<small>' . e(t('setup_password_rule')) . '</small></label>'
        . '<label>' . e(t('password_repeat')) . '<input type="password" name="password2" autocomplete="new-password" minlength="12" required></label>'
        . authenticator_fields($secret, $email !== '' ? $email : 'owner')
        . '<button>' . e(t('setup_create')) . '</button></form>';
    page(t('setup'), $body, false);
}

function page_lang(): void
{
    $to = (string)($_GET['to'] ?? 'de');
    if (in_array($to, ['de', 'en'], true)) {
        setcookie('gp_lang', $to, ['expires' => time() + 365 * 86400, 'path' => '/', 'secure' => is_https(), 'httponly' => true, 'samesite' => 'Lax']);
    }
    redirect((string)($_GET['back'] ?? '/'));
}

function recovery_code_list(array $codes): string
{
    return '<ol class="codes">' . implode('', array_map(static fn($c) => '<li><code>' . e($c) . '</code></li>', $codes)) . '</ol>';
}

/** Form fields that connect an authenticator app and ask for its first code. */
function authenticator_fields(string $secret, string $account): string
{
    return '<input type="hidden" name="secret" value="' . e($secret) . '">'
        . '<p>' . e(t('setup_step_app')) . '</p>'
        . '<p><a class="button secondary" href="' . e(totp_uri($secret, $account)) . '">' . e(t('setup_open_app')) . '</a></p>'
        . '<p>' . e(t('setup_key')) . ': <code class="key">' . e(trim(chunk_split($secret, 4, ' '))) . '</code></p>'
        . '<label>' . e(t('code')) . '<input name="code" inputmode="numeric" autocomplete="one-time-code" required></label>';
}

/** Password, authenticator app, recovery codes and other devices. */
function page_account(): void
{
    $user = require_login();
    $error = '';
    $secret = '';
    $action = (string)($_POST['action'] ?? '');
    if (is_post()) {
        require_csrf();
        if ($action === 'sign_out_others') {
            end_other_sessions($user);
            flash(t('account_others_done'));
            redirect('/account');
        }
        $error = (string)confirm_password($user, (string)($_POST['password'] ?? ''));
        if ($action === 'authenticator' && preg_match('~^[A-Z2-7]{32}$~', (string)($_POST['secret'] ?? ''))) {
            $secret = (string)$_POST['secret'];
        }
        if ($error === '' && $action === 'password') {
            $new = (string)($_POST['new_password'] ?? '');
            if (mb_strlen($new) < 12 || $new !== (string)($_POST['new_password2'] ?? '')) {
                $error = t('setup_error_password');
            } else {
                change_password($user, $new);
                flash(t('account_password_done'));
                redirect('/account');
            }
        } elseif ($error === '' && $action === 'authenticator') {
            $step = $secret !== '' ? totp_verify($secret, (string)($_POST['code'] ?? '')) : null;
            if ($step === null) {
                $error = t('setup_error_code');
            } else {
                change_authenticator($user, $secret, $step);
                flash(t('account_authenticator_done'));
                redirect('/account');
            }
        } elseif ($error === '' && $action === 'recovery') {
            $codes = new_recovery_codes((int)$user['id']);
            page(t('account_recovery'), '<h1>' . e(t('account_recovery')) . '</h1><p>' . e(t('setup_recovery')) . '</p>'
                . recovery_code_list($codes) . '<p><a class="button" href="/account">' . e(t('continue')) . '</a></p>');
            return;
        }
        http_response_code(422);
    }
    $st = db()->prepare('SELECT COUNT(*) FROM recovery_codes WHERE user_id = ? AND used_at IS NULL');
    $st->execute([$user['id']]);
    $left = (int)$st->fetchColumn();

    $form = static fn(string $name, string $fields, string $button): string =>
        '<details class="family"' . ($action === $name ? ' open' : '') . '><summary><b>' . e(t('account_' . $name)) . '</b></summary>'
        . '<form method="post" action="/account" class="stack">' . csrf_field() . '<input type="hidden" name="action" value="' . $name . '">'
        . '<label>' . e(t('account_current_password')) . '<input type="password" name="password" autocomplete="current-password" required></label>'
        . $fields . '<button>' . e($button) . '</button></form></details>';
    $o = flash() . '<p class="back-link"><a href="/settings">← ' . e(t('settings')) . '</a></p><h1>' . e(t('account')) . '</h1><p class="meta">' . e($user['email']) . '</p>'
        . ($error !== '' ? '<p class="error" role="alert">' . e($error) . '</p>' : '')
        . $form('password', '<label>' . e(t('account_new_password')) . '<input type="password" name="new_password" autocomplete="new-password" minlength="12" required>'
            . '<small>' . e(t('setup_password_rule')) . ' ' . e(t('account_signs_out')) . '</small></label>'
            . '<label>' . e(t('password_repeat')) . '<input type="password" name="new_password2" autocomplete="new-password" minlength="12" required></label>', t('save'))
        . $form('authenticator', '<p>' . e(t('account_authenticator_hint')) . '</p>'
            . authenticator_fields($secret !== '' ? $secret : totp_new_secret(), $user['email']), t('save'))
        . $form('recovery', '<p>' . e(t('account_recovery_left', ['n' => $left])) . '</p>', t('account_recovery_new'))
        . '<form method="post" action="/account" class="stack danger">' . csrf_field() . '<input type="hidden" name="action" value="sign_out_others">'
        . '<button class="secondary">' . e(t('account_sign_out_others')) . '</button></form>';
    page(t('account'), $o);
}
