<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
//
// Backup downloads (spec: backup-export).

declare(strict_types=1);

function page_backup(): void
{
    require_login();
    $last = (int)setting('backup_downloaded_at');
    $o = '<p class="back-link"><a href="/settings">← ' . e(t('settings')) . '</a></p><h1>' . e(t('backup')) . '</h1><p>' . e(t('backup_intro')) . '</p>'
        . '<p class="hint">' . e(t('backup_private')) . '</p>'
        . '<p><a class="button" href="/backup/database">' . e(t('backup_database')) . '</a></p>'
        . '<p class="meta">' . e($last > 0 ? t('backup_last', ['date' => date('d.m.Y', $last)]) : t('backup_never')) . '</p>'
        . '<h2>' . e(t('backup_photos')) . '</h2>';
    $parts = array_reverse(backup_photo_parts());
    if (!class_exists(ZipArchive::class)) {
        $o .= '<p class="hint">' . e(t('backup_no_zip')) . '</p>';
    } elseif ($parts) {
        $o .= '<p>' . e(t('backup_photos_hint')) . '</p><ul>';
        foreach ($parts as $name => $part) {
            $o .= '<li><a href="/backup/photos/' . e($name) . '">' . e($name) . '</a> <span class="meta">'
                . e(number_format(max(0.1, $part['bytes'] / 1048576), 1, lang() === 'de' ? ',' : '.', '')) . ' MB</span></li>';
        }
        $o .= '</ul>';
    }
    page(t('backup'), $o);
}

function page_backup_database(): void
{
    require_login();
    @set_time_limit(170);
    backup_headers('application/gzip', 'geileplakate-' . gmdate('Y-m-d') . '.sql.gz');
    $gzip = deflate_init(ZLIB_ENCODING_GZIP);
    backup_database(static function (string $sql) use ($gzip): void {
        echo deflate_add($gzip, $sql, ZLIB_NO_FLUSH);
    });
    echo deflate_add($gzip, '', ZLIB_FINISH);
    flush();
    if (!connection_aborted()) {
        save_setting('backup_downloaded_at', (string)time());
    }
}

function page_backup_photos(string $name): void
{
    require_login();
    $part = backup_photo_parts()[$name] ?? null;
    if ($part === null || !class_exists(ZipArchive::class)) {
        error_page(404, 'Not found');
    }
    @set_time_limit(170);
    $file = backup_zip($part['files']);
    $handle = fopen($file, 'rb');
    $size = (int)filesize($file);
    unlink($file); // the open handle keeps the content until it is sent
    backup_headers('application/zip', "geileplakate-$name.zip");
    header('Content-Length: ' . $size);
    fpassthru($handle);
}

function backup_headers(string $type, string $name): void
{
    while (ob_get_level() > 0) {
        ob_end_clean();
    }
    header('Content-Type: ' . $type);
    header('Content-Disposition: attachment; filename="' . $name . '"');
    header('Cache-Control: no-store');
}
