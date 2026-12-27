<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
//
// The owner's pages for publishing (spec: poster-publishing).

declare(strict_types=1);

/** What visitors will see and what is missing, with the button to publish. A series is published as a whole. */
function page_poster_publish(int $id): void
{
    require_login();
    $error = '';
    $poster = find_poster($id) ?? error_page(404, 'Not found');
    $back = '/poster/' . $id . ($poster['series_id'] !== null ? '/series' : '');
    if (is_post()) {
        require_csrf();
        // Making the images of a long series takes a while.
        @set_time_limit(150);
        try {
            $number = publish_poster($id);
            $poster = find_poster($id);
            flash($poster['series_id'] !== null
                ? t('publish_series_done', ['numbers' => implode(', ', array_column(series_motifs($poster), 'public_no'))])
                : t('publish_done', ['n' => $number]));
            redirect($back);
        } catch (PublishError $e) {
            $error = $e->getMessage();
            http_response_code(422);
        }
    }
    $motifs = series_motifs($poster) ?: [$poster];
    $isSeries = count($motifs) > 1;
    $o = '<p class="back-link"><a href="' . $back . '">← ' . e(t($isSeries ? 'publish_back_series' : 'publish_back')) . '</a></p>'
        . '<h1>' . e(t($isSeries ? 'publish_series' : 'publish')) . '</h1>'
        . ($error !== '' ? '<p class="error" role="alert">' . e($error) . '</p>' : '');
    $unfinished = array_filter($motifs, static fn($m) => $m['status'] !== 'tagged');
    if ($unfinished) {
        $message = t($isSeries ? 'publish_series_unfinished' : 'publish_not_reviewed');
        page(t('publish'), $o . ($error === '' ? '<p class="hint">' . e($message) . '</p>' : '') . ($isSeries ? '<ul>' . implode('', array_map(static fn($m) => '<li><a href="/poster/' . (int)$m['id'] . '">'
            . e(poster_name($m)) . '</a></li>', $unfinished)) . '</ul>' : ''));
        return;
    }
    // Motifs that are public already need no check; a single poster can always be looked at.
    $new = $isSeries ? array_filter($motifs, static fn($m) => !$m['is_public']) : $motifs;
    if (!$new) {
        page(t('publish'), $o . '<p class="hint">' . e(t('publish_series_complete')) . '</p>');
        return;
    }
    $o .= '<p>' . e(t('publish_preview')) . '</p>';
    foreach ($new as $i => $motif) {
        $o .= ($isSeries ? '<h2>' . e(t('motif_of', ['n' => $i + 1, 'total' => count($motifs)])) . '</h2>' : '') . publish_preview($motif);
    }
    page(t('publish'), $o . '<p class="meta">' . e(t('publish_hidden_site')) . '</p>'
        . '<form method="post" action="/poster/' . $id . '/publish">' . csrf_field()
        . '<button>' . e(t($isSeries ? 'publish_series' : 'publish')) . '</button></form>');
}

/** One poster as visitors will see it, and what it lacks. */
function publish_preview(array $poster): string
{
    $facts = poster_public_facts($poster, lang());
    $rows = [
        'field_title' => $facts['title'],
        'designers' => implode(', ', array_column($facts['designers'], 'name')),
        'place' => $facts['place'] ? $facts['place']['name'] . ', ' . $facts['place']['ortsteil'] : '',
        'date_photographed' => (string)$facts['date'],
        'tags' => implode(', ', array_column($facts['tags'], 'name')),
        'field_alt_text' => $facts['alt_text'],
    ];
    $missing = array_keys(array_filter($rows, static fn($value) => $value === ''));
    $rows['field_title'] = $rows['field_title'] ?: t('untitled');
    $large = poster_file((int)$poster['id'], 'large');
    $o = ($large ? '<img class="poster" src="/file/' . e($large['storage_key']) . '" alt="' . e($facts['alt_text']) . '">' : '')
        . '<dl class="facts">';
    foreach (array_filter($rows, static fn($value) => $value !== '') as $name => $value) {
        $o .= '<dt>' . e(t($name)) . '</dt><dd>' . e($value) . '</dd>';
    }
    $o .= '</dl>';
    if ($missing) {
        $o .= '<p>' . e(t('publish_missing')) . '</p><ul class="missing"><li>'
            . implode('</li><li>', array_map(static fn($name) => e(t($name)), $missing)) . '</li></ul>';
    }
    return $o . (is_recent_photo($poster) ? '<p class="hint recent">' . e(t('publish_recent')) . '</p>' : '');
}

function page_poster_take_down(int $id): void
{
    require_login();
    if (!is_post()) {
        error_page(405, 'Method not allowed');
    }
    require_csrf();
    $poster = find_poster($id) ?? error_page(404, 'Not found');
    take_down_poster($id);
    flash(t($poster['series_id'] !== null ? 'take_down_series_done' : 'take_down_done'));
    redirect('/poster/' . $id . ($poster['series_id'] !== null ? '/series' : ''));
}

/** Publishing part of the poster page; empty until the poster is reviewed. A motif is published on the page of its series. */
function publishing_box(array $poster): string
{
    if ($poster['status'] !== 'tagged') {
        return '';
    }
    $number = $poster['public_no'] === null ? ''
        : t($poster['is_public'] ? 'published_as' : 'taken_down', ['n' => $poster['public_no']]);
    if ($poster['series_id'] !== null) {
        return $number !== '' ? '<p class="meta">' . e($number) . '</p>' : '';
    }
    $id = (int)$poster['id'];
    return $poster['is_public']
        ? '<form method="post" action="/poster/' . $id . '/take-down" class="actions">' . csrf_field()
            . '<span>' . e($number) . '</span><button class="secondary small">' . e(t('take_down')) . '</button></form>'
        : '<p class="actions"><a class="button" href="/poster/' . $id . '/publish">' . e(t('publish_open')) . '</a>'
            . ($number !== '' ? ' <span class="meta">' . e($number) . '</span>' : '') . '</p>';
}

/** Progress of a series, and publishing or taking it down once possible. */
function series_publishing_box(int $id, array $motifs): string
{
    [$size, $ready, $public] = [count($motifs), count(array_filter($motifs, static fn($m) => $m['status'] === 'tagged')),
        count(array_filter($motifs, static fn($m) => $m['is_public']))];
    $o = '<p><strong>' . e(series_progress($size, $ready, $public)) . '</strong></p>';
    if ($ready < $size) {
        $o .= '<p class="hint">' . e(t('publish_series_unfinished')) . '</p>';
    } elseif ($public < $size) {
        $o .= '<p><a class="button" href="/poster/' . $id . '/publish">' . e(t('publish_series')) . ' …</a></p>';
    }
    if ($public > 0) {
        $o .= '<form method="post" action="/poster/' . $id . '/take-down">' . csrf_field()
            . '<button class="secondary small">' . e(t('take_down_series')) . '</button></form>';
    }
    return $o;
}

/** "4 motifs, 3 done", or how many of them are public. */
function series_progress(int $size, int $ready, int $public): string
{
    $parts = [t('motifs', ['n' => $size])];
    if ($ready < $size) {
        $parts[] = t('motifs_done', ['n' => $ready]);
    }
    if ($public > 0) {
        $parts[] = $public === $size ? t('motifs_all_public') : t('motifs_public', ['n' => $public]);
    } elseif ($ready === $size) {
        $parts[] = t('motifs_all_done');
    }
    return implode(', ', $parts);
}
