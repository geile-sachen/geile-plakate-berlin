<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
//
// Example configuration. The real config/config.php is generated during
// deployment from GitHub Actions secrets and is never committed.

return [
    // Long random string that protects public/check.php.
    'check_token' => '',
    // OpenRouter API key (optional for the hosting check).
    'openrouter_key' => '',
    // Database (optional for the hosting check).
    'db' => ['host' => 'localhost', 'name' => '', 'user' => '', 'pass' => ''],
];
