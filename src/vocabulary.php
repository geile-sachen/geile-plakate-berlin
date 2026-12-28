<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
//
// Tag vocabulary (spec: tag-vocabulary, ADR-0005).

declare(strict_types=1);

const VOCAB_SEED = '/data/vocabulary.json';
/** Tag groups visitors see until the owner changes it. */
const PUBLIC_FAMILIES_AT_START = ['occasion', 'typography', 'imagery'];

/** [min, max|null, single] from a rule such as "exactly one", "1 to 3; …", "up to 3", "all that apply". */
function parse_family_rule(string $rule): array
{
    $r = strtolower($rule);
    if (str_starts_with($r, 'exactly one')) {
        return [1, 1, true];
    }
    if (preg_match('~^(\d+)\s+to\s+(\d+)~', $r, $m)) {
        return [(int)$m[1], (int)$m[2], false];
    }
    if (preg_match('~^up to\s+(\d+)~', $r, $m)) {
        return [0, (int)$m[1], false];
    }
    return [0, null, false];
}

/**
 * Loads the seed vocabulary when its file changed. New families and tags are
 * added; family names and rules follow the file; names and definitions of tags the owner never edited are refreshed;
 * edited, retired or merged tags are left alone. Tags follow the file into another family. Tags a family lists under
 * "retired" (e.g. after a split) are retired: they stay on their posters until the owner chooses a new tag. Tags listed
 * under "merged" (old key => new key) are merged into the new one.
 */
function seed_vocabulary(): void
{
    $file = APP_ROOT . VOCAB_SEED;
    if (!is_file($file)) {
        return;
    }
    $hash = substr(hash_file('sha256', $file), 0, 16);
    if (setting('seed_vocabulary') === $hash) {
        return;
    }
    $data = json_decode((string)file_get_contents($file), true, 512, JSON_THROW_ON_ERROR);
    $pdo = db();
    $pdo->beginTransaction();
    $fam = $pdo->prepare('INSERT INTO families (family_key, name_de, name_en, rule_text, min_tags, max_tags, note, sort, is_public)
        VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)
        ON DUPLICATE KEY UPDATE name_de = VALUES(name_de), name_en = VALUES(name_en), rule_text = VALUES(rule_text), min_tags = VALUES(min_tags), max_tags = VALUES(max_tags), sort = VALUES(sort)');
    $tag = $pdo->prepare('INSERT INTO tags (tag_key, family_key, name_de, name_en, definition, sort, created_at, updated_at)
        VALUES (?, ?, ?, ?, ?, ?, UTC_TIMESTAMP(), UTC_TIMESTAMP())
        ON DUPLICATE KEY UPDATE family_key = VALUES(family_key), sort = VALUES(sort),
          name_de = IF(edited_by_owner = 0, VALUES(name_de), name_de),
          name_en = IF(edited_by_owner = 0, VALUES(name_en), name_en),
          definition = IF(edited_by_owner = 0, VALUES(definition), definition)');
    foreach ($data as $i => $f) {
        [$min, $max] = parse_family_rule((string)$f['rule']);
        $fam->execute([$f['key'], $f['de'], $f['en'], $f['rule'], $min, $max, (string)($f['note'] ?? ''), $i,
            (int)in_array($f['key'], PUBLIC_FAMILIES_AT_START, true)]);
        foreach ($f['terms'] as $j => $t) {
            $tag->execute([$t['id'], $f['key'], $t['de'], $t['en'], $t['definition'], $j]);
        }
        foreach ((array)($f['retired'] ?? []) as $key) {
            $pdo->prepare('UPDATE tags SET retired_at = UTC_TIMESTAMP() WHERE retired_at IS NULL AND tag_key = ? AND family_key = ?')
                ->execute([$key, $f['key']]);
        }
    }
    // Tags the file merges into another (old key => new key) hand their posters on, once.
    $key = $pdo->prepare('SELECT id FROM tags WHERE tag_key = ? AND merged_into IS NULL');
    foreach ($data as $f) {
        foreach ((array)($f['merged'] ?? []) as $from => $to) {
            $key->execute([$from]);
            $fromId = (int)$key->fetchColumn();
            $key->execute([$to]);
            $toId = (int)$key->fetchColumn();
            if ($fromId > 0 && $toId > 0) {
                move_tag_to($fromId, $toId);
            }
        }
    }
    // A family taken out of the seed file is retired with its tags (kept for history, hidden everywhere).
    $keys = array_column($data, 'key');
    $in = implode(',', array_fill(0, count($keys), '?'));
    $pdo->prepare("UPDATE tags SET retired_at = UTC_TIMESTAMP() WHERE retired_at IS NULL AND family_key NOT IN ($in)")
        ->execute($keys);
    save_setting('seed_vocabulary', $hash);
    $pdo->commit();
    app_log('Vocabulary seed loaded: ' . $hash);
}

/** Families in order, each with its tags (active only unless $all). */
function vocabulary(bool $all = false): array
{
    $fams = db()->query('SELECT * FROM families ORDER BY sort, family_key')->fetchAll();
    $sql = 'SELECT t.*, (SELECT COUNT(*) FROM poster_tags pt WHERE pt.tag_id = t.id AND pt.confirmed = 1) AS uses
        FROM tags t WHERE t.merged_into IS NULL' . ($all ? '' : ' AND t.retired_at IS NULL') . ' ORDER BY t.sort, t.id';
    $byFam = [];
    foreach (db()->query($sql)->fetchAll() as $t) {
        $byFam[$t['family_key']][] = $t;
    }
    foreach ($fams as &$f) {
        $f['tags'] = $byFam[$f['family_key']] ?? [];
    }
    unset($f);
    // Families without any active tag (e.g. retired ones) are left out unless all are asked for.
    return $all ? $fams : array_values(array_filter($fams, fn($f) => $f['tags'] !== []));
}

/** Sets which of the families $shown in a form visitors see. Other families stay as they are. */
function set_visible_families(array $shown, array $visible): void
{
    $st = db()->prepare('UPDATE families SET is_public = ? WHERE family_key = ?');
    foreach (array_filter($shown, 'is_string') as $key) {
        $st->execute([(int)in_array($key, $visible, true), $key]);
    }
}

function tag_name(array $t): string
{
    return lang() === 'en' ? $t['name_en'] : $t['name_de'];
}

function family_name(array $f): string
{
    return lang() === 'en' ? $f['name_en'] : $f['name_de'];
}

/** How many tags a family takes, for people. rule_text is the English wording for the AI. */
function family_rule_label(array $f): string
{
    $min = (int)$f['min_tags'];
    if ($f['max_tags'] === null) {
        return t('rule_any');
    }
    $max = (int)$f['max_tags'];
    return match (true) {
        $min === $max => t('rule_exactly', ['n' => $max]),
        $min === 0 => t('rule_up_to', ['n' => $max]),
        default => t('rule_range', ['min' => $min, 'max' => $max]),
    };
}

function find_tag(int $id): ?array
{
    $st = db()->prepare('SELECT * FROM tags WHERE id = ?');
    $st->execute([$id]);
    return $st->fetch() ?: null;
}

/** A tag key like "type.wide" from a family and a free name; unique. */
function new_tag_key(string $familyKey, string $name): string
{
    $prefix = (string)db()->query('SELECT SUBSTRING_INDEX(tag_key, ".", 1) FROM tags WHERE family_key = '
        . db()->quote($familyKey) . ' LIMIT 1')->fetchColumn() ?: $familyKey;
    $slug = trim((string)preg_replace('~[^a-z0-9]+~', '_', strtolower(iconv('UTF-8', 'ASCII//TRANSLIT', $name) ?: $name)), '_');
    $slug = substr($slug !== '' ? $slug : 'tag', 0, 40);
    $key = "$prefix.$slug";
    $n = 2;
    $st = db()->prepare('SELECT COUNT(*) FROM tags WHERE tag_key = ?');
    while ($st->execute([$key]) && (int)$st->fetchColumn() > 0) {
        $key = "$prefix.$slug" . '_' . $n++;
    }
    return $key;
}

function add_tag(string $familyKey, string $de, string $en, string $definition): int
{
    $key = new_tag_key($familyKey, $en !== '' ? $en : $de);
    db()->prepare('INSERT INTO tags (tag_key, family_key, name_de, name_en, definition, sort, edited_by_owner, created_at, updated_at)
        VALUES (?, ?, ?, ?, ?, 999, 1, UTC_TIMESTAMP(), UTC_TIMESTAMP())')
        ->execute([$key, $familyKey, $de, $en, $definition]);
    return (int)db()->lastInsertId();
}

function update_tag(int $id, string $de, string $en, string $definition, bool $retired): void
{
    db()->prepare('UPDATE tags SET name_de = ?, name_en = ?, definition = ?, edited_by_owner = 1,
        retired_at = IF(?, COALESCE(retired_at, UTC_TIMESTAMP()), NULL), updated_at = UTC_TIMESTAMP() WHERE id = ?')
        ->execute([$de, $en, $definition, $retired ? 1 : 0, $id]);
}

/**
 * Retired tags still waiting on a poster for a new choice in their (active) group: tag name => number of posters.
 * The clean-up waits for these (spec: tag-vocabulary).
 */
function retired_tags_waiting(): array
{
    $rows = db()->query('SELECT t.*, COUNT(*) AS posters FROM poster_tags pt JOIN tags t ON t.id = pt.tag_id
        WHERE pt.confirmed = 1 AND t.retired_at IS NOT NULL AND t.merged_into IS NULL
          AND EXISTS (SELECT 1 FROM tags a WHERE a.family_key = t.family_key AND a.retired_at IS NULL AND a.merged_into IS NULL)
        GROUP BY t.id ORDER BY t.sort, t.id')->fetchAll();
    return $rows;
}

/** Number of retired and merged tags the clean-up would delete. */
function retired_tag_count(): int
{
    return (int)db()->query('SELECT COUNT(*) FROM tags WHERE retired_at IS NOT NULL OR merged_into IS NOT NULL')->fetchColumn();
}

/**
 * Deletes retired and merged tags with their places on posters, and groups left without tags. Does nothing
 * while a poster still waits for a new choice. The merge history keeps the old keys. Returns the tags deleted.
 */
function delete_retired_tags(): int
{
    if (retired_tags_waiting()) {
        return 0;
    }
    $pdo = db();
    $pdo->beginTransaction();
    $old = 'SELECT id FROM tags WHERE retired_at IS NOT NULL OR merged_into IS NOT NULL';
    $ids = array_map(intval(...), $pdo->query($old)->fetchAll(PDO::FETCH_COLUMN));
    if ($ids) {
        $in = implode(',', $ids);
        $pdo->exec("DELETE FROM poster_tags WHERE tag_id IN ($in)");
        $pdo->exec("DELETE FROM tag_merges WHERE to_tag_id IN ($in)");
        $pdo->exec("UPDATE tags SET merged_into = NULL WHERE id IN ($in)");
        $pdo->exec("DELETE FROM tags WHERE id IN ($in)");
    }
    $pdo->exec('DELETE FROM families WHERE family_key NOT IN (SELECT DISTINCT family_key FROM tags)');
    $pdo->commit();
    app_log('Retired tags deleted: ' . count($ids));
    return count($ids);
}

/** Merges tag $from into $to: posters keep one $to tag, the merge is recorded. */
function merge_tags(int $from, int $to): int
{
    if ($from === $to) {
        return 0;
    }
    $pdo = db();
    $pdo->beginTransaction();
    $moved = move_tag_to($from, $to);
    $pdo->commit();
    return $moved;
}

/** The work of merge_tags(), inside the caller's transaction. */
function move_tag_to(int $from, int $to): int
{
    $pdo = db();
    // Posters that already have the target keep it, confirmed if either was.
    $pdo->prepare('UPDATE poster_tags t JOIN poster_tags f ON f.poster_id = t.poster_id AND f.tag_id = ?
        SET t.confirmed = GREATEST(t.confirmed, f.confirmed) WHERE t.tag_id = ?')->execute([$from, $to]);
    $pdo->prepare('DELETE f FROM poster_tags f JOIN poster_tags t ON t.poster_id = f.poster_id AND t.tag_id = ? WHERE f.tag_id = ?')
        ->execute([$to, $from]);
    $moved = $pdo->prepare('UPDATE poster_tags SET tag_id = ? WHERE tag_id = ?');
    $moved->execute([$to, $from]);
    $key = (string)$pdo->query('SELECT tag_key FROM tags WHERE id = ' . $from)->fetchColumn();
    $pdo->prepare('UPDATE tags SET merged_into = ?, retired_at = COALESCE(retired_at, UTC_TIMESTAMP()), updated_at = UTC_TIMESTAMP() WHERE id = ?')
        ->execute([$to, $from]);
    $pdo->prepare('UPDATE tag_proposals SET tag_id = ? WHERE tag_id = ?')->execute([$to, $from]);
    $pdo->prepare('INSERT INTO tag_merges (from_tag_id, from_tag_key, to_tag_id, posters_moved, merged_at) VALUES (?, ?, ?, ?, UTC_TIMESTAMP())')
        ->execute([$from, $key, $to, $moved->rowCount()]);
    return $moved->rowCount();
}

function merge_history(): array
{
    return db()->query('SELECT m.*, t.tag_key AS to_key FROM tag_merges m JOIN tags t ON t.id = m.to_tag_id ORDER BY m.merged_at DESC LIMIT 50')->fetchAll();
}

/** Records an AI idea "family: idea - reason" for a poster. */
function add_proposal(string $idea, int $posterId): void
{
    $idea = trim(mb_substr($idea, 0, 255));
    if ($idea === '') {
        return;
    }
    $family = null;
    if (preg_match('~^([a-z_]+)\s*:\s*(.+)$~i', $idea, $m)) {
        $st = db()->prepare('SELECT family_key FROM families WHERE family_key = ?');
        $st->execute([strtolower($m[1])]);
        $family = $st->fetchColumn() ?: null;
        if ($family !== null) {
            $idea = trim($m[2]);
        }
    }
    // One proposal per text and family; the poster is linked to it while it is
    // open. An idea the owner has decided on is not proposed again.
    $st = db()->prepare("SELECT id, status FROM tag_proposals WHERE text = ? AND family_key <=> ? ORDER BY status = 'open' DESC, id DESC LIMIT 1");
    $st->execute([$idea, $family]);
    $known = $st->fetch();
    if ($known !== false && $known['status'] !== 'open') {
        return;
    }
    $id = $known['id'] ?? null;
    if ($id === null) {
        db()->prepare("INSERT INTO tag_proposals (family_key, text, created_at) VALUES (?, ?, UTC_TIMESTAMP())")->execute([$family, $idea]);
        $id = db()->lastInsertId();
    }
    db()->prepare('INSERT IGNORE INTO tag_proposal_posters (proposal_id, poster_id) VALUES (?, ?)')->execute([(int)$id, $posterId]);
}

function open_proposals(): array
{
    return db()->query("SELECT p.*, COUNT(pp.poster_id) AS posters FROM tag_proposals p
        LEFT JOIN tag_proposal_posters pp ON pp.proposal_id = p.id
        WHERE p.status = 'open' GROUP BY p.id ORDER BY posters DESC, p.created_at")->fetchAll();
}

/** Accepts or maps a proposal; its posters get the tag as an AI suggestion to confirm. */
function resolve_proposal(int $id, string $action, ?int $tagId): void
{
    $pdo = db();
    if ($action === 'reject') {
        $pdo->prepare("UPDATE tag_proposals SET status = 'rejected', decided_at = UTC_TIMESTAMP() WHERE id = ?")->execute([$id]);
        return;
    }
    if ($tagId === null || find_tag($tagId) === null) {
        throw new InvalidArgumentException('Unknown tag');
    }
    $pdo->prepare('UPDATE tag_proposals SET status = ?, tag_id = ?, decided_at = UTC_TIMESTAMP() WHERE id = ?')
        ->execute([$action === 'accept' ? 'accepted' : 'mapped', $tagId, $id]);
    $pdo->prepare("INSERT IGNORE INTO poster_tags (poster_id, tag_id, source, confirmed, created_at)
        SELECT poster_id, ?, 'ai', 0, UTC_TIMESTAMP() FROM tag_proposal_posters WHERE proposal_id = ?")
        ->execute([$tagId, $id]);
}
