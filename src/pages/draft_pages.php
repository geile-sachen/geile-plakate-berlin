<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
//
// The two design drafts of the public website (etarak-36, 2026-12-30), shown
// with the real published posters so they can be compared before one of them
// becomes the site. Each draft is a page that builds its views in the browser;
// the data comes from /entwurf/daten.js. Both stay behind the launch switch.

declare(strict_types=1);

/** Answers /entwurf/…; false for every other address. */
function draft_route(string $path): bool
{
    if (!preg_match('~^/entwurf(/.*)?$~', $path, $m)) {
        return false;
    }
    if (!db_configured() || !site_open_to_visitor()) {
        public_placeholder();
    }
    $rest = $m[1] ?? '';
    set_page_language('de');
    if (preg_match('~^/([12])$~', $rest, $n)) {
        header('Location: /entwurf/' . $n[1] . '/', true, 301);
        exit;
    }
    if (preg_match('~^/([12])/$~', $rest, $n)) {
        draft_headers('text/html; charset=utf-8');
        readfile(dirname(__DIR__) . '/entwurf/' . $n[1] . '.html');
        exit;
    }
    if ($rest === '/daten.js') {
        draft_headers('text/javascript; charset=utf-8');
        $flags = JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_HEX_TAG | JSON_HEX_AMP | JSON_THROW_ON_ERROR;
        echo 'window.PLAKATE = ' . json_encode(draft_entries(), $flags) . ";\n"
            . 'window.TEXTE_ECHT = ' . json_encode(draft_texts(), $flags) . ";\n";
        exit;
    }
    public_not_found('de');
}

function draft_headers(string $type): void
{
    header('Content-Type: ' . $type);
    header('Cache-Control: no-store');
    header('X-Robots-Tag: noindex');
}

/**
 * Every public stream entry, newest first, in the shape the drafts expect. The
 * drafts put these strings into the page as HTML, so they are escaped here.
 */
function draft_entries(): array
{
    $entries = [];
    $before = null;
    do {
        $page = public_stream($before, 200);
        foreach (array_slice($page, 0, 200) as $p) {
            $entries[] = draft_entry($p);
            $before = (int)$p['public_no'];
        }
    } while (count($page) > 200);
    return $entries;
}

function draft_entry(array $p): array
{
    $facts = ['de' => poster_public_facts($p, 'de'), 'en' => poster_public_facts($p, 'en')];
    $image = static function (int $id): ?string {
        $large = public_images($id)['web_l'] ?? null;
        return $large === null ? null : '/media/' . $large['storage_key'];
    };
    $motifs = array_values(array_filter(array_map($image, entry_posters((int)$p['entry_id'], true))));
    $names = static fn(array $credits): ?string => $credits ? e(implode(', ', array_map(static fn($c) => $c['name'], $credits))) : null;
    $number = (string)poster_path((int)$p['id']);
    return [
        'nr' => (int)$p['public_no'],
        'titel' => e($facts['de']['title'] !== '' ? $facts['de']['title'] : t('untitled')),
        'bild' => $motifs[0] ?? $image((int)$p['id']),
        'motive' => $motifs ?: [$image((int)$p['id'])],
        'kiez' => e(public_place($facts['de'])),
        'gestaltung' => $names($facts['de']['designers']),
        'auftrag' => $names($facts['de']['clients']),
        'tipp' => $facts['de']['designers'] ? null : draft_tip($number),
        'datum' => ['de' => e((string)$facts['de']['date']), 'en' => e((string)$facts['en']['date'])],
        'tags' => ['de' => array_map(static fn($t) => e($t['name']), $facts['de']['tags']), 'en' => array_map(static fn($t) => e($t['name']), $facts['en']['tags'])],
    ];
}

/** The tip address of a poster page, or null without a contact address. */
function draft_tip(string $path): ?string
{
    return preg_match('~href="([^"]+)"~', tip_link('de', $path, t('public_number', ['n' => ltrim($path, '/')])), $m) ? $m[1] : null;
}

/**
 * About and Beta as approved by etarak-36 (2026-12-30), imprint and privacy from the settings,
 * as HTML in both languages. The imprint ends with the credits for typefaces, place data and code.
 */
function draft_texts(): array
{
    $contact = trim(setting('contact_email'));
    $mail = $contact === '' ? null : '<a href="mailto:' . e($contact) . '">' . e($contact) . '</a>';
    $texts = [
        'ueber' => [
            'de' => '<h1>Über geileplakate.berlin – Plakate, die positiv auffallen.</h1>'
                . '<p>Plakate leben gefährlich: an Hauswänden, Litfaßsäulen, Stromkästen, Bauzäunen und in Bartoiletten. Sie können überklebt, abgerissen, mitgenommen oder sonstwie verändert werden.</p>'
                . '<p>Hier bleiben sie für alle Interessierten zur Ansicht erhalten.</p>'
                . '<p>Wenn bekannt, werden Gestalter*innen genannt. Fehlt ein Name, stimmt etwas nicht oder willst du dein Plakat hier nicht sehen? '
                . ($mail === null ? 'Schreib mir' : 'Schreib an ' . $mail) . ', dann ergänze, korrigiere oder entferne ich es.</p>'
                . '<p>geileplakate.berlin ist ein privates Projekt, nicht kommerziell und ohne Werbung. Die Inhalte der Plakate mache ich mir nicht zu eigen.</p>'
                . '<p>Grüße gehen raus an <a target="_blank" rel="noopener" href="https://www.instagram.com/geile_tiefgaragen_einfahrten/">@geile tiefgaragen einfahrten</a>. Danke für die geilen Tiefgarageneinfahrten und einen vortrefflichen Namen.</p>',
            'en' => '<h1>About geileplakate.berlin – posters that stand out, in a good way.</h1>'
                . '<p>Posters live dangerously: on house walls, advertising pillars, utility boxes, construction fences and in bar toilets. They get pasted over, torn down, taken home or changed in some other way.</p>'
                . '<p>Here they stay on view for anyone interested.</p>'
                . '<p>Designers are credited where known. Is a name missing, is something wrong, or would you rather not see your poster here? '
                . ($mail === null ? 'Write to me' : 'Write to ' . $mail) . ' and I will add, fix or remove it.</p>'
                . '<p>geileplakate.berlin is a private project, non-commercial and ad-free. Showing a poster does not mean I endorse what it says.</p>'
                . '<p>Shout-out to <a target="_blank" rel="noopener" href="https://www.instagram.com/geile_tiefgaragen_einfahrten/">@geile tiefgaragen einfahrten</a>. Thanks for the geile underground car park entrances and a splendid name.</p>',
        ],
        'beta' => [
            'de' => '<h1>Beta</h1><p>geileplakate.berlin ist noch im Aufbau.</p><p>Etwas klemmt oder fällt dir auf? '
                . ($mail === null ? 'Schreib mir.' : 'Schreib an ' . $mail . '.') . '</p>',
            'en' => '<h1>Beta</h1><p>geileplakate.berlin is still being built.</p><p>Something broken or odd? '
                . ($mail === null ? 'Write to me.' : 'Write to ' . $mail . '.') . '</p>',
        ],
    ];
    $repo = '<a target="_blank" rel="noopener" href="https://github.com/geile-sachen/geile-plakate-berlin">github.com/geile-sachen/geile-plakate-berlin</a>';
    $credits = [
        'de' => '<p><strong>Schriften, Daten, Code</strong></p><p>'
            . 'Schriften: Nimbus Sans von URW++, Lizenz AGPL-3.0 mit Font-Ausnahme. GeilePlakate Sans, abgeleitet aus Nimbus Sans, gleiche Lizenz.</p><p>'
            . 'Kieze und Ortsteile: Amt für Statistik Berlin-Brandenburg, Lebensweltlich orientierte Räume (LOR, Stand 01.01.2021), Lizenz CC BY 3.0 DE; Geoportal Berlin, ALKIS Ortsteile, Lizenz dl-de/zero-2-0.</p><p>'
            . 'Code: Die Seite ist freie Software unter der AGPL-3.0. Quellcode und Schriften: ' . $repo . '</p>',
        'en' => '<p><strong>Typefaces, data, code</strong></p><p>'
            . 'Typefaces: Nimbus Sans by URW++, licensed AGPL-3.0 with font exception. GeilePlakate Sans, derived from Nimbus Sans, same license.</p><p>'
            . 'Kieze and Ortsteile: Amt für Statistik Berlin-Brandenburg, Lebensweltlich orientierte Räume (LOR, as of January 1, 2021), license CC BY 3.0 DE; Geoportal Berlin, ALKIS Ortsteile, license dl-de/zero-2-0.</p><p>'
            . 'Code: This site is free software under the AGPL-3.0. Source code and fonts: ' . $repo . '</p>',
    ];
    foreach (['impressum' => 'imprint', 'datenschutz' => 'privacy'] as $key => $setting) {
        foreach (['de', 'en'] as $lang) {
            set_page_language($lang);
            $title = t('site_' . $setting);
            $texts[$key][$lang] = '<h1>' . e($title) . '</h1>' . draft_paragraphs(setting($setting . '_' . $lang), $title)
                . ($key === 'impressum' ? $credits[$lang] : '');
        }
    }
    set_page_language('de');
    return $texts;
}

/**
 * Plain settings text as paragraphs. A blank line starts a paragraph, a line break stays one.
 * The first line of a paragraph with more lines is a subheading when it is short and ends
 * without punctuation ("Wer verantwortlich ist"). A first paragraph that only repeats the page
 * title is left out, because the page already shows it.
 */
function draft_paragraphs(string $text, string $title): string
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
        $html .= '<p>' . implode('<br>', $lines) . '</p>';
    }
    return $html;
}
