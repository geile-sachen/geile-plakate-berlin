<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
//
// Pages for visitors (spec: public-website). The look is preliminary; the
// launch design replaces this file and public/assets/site.css only.

declare(strict_types=1);

/**
 * Answers a public address: the bare address, /de/… and /en/…, and website
 * images under /media/. Returns false for every other address.
 */
function public_route(string $path): bool
{
    if ($path === '/') {
        if (!db_configured() || !site_open_to_visitor()) {
            public_placeholder();
        }
        header('Vary: Accept-Language');
        header('Location: /' . preferred_language((string)($_SERVER['HTTP_ACCEPT_LANGUAGE'] ?? '')) . '/', true, 302);
        return true;
    }
    if (preg_match('~^/media/([0-9a-f]{2}/[0-9a-f]{32}\.jpg)$~', $path, $m)) {
        $owner = isset($_COOKIE[session_cookie_name()]) && current_user() !== null;
        $file = db_configured() && (site_state() !== 'hidden' || $owner) ? public_image_file($m[1], $owner) : null;
        $file === null ? public_not_found('en') : send_public_image($file, $owner);
    }
    if (draft_route($path)) {
        return true;
    }
    if (!preg_match('~^/(de|en)(/.*)?$~i', $path, $m)) {
        return false;
    }
    if (!db_configured() || !site_open_to_visitor()) {
        public_placeholder();
    }
    $lang = strtolower($m[1]);
    set_page_language($lang);
    $rest = strtolower(rtrim($m[2] ?? '', '/'));
    $query = (string)parse_url((string)($_SERVER['REQUEST_URI'] ?? ''), PHP_URL_QUERY);
    if ($rest === '') {
        public_canonical($path, "/$lang/", $query);
        page_public_stream($lang);
    } elseif (preg_match('~^/0*([1-9]\d{0,8})(?:/0*([1-9]\d{0,4}))?$~', $rest, $n)) {
        public_canonical($path, "/$lang/" . $n[1] . (isset($n[2]) ? '/' . $n[2] : ''), $query);
        page_public_entry($lang, (int)$n[1], isset($n[2]) ? (int)$n[2] : null);
    }
    public_not_found($lang);
}

/** "de" or "en" from the browser's languages: German only for German, English for every other language. */
function preferred_language(string $accept): string
{
    $best = ['en', -1.0];
    foreach (explode(',', $accept) as $part) {
        if (!preg_match('~^\s*([a-z]{1,8})(?:-[a-z0-9]{1,8})*\s*(?:;\s*q\s*=\s*([01](?:\.\d{0,3})?))?\s*$~i', $part, $m)) {
            continue;
        }
        $q = isset($m[2]) ? (float)$m[2] : 1.0;
        if ($q > $best[1]) {
            $best = [strtolower($m[1]) === 'de' ? 'de' : 'en', $q];
        }
    }
    return $best[0];
}

/** Sends a visitor permanently to the one correct spelling of an address. */
function public_canonical(string $path, string $canonical, string $query): void
{
    if ($path !== $canonical) {
        header('Location: ' . $canonical . ($query !== '' ? '?' . $query : ''), true, 301);
        exit;
    }
}

function public_placeholder(): never
{
    header('Content-Type: text/html; charset=utf-8');
    header('Cache-Control: no-store');
    header('X-Robots-Tag: noindex');
    echo '<!DOCTYPE html><html lang="de"><head><meta charset="utf-8">'
        . '<meta name="viewport" content="width=device-width, initial-scale=1"><meta name="robots" content="noindex">'
        . '<title>geileplakate.berlin</title></head><body><p>geileplakate.berlin — bald / soon.</p></body></html>';
    exit;
}

function send_public_image(array $file, bool $owner): never
{
    $path = storage_path($file['storage_key']);
    if (!is_file($path)) {
        public_not_found('en');
    }
    header('Content-Type: image/jpeg');
    header('Content-Length: ' . filesize($path));
    // Long enough to be fast, short enough for a take-down.
    header('Cache-Control: ' . ($owner && site_state() === 'hidden' ? 'private' : 'public') . ', max-age=86400');
    header("Content-Security-Policy: default-src 'none'; sandbox");
    readfile($path);
    exit;
}

/** Full public page. $alternate is the same page in the other language, without the language part. */
function public_page(string $lang, string $title, string $body, string $alternate, int $status = 200, string $script = ''): never
{
    http_response_code($status);
    $state = site_state();
    $other = $lang === 'de' ? 'en' : 'de';
    header('Content-Type: text/html; charset=utf-8');
    header('Content-Language: ' . $lang);
    header('Cache-Control: ' . ($state === 'hidden' ? 'no-store' : 'public, max-age=300'));
    if ($state !== 'live') {
        header('X-Robots-Tag: noindex');
    }
    $mark = match ($state) {
        'hidden' => '<p class="beta">' . e(t('site_hidden_mark')) . '</p>',
        'beta' => '<p class="beta">' . e(t('site_beta_mark')) . '</p>',
        default => '',
    };
    $languages = [];
    foreach (['de', 'en'] as $code) {
        $languages[] = '<a href="/' . $code . $alternate . '" lang="' . $code . '"' . ($code === $lang ? ' aria-current="true"' : ' hreflang="' . $code . '"') . '>'
            . strtoupper($code) . '</a>';
    }
    $contact = setting('contact_email');
    $submit = filter_var($contact, FILTER_VALIDATE_EMAIL)
        ? '<a class="submit" href="' . e('mailto:' . $contact . '?subject=' . rawurlencode(t('submit_subject'))) . '">' . e(t('site_submit')) . '</a>' : '';
    // The frame stays in place while the posters scroll beneath it (layout reference by etarak-36, 2026-12-28).
    echo '<!DOCTYPE html><html lang="' . $lang . '"><head><meta charset="utf-8">'
        . '<meta name="viewport" content="width=device-width, initial-scale=1">'
        // Within the site only, so the title card can tell a visitor who comes back to the start from one arriving from outside.
        . '<meta name="referrer" content="same-origin">'
        . ($state !== 'live' ? '<meta name="robots" content="noindex">' : '')
        . '<title>' . e($title) . '</title><link rel="stylesheet" href="' . e(asset('site.css')) . '"></head><body>'
        // The frame sticks to the screen while the page scrolls; at the end the footer pushes page and frame up together.
        . '<div class="stage"><div class="frame"><header><a class="name" href="/' . $lang . '/"><span class="top-left">Geile</span> <span class="top-centre">Plakate</span> <span class="top-right">Berlin</span></a>'
        . $mark . '</header>'
        . '<nav>' . $submit . '<span class="languages">' . implode(' | ', $languages) . '</span></nav></div>'
        . '<main>' . $body . '</main></div>'
        . '<footer class="site"><a href="/' . $lang . '/' . ($lang === 'de' ? 'impressum' : 'imprint') . '">' . e(t('site_imprint')) . '</a>'
        . '<a href="/' . $lang . '/' . ($lang === 'de' ? 'datenschutz' : 'privacy') . '">' . e(t('site_privacy')) . '</a></footer>'
        . ($script !== '' ? '<script src="' . e(asset($script)) . '" defer></script>' : '')
        . '</body></html>';
    exit;
}

function public_not_found(string $lang, int $status = 404): never
{
    set_page_language($lang);
    public_page($lang, t($status === 410 ? 'site_gone' : 'site_not_found'), '<h1>' . e(t($status === 410 ? 'site_gone' : 'site_not_found')) . '</h1>'
        . '<p><a href="/' . $lang . '/">' . e(t('site_to_stream')) . '</a></p>', '/', $status);
}

/** Image of a published poster in sizes for every screen; width and height reserve the space while it loads. */
function public_image(int $posterId, string $alt, bool $first): string
{
    $images = public_images($posterId);
    $large = $images['web_l'] ?? null;
    if ($large === null) {
        return '';
    }
    $srcset = isset($images['web_s']) ? ' srcset="/media/' . e($images['web_s']['storage_key']) . ' ' . (int)$images['web_s']['width'] . 'w, /media/'
        . e($large['storage_key']) . ' ' . (int)$large['width'] . 'w" sizes="(max-width: 56rem) 100vw, 56rem"' : '';
    return '<img src="/media/' . e($large['storage_key']) . '"' . $srcset . ' width="' . (int)$large['width'] . '" height="' . (int)$large['height']
        . '" alt="' . e($alt) . '"' . ($first ? '' : ' loading="lazy"') . '>';
}

function public_title(array $facts): string
{
    return $facts['title'] !== '' ? $facts['title'] : t('untitled');
}

function public_place(array $facts): string
{
    $place = $facts['place'];
    return $place === null ? '' : $place['name'] . ($place['ortsteil'] !== '' && $place['ortsteil'] !== $place['name'] ? ' (' . $place['ortsteil'] . ')' : '');
}

function page_public_stream(string $lang): never
{
    $before = isset($_GET['before']) && ctype_digit((string)$_GET['before']) ? (int)$_GET['before'] : null;
    $entries = public_stream($before);
    $more = count($entries) > STREAM_PAGE;
    $entries = array_slice($entries, 0, STREAM_PAGE);
    $o = '<h1 class="hidden">' . e(t('site_stream')) . '</h1>';
    // Title card in DIN A proportions; site.js shows it on arrival from elsewhere and moves its words into the frame.
    $card = $before === null && $entries;
    if ($card) {
        $o .= '<section class="splash" hidden aria-hidden="true"><div class="card"><span>Geile</span><span>Plakate</span><span>Berlin</span></div>'
            . '<button class="down" type="button" tabindex="-1">↓</button></section>';
    }
    if (!$entries) {
        $o .= '<p>' . e(t($before === null ? 'site_empty' : 'site_no_older')) . '</p>';
    }
    foreach ($entries as $i => $p) {
        $facts = poster_public_facts($p, $lang);
        $place = public_place($facts);
        $o .= '<article class="entry"><a href="/' . $lang . '/' . (int)$p['public_no'] . '">' . public_image((int)$p['id'], $facts['alt_text'], $i === 0)
            . '<h2>' . e(public_title($facts)) . '</h2></a>'
            . '<p class="meta">' . ($place !== '' ? e($place) : '') . ((int)$p['motifs'] > 1 ? ($place !== '' ? ' · ' : '') . e(t('site_series', ['n' => (int)$p['motifs']])) : '') . '</p></article>';
    }
    if ($more) {
        $last = end($entries);
        $o .= '<p class="more"><a href="/' . $lang . '/?before=' . (int)$last['public_no'] . '">' . e(t('site_older')) . '</a></p>';
    }
    public_page($lang, 'geileplakate.berlin', $o, '/', script: $card ? 'site.js' : '');
}

function page_public_entry(string $lang, int $number, ?int $motif): never
{
    $target = public_target($number, $motif);
    if ($target[0] === 'redirect') {
        header('Location: /' . $lang . $target[1], true, $target[2]);
        exit;
    }
    if ($target[0] !== 'show') {
        public_not_found($lang, $target[0] === 'gone' ? 410 : 404);
    }
    $poster = public_poster($target[1]) ?? public_not_found($lang);
    $facts = poster_public_facts($poster, $lang);
    $path = (string)poster_path((int)$poster['id']);
    $label = t('public_number', ['n' => ltrim($path, '/')]);
    $title = public_title($facts);
    $o = '<article class="poster"><figure>' . public_image((int)$poster['id'], $facts['alt_text'], true) . '</figure>'
        // Two columns under the poster, aligned to its edges: title and number, then the facts and the sentence.
        . '<div class="facts"><div><h1>' . e($title) . '</h1><p>' . e($label) . '</p></div><div><dl>';
    $names = static fn(array $credits): string => implode(', ', array_map(static fn($c) => e($c['name']), $credits));
    $o .= '<dt>' . e(t('site_design')) . '</dt><dd>' . ($facts['designers'] ? $names($facts['designers']) : e(t('site_design_unknown')) . tip_link($lang, $path, $label)) . '</dd>';
    $rows = ['site_client' => $names($facts['clients']), 'site_place' => e(public_place($facts)), 'site_date' => e((string)$facts['date']),
        'tags' => implode(', ', array_map(static fn($t) => e($t['name']), $facts['tags']))];
    foreach (array_filter($rows, static fn($v) => $v !== '') as $key => $value) {
        $o .= '<dt>' . e(t($key)) . '</dt><dd>' . $value . '</dd>';
    }
    $o .= '</dl>' . ($facts['note'] !== '' ? '<p class="note">' . e($facts['note']) . '</p>' : '') . '</div></div>'
        . motif_navigation($lang, $poster);
    [$newer, $older] = public_neighbours($number);
    $o .= '<nav class="neighbours">' . ($newer !== null ? '<a rel="prev" href="/' . $lang . '/' . $newer . '">' . e(t('site_newer')) . '</a>' : '')
        . ($older !== null ? '<a rel="next" href="/' . $lang . '/' . $older . '">' . e(t('site_older_one')) . '</a>' : '') . '</nav></article>';
    public_page($lang, $title . ' · geileplakate.berlin', $o, $path);
}

/** Links to the previous and next motif of a series, and which one this is. */
function motif_navigation(string $lang, array $poster): string
{
    $motifs = entry_posters((int)$poster['entry_id'], true);
    if (count($motifs) < 2) {
        return '';
    }
    $at = (int)array_search((int)$poster['id'], $motifs, true);
    $link = static fn(int $i, string $text, string $rel) => isset($motifs[$i])
        ? '<a rel="' . $rel . '" href="/' . $lang . poster_path($motifs[$i]) . '">' . e(t($text)) . '</a>' : '';
    return '<nav class="motifs"><span>' . e(t('motif_of', ['n' => $at + 1, 'total' => count($motifs)])) . '</span>'
        . $link($at - 1, 'site_motif_previous', 'prev') . $link($at + 1, 'site_motif_next', 'next') . '</nav>';
}

/** Email link for naming the designer of a poster; empty without a contact address. */
function tip_link(string $lang, string $path, string $label): string
{
    $contact = setting('contact_email');
    if (!filter_var($contact, FILTER_VALIDATE_EMAIL)) {
        return '';
    }
    $host = (string)($_SERVER['HTTP_HOST'] ?? '');
    $address = preg_match('~^[a-z0-9.-]+(:\d+)?$~i', $host) ? (is_https() ? 'https' : 'http') . '://' . $host . '/' . $lang . $path : '/' . $lang . $path;
    $mail = 'mailto:' . $contact . '?subject=' . rawurlencode(t('tip_subject', ['poster' => $label]))
        . '&body=' . rawurlencode(t('tip_body', ['poster' => $label, 'address' => $address]));
    return ' <a class="tip" href="' . e($mail) . '">' . e(t('site_design_tip')) . '</a>';
}
