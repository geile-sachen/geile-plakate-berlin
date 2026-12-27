<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
//
// Names and links of designers (spec: designer-credits).

declare(strict_types=1);

function page_designers(): void
{
    require_login();
    $o = '<h1>' . e(t('designers')) . '</h1><p>' . e(t('designers_intro')) . '</p>';
    $designers = list_designers();
    if (!$designers) {
        $o .= '<p>' . e(t('list_empty')) . '</p>';
    } else {
        $o .= '<table class="vocab"><tr><th>' . e(t('designer_name')) . '</th><th>' . e(t('uses')) . '</th></tr>';
        foreach ($designers as $d) {
            $o .= '<tr><td><a href="/designers/' . (int)$d['id'] . '">' . e($d['name']) . '</a>'
                . ($d['url'] !== '' ? '<br><small>' . e($d['url']) . '</small>' : '') . '</td><td>' . (int)$d['posters'] . '</td></tr>';
        }
        $o .= '</table>';
    }
    page(t('designers'), flash() . $o);
}

function page_designer(int $id): void
{
    require_login();
    $designer = find_designer($id) ?? error_page(404, 'Not found');
    $error = null;
    if (is_post()) {
        require_csrf();
        $designer['name'] = (string)($_POST['name'] ?? '');
        $designer['url'] = (string)($_POST['url'] ?? '');
        $error = update_designer($id, $designer['name'], $designer['url']);
        if ($error === null) {
            flash(t('saved'));
            redirect('/designers');
        }
        http_response_code(422);
    }
    page(t('designers'), '<p class="back-link"><a href="/designers">← ' . e(t('designers')) . '</a></p><h1>' . e(find_designer($id)['name']) . '</h1>'
        . ($error !== null ? '<p class="error" role="alert">' . e($error) . '</p>' : '')
        . '<form method="post" action="/designers/' . $id . '" class="stack">' . csrf_field()
        . '<label>' . e(t('designer_name')) . '<input name="name" maxlength="190" value="' . e($designer['name']) . '" required></label>'
        . '<label>' . e(t('designer_link')) . '<input name="url" inputmode="url" maxlength="500" value="' . e($designer['url']) . '"></label>'
        . '<button>' . e(t('save')) . '</button></form>');
}

/** Fields for the review page: one per designer and two empty ones. */
function designer_fields(int $posterId): string
{
    $names = array_column(poster_designers($posterId), 'name');
    $o = '<fieldset><legend>' . e(t('designers')) . '</legend><div class="stack">';
    foreach (array_slice([...$names, '', ''], 0, MAX_DESIGNERS) as $i => $name) {
        $o .= '<input name="designers[' . $i . ']" list="designers" autocomplete="off" maxlength="190" aria-label="'
            . e(t('designer_name') . ' ' . ($i + 1)) . '" value="' . e($name) . '">';
    }
    $o .= '<datalist id="designers">';
    foreach (list_designers() as $d) {
        $o .= '<option value="' . e($d['name']) . '">';
    }
    return $o . '</datalist><small class="meta">' . e(t('designers_hint')) . ' <a href="/designers">' . e(t('designers_edit')) . '</a></small></div></fieldset>';
}
