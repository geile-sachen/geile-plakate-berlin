<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
//
// Loads configuration and the app's code. Included by public/index.php and
// by cron jobs. Everything in src/ is locked against direct web access.

declare(strict_types=1);

const APP_ROOT = __DIR__ . '/..';

require __DIR__ . '/config.php';
require __DIR__ . '/http.php';
require __DIR__ . '/db.php';
require __DIR__ . '/storage.php';

date_default_timezone_set('Europe/Berlin');
