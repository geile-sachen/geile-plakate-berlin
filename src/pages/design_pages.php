<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
//
// All building blocks of the private app on one page (spec: admin-interface).
// It uses the same classes as the real pages, so it cannot show an old state.

declare(strict_types=1);

function page_design(): void
{
    require_login();
    $block = static fn(string $id, string $title, string $body, string $hint = ''): string =>
        '<section class="sample" id="' . $id . '"><h2>' . e(t($title)) . '</h2>' . ($hint !== '' ? '<p class="meta">' . e(t($hint)) . '</p>' : '')
        . $body . '</section>';

    $colours = '<ul class="swatches">';
    foreach (['ink', 'paper', 'soft', 'line', 'field', 'muted', 'error', 'hint', 'ok'] as $name) {
        $colours .= '<li><i class="' . $name . '"></i>' . e(t('colour_' . $name)) . '</li>';
    }
    $type = '';
    foreach (['title' => '24', 'large' => '20', 'text' => '16', 'small' => '14'] as $name => $px) {
        $type .= '<p class="type-' . $name . '">' . e(t('type_' . $name)) . ' · ' . $px . '</p>';
    }
    $spaces = '<ul class="spaces">';
    foreach ([4, 8, 12, 16, 24, 40] as $i => $px) {
        $spaces .= '<li><i class="s' . ($i + 1) . '"></i>' . $px . '</li>';
    }
    $buttons = '<p class="actions"><button type="button">' . e(t('design_main')) . '</button>'
        . '<button type="button" class="secondary">' . e(t('design_secondary')) . '</button>'
        . '<button type="button" class="danger">' . e(t('delete')) . '</button></p>'
        . '<p class="actions"><button type="button" class="secondary small">' . e(t('design_small')) . '</button>'
        . '<button type="button" disabled>' . e(t('design_locked')) . '</button>'
        . '<button type="button" class="busy" disabled>' . e(t('ai_busy')) . '</button>'
        . '<button type="button" class="link">' . e(t('design_link')) . '</button></p>';
    $fields = '<div class="stack"><label>' . e(t('field_title')) . '<input value="Nacht 1"><small>' . e(t('ai_version', ['text' => 'NACHT 1'])) . '</small></label>'
        . '<label>' . e(t('design_choice')) . '<select><option>Clubnacht</option><option>Festival</option></select></label>'
        . '<label>' . e(t('field_poster_text')) . '<textarea rows="3">Einlass 22 Uhr, Hinterhof</textarea></label>'
        . '<label class="check"><input type="checkbox" checked> ' . e(t('design_check')) . '</label></div>';
    $chip = static fn(string $text, bool $on, bool $ai): string => '<label class="chip' . ($ai ? ' ai' : '') . '"><input type="checkbox"'
        . ($on ? ' checked' : '') . '><span>' . e(t($text)) . ($ai ? ' <i>AI</i>' : '') . '</span></label>';
    $fields .= '<p class="search"><input type="search" aria-label="' . e(t('search')) . '" placeholder="' . e(t('search_hint')) . '">'
        . '<button type="button" class="secondary small">' . e(t('search')) . '</button></p>';
    $tags = '<div class="chips">' . $chip('design_tag_off', false, false) . $chip('design_tag_on', true, false)
        . $chip('design_tag_ai', true, true) . $chip('design_tag_ai_off', false, true) . '</div>';
    $picture = static fn(string $colour): string => '<b class="picture ' . $colour . '"></b>';
    $tiles = '<ul class="grid"><li>' . $picture('yellow') . '<span>Nacht 1</span></li>'
        . '<li><a>' . $picture('orange') . '<b class="badge">' . e(t('series')) . ' 1/3</b><span>' . e(t('design_tile_motif')) . '</span></a></li>'
        . '<li class="stacked">' . $picture('blue') . '<span>' . e(t('series')) . '</span><span>' . e(series_progress(3, 3, 0)) . '</span></li></ul>';
    $messages = '<p class="flash">' . e(t('saved')) . '</p><p class="hint">' . e(t('design_message_hint')) . '</p>'
        . '<p class="error">' . e(t('design_message_error')) . '</p>';
    $messages .= '<p class="state"><strong>' . e(t('state_done')) . '</strong><span>' . e(t('state_done_note')) . '</span></p>';
    $progress = '<progress max="16" value="6" aria-label="' . e(t('design_progress')) . '"></progress><ul class="queue">'
        . '<li class="ok"><span>IMG_0412.jpg</span><span class="status">' . e(t('upload_done')) . '</span></li>'
        . '<li><span>IMG_0413.jpg</span><span class="status">' . e(t('upload_waiting')) . '</span></li>'
        . '<li class="failed"><span>IMG_0414.jpg</span><span class="status">' . e(t('upload_failed')) . '</span></li></ul>';
    $lists = '<details open><summary>' . e(t('design_open_me')) . '</summary><dl class="facts"><dt>' . e(t('field_title')) . '</dt><dd>Nacht 1</dd><dt>'
        . e(t('place')) . '</dt><dd>Reuterplatz (Neukölln)</dd></dl></details><details><summary>' . e(t('design_open_me')) . '</summary><p>…</p></details>';
    $lists .= '<h2 class="group">' . e(t('settings_you')) . '</h2><ul class="rows"><li><a><b>' . e(t('backup')) . '</b><span>'
        . e(t('state_last', ['date' => '28.12.'])) . '</span></a></li><li><a><b>' . e(t('ai_suggestions')) . '</b><span class="hint">'
        . e(t('ai_state_stopped')) . '</span></a></li></ul>';
    $lists .= '<ol class="planned"><li><span class="picture yellow"></span><div><p><strong>' . e(t('design_planned_date')) . '</strong> <small>'
        . e(t('planned_pinned')) . '</small></p><p><a href="/planned">Nacht 1</a></p></div></li></ol>';

    page(t('design'), '<p class="back-link"><a href="/settings">← ' . e(t('settings')) . '</a></p><h1>' . e(t('design')) . '</h1><p>' . e(t('design_intro')) . '</p>'
        . $block('header', 'design_header', '', 'design_header_hint')
        . $block('colours', 'design_colours', $colours . '</ul>', 'design_colours_hint')
        . $block('type', 'design_type', $type)
        . $block('spacing', 'design_spacing', $spaces . '</ul>')
        . $block('buttons', 'design_buttons', $buttons, 'design_buttons_hint')
        . $block('fields', 'design_fields', $fields)
        . $block('tags', 'tags', $tags)
        . $block('tiles', 'design_tiles', $tiles)
        . $block('messages', 'design_messages', $messages)
        . $block('progress', 'design_progress', $progress)
        . $block('lists', 'design_lists', $lists));
}
