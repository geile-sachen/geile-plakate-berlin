<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
//
// Front controller: every request that is not a real file ends up here
// (see public/.htaccess).

declare(strict_types=1);

require dirname(__DIR__) . '/src/bootstrap.php';

install_error_handlers();
send_security_headers();

if (needs_https_redirect($_SERVER) && preg_match('~^[a-z0-9.-]+$~i', $_SERVER['HTTP_HOST'])) {
    header('Location: https://' . $_SERVER['HTTP_HOST'] . $_SERVER['REQUEST_URI'], true, 301);
    exit;
}

// Apply database updates after a deploy (no-op when up to date).
if (db_configured()) {
    try {
        update_app();
    } catch (Throwable $e) {
        app_log('Update failed: ' . $e->getMessage());
        error_page(503, 'Maintenance', 'The app is being updated. Please try again in a minute.');
    }
}

// Visitors' pages first: they must not need a session or the language cookie.
if (in_array($method = $_SERVER['REQUEST_METHOD'] ?? 'GET', ['GET', 'HEAD'], true)
    && public_route((string)parse_url((string)($_SERVER['REQUEST_URI'] ?? '/'), PHP_URL_PATH))) {
    exit;
}

$path = '/' . trim((string)parse_url((string)($_SERVER['REQUEST_URI'] ?? '/'), PHP_URL_PATH), '/');
$method = $_SERVER['REQUEST_METHOD'] ?? 'GET';

/** @var array<string, callable> exact path => handler */
$routes = [
    '/login' => 'page_login',
    '/logout' => 'page_logout',
    '/setup' => 'page_setup',
    '/lang' => 'page_lang',
    '/inbox' => 'page_inbox',
    '/collection' => 'page_collection',
    '/planned' => 'page_planned',
    '/planned/move' => static fn() => page_planned_change('move'),
    '/planned/out' => static fn() => page_planned_change('out'),
    '/planned/back' => static fn() => page_planned_change('back'),
    '/tagged' => 'page_old_tagged',
    '/upload' => static fn() => page_upload(),
    '/upload/known' => 'page_upload_known',
    '/shortcut' => 'page_shortcut',
    '/shortcut/upload' => 'page_shortcut_upload',
    '/vocabulary' => 'page_vocabulary',
    '/vocabulary/visible' => 'page_visible_families',
    '/vocabulary/cleanup' => 'page_tag_cleanup',
    '/vocabulary/proposals' => 'page_proposals',
    '/settings' => 'page_settings',
    '/settings/ai' => 'page_ai_settings',
    '/settings/site' => 'page_site_settings',
    '/settings/log' => 'page_error_log',
    '/settings/channels' => 'page_channel_settings',
    '/settings/channels/pixelfed' => 'page_pixelfed_callback',
    '/settings/channels/pixelfed/start' => 'page_pixelfed_start',
    '/settings/channels/pixelfed/disconnect' => 'page_pixelfed_disconnect',
    '/designers' => 'page_designers',
    '/clients' => 'page_clients',
    '/series' => 'page_series_define',
    '/account' => 'page_account',
    '/design' => 'page_design',
    '/backup' => 'page_backup',
    '/backup/database' => 'page_backup_database',
];

if (!in_array($method, ['GET', 'HEAD', 'POST'], true)) {
    error_page(405, 'Method not allowed');
}
// Every page except the placeholder needs the database.
if ($path !== '/' && !db_configured()) {
    error_page(503, 'Not set up yet', 'The database is not configured (see docs/setup.md).');
}
if (isset($routes[$path])) {
    $routes[$path]();
    exit;
}

/** @var array<string, callable> regex => handler(matches) */
$patterns = [
    '~^/poster/(\d+)$~' => static fn($m) => page_poster((int)$m[1]),
    '~^/poster/(\d+)/edit$~' => static fn($m) => page_poster((int)$m[1], true),
    '~^/poster/(\d+)/replace$~' => static fn($m) => page_upload((int)$m[1]),
    '~^/poster/(\d+)/delete$~' => static fn($m) => page_poster_delete((int)$m[1]),
    '~^/poster/(\d+)/original$~' => static fn($m) => page_original((int)$m[1]),
    '~^/poster/(\d+)/suggest$~' => static fn($m) => page_poster_suggest((int)$m[1]),
    '~^/poster/(\d+)/confirm$~' => static fn($m) => page_poster_confirm((int)$m[1]),
    '~^/poster/(\d+)/publish$~' => static fn($m) => page_poster_publish((int)$m[1]),
    '~^/poster/(\d+)/take-down$~' => static fn($m) => page_poster_take_down((int)$m[1]),
    '~^/poster/(\d+)/series$~' => static fn($m) => page_poster_series((int)$m[1]),
    '~^/designers/(\d+)$~' => static fn($m) => page_designer((int)$m[1]),
    '~^/clients/(\d+)$~' => static fn($m) => page_client((int)$m[1]),
    '~^/designers/(\d+)/merge$~' => static fn($m) => page_designer_merge((int)$m[1]),
    '~^/clients/(\d+)/merge$~' => static fn($m) => page_client_merge((int)$m[1]),
    '~^/vocabulary/tag/(\d+)$~' => static fn($m) => page_vocabulary_tag((int)$m[1]),
    '~^/backup/photos/(\d{4}-\d{2}(?:-\d+)?)$~' => static fn($m) => page_backup_photos($m[1]),
    '~^/file/([a-f0-9]{2}/[a-f0-9]{32}\.jpg)$~' => static fn($m) => page_file($m[1]),
];
foreach ($patterns as $re => $handler) {
    if (preg_match($re, $path, $m)) {
        $handler($m);
        exit;
    }
}
error_page(404, 'Not found');
