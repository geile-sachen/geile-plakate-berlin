<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
//
// Texts of the public website (spec: public-website): About and Beta as approved by etarak-36,
// imprint and privacy from the settings, and the credits under the imprint.

declare(strict_types=1);

/** The text pages and their address in each language: /de/ueber is /en/about. */
const SITE_TEXT_PAGES = [
    'ueber' => ['de' => 'ueber', 'en' => 'about'],
    'beta' => ['de' => 'beta', 'en' => 'beta'],
    'impressum' => ['de' => 'impressum', 'en' => 'imprint'],
    'datenschutz' => ['de' => 'datenschutz', 'en' => 'privacy'],
];

/**
 * One text page as HTML. About and Beta as approved by etarak-36 (2026-12-30), privacy from the
 * settings. The imprint is put together from the operator, the note on corrections and removal, the
 * disclaimer, and the credits for typefaces, place data and code.
 * Leaves the page language at $lang.
 */
function site_text(string $key, string $lang): string
{
    set_page_language($lang);
    $contact = trim(setting('contact_email'));
    $mail = $contact === '' ? null : '<a href="mailto:' . e($contact) . '">' . e($contact) . '</a>';
    if ($key === 'ueber') {
        return site_about($lang);
    }
    if ($key === 'beta') {
        return $lang === 'de'
            ? '<h1>Beta</h1><p>geileplakate.berlin ist noch im Aufbau.</p><p>Etwas klemmt oder fällt dir auf? '
                . ($mail === null ? 'Schreib mir.' : 'Schreib an ' . $mail . '.') . '</p>'
            : '<h1>Beta</h1><p>geileplakate.berlin is still being built.</p><p>Something broken or odd? '
                . ($mail === null ? 'Write to me.' : 'Write to ' . $mail . '.') . '</p>';
    }
    if ($key === 'impressum') {
        return '<h1>' . e(t('site_imprint')) . '</h1>' . site_operator() . site_part('note', $lang) . site_part('disclaimer', $lang) . site_credits($lang);
    }
    $title = t('site_privacy');
    return '<h1>' . e($title) . '</h1>' . site_paragraphs(setting('privacy_' . $lang), $title);
}

/** The short imprint beside the About text: operator and credits. */
function site_short_imprint(string $lang): string
{
    set_page_language($lang);
    return '<aside class="text-spalte" aria-label="' . e(t('site_imprint')) . '">' . site_operator() . site_credits($lang) . '</aside>';
}

/** The owner's entry on who runs the site, line by line; empty until it is entered. */
function site_operator(): string
{
    $text = trim(setting('operator'));
    if ($text === '') {
        return '';
    }
    $html = '';
    foreach (preg_split('~\R\s*\R~u', with_email($text)) ?: [] as $paragraph) {
        $html .= '<p>' . site_links(implode('<br>', array_map(static fn($line) => e(trim($line)), preg_split('~\R~u', $paragraph) ?: []))) . '</p>';
    }
    return '<h2 class="rubrik">' . e(t('site_operator')) . '</h2>' . $html;
}

/** Credits in the imprint and beside the About text: typefaces, icons, place data, code (wording by etarak-36, 2026-12-30). */
function site_credits(string $lang): string
{
    $repo = '<a target="_blank" rel="noopener" href="https://github.com/geile-sachen/geile-plakate-berlin">github.com/geile-sachen/geile-plakate-berlin</a>';
    return $lang === 'de'
        ? '<h2 class="rubrik">Schriften</h2><p>Nimbus Sans von <span class="zusammen">URW++</span>, Lizenz AGPL-3.0 mit Font-Ausnahme.<br>'
            . 'GeilePlakate Sans, abgeleitet aus Nimbus Sans, gleiche Lizenz.</p>'
            . '<h2 class="rubrik">Icons</h2><p>Material Symbols von Google, Lizenz Apache 2.0.</p>'
            . '<h2 class="rubrik">Daten</h2><p>Kieze und Ortsteile: Amt für Statistik Berlin-Brandenburg, Lebensweltlich orientierte Räume (LOR, Stand 01.01.2021), Lizenz CC BY 3.0 DE; Geoportal Berlin, ALKIS Ortsteile, Lizenz dl-de/zero-2-0.</p>'
            . '<h2 class="rubrik">Code</h2><p>Die Seite ist freie Software unter der AGPL-3.0. Quellcode und Schriften: ' . $repo . '</p>'
        : '<h2 class="rubrik">Typefaces</h2><p>Nimbus Sans by <span class="zusammen">URW++</span>, licensed AGPL-3.0 with font exception.<br>'
            . 'GeilePlakate Sans, derived from Nimbus Sans, same license.</p>'
            . '<h2 class="rubrik">Icons</h2><p>Material Symbols by Google, licensed Apache 2.0.</p>'
            . '<h2 class="rubrik">Data</h2><p>Neighborhoods and districts: Amt für Statistik Berlin-Brandenburg, Lebensweltlich orientierte Räume (LOR, as of Jan 1, 2021), license CC BY 3.0 DE; Geoportal Berlin, ALKIS Ortsteile, license dl-de/zero-2-0.</p>'
            . '<h2 class="rubrik">Code</h2><p>This site is free software under the AGPL-3.0. Source code and fonts: ' . $repo . '</p>';
}

/**
 * Plain settings text as paragraphs. A blank line starts a paragraph, a line break stays one.
 * The first line of a paragraph with more lines is a subheading when it is short and ends
 * without punctuation ("Wer verantwortlich ist"). A first paragraph that only repeats the page
 * title is left out, because the page already shows it.
 */
function site_paragraphs(string $text, string $title): string
{
    $html = '';
    foreach (preg_split('~\R\s*\R~u', trim(with_email($text))) ?: [] as $i => $paragraph) {
        $lines = array_values(array_filter(array_map('trim', preg_split('~\R~u', trim($paragraph)) ?: []), fn ($l) => $l !== ''));
        if ($lines === [] || ($i === 0 && count($lines) === 1 && mb_strtolower($lines[0]) === mb_strtolower($title))) {
            continue;
        }
        $heading = count($lines) > 1 && mb_strlen($lines[0]) <= 60 && !preg_match('~[.,:;!?]$~u', $lines[0]);
        $lines = array_map('e', $lines);
        if ($heading) {
            $lines[0] = '<strong>' . $lines[0] . '</strong>';
        }
        $html .= '<p>' . site_links(implode('<br>', $lines)) . '</p>';
    }
    return $html;
}

/** A settings text with the contact address where it says {email}. */
function with_email(string $text): string
{
    return str_replace('{email}', trim(setting('contact_email')), $text);
}

/**
 * About from the settings (or the approved text), then the note on corrections and removal, the
 * disclaimer and the greetings, each from its own field. The page's name is only read aloud, so the
 * text starts with whatever its first paragraph says.
 */
function site_about(string $lang): string
{
    return '<h1 class="versteckt">' . e(t('site_about')) . '</h1>' . site_part('about', $lang)
        . implode('', array_map(static fn($part) => site_part($part, $lang), ABOUT_PARTS));
}

/** One further part of the About page as paragraphs. */
function site_part(string $part, string $lang): string
{
    return site_paragraphs(about_part($part, $lang), '');
}

/** Escaped text with [text](https://address), bare web addresses and email addresses turned into links. */
function site_links(string $html): string
{
    return (string)preg_replace_callback(
        '~\[([^\]\n]+)\]\((https?://[^\s)<>"]+)\)|([A-Za-z0-9._%+-]+@[A-Za-z0-9.-]+\.[A-Za-z]{2,})|(https?://[^\s<>"]*[^\s<>".,;:!?)])~u',
        static fn(array $m) => match (true) {
            ($m[4] ?? '') !== '' => '<a target="_blank" rel="noopener" href="' . $m[4] . '">' . $m[4] . '</a>',
            ($m[3] ?? '') !== '' => '<a href="mailto:' . $m[3] . '">' . $m[3] . '</a>',
            default => '<a target="_blank" rel="noopener" href="' . $m[2] . '">' . $m[1] . '</a>',
        },
        $html
    );
}
