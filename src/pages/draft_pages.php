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

/** Imprint and privacy from the settings, as HTML in both languages. */
function draft_texts(): array
{
    $texts = [];
    foreach (['impressum' => 'imprint', 'datenschutz' => 'privacy'] as $key => $setting) {
        foreach (['de', 'en'] as $lang) {
            set_page_language($lang);
            $paragraphs = '';
            foreach (preg_split('~\n\s*\n~', trim(setting($setting . '_' . $lang))) ?: [] as $paragraph) {
                $paragraphs .= trim($paragraph) === '' ? '' : '<p>' . nl2br(e(trim($paragraph)), false) . '</p>';
            }
            $texts[$key][$lang] = '<h1>' . e(t('site_' . $setting)) . '</h1>' . $paragraphs;
        }
    }
    set_page_language('de');
    return $texts;
}
