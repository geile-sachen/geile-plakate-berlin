<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
//
// The queue "Geplant" (spec: publishing-queue, ADR-0007). It is every finished
// entry without a number: a single poster, or a series whose motifs are all
// finished. Table queue_choices only keeps what the owner changed: a date an
// entry was put on, or that it was taken out. The cron job publishes the entry
// of each date when automatic publishing is on.

declare(strict_types=1);

/** Tuesday and Thursday at 18:30 (etarak-36, 2026-12-21). ISO weekdays, Berlin time. */
const QUEUE_DEFAULT_SLOTS = [['day' => 2, 'time' => '18:30'], ['day' => 4, 'time' => '18:30']];
/** After a date leaves this many entries, the owner is told. */
const QUEUE_LOW = 2;
const QUEUE_ZONE = 'Europe/Berlin';

/** @return list<array{day: int, time: string}> the weekly dates, sorted */
function queue_slots(): array
{
    $slots = json_decode(setting('queue_slots'), true);
    return is_array($slots) && $slots ? clean_queue_slots($slots) ?: QUEUE_DEFAULT_SLOTS : QUEUE_DEFAULT_SLOTS;
}

/** @return list<array{day: int, time: string}> valid dates only, without doubles, sorted */
function clean_queue_slots(array $slots): array
{
    $clean = [];
    foreach ($slots as $slot) {
        $day = (int)($slot['day'] ?? 0);
        $time = (string)($slot['time'] ?? '');
        if ($day >= 1 && $day <= 7 && preg_match('~^([01]\d|2[0-3]):[0-5]\d$~', $time)) {
            $clean[sprintf('%d %s', $day, $time)] = ['day' => $day, 'time' => $time];
        }
    }
    ksort($clean);
    return array_values($clean);
}

function save_queue_slots(array $slots): void
{
    save_setting('queue_slots', json_encode(clean_queue_slots($slots) ?: QUEUE_DEFAULT_SLOTS));
}

/**
 * The next $count dates from $from on ($from itself included), in UTC.
 * @return list<DateTimeImmutable>
 */
function upcoming_slots(DateTimeImmutable $from, int $count): array
{
    $zone = new DateTimeZone(QUEUE_ZONE);
    $utc = new DateTimeZone('UTC');
    $day = $from->setTimezone($zone)->setTime(0, 0);
    $slots = queue_slots();
    $found = [];
    // A week holds every date at least once; a year is far more than the queue will ever need.
    for ($i = 0; count($found) < $count && $i < 3660; $i++, $day = $day->modify('+1 day')) {
        foreach ($slots as $slot) {
            if ((int)$day->format('N') !== $slot['day']) {
                continue;
            }
            [$hour, $minute] = array_map(intval(...), explode(':', $slot['time']));
            $at = $day->setTime($hour, $minute)->setTimezone($utc);
            if ($at >= $from && count($found) < $count) {
                $found[] = $at;
            }
        }
    }
    return $found;
}

/**
 * Every entry that waits for a number, without the owner's choices.
 * @return array<string, array{key: string, first: int, ids: list<int>, newest: string, last: int}> by key
 */
function queue_entries(): array
{
    $rows = db()->query("SELECT p.id, p.series_id, COALESCE(p.spotted_on, DATE(p.created_at)) AS day FROM posters p
        WHERE p.status = 'tagged' AND " . POSTER_STATES['done'] . "
          AND (p.series_id IS NULL OR NOT EXISTS (SELECT 1 FROM posters m WHERE m.series_id = p.series_id AND m.status <> 'tagged'))
        ORDER BY p.series_sort, p.id")->fetchAll();
    $entries = [];
    foreach ($rows as $row) {
        $key = $row['series_id'] === null ? 'p' . $row['id'] : 's' . $row['series_id'];
        $entries[$key] ??= ['key' => $key, 'first' => (int)$row['id'], 'ids' => [], 'newest' => '', 'last' => 0];
        $entries[$key]['ids'][] = (int)$row['id'];
        $entries[$key]['newest'] = max($entries[$key]['newest'], (string)$row['day']);
        $entries[$key]['last'] = max($entries[$key]['last'], (int)$row['id']);
    }
    return $entries;
}

/** @return array<string, array{pinned_at: ?string, taken_out: int}> the owner's choices by key */
function queue_choices(): array
{
    $choices = [];
    foreach (db()->query('SELECT * FROM queue_choices')->fetchAll() as $row) {
        $choices[$row['item_key']] = $row;
    }
    return $choices;
}

/**
 * The queue in order from $now on, each entry with its date (UTC). Entries put
 * on a coming date keep it; entries put on a date that passed come first; the
 * rest fill the free dates by newest photo.
 * @return list<array{key: string, first: int, ids: list<int>, slot: DateTimeImmutable, pinned: bool}>
 */
function queue_schedule(DateTimeImmutable $now): array
{
    $entries = queue_entries();
    $choices = queue_choices();
    $utc = new DateTimeZone('UTC');
    $pinned = $overdue = $free = [];
    foreach ($entries as $key => $entry) {
        $choice = $choices[$key] ?? null;
        if ($choice !== null && $choice['taken_out']) {
            continue;
        }
        if ($choice !== null && $choice['pinned_at'] !== null) {
            $at = new DateTimeImmutable($choice['pinned_at'], $utc);
            if ($at >= $now) {
                $pinned[$at->format('c')] = $entry;
                continue;
            }
            $overdue[] = $entry + ['at' => $at];
            continue;
        }
        $free[] = $entry;
    }
    usort($overdue, static fn($a, $b) => [$a['at'], $a['last']] <=> [$b['at'], $b['last']]);
    usort($free, static fn($a, $b) => [$b['newest'], $b['last']] <=> [$a['newest'], $a['last']]);
    $waiting = [...array_map(static fn($e) => array_diff_key($e, ['at' => 0]), $overdue), ...$free];

    $schedule = [];
    $slots = queue_slots_until($now, count($entries) + 1, $pinned ? max(array_keys($pinned)) : '');
    $known = array_flip(array_map(static fn($s) => $s->format('c'), $slots));
    foreach ($pinned as $at => $entry) {
        // A pin on a date that is no longer one of the dates (they were changed) waits like any other.
        if (!isset($known[$at])) {
            array_unshift($waiting, $entry);
            unset($pinned[$at]);
        }
    }
    foreach ($slots as $slot) {
        if (!$pinned && !$waiting) {
            break;
        }
        if (isset($pinned[$slot->format('c')])) {
            $schedule[] = queue_item($pinned[$slot->format('c')], $slot, true);
            unset($pinned[$slot->format('c')]);
        } elseif ($waiting) {
            $schedule[] = queue_item(array_shift($waiting), $slot, false);
        }
    }
    return $schedule;
}

/**
 * At least $count dates from $now on, and more until the date $last (ISO, UTC) is reached.
 * @return list<DateTimeImmutable>
 */
function queue_slots_until(DateTimeImmutable $now, int $count, string $last): array
{
    $slots = upcoming_slots($now, $count);
    while ($last !== '' && $slots && end($slots)->format('c') < $last && count($slots) < 1000) {
        $slots = [...$slots, ...upcoming_slots(end($slots)->modify('+1 second'), 10)];
    }
    return $slots;
}

function queue_item(array $entry, DateTimeImmutable $slot, bool $pinned): array
{
    return ['key' => $entry['key'], 'first' => $entry['first'], 'ids' => $entry['ids'], 'slot' => $slot, 'pinned' => $pinned];
}

/** @return list<array{key: string, first: int, ids: list<int>}> entries the owner took out, newest photo first */
function queue_taken_out(): array
{
    $entries = queue_entries();
    $out = [];
    foreach (queue_choices() as $key => $choice) {
        if ($choice['taken_out'] && isset($entries[$key])) {
            $out[] = $entries[$key];
        }
    }
    usort($out, static fn($a, $b) => [$b['newest'], $b['last']] <=> [$a['newest'], $a['last']]);
    return array_map(static fn($e) => ['key' => $e['key'], 'first' => $e['first'], 'ids' => $e['ids']], $out);
}

/**
 * Puts an entry on one of the coming dates. Another entry put on the same date
 * goes back to the order by photo. False when the entry or the date is unknown.
 */
function queue_move(string $key, DateTimeImmutable $slot, DateTimeImmutable $now): bool
{
    $entries = queue_entries();
    if (!isset($entries[$key])) {
        return false;
    }
    $slots = array_map(static fn($s) => $s->format('c'), upcoming_slots($now, 2 * count($entries) + 4));
    $slot = $slot->setTimezone(new DateTimeZone('UTC'));
    if (!in_array($slot->format('c'), $slots, true)) {
        return false;
    }
    $at = $slot->format('Y-m-d H:i:s');
    db()->prepare('UPDATE queue_choices SET pinned_at = NULL, updated_at = UTC_TIMESTAMP() WHERE pinned_at = ? AND item_key <> ?')->execute([$at, $key]);
    db()->prepare('REPLACE INTO queue_choices (item_key, pinned_at, taken_out, updated_at) VALUES (?, ?, 0, UTC_TIMESTAMP())')->execute([$key, $at]);
    return true;
}

/** Puts an entry on the first coming date. */
function queue_move_to_top(string $key, DateTimeImmutable $now): bool
{
    return queue_move($key, upcoming_slots($now, 1)[0], $now);
}

function queue_take_out(string $key): void
{
    if (isset(queue_entries()[$key])) {
        db()->prepare('REPLACE INTO queue_choices (item_key, pinned_at, taken_out, updated_at) VALUES (?, NULL, 1, UTC_TIMESTAMP())')->execute([$key]);
    }
}

function queue_put_back(string $key): void
{
    db()->prepare('DELETE FROM queue_choices WHERE item_key = ?')->execute([$key]);
}

/** Whether the cron job publishes at the dates. Off until the owner turns it on. */
function queue_enabled(): bool
{
    return setting('queue_enabled', '0') === '1';
}

/**
 * The step of the cron job: when a date of today has come and was not handled
 * yet, publish its entry. The date is marked as handled before anything is
 * published, so a run that stops halfway never publishes twice for one date.
 * Returns the id of the poster published, or null.
 */
function run_queue(DateTimeImmutable $now): ?int
{
    $lock = db()->query("SELECT GET_LOCK('geileplakate_queue', 0)")->fetchColumn();
    if ((int)$lock !== 1) {
        return null;
    }
    try {
        $today = $now->setTimezone(new DateTimeZone(QUEUE_ZONE))->setTime(0, 0);
        $due = null;
        foreach (upcoming_slots($today, 10) as $slot) {
            if ($slot <= $now && $slot->setTimezone(new DateTimeZone(QUEUE_ZONE))->format('Y-m-d') === $today->format('Y-m-d')) {
                $due = $slot;
            }
        }
        if ($due === null || setting('queue_last_slot') >= $due->format('c')) {
            return null;
        }
        save_setting('queue_last_slot', $due->format('c'));
        if (!queue_enabled()) {
            return null;
        }
        $published = null;
        $failed = [];
        foreach (queue_schedule($due) as $item) {
            // Only the entry of this date, or one that waits; never one put on a later date.
            if ($item['pinned'] && $item['slot'] > $due) {
                break;
            }
            try {
                publish_poster($item['first']);
                db()->prepare('DELETE FROM queue_choices WHERE item_key = ?')->execute([$item['key']]);
                $published = $item['first'];
                break;
            } catch (PublishError $e) {
                $failed[] = poster_name(find_poster($item['first']) ?? ['id' => $item['first'], 'title' => '']) . ': ' . $e->getMessage();
            }
        }
        $date = queue_date($due, 'de');
        if ($failed) {
            queue_mail('failed', $due, ['date' => $date, 'posters' => implode("\n", $failed)]);
        }
        if ($published === null) {
            queue_mail('empty', $due, ['date' => $date]);
        } elseif (count(queue_schedule($due->modify('+1 second'))) === QUEUE_LOW) {
            queue_mail('low', $due, ['date' => $date, 'n' => QUEUE_LOW]);
        }
        if ($published !== null) {
            hand_to_channels((int)find_poster($published)['entry_id'], $now);
        }
        return $published;
    } finally {
        db()->query("SELECT RELEASE_LOCK('geileplakate_queue')");
    }
}

/** Sends one of the queue's emails to the owner, at most once per date and kind. */
function queue_mail(string $kind, DateTimeImmutable $slot, array $vars): void
{
    $sent = json_decode(setting('queue_mail_sent'), true) ?: [];
    $mark = $kind . ' ' . $slot->format('c');
    if (in_array($mark, $sent, true)) {
        return;
    }
    $email = (string)db()->query('SELECT email FROM users ORDER BY id LIMIT 1')->fetchColumn();
    $user = db()->query('SELECT ui_language FROM users ORDER BY id LIMIT 1')->fetchColumn();
    if ($email !== '') {
        $before = $GLOBALS['page_lang'] ?? null;
        set_page_language($user === 'en' ? 'en' : 'de');
        $vars['date'] = queue_date($slot, lang());
        send_mail($email, t('queue_mail_' . $kind . '_subject', $vars), t('queue_mail_' . $kind . '_body', $vars));
        $before === null ? unset_page_language() : set_page_language($before);
    }
    $sent[] = $mark;
    save_setting('queue_mail_sent', json_encode(array_slice($sent, -20)));
}

function unset_page_language(): void
{
    unset($GLOBALS['page_lang']);
}

/** "Di, 6. Januar, 18:30" or "Tue, January 6, 18:30", with the year when it is not this year. */
function queue_date(DateTimeImmutable $slot, string $lang): string
{
    $local = $slot->setTimezone(new DateTimeZone(QUEUE_ZONE));
    $days = $lang === 'en' ? ['Mon', 'Tue', 'Wed', 'Thu', 'Fri', 'Sat', 'Sun'] : ['Mo', 'Di', 'Mi', 'Do', 'Fr', 'Sa', 'So'];
    $date = format_date($local->format('Y-m-d'), $lang);
    if ($local->format('Y') === date('Y')) {
        $date = $lang === 'en' ? substr($date, 0, -6) : substr($date, 0, -5);
    }
    return $days[(int)$local->format('N') - 1] . ', ' . $date . ', ' . $local->format('H:i');
}
