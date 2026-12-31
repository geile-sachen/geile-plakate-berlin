<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
//
// Cron job, every 15 minutes. Records each run in var/cron-heartbeat.json
// so that public/check.php can show whether cron works.
// Set up in the hosting control panel to run every 15 minutes.
// Prints nothing on success: cron emails any output, so only errors arrive.

declare(strict_types=1);

// The tests use a folder of their own.
$file = (defined('APP_VAR_DIR') ? APP_VAR_DIR : dirname(__DIR__) . '/var') . '/cron-heartbeat.json';
$data = is_file($file) ? (json_decode((string)file_get_contents($file), true) ?: []) : [];
$data['last'] = time();
$data['count'] = (int)($data['count'] ?? 0) + 1;
$data['php'] = PHP_VERSION;
file_put_contents($file, json_encode($data), LOCK_EX);

// The same cron job asks the AI for suggestions on new posters
// (spec: ai-tag-suggestions), so no second cron job is needed.
require dirname(__DIR__) . '/src/bootstrap.php';
if (db_configured()) {
    update_app(true);
    update_missing_places();
    backup_remind();
    // Before the AI, which may use up the rest of the run (spec: publishing-queue).
    pixelfed_refresh_if_due(new DateTimeImmutable());
    run_queue(new DateTimeImmutable());
    process_channel_posts(new DateTimeImmutable());
    @set_time_limit(170);
    ai_process_queue((float)$_SERVER['REQUEST_TIME_FLOAT']);
}
