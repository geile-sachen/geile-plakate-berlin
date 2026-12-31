<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
//
// Page layout for the private area: plain HTML, works on a phone.

declare(strict_types=1);

/** Address of an own script or stylesheet that changes with the file, so browsers never mix old and new versions. */
function asset(string $name): string
{
    return '/assets/' . $name . '?v=' . substr((string)hash_file('sha256', APP_ROOT . '/public/assets/' . $name), 0, 12);
}

/** Prints a full page. $body is already-escaped HTML. $area is the menu entry a page without its own entry belongs to. */
function page(string $title, string $body, bool $nav = true, string $area = ''): void
{
    header('Content-Type: text/html; charset=utf-8');
    header('Cache-Control: no-store');
    header('X-Robots-Tag: noindex');
    $user = $nav ? current_user() : null;
    $other = lang() === 'de' ? 'en' : 'de';
    echo '<!DOCTYPE html><html lang="' . e(lang()) . '"><head><meta charset="utf-8">'
        . '<meta name="viewport" content="width=device-width, initial-scale=1">'
        . '<meta name="robots" content="noindex"><title>' . e($title) . ' · geileplakate</title>'
        . '<link rel="stylesheet" href="' . e(asset('app.css')) . '"><link rel="manifest" href="/manifest.webmanifest">'
        . '<meta name="theme-color" content="#ffffff" media="(prefers-color-scheme: light)">'
        . '<meta name="theme-color" content="#121212" media="(prefers-color-scheme: dark)"><link rel="apple-touch-icon" href="/assets/icon-192.png">'
        . '<meta name="apple-mobile-web-app-capable" content="yes"></head><body>';
    $here = (string)parse_url((string)($_SERVER['REQUEST_URI'] ?? '/'), PHP_URL_PATH);
    if ($user !== null) {
        echo menu($here, $area) . upload_bar();
        // Not after a form was sent: reloading would send it again.
        echo in_array($_SERVER['REQUEST_METHOD'] ?? 'GET', ['GET', 'HEAD'], true) ? pull_to_refresh() : '';
    }
    echo '<main>' . $body . '</main>'
        . ($user === null ? '<footer><a href="' . language_address($other, $here) . '" lang="' . $other . '">' . LANGUAGES[$other] . '</a></footer>' : '')
        . '</body></html>';
}

/** Hint and script for pulling the page down to refresh it. */
function pull_to_refresh(): string
{
    return '<p id="refresh" class="refresh" role="status" hidden data-pull="' . e(t('refresh_pull')) . '" data-release="' . e(t('refresh_release'))
        . '" data-busy="' . e(t('refresh_busy')) . '"></p><script src="' . e(asset('refresh.js')) . '" defer></script>';
}

const LANGUAGES = ['de' => 'Deutsch', 'en' => 'English'];

/** Address that changes the language and leads back to a page, escaped for HTML. */
function language_address(string $language, string $back): string
{
    return '/lang?to=' . $language . '&amp;back=' . e(rawurlencode($back));
}

/** Pages reached from the taxonomy or the settings, so the menu marks the right entry. */
const AREAS = [
    '/vocabulary' => ['/designers', '/clients'],
    '/settings' => ['/account', '/backup', '/shortcut', '/design'],
];

/** Header of the private app: the daily pages, everything else under "More", and the button to upload. */
function menu(string $here, string $area = ''): string
{
    foreach (AREAS as $entry => $pages) {
        foreach ($pages as $page) {
            if ($here === $page || str_starts_with($here, $page . '/')) {
                $area = $entry;
            }
        }
    }
    $link = static function (string $path, string $text, bool $plus = false) use ($here, $area): string {
        $current = $here === $path ? ' aria-current="page"' : ($area === $path || str_starts_with($here, $path . '/') ? ' aria-current="true"' : '');
        return '<a href="' . $path . '"' . $current . ($plus ? ' class="plus" title="' . e(t($text)) . '" aria-label="' . e(t($text)) . '">+' : '>' . e(t($text))) . '</a>';
    };
    return '<header class="bar"><a href="/inbox" class="brand">geileplakate</a><nav>'
        . $link('/inbox', 'inbox') . $link('/planned', 'planned') . $link('/collection', 'collection') . '</nav>' . $link('/upload', 'upload', true)
        . '<button type="button" class="more" popovertarget="more">' . e(t('more')) . '</button>'
        . '<div id="more" class="menu" popover>' . $link('/vocabulary', 'taxonomy') . $link('/settings', 'settings')
        . '<a href="' . e(reload_address($here)) . '">' . e(t('reload')) . '</a>'
        . '<form method="post" action="/logout">' . csrf_field() . '<button>' . e(t('sign_out')) . '</button></form>'
        . '<p class="meta">' . e(t('version', ['version' => version_label() ?? t('version_dev')])) . '</p></div></header>';
}

/**
 * Address of the open page, to load it again from the server. A link and not a reload,
 * because a reload would send a form a second time.
 */
function reload_address(string $here): string
{
    $query = (string)parse_url((string)($_SERVER['REQUEST_URI'] ?? '/'), PHP_URL_QUERY);
    // Only one slash at the start: two would lead to another website.
    return '/' . ltrim($here, '/\\') . ($query === '' ? '' : '?' . $query);
}

/** Heading of the taxonomy with a link to each of its lists; $list is the open one. */
function taxonomy_head(string $list): string
{
    $o = '<h1>' . e(t('taxonomy')) . '</h1><nav class="chips states" aria-label="' . e(t('taxonomy')) . '">';
    foreach (['vocabulary', 'designers', 'clients'] as $each) {
        $o .= '<a class="chip" href="/' . $each . '"' . ($each === $list ? ' aria-current="page"' : '') . '><span>' . e(t($each)) . '</span></a>';
    }
    return $o . '</nav>';
}

/** Redirect after a POST (local paths only). */
function redirect(string $path): never
{
    if (!preg_match('~^/(?![/\\\\])[^\\\\\s]*$~', $path)) {
        $path = '/';
    }
    header('Location: ' . $path, true, 303);
    exit;
}
