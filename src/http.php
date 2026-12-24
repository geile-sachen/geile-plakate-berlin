<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
//
// HTTP basics: security headers, error pages, escaping.

declare(strict_types=1);

/** Security headers for every app page (ADR-0012). */
function send_security_headers(): void
{
    header("Content-Security-Policy: default-src 'self'; img-src 'self' data: blob:; style-src 'self'; "
        . "script-src 'self'; connect-src 'self'; object-src 'none'; base-uri 'none'; "
        . "form-action 'self'; frame-ancestors 'none'");
    header('X-Content-Type-Options: nosniff');
    header('Referrer-Policy: no-referrer');
    header('X-Frame-Options: DENY');
    header('Permissions-Policy: camera=(), microphone=(), geolocation=()');
    header('Cross-Origin-Opener-Policy: same-origin');
    if (is_https()) {
        header('Strict-Transport-Security: max-age=31536000');
    }
}

function is_https(): bool
{
    return (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
        || (($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https');
}

/**
 * Whether to send the visitor to https. Browsers send Sec-Fetch-Site only over
 * https, so with it the connection is encrypted even if the hosting hides that
 * from PHP; redirecting then would go round in circles.
 */
function needs_https_redirect(array $server): bool
{
    $host = strtolower((string)preg_replace('~:\\d+$~', '', (string)($server['HTTP_HOST'] ?? '')));
    return !is_https() && $host !== '' && !in_array($host, ['localhost', '127.0.0.1', '[::1]'], true)
        && !isset($server['HTTP_SEC_FETCH_SITE']) && in_array($server['REQUEST_METHOD'] ?? 'GET', ['GET', 'HEAD'], true);
}

/** HTML-escape. */
function e(mixed $s): string
{
    return htmlspecialchars((string)$s, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

/** Ends the request with a small plain page. Details go to the log, never to the visitor. */
function error_page(int $status, string $title, string $text = ''): never
{
    http_response_code($status);
    header('Content-Type: text/html; charset=utf-8');
    header('Cache-Control: no-store');
    echo '<!DOCTYPE html><html lang="en"><head><meta charset="utf-8">'
        . '<meta name="viewport" content="width=device-width, initial-scale=1"><meta name="robots" content="noindex">'
        . '<title>' . e($title) . '</title></head><body><h1>' . e($title) . '</h1>'
        . ($text !== '' ? '<p>' . e($text) . '</p>' : '') . '</body></html>';
    exit;
}

/** Turns uncaught errors into a logged 500 page instead of a blank or leaky page. */
function install_error_handlers(): void
{
    ini_set('display_errors', '0');
    set_exception_handler(static function (Throwable $e): void {
        $ref = bin2hex(random_bytes(4));
        app_log("[$ref] " . get_class($e) . ': ' . $e->getMessage() . ' at ' . basename($e->getFile()) . ':' . $e->getLine());
        if (!headers_sent()) {
            error_page(500, 'Something went wrong', "Error reference: $ref");
        }
    });
    register_shutdown_function(static function (): void {
        $err = error_get_last();
        if ($err !== null && in_array($err['type'], [E_ERROR, E_PARSE, E_CORE_ERROR, E_COMPILE_ERROR], true)) {
            app_log('Fatal: ' . $err['message'] . ' at ' . basename($err['file']) . ':' . $err['line']);
        }
    });
}
