<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
//
// The owner's pages for the queue (spec: publishing-queue): "Geplant" and the
// Kanäle settings with the switch and the dates.

declare(strict_types=1);

const WEEKDAYS = [1 => ['Mo', 'Mon'], 2 => ['Di', 'Tue'], 3 => ['Mi', 'Wed'], 4 => ['Do', 'Thu'], 5 => ['Fr', 'Fri'], 6 => ['Sa', 'Sat'], 7 => ['So', 'Sun']];

function page_planned(): void
{
    require_login();
    $now = new DateTimeImmutable();
    $schedule = queue_schedule($now);
    $choices = upcoming_slots($now, 2 * count($schedule) + 4);
    $o = flash() . '<h1>' . e(t('planned')) . ' (' . count($schedule) . ')</h1>';
    $o .= queue_enabled()
        ? '<p class="meta">' . e(t('planned_on', ['slots' => slots_label()])) . ' <a href="/settings/channels">' . e(t('change')) . '</a></p>'
        : '<p class="hint">' . e(t('planned_off')) . ' <a href="/settings/channels">' . e(t('planned_switch')) . '</a></p>';
    if (!$schedule) {
        $o .= '<p>' . e(t('planned_empty')) . '</p>';
    }
    $o .= '<ol class="planned" data-drag>';
    // The numbers they will get if nothing is published by hand in between.
    $number = (int)setting('last_public_no', '0');
    foreach ($schedule as $item) {
        $caption = social_caption($item['ids'], caption_link(++$number));
        $o .= '<li data-item="' . e($item['key']) . '" data-slot="' . e($item['slot']->format('c')) . '">' . planned_entry($item)
            . '<div><p><strong>' . e(queue_date($item['slot'], lang())) . '</strong>'
            . ($item['pinned'] ? ' <small>' . e(t('planned_pinned')) . '</small>' : '') . '</p>'
            . planned_name($item) . '<details><summary>' . e(t('planned_change')) . '</summary><div class="actions">'
            . planned_button('/planned/move', $item, 'planned_top', ['slot' => 'top'])
            . planned_button('/planned/out', $item, 'planned_take_out') . '</div>'
            . '<form method="post" action="/planned/move" class="inline">' . csrf_field() . planned_item_field($item)
            . '<select name="slot" aria-label="' . e(t('planned_date')) . '">';
        foreach ($choices as $slot) {
            $o .= '<option value="' . e($slot->format('c')) . '"' . ($slot == $item['slot'] ? ' selected' : '') . '>' . e(queue_date($slot, lang())) . '</option>';
        }
        $o .= '</select><button class="secondary small">' . e(t('planned_move')) . '</button></form></details>'
            . '<details><summary>' . e(t('planned_caption')) . '</summary><pre class="caption">' . e($caption) . '</pre></details></div>'
            . '<button type="button" class="handle" aria-label="' . e(t('planned_drag')) . '" title="' . e(t('planned_drag')) . '" hidden></button></li>';
    }
    $o .= '</ol><script src="' . e(asset('planned.js')) . '" defer></script>';
    $out = queue_taken_out();
    if ($out) {
        $o .= '<h2>' . e(t('planned_taken_out')) . '</h2><ol class="planned">';
        foreach ($out as $item) {
            $o .= '<li>' . planned_entry($item) . '<div>' . planned_name($item)
                . '<div class="actions">' . planned_button('/planned/back', $item, 'planned_put_back') . '</div></div></li>';
        }
        $o .= '</ol>';
    }
    page(t('planned'), $o);
}

/** Thumbnail of an entry of the queue. */
function planned_entry(array $item): string
{
    $thumb = poster_file($item['first'], 'thumb');
    return $thumb ? '<img src="/file/' . e($thumb['storage_key']) . '" alt="" loading="lazy">' : '<span class="picture"></span>';
}

/** Name of an entry with the link to it; a series says how many motifs it has. */
function planned_name(array $item): string
{
    $poster = find_poster($item['first']) ?? ['id' => $item['first'], 'title' => '', 'series_id' => null];
    $series = count($item['ids']) > 1;
    return '<p><a href="/poster/' . (int)$poster['id'] . ($series ? '/series' : '') . '">' . e(poster_name($poster)) . '</a>'
        . ($series ? ' <small>' . e(t('series') . ', ' . t('motifs', ['n' => count($item['ids'])])) . '</small>' : '') . '</p>';
}

function planned_item_field(array $item): string
{
    return '<input type="hidden" name="item" value="' . e($item['key']) . '">';
}

function planned_button(string $action, array $item, string $text, array $fields = []): string
{
    $o = '<form method="post" action="' . $action . '">' . csrf_field() . planned_item_field($item);
    foreach ($fields as $name => $value) {
        $o .= '<input type="hidden" name="' . e($name) . '" value="' . e($value) . '">';
    }
    return $o . '<button class="secondary small">' . e(t($text)) . '</button></form>';
}

/** POST /planned/move, /planned/out and /planned/back. */
function page_planned_change(string $what): void
{
    require_login();
    if (!is_post()) {
        error_page(405, 'Method not allowed');
    }
    require_csrf();
    $key = is_string($_POST['item'] ?? null) ? $_POST['item'] : '';
    $now = new DateTimeImmutable();
    if ($what === 'out') {
        queue_take_out($key);
    } elseif ($what === 'back') {
        queue_put_back($key);
    } else {
        $slot = is_string($_POST['slot'] ?? null) ? $_POST['slot'] : '';
        $ok = false;
        if ($slot === 'top') {
            $ok = queue_move_to_top($key, $now);
        } elseif (preg_match('~^\d{4}-\d\d-\d\dT\d\d:\d\d:\d\d[+-]\d\d:\d\d$~', $slot)) {
            $ok = queue_move($key, new DateTimeImmutable($slot), $now);
        }
        if (!$ok) {
            error_page(422, t('planned_move_failed'));
        }
    }
    redirect('/planned');
}

/** "Di, Do 18:30" */
function slots_label(): string
{
    $times = [];
    foreach (queue_slots() as $slot) {
        $times[$slot['time']][] = WEEKDAYS[$slot['day']][lang() === 'en' ? 1 : 0];
    }
    return implode(' · ', array_map(static fn($time, $days) => implode(', ', $days) . ' ' . $time, array_keys($times), $times));
}

/** The networks and the dates: switch for automatic publishing, days and time. */
function page_channel_settings(): void
{
    require_login();
    $error = '';
    if (is_post()) {
        require_csrf();
        $days = array_values(array_filter(array_map('intval', (array)($_POST['days'] ?? [])), static fn($d) => isset(WEEKDAYS[$d])));
        $time = is_string($_POST['time'] ?? null) ? trim($_POST['time']) : '';
        if (!$days || !preg_match('~^([01]\d|2[0-3]):[0-5]\d$~', $time)) {
            $error = t('channels_slots_invalid');
            http_response_code(422);
        } else {
            save_queue_slots(array_map(static fn($day) => ['day' => $day, 'time' => $time], $days));
            save_setting('queue_enabled', isset($_POST['queue_enabled']) ? '1' : '0');
            foreach (CHANNELS as $channel) {
                save_setting($channel . '_enabled', isset($_POST[$channel . '_enabled']) && channel_connected($channel) ? '1' : '0');
            }
            flash(t('saved'));
            redirect('/settings/channels');
        }
    }
    $slots = queue_slots();
    $chosen = array_column($slots, 'day');
    $o = flash() . '<p class="back-link"><a href="/settings">← ' . e(t('settings')) . '</a></p><h1>' . e(t('channels')) . '</h1>'
        . ($error !== '' ? '<p class="error" role="alert">' . e($error) . '</p>' : '')
        . '<form method="post" action="/settings/channels" class="stack">' . csrf_field()
        . '<label class="check"><input type="checkbox" name="queue_enabled" value="1"' . (queue_enabled() ? ' checked' : '') . '> '
        . e(t('channels_queue_enabled')) . '</label><p class="meta">' . e(t('channels_queue_hint')) . '</p>'
        . '<fieldset><legend>' . e(t('channels_days')) . '</legend><div class="chips">';
    foreach (WEEKDAYS as $day => $names) {
        $o .= '<label class="chip"><input type="checkbox" name="days[]" value="' . $day . '"' . (in_array($day, $chosen, true) ? ' checked' : '') . '><span>'
            . e($names[lang() === 'en' ? 1 : 0]) . '</span></label>';
    }
    $o .= '</div></fieldset><label>' . e(t('channels_time')) . '<input type="time" name="time" value="' . e($slots[0]['time']) . '" required></label>';
    $site = (string)config('site_url', '');
    $siteOk = preg_match('~^https://~i', $site) === 1;
    $o .= '<h2 class="group">' . e(t('channels_networks')) . '</h2><p class="meta">' . e(t('channels_site', ['address' => $siteOk ? $site : '–'])) . '</p>'
        . ($siteOk ? '' : '<p class="hint">' . e(t('channels_site_missing')) . '</p>');
    $connected = channel_connected('pixelfed');
    $o .= '<label class="check"><input type="checkbox" name="pixelfed_enabled" value="1"' . (setting('pixelfed_enabled') === '1' && $connected ? ' checked' : '')
        . ($connected && $siteOk ? '' : ' disabled') . '> Pixelfed</label><p class="meta">'
        . e($connected ? t('channels_pixelfed_connected', ['account' => setting('pixelfed_account'), 'server' => (string)parse_url(setting('pixelfed_server'), PHP_URL_HOST)])
            : t('channels_not_connected')) . '</p>'
        . channel_failures() . '<button>' . e(t('save')) . '</button></form>';
    page(t('channels'), $o, area: '/settings');
}

/** Posts that did not go out or could not be deleted yet, for the Kanäle page. */
function channel_failures(): string
{
    $rows = db()->query("SELECT c.*, e.public_no FROM channel_posts c LEFT JOIN entries e ON e.id = c.entry_id
        WHERE c.last_error <> '' AND c.state IN ('waiting', 'failed', 'delete') ORDER BY c.id DESC LIMIT 10")->fetchAll();
    if (!$rows) {
        return '';
    }
    $o = '<p class="hint">' . e(t('channels_failures')) . '</p><ul>';
    foreach ($rows as $row) {
        $o .= '<li>' . e(t('public_number', ['n' => $row['public_no'] ?? '?']) . ': ' . t('channel_state_' . $row['state']) . ' (' . $row['last_error'] . ')') . '</li>';
    }
    return $o . '</ul>';
}

/** State of the Kanäle settings for the settings list. */
function channels_state(): array
{
    return [queue_enabled() ? slots_label() : t('channels_state_off'), false];
}
