<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
//
// Cron heartbeat (phase 0). Records each run in var/cron-heartbeat.json
// so that public/check.php can show whether cron works.
// Set up in the hosting control panel to run every 15 minutes.
// Prints nothing on success: cron emails any output, so only errors arrive.

declare(strict_types=1);

$file = dirname(__DIR__) . '/var/cron-heartbeat.json';
$data = is_file($file) ? (json_decode((string)file_get_contents($file), true) ?: []) : [];
$data['last'] = time();
$data['count'] = (int)($data['count'] ?? 0) + 1;
$data['php'] = PHP_VERSION;
file_put_contents($file, json_encode($data), LOCK_EX);
