<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
//
// The owner's pages for publishing (spec: poster-publishing).

declare(strict_types=1);

/** What visitors will see and what is missing, with the button to publish. */
function page_poster_publish(int $id): void
{
    require_login();
    $error = '';
    if (is_post()) {
        require_csrf();
        find_poster($id) ?? error_page(404, 'Not found');
        try {
            flash(t('publish_done', ['n' => publish_poster($id)]));
            redirect('/poster/' . $id);
        } catch (PublishError $e) {
            $error = $e->getMessage();
            http_response_code(422);
        }
    }
    $poster = find_poster($id) ?? error_page(404, 'Not found');
    $o = '<p><a href="/poster/' . $id . '">← ' . e(t('publish_back')) . '</a></p><h1>' . e(t('publish')) . '</h1>'
        . ($error !== '' ? '<p class="error" role="alert">' . e($error) . '</p>' : '');
    if ($poster['status'] !== 'tagged') {
        page(t('publish'), $o . ($error === '' ? '<p class="hint">' . e(t('publish_not_reviewed')) . '</p>' : ''));
        return;
    }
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
    $large = poster_file($id, 'large');
    $o .= '<p>' . e(t('publish_preview')) . '</p>'
        . ($large ? '<img class="poster" src="/file/' . e($large['storage_key']) . '" alt="' . e($facts['alt_text']) . '">' : '')
        . '<dl class="facts">';
    foreach (array_filter($rows, static fn($value) => $value !== '') as $name => $value) {
        $o .= '<dt>' . e(t($name)) . '</dt><dd>' . e($value) . '</dd>';
    }
    $o .= '</dl>';
    if ($missing) {
        $o .= '<p>' . e(t('publish_missing')) . '</p><ul class="missing"><li>'
            . implode('</li><li>', array_map(static fn($name) => e(t($name)), $missing)) . '</li></ul>';
    }
    if (is_recent_photo($poster)) {
        $o .= '<p class="hint recent">' . e(t('publish_recent')) . '</p>';
    }
    page(t('publish'), $o . '<p class="meta">' . e(t('publish_hidden_site')) . '</p>'
        . '<form method="post" action="/poster/' . $id . '/publish">' . csrf_field() . '<button>' . e(t('publish')) . '</button></form>');
}

function page_poster_take_down(int $id): void
{
    require_login();
    if (!is_post()) {
        error_page(405, 'Method not allowed');
    }
    require_csrf();
    find_poster($id) ?? error_page(404, 'Not found');
    take_down_poster($id);
    flash(t('take_down_done'));
    redirect('/poster/' . $id);
}

/** Publishing part of the poster page; empty until the poster is reviewed. */
function publishing_box(array $poster): string
{
    if ($poster['status'] !== 'tagged') {
        return '';
    }
    $id = (int)$poster['id'];
    if (!$poster['is_public']) {
        return '<p class="actions"><a class="button" href="/poster/' . $id . '/publish">' . e(t('publish_open')) . '</a>'
            . ($poster['public_no'] !== null ? ' <span class="meta">' . e(t('taken_down', ['n' => $poster['public_no']])) . '</span>' : '') . '</p>';
    }
    return '<form method="post" action="/poster/' . $id . '/take-down" class="actions">' . csrf_field()
        . '<span>' . e(t('published_as', ['n' => $poster['public_no']])) . '</span>'
        . '<button class="secondary small">' . e(t('take_down')) . '</button></form>';
}
