<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
//
// Designers and studios credited on posters (spec: designer-credits). Only the
// owner enters them, never the AI.

declare(strict_types=1);

const MAX_DESIGNERS = 10;

/** Designers of a poster in the chosen order. */
function poster_designers(int $posterId): array
{
    $st = db()->prepare('SELECT d.* FROM poster_designers pd JOIN designers d ON d.id = pd.designer_id WHERE pd.poster_id = ? ORDER BY pd.sort');
    $st->execute([$posterId]);
    return $st->fetchAll();
}

/** All designers by name, with their number of posters. */
function list_designers(): array
{
    return db()->query('SELECT d.*, (SELECT COUNT(*) FROM poster_designers pd WHERE pd.designer_id = d.id) AS posters
        FROM designers d ORDER BY d.name, d.id')->fetchAll();
}

function find_designer(int $id): ?array
{
    $st = db()->prepare('SELECT * FROM designers WHERE id = ?');
    $st->execute([$id]);
    return $st->fetch() ?: null;
}

/** Ignores capital letters but not accents. The database alone would take "Müller" and "Muller" as the same. */
function find_designer_by_name(string $name): ?array
{
    $st = db()->prepare('SELECT * FROM designers WHERE name = ?');
    $st->execute([$name]);
    foreach ($st->fetchAll() as $designer) {
        if (mb_strtolower($designer['name']) === mb_strtolower($name)) {
            return $designer;
        }
    }
    return null;
}

function clean_designer_name(string $name): string
{
    return mb_substr(trim((string)preg_replace('~\s+~u', ' ', $name)), 0, 190);
}

/** Credits these names on a poster, in this order. Unknown names become new records. */
function save_poster_designers(int $posterId, array $names): void
{
    $pdo = db();
    $pdo->beginTransaction();
    $before = array_column(poster_designers($posterId), 'id');
    $pdo->prepare('DELETE FROM poster_designers WHERE poster_id = ?')->execute([$posterId]);
    $ids = [];
    foreach ($names as $name) {
        $name = is_string($name) ? clean_designer_name($name) : '';
        if ($name === '' || count($ids) >= MAX_DESIGNERS) {
            continue;
        }
        $id = find_designer_by_name($name)['id'] ?? null;
        if ($id === null) {
            $pdo->prepare('INSERT INTO designers (name, created_at, updated_at) VALUES (?, UTC_TIMESTAMP(), UTC_TIMESTAMP())')->execute([$name]);
            $id = $pdo->lastInsertId();
        }
        if (!in_array((int)$id, $ids, true)) {
            $pdo->prepare('INSERT INTO poster_designers (poster_id, designer_id, sort) VALUES (?, ?, ?)')->execute([$posterId, $id, count($ids)]);
            $ids[] = (int)$id;
        }
    }
    // A name that was only a typing error does not stay in the list.
    $unused = $pdo->prepare("DELETE FROM designers WHERE id = ? AND url = '' AND NOT EXISTS (SELECT 1 FROM poster_designers WHERE designer_id = ?)");
    foreach ($before as $id) {
        $unused->execute([$id, $id]);
    }
    $pdo->commit();
}

/** Changes name and link. Returns an error text, or null when saved. */
function update_designer(int $id, string $name, string $url): ?string
{
    $name = clean_designer_name($name);
    if ($name === '') {
        return t('designer_no_name');
    }
    if ((int)(find_designer_by_name($name)['id'] ?? $id) !== $id) {
        return t('designer_taken');
    }
    $url = clean_web_link($url);
    if ($url === null) {
        return t('designer_bad_link');
    }
    db()->prepare('UPDATE designers SET name = ?, url = ?, updated_at = UTC_TIMESTAMP() WHERE id = ?')->execute([$name, $url, $id]);
    return null;
}

/** An http(s) address, '' for none, or null when it is not one. "example.org" becomes "https://example.org". */
function clean_web_link(string $url): ?string
{
    $url = trim($url);
    if ($url === '') {
        return '';
    }
    if (!preg_match('~^[a-z][a-z0-9+.-]*:~i', $url)) {
        $url = 'https://' . $url;
    }
    return preg_match('~^https?://[^\s/?#]+\.[^\s/?#]+([/?#]\S*)?$~iD', $url) && strlen($url) <= 500 ? $url : null;
}
