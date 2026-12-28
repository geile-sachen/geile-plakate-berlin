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
    $error = '';
    $state = site_state();
    if (is_post()) {
        require_csrf();
        foreach (LEGAL_TEXTS as $name) {
            if (is_string($_POST[$name] ?? null)) {
                save_setting($name, mb_substr(trim(str_replace("\r\n", "\n", $_POST[$name])), 0, LEGAL_TEXT_MAX));
            }
        }
        if (is_string($_POST['contact_email'] ?? null)) {
            $contact = trim($_POST['contact_email']);
            save_setting('contact_email', filter_var($contact, FILTER_VALIDATE_EMAIL) ? $contact : '');
        }
        $wanted = in_array($_POST['site_state'] ?? null, SITE_STATES, true) ? $_POST['site_state'] : $state;
        // Visitors may only see the site once imprint and privacy notice exist in both languages.
        $missing = $wanted === 'hidden' ? [] : array_values(array_filter(LEGAL_TEXTS, static fn($name) => setting($name) === ''));
        if ($missing) {
            $error = '<p class="error" role="alert">' . e(t('site_texts_missing', ['texts' => implode(', ', array_map(t(...), $missing))])) . '</p>';
            $state = $wanted;
            http_response_code(422);
        } else {
            save_setting('site_state', $wanted);
            flash(t('saved'));
            redirect('/settings/site');
        }
    }
    $o = flash() . $error . '<p class="back-link"><a href="/settings">← ' . e(t('settings')) . '</a></p><h1>' . e(t('website')) . '</h1>'
        . '<form method="post" action="/settings/site" class="stack">' . csrf_field() . '<fieldset><legend>' . e(t('site_state')) . '</legend>';
    foreach (SITE_STATES as $option) {
        $o .= '<label class="choice"><input type="radio" name="site_state" value="' . $option . '"' . ($option === $state ? ' checked' : '') . '> '
            . e(t('site_state_' . $option)) . '</label>';
    }
    $o .= '</fieldset><label>' . e(t('contact_email')) . '<input type="email" name="contact_email" value="' . e(setting('contact_email')) . '"></label>'
        . '<p class="hint">' . e(t('contact_email_hint')) . '</p><h2>' . e(t('legal_texts')) . '</h2><p class="hint">' . e(t('legal_texts_hint')) . '</p>';
    foreach (LEGAL_TEXTS as $name) {
        $o .= '<label>' . e(t($name)) . '<textarea name="' . $name . '" rows="10" maxlength="' . LEGAL_TEXT_MAX . '">' . e(setting($name)) . '</textarea></label>';
    }
    page(t('website'), $o . '<button>' . e(t('save')) . '</button></form>', area: '/settings');
}
