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

/** Text pages in both languages, as HTML: key => [de, en]. */
function site_texts(): array
{
    $page = $GLOBALS['page_lang'] ?? 'de';
    $texts = [];
    foreach (array_keys(SITE_TEXT_PAGES) as $key) {
        foreach (['de', 'en'] as $lang) {
            $texts[$key][$lang] = site_text($key, $lang);
        }
    }
    set_page_language($page);
    return $texts;
}

/**
 * One text page as HTML. About and Beta as approved by etarak-36 (2026-12-30), imprint and
 * privacy from the settings. The imprint ends with the credits for typefaces, place data and code.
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
    $setting = $key === 'impressum' ? 'imprint' : 'privacy';
    $title = t('site_' . $setting);
    return '<h1>' . e($title) . '</h1>' . site_paragraphs(setting($setting . '_' . $lang), $title)
        . ($key === 'impressum' ? site_credits($lang) : '');
}

/** Credits under the imprint: typefaces, place data, code (wording by etarak-36, 2026-12-30). */
function site_credits(string $lang): string
{
    $repo = '<a target="_blank" rel="noopener" href="https://github.com/geile-sachen/geile-plakate-berlin">github.com/geile-sachen/geile-plakate-berlin</a>';
    return $lang === 'de'
        ? '<p><strong>Schriften</strong><br>Nimbus Sans von URW++, Lizenz AGPL-3.0 mit Font-Ausnahme.<br>'
            . 'GeilePlakate Sans, abgeleitet aus Nimbus Sans, gleiche Lizenz.</p>'
            . '<p><strong>Daten</strong><br>Kieze und Ortsteile: Amt für Statistik Berlin-Brandenburg, Lebensweltlich orientierte Räume (LOR, Stand 01.01.2021), Lizenz CC BY 3.0 DE; Geoportal Berlin, ALKIS Ortsteile, Lizenz dl-de/zero-2-0.</p>'
            . '<p><strong>Code</strong><br>Die Seite ist freie Software unter der AGPL-3.0. Quellcode und Schriften: ' . $repo . '</p>'
        : '<p><strong>Typefaces</strong><br>Nimbus Sans by URW++, licensed AGPL-3.0 with font exception.<br>'
            . 'GeilePlakate Sans, derived from Nimbus Sans, same license.</p>'
            . '<p><strong>Data</strong><br>Neighborhoods and districts: Amt für Statistik Berlin-Brandenburg, Lebensweltlich orientierte Räume (LOR, as of Jan 1, 2021), license CC BY 3.0 DE; Geoportal Berlin, ALKIS Ortsteile, license dl-de/zero-2-0.</p>'
            . '<p><strong>Code</strong><br>This site is free software under the AGPL-3.0. Source code and fonts: ' . $repo . '</p>';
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
    foreach (preg_split('~\R\s*\R~u', trim($text)) ?: [] as $i => $paragraph) {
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

/** About from the settings (or the approved text): the first paragraph is the heading. */
function site_about(string $lang): string
{
    $parts = preg_split('~\R\s*\R~u', trim(about_text($lang)), 2) ?: [''];
    $heading = trim((string)preg_replace('~\s+~u', ' ', $parts[0]));
    return '<h1>' . site_links(e($heading)) . '</h1>' . site_paragraphs($parts[1] ?? '', '');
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
