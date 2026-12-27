<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
//
// Upload key for the iPhone shortcut (spec: share-sheet-upload). The key can
// upload photos and nothing else. Only its hash is stored.

declare(strict_types=1);

/** Makes a new key, which replaces an earlier one. Returns it to be shown once. */
function new_upload_key(int $userId): string
{
    $key = bin2hex(random_bytes(32));
    db()->prepare('REPLACE INTO upload_keys (user_id, key_hash, created_at) VALUES (?, ?, UTC_TIMESTAMP())')
        ->execute([$userId, hash('sha256', $key)]);
    return $key;
}

function block_upload_key(int $userId): void
{
    db()->prepare('DELETE FROM upload_keys WHERE user_id = ?')->execute([$userId]);
}

/** When the key was made and last used, or null without a key. */
function upload_key_info(int $userId): ?array
{
    $st = db()->prepare('SELECT created_at, last_used_at FROM upload_keys WHERE user_id = ?');
    $st->execute([$userId]);
    return $st->fetch() ?: null;
}

/** Whether the key is valid; remembers that it was used. */
function use_upload_key(string $key): bool
{
    $hash = hash('sha256', $key);
    $st = db()->prepare('SELECT 1 FROM upload_keys WHERE key_hash = ?');
    $st->execute([$hash]);
    if ($st->fetchColumn() === false) {
        return false;
    }
    db()->prepare('UPDATE upload_keys SET last_used_at = UTC_TIMESTAMP() WHERE key_hash = ?')->execute([$hash]);
    return true;
}
