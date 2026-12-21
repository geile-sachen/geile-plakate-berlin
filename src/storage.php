<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
//
// Private file storage for originals and cleaned copies (design: Private storage).
// Preferred: a folder outside the web folder, set as storage_dir in config
// (from the STORAGE_DIR secret). Fallback: var/storage, locked by .htaccess.

declare(strict_types=1);

function storage_dir(): string
{
    $configured = rtrim((string)config('storage_dir', ''), '/');
    $dir = $configured !== '' ? $configured : APP_ROOT . '/var/storage';
    if (!is_dir($dir)) {
        @mkdir($dir, 0750, true);
    }
    return $dir;
}

/** True when the configured folder is used, false for the locked fallback. */
function storage_is_outside_app(): bool
{
    return (string)config('storage_dir', '') !== '';
}

/** Absolute path for a storage key like "ab/abcdef….jpg"; rejects anything else. */
function storage_path(string $key): string
{
    if (!preg_match('~^[a-f0-9]{2}/[a-f0-9]{32}\.(jpg|png|webp|heic|heif)$~', $key)) {
        throw new InvalidArgumentException('Bad storage key');
    }
    return storage_dir() . '/' . $key;
}

/** A new random storage key with the given extension. */
function storage_new_key(string $ext): string
{
    $id = bin2hex(random_bytes(16));
    return substr($id, 0, 2) . '/' . $id . '.' . $ext;
}
