<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
//
// A stand-in for pixelfed.social's Mastodon-compatible API, run by PHP's
// built-in web server in the tests. Every request is written to requests.json
// in the test folder; the file mode.txt there makes it answer "down" (503).

declare(strict_types=1);

$dir = (string)getenv('GEILEPLAKATE_TEST_DIR');
$log = $dir . '/pixelfed-requests.json';
$requests = is_file($log) ? json_decode((string)file_get_contents($log), true) : [];
$path = (string)parse_url((string)$_SERVER['REQUEST_URI'], PHP_URL_PATH);
$requests[] = ['method' => $_SERVER['REQUEST_METHOD'], 'path' => $path, 'post' => $_POST,
    'files' => array_map(static fn($f) => ['size' => $f['size']], $_FILES),
    'auth' => $_SERVER['HTTP_AUTHORIZATION'] ?? '', 'idempotency' => $_SERVER['HTTP_IDEMPOTENCY_KEY'] ?? ''];
file_put_contents($log, json_encode($requests));

header('Content-Type: application/json');
if (trim((string)@file_get_contents($dir . '/pixelfed-mode.txt')) === 'down') {
    http_response_code(503);
    echo '{"error":"down"}';
    return;
}
if ($path === '/api/v1/apps' && $_SERVER['REQUEST_METHOD'] === 'POST') {
    echo json_encode(['client_id' => 'client-1', 'client_secret' => 'secret-1']);
} elseif ($path === '/oauth/token' && $_SERVER['REQUEST_METHOD'] === 'POST') {
    $n = count(array_filter($requests, static fn($r) => $r['path'] === '/oauth/token'));
    echo json_encode(['access_token' => "token-$n", 'refresh_token' => "refresh-$n", 'expires_in' => 365 * 86400]);
} elseif ($path === '/api/v1/accounts/verify_credentials') {
    echo json_encode(['username' => 'geileplakate']);
} elseif ($path === '/api/v2/media' && $_SERVER['REQUEST_METHOD'] === 'POST') {
    echo json_encode(['id' => 'm' . count($requests)]);
} elseif ($path === '/api/v1/statuses' && $_SERVER['REQUEST_METHOD'] === 'POST') {
    $id = 's' . substr(md5($_SERVER['HTTP_IDEMPOTENCY_KEY'] ?? ''), 0, 8);
    echo json_encode(['id' => $id, 'url' => 'https://pixelfed.example/p/geileplakate/' . $id, 'visibility' => 'public']);
} elseif (preg_match('~^/api/v1/statuses/(\w+)$~', $path) && $_SERVER['REQUEST_METHOD'] === 'DELETE') {
    echo '{}';
} else {
    http_response_code(404);
    echo '{"error":"Record not found"}';
}
