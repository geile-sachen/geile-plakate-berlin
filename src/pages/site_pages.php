<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
//
// What the owner sets for the public website (spec: public-website).

declare(strict_types=1);

const LEGAL_TEXTS = ['imprint_de', 'imprint_en', 'privacy_de', 'privacy_en'];
const LEGAL_TEXT_MAX = 15000;
const ABOUT_TEXTS = ['about_de', 'about_en'];
/** The note on corrections and removal, shown in the imprint and in the About text. */
const NOTE_TEXTS = ['note_de', 'note_en'];

/**
 * The About text as approved by etarak-36 (2026-12-30), as plain text for the settings field.
 * The first paragraph is the heading; [text](address) is a link; {hinweis} and {note} stand for the note.
 */
function about_default(string $lang): string
{
    $link = '[@geile tiefgaragen einfahrten](https://www.instagram.com/geile_tiefgaragen_einfahrten/)';
    return $lang === 'de'
        ? "Über geileplakate.berlin – Plakate, die positiv auffallen.\n\n"
            . "Plakate leben gefährlich: an Hauswänden, Litfaßsäulen, Stromkästen, Bauzäunen und in Bartoiletten. Sie können überklebt, abgerissen, mitgenommen oder sonstwie verändert werden.\n\n"
            . "Hier bleiben sie für alle Interessierten zur Ansicht erhalten.\n\n"
            . "{hinweis}\n\n"
            . "geileplakate.berlin ist ein privates Projekt, nicht kommerziell und ohne Werbung. Die Inhalte der Plakate mache ich mir nicht zu eigen.\n\n"
            . "Grüße gehen raus an $link. Danke für die geilen Tiefgarageneinfahrten und einen vortrefflichen Namen."
        : "About geileplakate.berlin – posters that stand out, in a good way.\n\n"
            . "Posters live dangerously: on house walls, advertising pillars, utility boxes, construction fences and in bar toilets. They get pasted over, torn down, taken home or changed in some other way.\n\n"
            . "Here they stay on view for anyone interested.\n\n"
            . "{note}\n\n"
            . "geileplakate.berlin is a private project, non-commercial and ad-free. Showing a poster does not mean I endorse what it says.\n\n"
            . "Shout-out to $link. Thanks for the geile underground car park entrances and a splendid name.";
}

/** The note on corrections and removal as approved by etarak-36 (2026-12-30). */
function note_default(string $lang): string
{
    $contact = trim(setting('contact_email'));
    return $lang === 'de'
        ? 'Wenn bekannt, werden Gestalter*innen genannt. Fehlt ein Name, stimmt etwas nicht oder willst du dein Plakat hier nicht sehen? '
            . ($contact === '' ? 'Schreib mir' : "Schreib an $contact") . ', dann ergänze, korrigiere oder entferne ich es.'
        : 'Designers are credited where known. Is a name missing, is something wrong, or would you rather not see your poster here? '
            . ($contact === '' ? 'Write to me' : "Write to $contact") . ' and I will add, fix or remove it.';
}

/** The note for the site: the owner's, or the approved one while the field is empty. */
function note_text(string $lang): string
{
    return setting('note_' . $lang) !== '' ? setting('note_' . $lang) : note_default($lang);
}

/** The About text for the site: the owner's text, or the approved one while the field is empty. */
function about_text(string $lang): string
{
    return setting('about_' . $lang) !== '' ? setting('about_' . $lang) : about_default($lang);
}

function page_site_settings(): void
{
    require_login();
    $error = '';
    $state = site_state();
    if (is_post()) {
        require_csrf();
        foreach ([...ABOUT_TEXTS, ...NOTE_TEXTS, 'operator', ...LEGAL_TEXTS] as $name) {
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
        // The operator entry alone is an imprint; privacy is needed as text.
        $missing = $wanted === 'hidden' ? [] : array_values(array_filter(LEGAL_TEXTS,
            static fn($name) => setting($name) === '' && !(str_starts_with($name, 'imprint_') && setting('operator') !== '')));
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
    $o .= '</fieldset><label>' . e(t('contact_email')) . '<input type="email" name="contact_email" value="' . e(setting('contact_email')) . '">'
        . '<small class="meta">' . e(t('contact_email_hint')) . '</small></label><h2>' . e(t('about_texts')) . '</h2><p class="meta">' . e(t('about_texts_hint')) . '</p>';
    foreach (['de', 'en'] as $lang) {
        $o .= site_field('about_' . $lang, 14, about_text($lang));
    }
    $o .= '<h2>' . e(t('note_texts')) . '</h2><p class="meta">' . e(t('note_texts_hint')) . '</p>';
    foreach (['de', 'en'] as $lang) {
        $o .= site_field('note_' . $lang, 4, note_text($lang));
    }
    $o .= '<h2>' . e(t('operator')) . '</h2><p class="meta">' . e(t('operator_hint')) . '</p>' . site_field('operator', 5, setting('operator'));
    $o .= '<h2>' . e(t('legal_texts')) . '</h2><p class="meta">' . e(t('legal_texts_hint')) . '</p>';
    foreach (LEGAL_TEXTS as $name) {
        $o .= site_field($name, 10, setting($name));
    }
    page(t('website'), $o . '<button>' . e(t('save')) . '</button></form>', area: '/settings');
}

/** One text field of the website settings; the setting and its label share the name. */
function site_field(string $name, int $rows, string $value): string
{
    return '<label>' . e(t($name)) . '<textarea name="' . $name . '" rows="' . $rows . '" maxlength="' . LEGAL_TEXT_MAX . '">' . e($value) . '</textarea></label>';
}

/** The newest lines of the app's log, so that an error reference leads to its cause. */
function page_error_log(): void
{
    require_login();
    $file = var_dir() . '/log/app.log';
    $lines = [];
    if (is_file($file) && ($handle = fopen($file, 'rb')) !== false) {
        // The end of the file is enough, however long it has grown.
        $size = (int)filesize($file);
        fseek($handle, max(0, $size - 65536));
        $text = (string)stream_get_contents($handle);
        fclose($handle);
        $lines = array_slice(array_filter(explode("\n", $text), static fn($line) => trim($line) !== ''), $size > 65536 ? 1 : 0);
        $lines = array_slice(array_reverse($lines), 0, 200);
    }
    $o = '<p class="back-link"><a href="/settings">← ' . e(t('settings')) . '</a></p><h1>' . e(t('error_log')) . '</h1>'
        . '<p class="meta">' . e(t('error_log_hint')) . '</p>'
        . ($lines ? '<pre class="log">' . e(implode("\n", $lines)) . '</pre>' : '<p>' . e(t('error_log_empty')) . '</p>');
    page(t('error_log'), $o, area: '/settings');
}
