<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
//
// Example configuration. The real config/config.php is generated during
// deployment from GitHub Actions secrets and is never committed.

return [
    // Long random string that protects the status page (public/check.php).
    'check_token' => '',
    // Long random string that protects the first-time setup page.
    'setup_token' => '',
    // Private folder for original photos, outside the web folders. Empty = var/storage.
    'storage_dir' => '',
    // OpenRouter API key. Without it the app works, but gives no AI suggestions.
    'openrouter_key' => '',
    // Database.
    'db' => ['host' => 'localhost', 'name' => '', 'user' => '', 'pass' => ''],
];
