<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
//
// What the owner sets for the public website (spec: public-website).

declare(strict_types=1);

const PRIVACY_TEXTS = ['privacy_de', 'privacy_en'];
const LEGAL_TEXT_MAX = 15000;
const ABOUT_TEXTS = ['about_de', 'about_en'];
/** The further parts of the About page, each a field of its own. The imprint shows note and disclaimer too. */
const ABOUT_PARTS = ['note', 'disclaimer', 'greetings'];

/**
 * The About text as approved by etarak-36 (2026-12-30), as plain text for the settings fields:
 * 'about' is the start (its first paragraph is the heading), then note, disclaimer and greetings.
 * [text](address) is a link.
 */
function about_default(string $part, string $lang): string
{
    $contact = trim(setting('contact_email'));
    $address = $contact === '' ? '' : '{email}';
    $link = '[@geile tiefgaragen einfahrten](https://www.instagram.com/geile_tiefgaragen_einfahrten/)';
    $texts = $lang === 'de' ? [
        'about' => "Über geileplakate.berlin – Plakate, die positiv auffallen.\n\n"
            . "Plakate leben gefährlich: an Hauswänden, Litfaßsäulen, Stromkästen, Bauzäunen und in Bartoiletten. Sie können überklebt, abgerissen, mitgenommen oder sonstwie verändert werden.\n\n"
            . "Hier bleiben sie für alle Interessierten zur Ansicht erhalten.",
        'note' => 'Wenn bekannt, werden Gestalter*innen genannt. Fehlt ein Name, stimmt etwas nicht oder willst du dein Plakat hier nicht sehen? '
            . ($address === '' ? 'Schreib mir' : "Schreib an $address") . ', dann ergänze, korrigiere oder entferne ich es.',
        'disclaimer' => 'geileplakate.berlin ist ein privates Projekt, nicht kommerziell und ohne Werbung. Die Inhalte der Plakate mache ich mir nicht zu eigen.',
        'greetings' => "Grüße gehen raus an $link. Danke für die geilen Tiefgarageneinfahrten und einen vortrefflichen Namen.",
    ] : [
        'about' => "About geileplakate.berlin – posters that stand out, in a good way.\n\n"
            . "Posters live dangerously: on house walls, advertising pillars, utility boxes, construction fences and in bar toilets. They get pasted over, torn down, taken home or changed in some other way.\n\n"
            . "Here they stay on view for anyone interested.",
        'note' => 'Designers are credited where known. Is a name missing, is something wrong, or would you rather not see your poster here? '
            . ($address === '' ? 'Write to me' : "Write to $address") . ' and I will add, fix or remove it.',
        'disclaimer' => 'geileplakate.berlin is a private project, non-commercial and ad-free. Showing a poster does not mean I endorse what it says.',
        'greetings' => "Shout-out to $link. Thanks for the geile underground car park entrances and a splendid name.",
    ];
    return $texts[$part];
}

/** One part of the About page: the owner's text, or the approved one while the field is empty. */
function about_part(string $part, string $lang): string
{
    $own = setting($part . '_' . $lang);
    return $own !== '' ? $own : about_default($part, $lang);
}

function page_site_settings(): void
{
    require_login();
    $error = '';
    $state = site_state();
    if (is_post()) {
        require_csrf();
        $parts = [];
        foreach (ABOUT_PARTS as $part) {
            array_push($parts, $part . '_de', $part . '_en');
        }
        // The address as it was and as it is now: written out in a text, either becomes {email}.
        $addresses = [trim(setting('contact_email'))];
        if (is_string($_POST['contact_email'] ?? null)) {
            $contact = trim($_POST['contact_email']);
            $addresses[] = filter_var($contact, FILTER_VALIDATE_EMAIL) ? $contact : '';
            save_setting('contact_email', end($addresses));
        }
        foreach ([...ABOUT_TEXTS, ...$parts, 'operator', ...PRIVACY_TEXTS] as $name) {
            if (is_string($_POST[$name] ?? null)) {
                $text = email_as_variable(trim(str_replace("\r\n", "\n", $_POST[$name])), $addresses);
                save_setting($name, mb_substr($text, 0, LEGAL_TEXT_MAX));
            }
        }
        $wanted = in_array($_POST['site_state'] ?? null, SITE_STATES, true) ? $_POST['site_state'] : $state;
        // Visitors may only see the site once the operator (for the imprint) and both privacy notices are entered.
        $missing = $wanted === 'hidden' ? [] : array_values(array_filter(['operator', ...PRIVACY_TEXTS], static fn($name) => setting($name) === ''));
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
        $o .= site_field('about_' . $lang, 10, about_part('about', $lang));
    }
    foreach (ABOUT_PARTS as $part) {
        $o .= '<h2>' . e(t($part . '_texts')) . '</h2><p class="meta">' . e(t($part . '_texts_hint')) . '</p>';
        foreach (['de', 'en'] as $lang) {
            $o .= site_field($part . '_' . $lang, 4, about_part($part, $lang));
        }
    }
    $o .= '<h2>' . e(t('operator')) . '</h2><p class="meta">' . e(t('operator_hint')) . '</p>' . site_field('operator', 5, setting('operator'));
    $o .= '<h2>' . e(t('privacy_texts')) . '</h2><p class="meta">' . e(t('privacy_texts_hint')) . '</p>';
    foreach (PRIVACY_TEXTS as $name) {
        $o .= site_field($name, 10, setting($name));
    }
    page(t('website'), $o . '<button>' . e(t('save')) . '</button></form>', area: '/settings');
}

/** $text with {email} wherever one of the addresses stands written out. @param list<string> $addresses */
function email_as_variable(string $text, array $addresses): string
{
    foreach (array_filter($addresses) as $address) {
        // Only the whole address, not one it is a part of.
        $text = (string)preg_replace('~(?<![A-Za-z0-9._%+-])' . preg_quote($address, '~') . '(?![A-Za-z0-9-]|\.[A-Za-z0-9])~i', '{email}', $text);
    }
    return $text;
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
