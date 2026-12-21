<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
//
// Owner access (spec: owner-access): sessions, CSRF protection, sign-in with
// password and second factor, lockout, first-time setup.

declare(strict_types=1);

const SESSION_DAYS = 30;
const LOCKOUT_FAILURES = 5;
const LOCKOUT_MINUTES = 15;

function session_cookie_name(): string
{
    // The __Host- prefix makes browsers refuse the cookie unless it is Secure,
    // host-only and for the whole site.
    return is_https() ? '__Host-gp_session' : 'gp_session';
}

function set_cookie(string $name, string $value, int $expires): void
{
    setcookie($name, $value, [
        'expires' => $expires,
        'path' => '/',
        'secure' => is_https(),
        'httponly' => true,
        'samesite' => 'Lax',
    ]);
}

/** The signed-in user with session data, or null. */
function current_user(): ?array
{
    static $cache = false;
    if ($cache !== false) {
        return $cache;
    }
    $cache = null;
    $token = (string)($_COOKIE[session_cookie_name()] ?? '');
    if (strlen($token) !== 64 || !db_configured()) {
        return null;
    }
    $st = db()->prepare('SELECT s.token_hash, s.csrf_token, s.last_seen_at, u.id, u.email
        FROM sessions s JOIN users u ON u.id = s.user_id WHERE s.token_hash = ?');
    $st->execute([hash('sha256', $token)]);
    $row = $st->fetch();
    if (!$row) {
        return null;
    }
    $lastSeen = strtotime($row['last_seen_at'] . ' UTC');
    if ($lastSeen < time() - SESSION_DAYS * 86400) {
        db()->prepare('DELETE FROM sessions WHERE token_hash = ?')->execute([$row['token_hash']]);
        return null;
    }
    if ($lastSeen < time() - 300) {
        db()->prepare('UPDATE sessions SET last_seen_at = UTC_TIMESTAMP() WHERE token_hash = ?')->execute([$row['token_hash']]);
        set_cookie(session_cookie_name(), $token, time() + SESSION_DAYS * 86400);
    }
    return $cache = $row;
}

/** Ends the request unless the owner is signed in. */
function require_login(): array
{
    $user = current_user();
    if ($user === null) {
        if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'GET') {
            error_page(403, 'Forbidden');
        }
        header('Location: /login');
        exit;
    }
    return $user;
}

function start_session(int $userId): void
{
    $token = bin2hex(random_bytes(32));
    db()->prepare('INSERT INTO sessions (token_hash, user_id, csrf_token, created_at, last_seen_at)
        VALUES (?, ?, ?, UTC_TIMESTAMP(), UTC_TIMESTAMP())')
        ->execute([hash('sha256', $token), $userId, bin2hex(random_bytes(32))]);
    set_cookie(session_cookie_name(), $token, time() + SESSION_DAYS * 86400);
}

function end_session(): void
{
    $token = (string)($_COOKIE[session_cookie_name()] ?? '');
    if ($token !== '') {
        db()->prepare('DELETE FROM sessions WHERE token_hash = ?')->execute([hash('sha256', $token)]);
    }
    set_cookie(session_cookie_name(), '', time() - 3600);
}

/**
 * CSRF token for forms. Signed-in: stored with the session. Signed-out forms
 * (sign-in, setup): a separate cookie compared with the form field.
 */
function csrf_token(): string
{
    $user = current_user();
    if ($user !== null) {
        return $user['csrf_token'];
    }
    $t = (string)($_COOKIE['gp_csrf'] ?? '');
    if (strlen($t) !== 64) {
        $t = bin2hex(random_bytes(32));
        set_cookie('gp_csrf', $t, 0);
        $_COOKIE['gp_csrf'] = $t;
    }
    return $t;
}

function csrf_field(): string
{
    return '<input type="hidden" name="csrf" value="' . e(csrf_token()) . '">';
}

function csrf_valid(): bool
{
    $given = (string)($_POST['csrf'] ?? '');
    $user = current_user();
    $expected = $user !== null ? $user['csrf_token'] : (string)($_COOKIE['gp_csrf'] ?? '');
    return strlen($expected) === 64 && hash_equals($expected, $given);
}

/** Ends POST requests that lack a valid CSRF token. */
function require_csrf(): void
{
    if (!csrf_valid()) {
        error_page(400, t('form_expired'));
    }
}

function owner_exists(): bool
{
    return (int)db()->query('SELECT COUNT(*) FROM users')->fetchColumn() > 0;
}

function ip_hash(): string
{
    return hash('sha256', (string)($_SERVER['REMOTE_ADDR'] ?? '') . '|' . (string)config('check_token', ''));
}

function recent_failures(): int
{
    $st = db()->prepare('SELECT COUNT(*) FROM login_attempts
        WHERE success = 0 AND attempted_at > UTC_TIMESTAMP() - INTERVAL ? MINUTE');
    $st->execute([LOCKOUT_MINUTES]);
    return (int)$st->fetchColumn();
}

function record_attempt(bool $success): void
{
    db()->prepare('INSERT INTO login_attempts (attempted_at, success, ip_hash) VALUES (UTC_TIMESTAMP(), ?, ?)')
        ->execute([$success ? 1 : 0, ip_hash()]);
    // Keep the table small.
    db()->exec('DELETE FROM login_attempts WHERE attempted_at < UTC_TIMESTAMP() - INTERVAL 30 DAY');
}

/** Sends the owner one email per lockout period. */
function notify_lockout(): void
{
    $st = db()->prepare("SELECT value FROM settings WHERE name = 'lockout_mailed_at'");
    $st->execute();
    $last = (int)$st->fetchColumn();
    if ($last > time() - LOCKOUT_MINUTES * 60) {
        return;
    }
    db()->prepare("REPLACE INTO settings (name, value, updated_at) VALUES ('lockout_mailed_at', ?, UTC_TIMESTAMP())")
        ->execute([(string)time()]);
    $email = (string)db()->query('SELECT email FROM users ORDER BY id LIMIT 1')->fetchColumn();
    if ($email !== '') {
        send_mail($email, t('lockout_mail_subject'), t('lockout_mail_body'));
    }
}

function send_mail(string $to, string $subject, string $body): bool
{
    $ok = @mail($to, '=?UTF-8?B?' . base64_encode($subject) . '?=', $body, [
        'Content-Type' => 'text/plain; charset=UTF-8',
        'X-Mailer' => 'geileplakate',
    ]);
    if (!$ok) {
        app_log('Mail could not be sent: ' . $subject);
    }
    return $ok;
}

/**
 * Checks password and second factor. Returns 'ok', 'failed' or 'locked'.
 * The same message is shown for every kind of failure.
 */
function attempt_login(string $email, string $password, string $code): string
{
    if (recent_failures() >= LOCKOUT_FAILURES) {
        notify_lockout();
        return 'locked';
    }
    $st = db()->prepare('SELECT * FROM users WHERE email = ? LIMIT 1');
    $st->execute([mb_strtolower(trim($email))]);
    $user = $st->fetch();
    // Verify a dummy hash when the email is unknown, so timing reveals nothing.
    $hash = $user['password_hash'] ?? '$argon2id$v=19$m=65536,t=4,p=1$Qng3MVFDY1Mya2o2anlKcQ$4/jUym2tpQa8oHIWpsxtASuyqBAHb5mhWH9H/vrczwQ';
    $passwordOk = password_verify($password, $hash) && $user !== false;
    $factorOk = false;
    if ($passwordOk) {
        $step = totp_verify($user['totp_secret'], $code, (int)$user['totp_last_step']);
        if ($step !== null) {
            db()->prepare('UPDATE users SET totp_last_step = ? WHERE id = ?')->execute([$step, $user['id']]);
            $factorOk = true;
        } else {
            $factorOk = use_recovery_code((int)$user['id'], $code);
        }
    }
    if (!$passwordOk || !$factorOk) {
        record_attempt(false);
        if (recent_failures() >= LOCKOUT_FAILURES) {
            notify_lockout();
        }
        return 'failed';
    }
    record_attempt(true);
    if (password_needs_rehash($user['password_hash'], password_algo())) {
        db()->prepare('UPDATE users SET password_hash = ? WHERE id = ?')
            ->execute([password_hash($password, password_algo()), $user['id']]);
    }
    start_session((int)$user['id']);
    return 'ok';
}

function password_algo(): string|int
{
    return defined('PASSWORD_ARGON2ID') ? PASSWORD_ARGON2ID : PASSWORD_DEFAULT;
}

function normalise_recovery_code(string $code): string
{
    return strtolower((string)preg_replace('~[^a-z0-9]~i', '', $code));
}

function use_recovery_code(int $userId, string $code): bool
{
    $code = normalise_recovery_code($code);
    if (strlen($code) !== 10) {
        return false;
    }
    $st = db()->prepare('SELECT id, code_hash FROM recovery_codes WHERE user_id = ? AND used_at IS NULL');
    $st->execute([$userId]);
    foreach ($st->fetchAll() as $row) {
        if (password_verify($code, $row['code_hash'])) {
            db()->prepare('UPDATE recovery_codes SET used_at = UTC_TIMESTAMP() WHERE id = ?')->execute([$row['id']]);
            return true;
        }
    }
    return false;
}

/** Creates the owner account with ten recovery codes; returns the codes to show once. */
function create_owner(string $email, string $password, string $totpSecret, int $step): array
{
    $pdo = db();
    $pdo->beginTransaction();
    $pdo->prepare('INSERT INTO users (email, password_hash, totp_secret, totp_last_step, created_at)
        VALUES (?, ?, ?, ?, UTC_TIMESTAMP())')
        ->execute([mb_strtolower(trim($email)), password_hash($password, password_algo()), $totpSecret, $step]);
    $userId = (int)$pdo->lastInsertId();
    $codes = [];
    $ins = $pdo->prepare('INSERT INTO recovery_codes (user_id, code_hash) VALUES (?, ?)');
    for ($i = 0; $i < 10; $i++) {
        $alphabet = 'abcdefghjkmnpqrstuvwxyz23456789';
        $raw = '';
        for ($j = 0; $j < 10; $j++) {
            $raw .= $alphabet[random_int(0, strlen($alphabet) - 1)];
        }
        $ins->execute([$userId, password_hash($raw, password_algo())]);
        $codes[] = substr($raw, 0, 5) . '-' . substr($raw, 5);
    }
    $pdo->commit();
    return $codes;
}
