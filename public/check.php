<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
//
// Hosting check (phase 0). Shows whether the hosting can run the app:
// PHP version and extensions, limits, writable storage, ImageMagick,
// outbound HTTPS, database access and the cron heartbeat.
//
// Protected by a token from config/config.php (outside the web folder).
// Open it as: https://<host>/check.php?token=<CHECK_TOKEN>
// Temporary: remove once the real app has its own admin status page.

declare(strict_types=1);

header('Content-Type: text/html; charset=utf-8');
header('X-Robots-Tag: noindex');
header('Cache-Control: no-store');

$root = dirname(__DIR__);
$configFile = $root . '/config/config.php';
$config = is_file($configFile) ? require $configFile : [];

$expected = (string)($config['check_token'] ?? '');
$given = (string)($_GET['token'] ?? '');
if ($expected === '' || strlen($expected) < 24 || !hash_equals($expected, $given)) {
    http_response_code(404);
    exit('Not found');
}

// Shared hosting may disable functions or hit limits; show the reason
// instead of a blank page (only after the token check, so only to us).
ini_set('display_errors', '0');
register_shutdown_function(static function (): void {
    $e = error_get_last();
    if ($e !== null && in_array($e['type'], [E_ERROR, E_PARSE, E_CORE_ERROR, E_COMPILE_ERROR], true)) {
        echo '<pre style="color:#b00">Fatal error: ' . htmlspecialchars($e['message']) . "\n"
            . htmlspecialchars(basename($e['file'])) . ':' . (int)$e['line'] . '</pre>';
    }
});
set_exception_handler(static function (Throwable $e): void {
    echo '<pre style="color:#b00">' . htmlspecialchars(get_class($e) . ': ' . $e->getMessage()) . "\n"
        . htmlspecialchars(basename($e->getFile())) . ':' . $e->getLine() . '</pre>';
});
$disabled = array_filter(array_map('trim', explode(',', (string)ini_get('disable_functions'))));

/** @var list<array{0:string,1:string,2:string,3:string}> $rows group, check, result, status */
$rows = [];
function row(string $group, string $check, string $result, string $status): void
{
    global $rows;
    $rows[] = [$group, $check, $result, $status];
}

function bytes(string $v): int
{
    $v = trim($v);
    if ($v === '' || $v === '-1') {
        return -1;
    }
    $n = (int)$v;
    return match (strtolower(substr($v, -1))) {
        'g' => $n * 1024 ** 3,
        'm' => $n * 1024 ** 2,
        'k' => $n * 1024,
        default => $n,
    };
}

// PHP
row('PHP', 'Version', PHP_VERSION, version_compare(PHP_VERSION, '8.3.0', '>=') ? 'ok' : 'fail');
row('PHP', 'Server API', PHP_SAPI, 'info');
foreach (['pdo_mysql', 'curl', 'openssl', 'mbstring', 'intl', 'exif', 'fileinfo', 'json', 'sodium'] as $ext) {
    row('PHP', "Extension $ext", extension_loaded($ext) ? 'loaded' : 'missing', extension_loaded($ext) ? 'ok' : 'fail');
}

// Images
$imagick = extension_loaded('imagick');
row('Images', 'Imagick extension', $imagick ? 'loaded' : 'missing', $imagick ? 'ok' : 'warn');
if ($imagick) {
    $formats = \Imagick::queryFormats();
    foreach (['JPEG', 'PNG', 'WEBP', 'AVIF', 'HEIC'] as $f) {
        $has = in_array($f, $formats, true);
        row('Images', "Imagick format $f", $has ? 'yes' : 'no', $has ? 'ok' : ($f === 'JPEG' || $f === 'WEBP' ? 'fail' : 'info'));
    }
}
$gd = extension_loaded('gd');
row('Images', 'GD extension (fallback)', $gd ? 'loaded' : 'missing', $gd ? 'ok' : 'info');

// Limits
$limits = [
    ['upload_max_filesize', 32 * 1024 ** 2],
    ['post_max_size', 64 * 1024 ** 2],
    ['memory_limit', 256 * 1024 ** 2],
];
foreach ($limits as [$key, $want]) {
    $v = (string)ini_get($key);
    $b = bytes($v);
    row('Limits', $key, $v, ($b === -1 || $b >= $want) ? 'ok' : 'warn');
}
$met = (int)ini_get('max_execution_time');
row('Limits', 'max_execution_time', $met . ' s', ($met === 0 || $met >= 60) ? 'ok' : 'warn');
row('Limits', 'max_file_uploads', (string)ini_get('max_file_uploads'), (int)ini_get('max_file_uploads') >= 20 ? 'ok' : 'warn');

// Storage
$var = $root . '/var';
$probe = $var . '/write-test-' . bin2hex(random_bytes(4));
$writable = @file_put_contents($probe, 'x') === 1;
if ($writable) {
    @unlink($probe);
}
row('Storage', 'var/ writable', $writable ? 'yes' : 'no', $writable ? 'ok' : 'fail');

// Private storage for originals (design: Private storage). Preferred outside
// the web folders, e.g. in the hosting home folder; else var/storage (locked).
$storageDir = rtrim((string)($config['storage_dir'] ?? ''), '/');
$inside = $storageDir === '' || str_starts_with($storageDir . '/', $root . '/');
row('Storage', 'Private storage folder', $storageDir === '' ? 'var/storage (fallback, locked by .htaccess)' : $storageDir, $inside ? 'warn' : 'ok');
$sd = $storageDir === '' ? $var . '/storage' : $storageDir;
if (!is_dir($sd)) {
    @mkdir($sd, 0750, true);
}
$probe = $sd . '/write-test-' . bin2hex(random_bytes(4));
$sw = @file_put_contents($probe, 'x') === 1;
if ($sw) {
    @unlink($probe);
}
row('Storage', 'Private storage writable', $sw ? 'yes' : 'no', $sw ? 'ok' : 'fail');
$home = (string)(getenv('HOME') ?: '');
if ($home === '' && function_exists('posix_getpwuid') && function_exists('posix_geteuid')) {
    $home = (string)(posix_getpwuid(posix_geteuid())['dir'] ?? '');
}
if ($home !== '' && $storageDir === '') {
    $try = rtrim($home, '/') . '/geileplakate-storage';
    $made = is_dir($try) || @mkdir($try, 0750);
    $ok = $made && @file_put_contents($try . '/.probe', 'x') === 1;
    if ($ok) {
        @unlink($try . '/.probe');
    }
    row('Storage', 'Home folder usable for STORAGE_DIR', $ok ? "yes: set STORAGE_DIR to $try" : "no ($try)", $ok ? 'info' : 'warn');
}
$obd = (string)ini_get('open_basedir');
row('Storage', 'open_basedir', $obd === '' ? 'not set' : $obd, 'info');
$free = function_exists('disk_free_space') ? @disk_free_space($root) : false;
row('Storage', 'Free space reported', $free === false ? 'unknown' : round($free / 1024 ** 3, 1) . ' GB', 'info');

// Outbound HTTPS
function probe(string $url): array
{
    if (!function_exists('curl_init') || !function_exists('curl_exec')) {
        return ['curl not available', 'fail'];
    }
    $ch = curl_init($url);
    curl_setopt_array($ch, [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_TIMEOUT => 10,
        CURLOPT_CONNECTTIMEOUT => 5,
        CURLOPT_USERAGENT => 'geileplakate-hosting-check',
        CURLOPT_PROTOCOLS => CURLPROTO_HTTPS,
    ]);
    $t = microtime(true);
    $body = curl_exec($ch);
    $code = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
    $err = curl_error($ch);
    $ms = (int)round((microtime(true) - $t) * 1000);
    if ($body === false) {
        return ["error: $err", 'fail'];
    }
    return ["HTTP $code in {$ms} ms", $code >= 200 && $code < 400 ? 'ok' : 'fail'];
}
foreach ([
    'OpenRouter API' => 'https://openrouter.ai/api/v1/models',
    'pixelfed.social API' => 'https://pixelfed.social/api/v1/instance',
] as $name => $url) {
    [$res, $st] = probe($url);
    row('Outbound HTTPS', $name, $res, $st);
}

// OpenRouter key (only if configured; checks the key, spends nothing)
$orKey = (string)($config['openrouter_key'] ?? '');
if ($orKey !== '' && function_exists('curl_init') && function_exists('curl_exec')) {
    $ch = curl_init('https://openrouter.ai/api/v1/key');
    curl_setopt_array($ch, [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_TIMEOUT => 10,
        CURLOPT_HTTPHEADER => ['Authorization: Bearer ' . $orKey],
    ]);
    $body = curl_exec($ch);
    $code = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
    $data = is_string($body) ? json_decode($body, true) : null;
    $limit = $data['data']['limit'] ?? null;
    row('OpenRouter', 'API key', $code === 200 ? 'valid' : "HTTP $code", $code === 200 ? 'ok' : 'fail');
    if ($code === 200) {
        row('OpenRouter', 'Spending limit on key', $limit === null ? 'none set' : (string)$limit, $limit === null ? 'warn' : 'ok');
    }
} else {
    row('OpenRouter', 'API key', 'not configured', 'info');
}

// Database (only if configured)
$db = $config['db'] ?? null;
if (is_array($db) && ($db['name'] ?? '') !== '') {
    try {
        $pdo = new PDO(
            sprintf('mysql:host=%s;dbname=%s;charset=utf8mb4', $db['host'] ?? 'localhost', $db['name']),
            (string)($db['user'] ?? ''),
            (string)($db['pass'] ?? ''),
            [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_TIMEOUT => 5],
        );
        $ver = (string)$pdo->query('SELECT VERSION()')->fetchColumn();
        row('Database', 'Connection', 'ok', 'ok');
        row('Database', 'Server version', $ver, 'info');
        try {
            $mig = $pdo->query('SELECT version FROM migrations ORDER BY version')->fetchAll(PDO::FETCH_COLUMN);
            row('Database', 'Schema migrations applied', $mig ? implode(', ', $mig) : 'none', $mig ? 'ok' : 'warn');
        } catch (Throwable $e) {
            row('Database', 'Schema migrations applied', 'none yet (open the start page once)', 'warn');
        }
    } catch (Throwable $e) {
        // Show the database's own reason (e.g. access denied, unknown host); never the password.
        $msg = str_replace((string)($db['pass'] ?? '') !== '' ? (string)$db['pass'] : "\0", '***', $e->getMessage());
        row('Database', 'Connection', 'failed: ' . mb_substr($msg, 0, 200), 'fail');
        row('Database', 'Settings used', 'host ' . ($db['host'] ?? '') . ', database ' . ($db['name'] ?? '') . ', user '
            . ($db['user'] ?? '') . ', password ' . ((string)($db['pass'] ?? '') === '' ? 'EMPTY' : 'set'), 'info');
    }
} else {
    row('Database', 'Connection', 'not configured', 'info');
}

// Cron heartbeat (written by cron/heartbeat.php)
$hb = $var . '/cron-heartbeat.json';
if (is_file($hb)) {
    $d = json_decode((string)file_get_contents($hb), true) ?: [];
    $age = time() - (int)($d['last'] ?? 0);
    row('Cron', 'Last run', date('Y-m-d H:i:s', (int)($d['last'] ?? 0)) . " ($age s ago)", $age <= 20 * 60 ? 'ok' : 'warn');
    row('Cron', 'Runs recorded', (string)($d['count'] ?? 0), 'info');
    row('Cron', 'PHP version in cron', (string)($d['php'] ?? '?'), 'info');
} else {
    row('Cron', 'Last run', 'never (cron job not set up yet?)', 'warn');
}

$hbPath = realpath($root . '/cron/heartbeat.php');
row('Cron', 'Script path for the cron job', $hbPath === false ? 'cron/heartbeat.php not found' : $hbPath, $hbPath === false ? 'fail' : 'info');
row('PHP', 'Disabled functions', $disabled ? implode(', ', $disabled) : 'none', 'info');
row('Server', 'Time zone (PHP)', date_default_timezone_get(), 'info');
row('Server', 'Server time', date('c'), 'info');
row('Deploy', 'Deployed revision', is_file($root . '/REVISION') ? trim((string)file_get_contents($root . '/REVISION')) : 'unknown', 'info');

$colors = ['ok' => '#d8f5d0', 'warn' => '#fff1c2', 'fail' => '#ffd6d6', 'info' => '#eeeeee'];
$counts = array_count_values(array_column($rows, 3));
?>
<!DOCTYPE html>
<html lang="en">
<head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1"><meta name="robots" content="noindex"><title>Hosting check</title>
<style>body{font:15px/1.4 system-ui,sans-serif;margin:1.5rem;max-width:60rem}table{border-collapse:collapse;width:100%}td,th{padding:.35rem .6rem;border-bottom:1px solid #ccc;text-align:left;vertical-align:top}</style></head>
<body>
<h1>Hosting check</h1>
<p><?= (int)($counts['ok'] ?? 0) ?> ok · <?= (int)($counts['warn'] ?? 0) ?> warnings · <?= (int)($counts['fail'] ?? 0) ?> failures</p>
<table>
<tr><th>Group</th><th>Check</th><th>Result</th><th>Status</th></tr>
<?php foreach ($rows as [$g, $c, $r, $s]): ?>
<tr style="background:<?= $colors[$s] ?>"><td><?= htmlspecialchars($g) ?></td><td><?= htmlspecialchars($c) ?></td><td><?= htmlspecialchars($r) ?></td><td><?= htmlspecialchars($s) ?></td></tr>
<?php endforeach; ?>
</table>
</body>
</html>
