<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
//
// Pages for visitors (spec: public-website), in layout 2 of the design drafts
// (chosen by etarak-36, 2026-12-31). Every page comes complete from the server
// and works without JavaScript; public/assets/site.js only adds comfort.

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
        $owner = owner_visits_site();
        $file = db_configured() && (site_state() !== 'hidden' || $owner) ? public_image_file($m[1], $owner) : null;
        $file === null ? public_not_found('en') : send_public_image($file, $owner);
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
    }
    foreach (SITE_TEXT_PAGES as $key => $slugs) {
        if ($rest === '/' . $slugs[$lang]) {
            public_canonical($path, "/$lang/" . $slugs[$lang], $query);
            page_public_text($lang, $key);
        }
    }
    // Lists: the words in the address follow the language (design, "Addresses").
    [$kiez, $district] = ['kiez', $lang === 'de' ? 'stadtteil' : 'district'];
    if (preg_match('~^/(tag|' . $kiez . '|' . $district . ')/([a-z0-9._-]{1,80})$~', $rest, $n)) {
        public_canonical($path, "/$lang/" . $n[1] . '/' . $n[2], $query);
        page_public_list($lang, $n[1], $n[2]);
    }
    if (preg_match('~^/0*([1-9]\d{0,8})(?:/0*([1-9]\d{0,4}))?$~', $rest, $n)) {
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
    // Long enough to be fast, short enough for a take-down. What the owner sees may not be public yet,
    // so only the owner's own browser may keep it.
    header('Cache-Control: ' . ($owner ? 'private' : 'public') . ', max-age=86400');
    header("Content-Security-Policy: default-src 'none'; sandbox");
    readfile($path);
    exit;
}

/** Stream views and how many entries one page of each shows (spec: Three ways to view the stream). */
const PUBLIC_VIEWS = ['grid' => 24, 'feed' => 10, 'list' => 100];

/** Material Symbols (Apache 2.0), drawn on a 960 grid: grid_view, view_agenda, list, filter_none,
 * chevron_left, chevron_right. */
const PUBLIC_ICONS = [
    'grid' => 'M120-510v-330h330v330H120Zm0 390v-330h330v330H120Zm390-390v-330h330v330H510Zm0 390v-330h330v330H510ZM180-570h210v-210H180v210Zm390 0h210v-210H570v210Zm0 390h210v-210H570v210Zm-390 0h210v-210H180v210Zm390-390Zm0 180Zm-180 0Zm0-180Z',
    'feed' => 'M180-510q-24 0-42-18t-18-42v-210q0-24 18-42t42-18h600q24 0 42 18t18 42v210q0 24-18 42t-42 18H180Zm0-60h600v-210H180v210Zm0 450q-24 0-42-18t-18-42v-210q0-24 18-42t42-18h600q24 0 42 18t18 42v210q0 24-18 42t-42 18H180Zm0-60h600v-210H180v210Zm0-600v210-210Zm0 390v210-210Z',
    'list' => 'M290-620v-60h550v60H290Zm0 170v-60h550v60H290Zm0 170v-60h550v60H290ZM150-620q-12 0-21-9t-9-21.5q0-12.5 9-21t21.5-8.5q12.5 0 21 8.62 8.5 8.63 8.5 21.38 0 12-8.62 21-8.63 9-21.38 9Zm0 170q-12 0-21-9t-9-21.5q0-12.5 9-21t21.5-8.5q12.5 0 21 8.62 8.5 8.63 8.5 21.38 0 12-8.62 21-8.63 9-21.38 9Zm0 170q-12 0-21-9t-9-21.5q0-12.5 9-21t21.5-8.5q12.5 0 21 8.62 8.5 8.63 8.5 21.38 0 12-8.62 21-8.63 9-21.38 9Z',
    'prev' => 'M561-240 320-481l241-241 43 43-198 198 198 198-43 43Z',
    'next' => 'M530-481 332-679l43-43 241 241-241 241-43-43 198-198Z',
    'series' => 'M260-200q-24 0-42-18t-18-42v-560q0-24 18-42t42-18h560q24 0 42 18t18 42v560q0 24-18 42t-42 18H260ZM140-80q-24 0-42-18t-18-42v-620h60v620h620v60H140Z',
];

function public_icon(string $name): string
{
    return '<svg aria-hidden="true" viewBox="0 -960 960 960"><path d="' . PUBLIC_ICONS[$name] . '"/></svg>';
}

/**
 * The view of the stream from the address: ?view=grid, feed or list. Without one it is 'auto': the page
 * is a grid, which the style sheet shows as a feed on phones, so nothing has to be stored or guessed.
 */
function public_view(): string
{
    $view = $_GET['view'] ?? null;
    return is_string($view) && isset(PUBLIC_VIEWS[$view]) ? $view : 'auto';
}

/** Address of the stream or of a list ($base) in a view, from an older page on when $before is given. */
function public_stream_path(string $base, string $view, ?int $before = null): string
{
    $query = array_filter(['view' => $view === 'auto' ? null : $view, 'before' => $before]);
    return $base . ($query ? '?' . http_build_query($query) : '');
}

/**
 * Full public page. $alternate is the same page in the other language, without the language part
 * (or the address in each language, for pages whose address differs);
 * $view is the stream view the page belongs to (null: none); $base the list the view menu switches, else the stream.
 * $section is the button of the menu that is dark: 'posters', 'about' or none.
 * $preview is what messengers and social networks show for a link to the page.
 */
function public_page(string $lang, string $title, string $body, string|array $alternate, int $status = 200, ?string $view = null, bool $card = false, ?string $base = null, ?array $preview = null, ?string $section = null): never
{
    http_response_code($status);
    $state = site_state();
    header('Content-Type: text/html; charset=utf-8');
    header('Content-Language: ' . $lang);
    header('Cache-Control: ' . ($state === 'hidden' ? 'no-store' : 'public, max-age=300'));
    if ($state !== 'live') {
        header('X-Robots-Tag: noindex');
    }
    $text = static fn(string $key): string => "/$lang/" . SITE_TEXT_PAGES[$key][$lang];
    $mark = match ($state) {
        'hidden' => '<a class="knopf dunkel beta" href="' . $text('beta') . '" title="' . e(t('site_hidden_mark')) . '">' . e(t('site_state_short_hidden')) . '</a>',
        'beta' => '<a class="knopf dunkel beta" href="' . $text('beta') . '">' . e(t('site_beta_mark')) . '</a>',
        default => '',
    };
    $languages = '';
    // For search engines: the one address of this page, and the address in each language.
    $addresses = '';
    foreach (['de', 'en'] as $code) {
        $path = is_array($alternate) ? $alternate[$code] : '/' . $code . $alternate;
        $languages .= '<a href="' . e($path) . '" lang="' . $code . '"' . ($code === $lang ? ' aria-current="true"' : ' hreflang="' . $code . '"') . '>'
            . strtoupper($code) . '</a>';
        if ($status === 200) {
            $addresses .= ($code === $lang ? '<link rel="canonical" href="' . e(public_address($path)) . '">' : '')
                . '<link rel="alternate" hreflang="' . $code . '" href="' . e(public_address($path)) . '">';
        }
    }
    $views = '';
    foreach (array_keys(PUBLIC_VIEWS) as $v) {
        // Without a chosen view the style sheet marks grid or feed, whichever the screen shows.
        $current = $view === 'auto' ? ['grid' => ' class="an-breit"', 'feed' => ' class="an-schmal"'][$v] ?? '' : ($v === $view ? ' aria-current="page"' : '');
        $views .= '<a href="' . e(public_stream_path($base ?? "/$lang/", $v)) . '"' . $current . '>'
            . public_icon($v) . '<span>' . e(t('site_view_' . $v)) . '</span></a>';
    }
    $path = (string)parse_url((string)($_SERVER['REQUEST_URI'] ?? ''), PHP_URL_PATH);
    // aria-current only where the button leads to the page itself.
    $button = static fn(string $href, string $label, bool $on, bool $here): string => '<a class="knopf' . ($on ? ' dunkel' : '') . '" href="' . $href . '"'
        . ($on && $here ? ' aria-current="page"' : '') . '>' . e($label) . '</a>';
    // Light or dark by choice; shown by site.js, because it needs the script.
    // The icon is Material Symbols "contrast".
    $modes = '<div class="modus" hidden><svg aria-hidden="true" viewBox="0 -960 960 960"><path d="M480-80q-83 0-156-31.5T197-197q-54-54-85.5-127T80-480q0-83 31.5-156T197-763q54-54 127-85.5T480-880q83 0 156 31.5T763-763q54 54 85.5 127T880-480q0 83-31.5 156T763-197q-54 54-127 85.5T480-80Zm40-83q119-15 199.5-104.5T800-480q0-123-80.5-212.5T520-797v634Z"/></svg>';
    foreach (['hell', 'dunkel', 'system'] as $mode) {
        $modes .= '<button type="button" data-modus="' . $mode . '" aria-pressed="false">' . e(t('site_mode_' . $mode)) . '</button>';
    }
    $modes .= '</div>';
    // The connected account's profile; nothing to lead to before there is one.
    $pixelfed = channel_connected('pixelfed') && setting('pixelfed_account') !== ''
        ? '<a class="knopf pixelfed" href="' . e(rtrim(setting('pixelfed_server'), '/') . '/' . rawurlencode(setting('pixelfed_account'))) . '" rel="me noopener" target="_blank">Pixelfed</a>'
        : '';
    echo '<!DOCTYPE html><html lang="' . $lang . '"><head><meta charset="utf-8">'
        . '<meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">'
        // Within the site only, so the title card can tell a visitor who comes back to the start from one arriving from outside.
        . '<meta name="referrer" content="same-origin">'
        . ($state !== 'live' ? '<meta name="robots" content="noindex">' : '')
        . '<title>' . e($title) . '</title>' . $addresses . ($preview === null ? '' : public_preview($preview)) . '<link rel="stylesheet" href="' . e(asset('site.css')) . '">'
        // Before the page is drawn, so a chosen light or dark never flashes the other one.
        . '<script src="' . e(asset('theme.js')) . '"></script></head><body>'
        . '<a class="sprung" href="#inhalt">' . e(t('site_skip')) . '</a>'
        // Title card (task 5.4b): site.js shows it on arrival from elsewhere, and its words fly into the name while the page scrolls.
        . ($card ? '<div class="karte" id="karte" aria-hidden="true" hidden><div class="karte-blatt" id="karte-blatt">'
            . '<span class="karte-wort" data-ziel="w1">Geile</span><span class="karte-wort" data-ziel="w2">Plakate</span><span class="karte-wort" data-ziel="w3">.Berlin</span></div></div>'
            // Room above the whole page: the way the words fly.
            . '<div class="karte-abstand" id="karte-abstand" hidden></div>' : '')
        . '<div class="flaeche-seite"><header class="kopf">'
        . '<a class="name" href="/' . $lang . '/" aria-label="geileplakate.berlin"><span class="w1">Geile</span><span class="w2">Plakate</span><span class="w3">.Berlin</span></a>'
        . $mark . '</header>'
        // The row of buttons stays at the top while the page scrolls.
        . '<nav class="leiste" aria-label="' . e(t('site_buttons')) . '"><div class="leiste-links">'
        // First where to go, then how to see it. Dark is the place the visitor is in.
        . $button("/$lang/", t('site_posters'), $section === 'posters', $path === "/$lang/")
        . $button($text('ueber'), t('site_about'), $section === 'about', true)
        // A disclosure, so the menu opens without JavaScript.
        . '<span class="knopf sprache">' . $languages . '</span>'
        // The view menu comes last, so nothing moves where it is left out. Its button shows the
        // current view; About has nothing to switch.
        . ($section === 'about' ? '' : '<details class="anzeige"><summary class="knopf" aria-label="' . e(t('site_view')) . '" title="' . e(t('site_view')) . '">'
            . ($view === 'auto' ? '<span class="nur-breit">' . public_icon('grid') . '</span><span class="nur-schmal">' . public_icon('feed') . '</span>' : public_icon($view ?? 'grid'))
            . '</summary><div class="anzeige-menue">' . $views . $modes . '</div></details>')
        . '</div></nav>'
        . '<main id="inhalt" tabindex="-1"' . ($view === null ? '' : ' class="uebersicht"') . '>' . $body . '</main></div>'
        . '<footer class="fuss">' . $pixelfed . '<span class="fuss-gruppe"><a class="knopf" href="' . $text('impressum') . '">' . e(t('site_imprint')) . '</a>'
        . '<a class="knopf" href="' . $text('datenschutz') . '">' . e(t('site_privacy')) . '</a></span></footer>'
        . '<script src="' . e(asset('site.js')) . '" defer></script>'
        . '</body></html>';
    exit;
}

function public_not_found(string $lang, int $status = 404): never
{
    set_page_language($lang);
    public_page($lang, t($status === 410 ? 'site_gone' : 'site_not_found'), '<div class="text"><h1>' . e(t($status === 410 ? 'site_gone' : 'site_not_found')) . '</h1>'
        . '<p><a class="textlink" href="/' . $lang . '/">' . e(t('site_to_stream')) . '</a></p></div>', '/', $status);
}

/**
 * Link preview (Open Graph, which messengers and social networks read).
 * @param array{title: string, description: string, path: string, image: ?array, alt: string} $preview
 */
function public_preview(array $preview): string
{
    $tags = ['og:type' => 'article', 'og:site_name' => 'geileplakate.berlin', 'og:title' => $preview['title'],
        'og:description' => $preview['description'], 'og:url' => public_address($preview['path'])];
    if ($preview['image'] !== null) {
        $tags += ['og:image' => public_address('/media/' . $preview['image']['storage_key']), 'og:image:width' => (int)$preview['image']['width'],
            'og:image:height' => (int)$preview['image']['height'], 'og:image:alt' => $preview['alt']];
    }
    $o = '<meta name="description" content="' . e($preview['description']) . '"><meta name="twitter:card" content="summary_large_image">';
    foreach ($tags as $property => $content) {
        $o .= '<meta property="' . $property . '" content="' . e((string)$content) . '">';
    }
    return $o;
}

/** Image of a published poster in sizes for every screen; width and height reserve the space while it loads. */
function public_image(int $posterId, string $alt, bool $first, string $sizes = '100vw'): string
{
    $images = public_images($posterId);
    $large = $images['web_l'] ?? null;
    if ($large === null) {
        return '';
    }
    $srcset = isset($images['web_s']) ? ' srcset="/media/' . e($images['web_s']['storage_key']) . ' ' . (int)$images['web_s']['width'] . 'w, /media/'
        . e($large['storage_key']) . ' ' . (int)$large['width'] . 'w" sizes="' . e($sizes) . '"' : '';
    return '<img src="/media/' . e($large['storage_key']) . '"' . $srcset . ' width="' . (int)$large['width'] . '" height="' . (int)$large['height']
        . '" alt="' . e($alt) . '" decoding="async"' . ($first ? ' fetchpriority="high"' : ' loading="lazy"') . '>';
}

function public_title(array $facts): string
{
    return $facts['title'] !== '' ? $facts['title'] : t('untitled');
}

function public_place(array $facts): string
{
    $place = $facts['place'];
    return $place === null ? '' : $place['name'] . ($place['ortsteil'] !== '' && $place['ortsteil'] !== $place['name'] ? ', ' . $place['ortsteil'] : '');
}

/** Kiez and Ortsteil, each linked to its list. A Kiez named like its Ortsteil links the wider one. */
function public_place_links(string $lang, array $facts): string
{
    $place = $facts['place'];
    if ($place === null) {
        return '';
    }
    $kiez = '<a href="/' . $lang . '/kiez/' . e($place['code']) . '">' . e($place['name']) . '</a>';
    if ($place['ortsteil'] === '') {
        return $kiez;
    }
    $district = '<a href="/' . $lang . '/' . ($lang === 'de' ? 'stadtteil' : 'district') . '/' . e(address_slug($place['ortsteil'])) . '">' . e($place['ortsteil']) . '</a>';
    return $place['ortsteil'] === $place['name'] ? $district : "$kiez, $district";
}

/** Names of designers or clients, joined. */
function public_names(array $credits): string
{
    return implode(', ', array_map(static fn($c) => $c['name'], $credits));
}

/** The line with a poster: title / Kiez, or the title alone while the Kiez is not known. */
function public_line(array $facts): string
{
    return e(public_title($facts)) . ($facts['place'] === null ? '' : ' <span class="ort">/ ' . e($facts['place']['name']) . '</span>');
}

/** Icon on the image of a series, with its number of motifs for screen readers. */
function public_series_icon(int $motifs): string
{
    return $motifs > 1 ? '<span class="serie-icon" role="img" aria-label="' . e(t('site_series', ['n' => $motifs])) . '">' . public_icon('series') . '</span>' : '';
}

function public_number(int $number): string
{
    return str_pad((string)$number, 3, '0', STR_PAD_LEFT);
}

function page_public_stream(string $lang): never
{
    $view = public_view();
    [$items, $more, $any] = public_entries($lang, $view, "/$lang/");
    $card = in_array($view, ['auto', 'grid'], true) && public_before() === null && $any;
    $o = '<h1 class="versteckt">' . e(t('site_stream')) . '</h1>' . ($any ? '' : '<p class="leer">' . e(t(public_before() === null ? 'site_empty' : 'site_no_older')) . '</p>')
        . $items . $more;
    public_page($lang, 'geileplakate.berlin', $o, public_stream_path('/', $view, public_before()), view: $view, card: $card, section: 'posters');
}

/** Posters that share a tag, a Kiez or an Ortsteil, shown like the stream (spec: Lists by tag and place). */
function page_public_list(string $lang, string $kind, string $key): never
{
    if ($kind === 'tag') {
        $tag = public_tag($key, $lang) ?? public_not_found($lang);
        if ($tag[0] === 'merged') {
            header('Location: /' . $lang . '/tag/' . $tag[1], true, 301);
            exit;
        }
        if ($tag[0] === 'gone') {
            public_not_found($lang, 410);
        }
        [, $name, $filter] = $tag;
        $alternate = ['de' => "/de/tag/$key", 'en' => "/en/tag/$key"];
    } elseif ($kind === 'kiez') {
        [$name, $filter] = public_kiez($key) ?? public_not_found($lang);
        $alternate = ['de' => "/de/kiez/$key", 'en' => "/en/kiez/$key"];
    } else {
        [$name, $filter] = public_ortsteil($key) ?? public_not_found($lang);
        $alternate = ['de' => "/de/stadtteil/$key", 'en' => "/en/district/$key"];
    }
    $count = public_count($filter);
    if ($count === 0) {
        public_not_found($lang);
    }
    $view = public_view();
    $base = $alternate[$lang];
    [$items, $more, $any] = public_entries($lang, $view, $base, $filter);
    $o = '<div class="listen-kopf"><a class="zurueck" href="/' . $lang . '/">← ' . e(t('site_overview')) . '</a>'
        . '<h1>' . e($name) . '</h1><p class="anzahl">' . e(t($count === 1 ? 'site_count_one' : 'site_count', ['n' => $count])) . '</p></div>'
        . ($any ? '' : '<p class="leer">' . e(t('site_no_older')) . '</p>') . $items . $more;
    public_page($lang, $name . ' · geileplakate.berlin', $o,
        array_map(static fn(string $a): string => public_stream_path($a, $view, public_before()), $alternate), view: $view, base: $base, section: 'posters');
}

/** Number below which an older page of the stream or of a list starts, or null for the first page. */
function public_before(): ?int
{
    $before = $_GET['before'] ?? null;
    return is_string($before) && ctype_digit($before) ? (int)$before : null;
}

/**
 * One page of entries in a view, and the link to the older ones.
 * @param ?array{0: string, 1: list<int>} $filter narrows to a list; its entries lead to the first matching motif
 * @return array{0: string, 1: string, 2: bool} the entries, the link, and whether there are any
 */
function public_entries(string $lang, string $view, string $base, ?array $filter = null): array
{
    $size = PUBLIC_VIEWS[$view === 'auto' ? 'grid' : $view];
    $entries = public_stream(public_before(), $size, $filter);
    $older = count($entries) > $size;
    $entries = array_slice($entries, 0, $size);
    // Grid: three columns, two on a phone; feed: one poster under the other; list: number and title.
    $sizes = ['grid' => '(max-width: 700px) 50vw, 33vw', 'auto' => '(max-width: 700px) 100vw, 33vw'][$view] ?? '100vw';
    $items = '';
    foreach ($entries as $i => $p) {
        $facts = poster_public_facts($p, $lang);
        $href = '/' . $lang . ($filter === null ? '/' . (int)$p['public_no'] : poster_path((int)$p['id']));
        if ($view === 'list') {
            $image = public_images((int)$p['id'])['web_s'] ?? null;
            $items .= '<a href="' . $href . '"' . ($image !== null ? ' data-bild="/media/' . e($image['storage_key']) . '"' : '') . '>'
                . '<span class="nr">' . public_number((int)$p['public_no']) . '</span> <span class="werk">' . e(public_title($facts)) . '</span></a>';
            continue;
        }
        $items .= '<a href="' . $href . '"><span class="bild-rahmen">' . public_image((int)$p['id'], $facts['alt_text'], $i < 3, $sizes) . public_series_icon((int)$p['motifs']) . '</span>'
            . '<p class="zeile">' . public_line($facts) . '</p></a>';
    }
    $more = '';
    if ($older) {
        $last = end($entries);
        $more = '<p class="mehr"><a class="knopf" href="' . e(public_stream_path($base, $view, (int)$last['public_no'])) . '">' . e(t('site_older')) . '</a></p>';
    }
    return [$entries ? '<div class="' . (['list' => 'liste', 'auto' => 'grid auto'][$view] ?? $view) . '">' . $items . '</div>' : '', $more, (bool)$entries];
}

/** About, Beta, imprint or privacy on a page of its own; site.js opens all but About as a window over the page. */
function page_public_text(string $lang, string $key): never
{
    $html = site_text($key, $lang);
    $title = trim(strip_tags((string)(preg_match('~<h1[^>]*>(.*?)</h1>~s', $html, $m) ? $m[1] : $key)));
    // About is a page of its own with the short imprint beside it; the other texts can be closed.
    $o = '<div class="text text-' . $key . '">' . ($key === 'ueber'
        ? '<div>' . $html . '</div>' . site_short_imprint($lang)
        : '<div class="text-kopf"><a class="schliessen" href="/' . $lang . '/">' . e(t('site_close')) . ' ×</a></div>' . $html) . '</div>';
    public_page($lang, $title . ' · geileplakate.berlin', $o, ['de' => '/de/' . SITE_TEXT_PAGES[$key]['de'], 'en' => '/en/' . SITE_TEXT_PAGES[$key]['en']], section: $key === 'ueber' ? 'about' : null);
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
    [$arrows, $steps, $at, $count] = public_slideshow($lang, $poster);
    $alt = $facts['alt_text'] !== '' ? $facts['alt_text'] : $title . ($count > 1 ? ', ' . t('site_motif', ['n' => $at]) : '');
    // Everything below the way back keeps to the width of the poster (site.css).
    $o = '<article class="plakat"><a class="zurueck" href="/' . $lang . '/">← ' . e(t('site_overview')) . '</a>'
        . '<div class="plakat-spalte"><h1 class="zeile">' . public_line($facts) . '</h1>'
        . '<div class="dia-buehne">' . public_image((int)$poster['id'], $alt, true) . $arrows . '</div>' . $steps;
    $client = public_names($facts['clients']);
    $o .= '<dl class="fakten"><dt>' . e(t('site_number')) . '</dt><dd>' . public_number($number) . '</dd>'
        . '<dt>' . e(t('site_poster')) . '</dt><dd>' . e($title) . '</dd>'
        . '<dt>' . e(t('site_client')) . '</dt><dd>' . e($client !== '' ? $client : t('site_unknown')) . '</dd>'
        . '<dt>' . e(t('site_design')) . '</dt><dd>' . ($facts['designers'] ? e(public_names($facts['designers'])) : e(t('site_unknown')) . tip_link($lang, $path, $label)) . '</dd>';
    $rows = ['site_place' => public_place_links($lang, $facts), 'site_date' => e((string)$facts['date']),
        'tags' => implode('', array_map(static fn($t) => '<a href="/' . $lang . '/tag/' . e($t['key']) . '" class="marke">' . e($t['name']) . '</a>', $facts['tags']))];
    foreach (array_filter($rows, static fn($v) => $v !== '') as $key => $value) {
        $class = $key === 'tags' ? ' class="marken"' : '';
        $o .= '<dt' . $class . '>' . e(t($key)) . '</dt><dd' . $class . '>' . $value . '</dd>';
    }
    $o .= '</dl>' . ($facts['note'] !== '' ? '<p class="notiz">' . e($facts['note']) . '</p>' : '');
    // In stream order: back to the newer entry, on to the older one.
    [$newer, $older] = public_neighbours($number);
    $o .= '<nav class="weiter">' . ($newer !== null ? '<a rel="prev" href="/' . $lang . '/' . $newer . '">' . e(t('site_previous')) . '</a>' : '')
        . ($older !== null ? '<a rel="next" href="/' . $lang . '/' . $older . '">' . e(t('site_next')) . '</a>' : '') . '</nav></div></article>';
    $description = $facts['alt_text'] !== '' ? $facts['alt_text'] : implode(', ', array_filter([t('site_preview'), $client,
        $facts['place']['name'] ?? '', (string)$facts['date']]));
    public_page($lang, $title . ' · geileplakate.berlin', $o, $path, section: 'posters', preview: ['title' => $title, 'description' => $description,
        'path' => '/' . $lang . $path, 'image' => public_images((int)$poster['id'])['web_l'] ?? null, 'alt' => $alt]);
}

/**
 * Slideshow of a series: arrows to the previous and next motif, which lie on the poster, and a stepper
 * below it with one step per motif.
 * @return array{0: string, 1: string, 2: int, 3: int} arrows, stepper, the motif's place in the series and the number of motifs
 */
function public_slideshow(string $lang, array $poster): array
{
    $motifs = entry_posters((int)$poster['entry_id'], true);
    $count = count($motifs);
    $at = (int)array_search((int)$poster['id'], $motifs, true);
    if ($count < 2) {
        return ['', '', 1, $count];
    }
    $link = static fn(int $i, string $text, string $rel) => isset($motifs[$i])
        ? '<a rel="' . $rel . '" href="/' . $lang . poster_path($motifs[$i]) . '" aria-label="' . e(t($text)) . '">' . public_icon($rel) . '</a>'
        : '<a aria-disabled="true" aria-label="' . e(t($text)) . '">' . public_icon($rel) . '</a>';
    $steps = '';
    foreach ($motifs as $i => $motif) {
        $steps .= '<a href="/' . $lang . poster_path($motif) . '" aria-label="' . e(t('site_motif', ['n' => $i + 1])) . '"' . ($i === $at ? ' aria-current="true"' : '') . '></a>';
    }
    return ['<nav class="diashow" aria-label="' . e(t('motif_of', ['n' => $at + 1, 'total' => $count])) . '">'
        . $link($at - 1, 'site_motif_previous', 'prev') . $link($at + 1, 'site_motif_next', 'next') . '</nav>',
        '<nav class="stufen" aria-label="' . e(t('site_motifs')) . '">' . $steps . '</nav>', $at + 1, $count];
}

/** Email link for naming the designer of a poster; empty without a contact address. */
function tip_link(string $lang, string $path, string $label): string
{
    $contact = setting('contact_email');
    if (!filter_var($contact, FILTER_VALIDATE_EMAIL)) {
        return '';
    }
    $address = public_address('/' . $lang . $path);
    $mail = 'mailto:' . $contact . '?subject=' . rawurlencode(t('tip_subject', ['poster' => $label]))
        . '&body=' . rawurlencode(t('tip_body', ['poster' => $label, 'address' => $address]));
    return ' <a class="tip" href="' . e($mail) . '">' . e(t('site_design_tip')) . '</a>';
}
