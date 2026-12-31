<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
//
// Finished posters: the Collection and the page of one poster (spec: poster-collection).

declare(strict_types=1);

function page_collection(): void
{
    require_login();
    $tags = array_values(array_filter(array_map('intval', (array)($_GET['tag'] ?? []))));
    $search = is_string($_GET['q'] ?? null) ? trim($_GET['q']) : '';
    $state = is_string($_GET['state'] ?? null) && isset(POSTER_STATES[$_GET['state']]) ? $_GET['state'] : '';
    $address = static fn(array $query): string => '/collection' . ($query ? '?' . http_build_query($query) : '');
    $query = array_filter(['q' => $search, 'tag' => $tags]);

    $counts = [];
    foreach (['', ...array_keys(POSTER_STATES)] as $each) {
        $counts[$each] = count_posters('tagged', $tags, $search, $each);
    }
    $o = flash() . '<h1>' . e(t('collection')) . ' (' . $counts[$state] . ')</h1><form method="get" action="/collection">'
        . ($state !== '' ? '<input type="hidden" name="state" value="' . $state . '">' : '')
        . '<div class="search"><input type="search" name="q" value="' . e($search) . '" placeholder="' . e(t('search_hint')) . '" aria-label="' . e(t('search')) . '">'
        . '<button class="secondary small">' . e(t('search')) . '</button></div><div class="chips states">';
    foreach ($counts as $each => $count) {
        $o .= '<a class="chip" href="' . e($address($query + ($each !== '' ? ['state' => $each] : []))) . '"' . ($each === $state ? ' aria-current="true"' : '') . '><span>'
            . e(t('state_' . ($each ?: 'all'))) . ' <small>' . $count . '</small></span></a>';
    }
    $o .= '</div>' . tag_filter($tags) . '</form>';

    $query += $state !== '' ? ['state' => $state] : [];
    if ($counts[$state] === 0 && $query) {
        $o .= '<p>' . e(t('search_nothing')) . ' <a href="/collection">' . e(t('show_all')) . '</a></p>';
    } else {
        $page = list_page($counts[$state]);
        $o .= poster_grid(list_posters('tagged', $tags, $page, $search, $state)) . pager('/collection', $query, $page, $counts[$state]);
    }
    page(t('collection'), $o);
}

/** The list had this address before 2026-12-27. */
function page_old_tagged(): void
{
    $query = http_build_query($_GET);
    redirect('/collection' . ($query !== '' ? '?' . $query : ''));
}

/** @param list<int> $selected */
function tag_filter(array $selected): string
{
    $o = '<details class="filter"' . ($selected ? ' open' : '') . '><summary>' . e(t('filter')) . '</summary>';
    // Retired tags still on posters stay in the filter, so those posters can be found and given a new tag.
    foreach (vocabulary(true) as $f) {
        // A dropped group (no active tag left) is not offered at all.
        if (!array_filter($f['tags'], fn($t) => $t['retired_at'] === null)) {
            continue;
        }
        $used = array_filter($f['tags'], fn($t) => (int)$t['uses'] > 0);
        if (!$used) {
            continue;
        }
        $o .= '<fieldset><legend>' . e(family_name($f)) . '</legend><div class="chips">';
        foreach ($used as $t) {
            $o .= '<label class="chip"><input type="checkbox" name="tag[]" value="' . (int)$t['id'] . '"'
                . (in_array((int)$t['id'], $selected, true) ? ' checked' : '') . '><span>' . e(tag_name($t))
                . ($t['retired_at'] ? ' <em>(' . e(t('retired_short')) . ')</em>' : '') . ' <small>' . (int)$t['uses'] . '</small></span></label>';
        }
        $o .= '</div></fieldset>';
    }
    return $o . '<p class="actions"><button>' . e(t('filter_apply')) . '</button><a class="button secondary" href="/collection">' . e(t('filter_reset')) . '</a></p></details>';
}

/** The page of a poster that has been reviewed. */
function show_finished_poster(array $p): void
{
    $id = (int)$p['id'];
    $facts = poster_public_facts($p, lang());
    $large = poster_file($id, 'large');
    $vocab = vocabulary();
    $tagState = poster_tag_state($id);
    $tags = [];
    foreach ($vocab as $f) {
        foreach ($f['tags'] as $t) {
            if ($tagState[(int)$t['id']]['confirmed'] ?? false) {
                $tags[] = tag_name($t);
            }
        }
    }
    $rows = [
        'designers' => implode(', ', array_column($facts['designers'], 'name')),
        'place' => $facts['place'] ? place_label($p) : '',
        'date_photographed' => (string)$facts['date'],
        'field_dates' => (string)$p['dates'],
        'field_venue' => (string)$p['venue'],
        'clients' => implode(', ', array_column($facts['clients'], 'name')),
        'tags' => implode(', ', $tags),
        'note_de' => (string)$p['note_de'],
        'note_en' => (string)$p['note_en'],
    ];
    $needed = ['field_title' => $facts['title'], 'field_alt_text' => $facts['alt_text']] + $rows;
    $missing = array_filter(['field_title', 'designers', 'place', 'date_photographed', 'field_alt_text'], static fn($name) => $needed[$name] === '');

    $o = flash() . '<p class="back-link"><a href="/collection">← ' . e(t('collection')) . '</a></p><h1>' . e(poster_name($p)) . '</h1>'
        . state_box($p) . '<div class="show">'
        . ($large ? '<a class="enlarge" href="/file/' . e($large['storage_key']) . '" title="' . e(t('enlarge')) . '"><img class="poster" src="/file/'
            . e($large['storage_key']) . '" alt="' . e($facts['alt_text'] ?: t('enlarge')) . '"></a>' : '') . '<div><dl class="facts">';
    foreach (array_filter($rows, static fn($value) => $value !== '') as $name => $value) {
        $o .= '<dt>' . e(t($name)) . '</dt><dd>' . e($value) . '</dd>';
    }
    $o .= '</dl>' . ($missing ? '<p class="meta">' . e(t('still_missing', ['facts' => implode(', ', array_map(t(...), $missing))])) . '</p>' : '');
    if ($hints = $p['reviewed_at'] !== null ? rule_hints($id, $vocab) : []) {
        $o .= '<p class="hint">' . e(t('rule_hint')) . ': ' . e(implode(', ', array_map('family_name', $hints))) . '</p>';
    }
    if ($retired = retired_tags_on_poster($id)) {
        $o .= '<p class="hint">' . e(t('retired_on_poster', ['tags' => implode(', ', array_map('tag_name', array_merge(...array_values($retired))))])) . '</p>';
    }
    // A motif is published on the page of its series.
    $publish = $p['series_id'] === null && !$p['is_public'];
    $o .= '<p class="actions">' . ($publish ? '<a class="button" href="/poster/' . $id . '/publish">' . e(t('publish_open')) . '</a>' : '')
        . '<a class="button' . ($publish ? ' secondary' : '') . '" href="/poster/' . $id . '/edit">' . e(t('edit')) . '</a>'
        . ($p['series_id'] !== null ? series_button($p) : '')
        . '<button form="suggest" class="secondary" data-busy="' . e(t('ai_busy')) . '">' . e(t('ai_request')) . '</button></p>'
        . '<form method="post" action="/poster/' . $id . '/suggest" id="suggest">' . csrf_field() . '</form>'
        . '<script src="' . e(asset('busy.js')) . '" defer></script>' . more_actions($p) . '</div></div>' . poster_viewer();
    page(poster_name($p), $o, true, '/collection');
}

/** Where a finished poster stands. */
function state_box(array $p): string
{
    $state = poster_state((int)$p['is_public'], (int)$p['public_no']);
    $published = $p['published_at'] !== null ? date('Y-m-d', (int)strtotime($p['published_at'] . ' UTC')) : null;
    return '<p class="state"><strong>' . e(t('state_' . $state)) . '</strong><span>'
        . e(t('state_' . $state . '_note', ['n' => $p['public_no'], 'date' => $published !== null ? format_date($published, lang()) : '–'])) . '</span></p>';
}

/** What is rarely needed on the page of a poster. */
function more_actions(array $p): string
{
    $id = (int)$p['id'];
    $link = static fn(string $page, string $text): string => '<a class="button secondary" href="/poster/' . $id . '/' . $page . '">' . e(t($text)) . '</a>';
    return '<details><summary>' . e(t('more_actions')) . '</summary><p class="actions">'
        . ($p['series_id'] === null || $p['status'] !== 'tagged' ? series_button($p) : '')
        . $link('replace', 'replace_image') . $link('original', 'download_original') . '</p>'
        . ($p['is_public'] && $p['series_id'] === null ? '<form method="post" action="/poster/' . $id . '/take-down">' . csrf_field() . take_down_posts_field($p)
            . '<button class="secondary">' . e(t('take_down')) . '</button></form>' : '')
        . '<form method="post" action="/poster/' . $id . '/delete" class="danger">' . csrf_field()
        . '<label class="check"><input type="checkbox" name="confirm" value="1" required> ' . e(t('delete_confirm')) . '</label>'
        . '<button class="danger">' . e(t('delete')) . '</button></form></details>';
}

/** Full screen view for the link with the class "enlarge". */
function poster_viewer(): string
{
    return '<dialog class="viewer" aria-label="' . e(t('enlarge')) . '"><img alt="" draggable="false"><button type="button" class="close" aria-label="'
        . e(t('close')) . '">×</button></dialog><script src="' . e(asset('viewer.js')) . '" defer></script>';
}
