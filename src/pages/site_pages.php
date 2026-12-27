<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
//
// What the owner sets for the public website (spec: public-website).

declare(strict_types=1);

const LEGAL_TEXTS = ['imprint_de', 'imprint_en', 'privacy_de', 'privacy_en'];
const LEGAL_TEXT_MAX = 15000;

function page_site_settings(): void
{
    require_login();
    if (is_post()) {
        require_csrf();
        foreach (LEGAL_TEXTS as $name) {
            if (is_string($_POST[$name] ?? null)) {
                save_setting($name, mb_substr(trim(str_replace("\r\n", "\n", $_POST[$name])), 0, LEGAL_TEXT_MAX));
            }
        }
        flash(t('saved'));
        redirect('/settings/site');
    }
    $o = flash() . '<p class="back-link"><a href="/settings">← ' . e(t('settings')) . '</a></p><h1>' . e(t('legal_texts')) . '</h1><p>' . e(t('legal_texts_hint'))
        . '</p><form method="post" action="/settings/site" class="stack">' . csrf_field();
    foreach (LEGAL_TEXTS as $name) {
        $o .= '<label>' . e(t($name)) . '<textarea name="' . $name . '" rows="10" maxlength="' . LEGAL_TEXT_MAX . '">' . e(setting($name)) . '</textarea></label>';
    }
    page(t('legal_texts'), $o . '<button>' . e(t('save')) . '</button></form>');
}
