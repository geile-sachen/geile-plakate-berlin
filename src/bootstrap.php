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
require __DIR__ . '/i18n.php';
require __DIR__ . '/totp.php';
require __DIR__ . '/auth.php';
require __DIR__ . '/views.php';
require __DIR__ . '/images.php';
require __DIR__ . '/posters.php';
require __DIR__ . '/shortcut.php';
require __DIR__ . '/vocabulary.php';
require __DIR__ . '/ai.php';
require __DIR__ . '/tagging.php';
require __DIR__ . '/location.php';
require __DIR__ . '/designers.php';
require __DIR__ . '/entries.php';
require __DIR__ . '/publishing.php';
require __DIR__ . '/series.php';
require __DIR__ . '/queue.php';
require __DIR__ . '/captions.php';
require __DIR__ . '/channels.php';
require __DIR__ . '/public.php';
require __DIR__ . '/backup.php';
require __DIR__ . '/pages/auth_pages.php';
require __DIR__ . '/pages/poster_pages.php';
require __DIR__ . '/pages/shortcut_pages.php';
require __DIR__ . '/pages/tagging_pages.php';
require __DIR__ . '/pages/collection_pages.php';
require __DIR__ . '/pages/site_pages.php';
require __DIR__ . '/pages/public_texts.php';
require __DIR__ . '/pages/draft_pages.php';
require __DIR__ . '/pages/settings_pages.php';
require __DIR__ . '/pages/designer_pages.php';
require __DIR__ . '/pages/publishing_pages.php';
require __DIR__ . '/pages/series_pages.php';
require __DIR__ . '/pages/queue_pages.php';
require __DIR__ . '/pages/backup_pages.php';
require __DIR__ . '/pages/design_pages.php';
require __DIR__ . '/pages/public_pages.php';

date_default_timezone_set('Europe/Berlin');
