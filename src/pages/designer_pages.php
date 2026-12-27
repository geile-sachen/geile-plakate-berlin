<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
//
// Names and links of designers and organisers (spec: designer-credits).

declare(strict_types=1);

function page_designers(): void { page_credits('designers'); }
function page_designer(int $id): void { page_credit('designers', $id); }
function page_organisers(): void { page_credits('organisers'); }
function page_organiser(int $id): void { page_credit('organisers', $id); }

function page_credits(string $kind): void
{
    require_login();
    $o = '<h1>' . e(t($kind)) . '</h1><p>' . e(t($kind . '_intro')) . '</p>';
    $records = list_credits($kind);
    if (!$records) {
        $o .= '<p>' . e(t('list_empty')) . '</p>';
    } else {
        $o .= '<table class="vocab"><tr><th>' . e(t('designer_name')) . '</th><th>' . e(t('uses')) . '</th></tr>';
        foreach ($records as $d) {
            $o .= '<tr><td><a href="/' . $kind . '/' . (int)$d['id'] . '">' . e($d['name']) . '</a>'
                . ($d['url'] !== '' ? '<br><small>' . e($d['url']) . '</small>' : '') . '</td><td>' . (int)$d['posters'] . '</td></tr>';
        }
        $o .= '</table>';
    }
    page(t($kind), flash() . $o);
}

function page_credit(string $kind, int $id): void
{
    require_login();
    $record = find_credit($kind, $id) ?? error_page(404, 'Not found');
    $error = null;
    if (is_post()) {
        require_csrf();
        $record['name'] = (string)($_POST['name'] ?? '');
        $record['url'] = (string)($_POST['url'] ?? '');
        $error = update_credit($kind, $id, $record['name'], $record['url']);
        if ($error === null) {
            flash(t('saved'));
            redirect('/' . $kind);
        }
        http_response_code(422);
    }
    page(t($kind), '<p class="back-link"><a href="/' . $kind . '">← ' . e(t($kind)) . '</a></p><h1>' . e(find_credit($kind, $id)['name']) . '</h1>'
        . ($error !== null ? '<p class="error" role="alert">' . e($error) . '</p>' : '')
        . '<form method="post" action="/' . $kind . '/' . $id . '" class="stack">' . csrf_field()
        . '<label>' . e(t('designer_name')) . '<input name="name" maxlength="190" value="' . e($record['name']) . '" required></label>'
        . '<label>' . e(t('designer_link')) . '<input name="url" inputmode="url" maxlength="500" value="' . e($record['url']) . '"></label>'
        . '<button>' . e(t('save')) . '</button></form>');
}

/** Fields for the review page: one per designer and two empty ones. */
function designer_fields(int $posterId): string
{
    return credit_fields('designers', array_column(poster_designers($posterId), 'name'), t('designer_name'));
}

/** Fields for the review page: one per organiser and an empty one. */
function organiser_fields(int $posterId): string
{
    return credit_fields('organisers', organiser_names($posterId), t('field_organiser'));
}

/** @param list<string> $names */
function credit_fields(string $kind, array $names, string $label): string
{
    $o = '<fieldset><legend>' . e(t($kind)) . '</legend><div class="stack">';
    $empty = $kind === 'designers' ? ['', ''] : [''];
    foreach (array_slice([...$names, ...$empty], 0, MAX_DESIGNERS) as $i => $name) {
        $o .= '<input name="' . $kind . '[' . $i . ']" list="' . $kind . '" autocomplete="off" maxlength="190" aria-label="'
            . e($label . ' ' . ($i + 1)) . '" value="' . e($name) . '">';
    }
    $o .= '<datalist id="' . $kind . '">';
    foreach (list_credits($kind) as $d) {
        $o .= '<option value="' . e($d['name']) . '">';
    }
    return $o . '</datalist><small class="meta">' . e(t($kind . '_hint')) . ' <a href="/' . $kind . '">' . e(t('designers_edit')) . '</a></small></div></fieldset>';
}
