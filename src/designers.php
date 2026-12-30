<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
//
// Designers and studios credited on posters, and clients ("Auftraggeber": who commissioned the poster,
// e.g. a club, shop or party; spec: designer-credits). Only the owner enters designers, never the AI.
// For clients the AI's reading of the organiser printed on the poster is a first suggestion.

declare(strict_types=1);

const MAX_DESIGNERS = 10;
/** Links per designer or client, e.g. website and Instagram. */
const MAX_CREDIT_LINKS = 5;

/**
 * Credited names: designers, and clients. Both work the same way, each in its own tables. The tables of
 * clients keep their first name, organisers.
 */
const CREDIT_KINDS = [
    'designers' => ['table' => 'designers', 'link' => 'poster_designers', 'key' => 'designer_id'],
    'clients' => ['table' => 'organisers', 'link' => 'poster_organisers', 'key' => 'organiser_id'],
];

/** @return array{table: string, link: string, key: string} */
function credit_kind(string $kind): array
{
    return CREDIT_KINDS[$kind] ?? throw new InvalidArgumentException("Unknown credit kind $kind");
}

/** Names credited on a poster in the chosen order. */
function poster_credits(string $kind, int $posterId): array
{
    ['table' => $table, 'link' => $link, 'key' => $key] = credit_kind($kind);
    $st = db()->prepare("SELECT c.* FROM $link l JOIN $table c ON c.id = l.$key WHERE l.poster_id = ? ORDER BY l.sort");
    $st->execute([$posterId]);
    return $st->fetchAll();
}

/** Posters a designer or client is credited on, newest photo first, with their image keys. */
function credit_posters(string $kind, int $id): array
{
    ['link' => $link, 'key' => $key] = credit_kind($kind);
    $st = db()->prepare("SELECT p.*, t.storage_key AS thumb_key, l.storage_key AS large_key FROM $link c JOIN posters p ON p.id = c.poster_id
        LEFT JOIN poster_files t ON t.poster_id = p.id AND t.kind = 'thumb' AND t.replaced_at IS NULL
        LEFT JOIN poster_files l ON l.poster_id = p.id AND l.kind = 'large' AND l.replaced_at IS NULL
        WHERE c.$key = ? ORDER BY COALESCE(p.spotted_on, DATE(p.created_at)) DESC, p.id DESC");
    $st->execute([$id]);
    return $st->fetchAll();
}

/** All records by name, with their number of posters. */
function list_credits(string $kind): array
{
    ['table' => $table, 'link' => $link, 'key' => $key] = credit_kind($kind);
    return db()->query("SELECT c.*, (SELECT COUNT(*) FROM $link l WHERE l.$key = c.id) AS posters
        FROM $table c ORDER BY c.name, c.id")->fetchAll();
}

function find_credit(string $kind, int $id): ?array
{
    $st = db()->prepare('SELECT * FROM ' . credit_kind($kind)['table'] . ' WHERE id = ?');
    $st->execute([$id]);
    return $st->fetch() ?: null;
}

/** Ignores capital letters but not accents. The database alone would take "Müller" and "Muller" as the same. */
function find_credit_by_name(string $kind, string $name): ?array
{
    $st = db()->prepare('SELECT * FROM ' . credit_kind($kind)['table'] . ' WHERE name = ?');
    $st->execute([$name]);
    foreach ($st->fetchAll() as $record) {
        if (mb_strtolower($record['name']) === mb_strtolower($name)) {
            return $record;
        }
    }
    return null;
}

function clean_designer_name(string $name): string
{
    return mb_substr(trim((string)preg_replace('~\s+~u', ' ', $name)), 0, 190);
}

/** Credits these names on a poster, in this order. Unknown names become new records. */
function save_poster_credits(string $kind, int $posterId, array $names): void
{
    ['table' => $table, 'link' => $link, 'key' => $key] = credit_kind($kind);
    $pdo = db();
    $pdo->beginTransaction();
    $before = array_column(poster_credits($kind, $posterId), 'id');
    $pdo->prepare("DELETE FROM $link WHERE poster_id = ?")->execute([$posterId]);
    $ids = [];
    foreach ($names as $name) {
        $name = is_string($name) ? clean_designer_name($name) : '';
        if ($name === '' || count($ids) >= MAX_DESIGNERS) {
            continue;
        }
        $id = find_credit_by_name($kind, $name)['id'] ?? null;
        if ($id === null) {
            $pdo->prepare("INSERT INTO $table (name, created_at, updated_at) VALUES (?, UTC_TIMESTAMP(), UTC_TIMESTAMP())")->execute([$name]);
            $id = $pdo->lastInsertId();
        }
        if (!in_array((int)$id, $ids, true)) {
            $pdo->prepare("INSERT INTO $link (poster_id, $key, sort) VALUES (?, ?, ?)")->execute([$posterId, $id, count($ids)]);
            $ids[] = (int)$id;
        }
    }
    // A name that was only a typing error does not stay in the list.
    $unused = $pdo->prepare("DELETE FROM $table WHERE id = ? AND url = '' AND NOT EXISTS (SELECT 1 FROM $link WHERE $key = ?)");
    foreach ($before as $id) {
        $unused->execute([$id, $id]);
    }
    $pdo->commit();
}

/**
 * Changes name and links (one string or a list; empty ones are left out). Returns an error text,
 * or null when saved.
 * @param string|list<string> $links
 */
function update_credit(string $kind, int $id, string $name, string|array $links): ?string
{
    $name = clean_designer_name($name);
    if ($name === '') {
        return t('designer_no_name');
    }
    if ((int)(find_credit_by_name($kind, $name)['id'] ?? $id) !== $id) {
        return t('designer_taken');
    }
    $clean = [];
    foreach (array_slice((array)$links, 0, MAX_CREDIT_LINKS) as $link) {
        $link = clean_web_link(is_string($link) ? $link : '');
        if ($link === null) {
            return t('designer_bad_link');
        }
        if ($link !== '' && !in_array($link, $clean, true)) {
            $clean[] = $link;
        }
    }
    db()->prepare('UPDATE ' . credit_kind($kind)['table'] . ' SET name = ?, url = ?, updated_at = UTC_TIMESTAMP() WHERE id = ?')
        ->execute([$name, implode("\n", $clean), $id]);
    return null;
}

/**
 * Puts two records of the same person together, for example two spellings: every poster of $from is
 * credited to $into instead, in the same place and only once, the links are combined, and $from
 * disappears. Returns an error text, or null when merged.
 */
function merge_credit(string $kind, int $from, int $into): ?string
{
    ['table' => $table, 'link' => $link, 'key' => $key] = credit_kind($kind);
    $source = find_credit($kind, $from);
    $target = find_credit($kind, $into);
    if ($source === null || $target === null || $from === $into) {
        return t('merge_choose');
    }
    $pdo = db();
    $pdo->beginTransaction();
    // A poster that already has both keeps $into where it was, the other credit goes.
    $pdo->prepare("DELETE FROM $link WHERE $key = ? AND poster_id IN (SELECT poster_id FROM (SELECT poster_id FROM $link WHERE $key = ?) AS t)")
        ->execute([$from, $into]);
    $pdo->prepare("UPDATE $link SET $key = ? WHERE $key = ?")->execute([$into, $from]);
    $links = array_slice(array_values(array_unique([...credit_links($target), ...credit_links($source)])), 0, MAX_CREDIT_LINKS);
    $pdo->prepare("UPDATE $table SET url = ?, updated_at = UTC_TIMESTAMP() WHERE id = ?")->execute([implode("\n", $links), $into]);
    $pdo->prepare("DELETE FROM $table WHERE id = ?")->execute([$from]);
    $pdo->commit();
    return null;
}

/** The links of a designer or client, stored one per line. @return list<string> */
function credit_links(array $record): array
{
    return array_values(array_filter(explode("\n", (string)$record['url']), static fn($l) => $l !== ''));
}

/** How visitors see a designer or client: name, first link and all links. */
function public_credit(array $record): array
{
    $links = credit_links($record);
    return ['name' => $record['name'], 'url' => $links[0] ?? '', 'links' => $links];
}

function poster_designers(int $posterId): array { return poster_credits('designers', $posterId); }
function save_poster_designers(int $posterId, array $names): void { save_poster_credits('designers', $posterId, $names); }

function poster_clients(int $posterId): array { return poster_credits('clients', $posterId); }
function find_client_by_name(string $name): ?array { return find_credit_by_name('clients', $name); }
function save_poster_clients(int $posterId, array $names): void { save_poster_credits('clients', $posterId, $names); }

/**
 * The client the AI read (the organiser printed on the poster), to be confirmed by the owner: only for a poster without clients
 * before its first review. A known client is offered under its own spelling.
 */
function client_suggestion(int $posterId): ?string
{
    $poster = find_poster($posterId);
    if ($poster === null || $poster['reviewed_at'] !== null || poster_clients($posterId)) {
        return null;
    }
    $read = clean_designer_name((string)(ai_latest($posterId)['checked']['text']['organiser'] ?? ''));
    $name = $read !== '' ? (find_client_by_name($read)['name'] ?? $read) : null;
    return $name !== null && mb_strtolower($name) !== mb_strtolower((string)($poster['organiser_rejected'] ?? '')) ? $name : null;
}

/**
 * Saves the clients from the review form. $suggested is the AI's reading the form offered, or ''.
 * Until the first "Done" it stays a suggestion while it is the only one ticked, so that a better
 * reading can replace it. Once unticked it is not offered again.
 */
function save_reviewed_clients(array $poster, array $names, string $suggested, bool $done): void
{
    $id = (int)$poster['id'];
    $names = array_values(array_filter(array_map(static fn($n) => is_string($n) ? clean_designer_name($n) : '', $names), static fn($n) => $n !== ''));
    if ($poster['reviewed_at'] === null && $suggested !== '') {
        if (!$done && $names === [$suggested] && !poster_clients($id)) {
            return;
        }
        if (!in_array($suggested, $names, true)) {
            db()->prepare('UPDATE posters SET organiser_rejected = ? WHERE id = ?')->execute([clean_designer_name($suggested), $id]);
        }
    }
    save_poster_clients($id, $names);
}

/**
 * Organisers to show for a poster: its records, or the AI's suggestion.
 * @return list<string>
 */
function client_names(int $posterId): array
{
    $suggestion = client_suggestion($posterId);
    return $suggestion !== null ? [$suggestion] : array_column(poster_clients($posterId), 'name');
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
