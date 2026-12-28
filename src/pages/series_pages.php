<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
//
// Linking the motifs of a series (spec: poster-series).

declare(strict_types=1);

/** Links the posters selected in the Inbox. */
function page_series_define(): void
{
    require_login();
    if (!is_post()) {
        redirect('/inbox?select=1');
    }
    require_csrf();
    $ids = array_values(array_filter(array_unique(array_map(intval(...), (array)($_POST['posters'] ?? []))),
        static fn($id) => find_poster($id) !== null));
    if (count($ids) < 2) {
        flash(t('series_define_too_few'));
        redirect('/inbox?select=1');
    }
    flash(series_saved(link_series($ids)));
    redirect('/poster/' . $ids[0] . '/series');
}

/** @param list<string> $taken names from SHARED_FACTS */
function series_saved(array $taken): string
{
    $names = ['occasion' => t('series_occasion'), 'designers' => t('designers'), 'venue' => t('field_venue'), 'clients' => t('clients')];
    return t('saved') . ($taken ? ' ' . t('series_taken', ['facts' => implode(', ', array_map(static fn($name) => $names[$name], $taken))]) : '');
}

function page_poster_series(int $id): void
{
    require_login();
    $poster = find_poster($id) ?? error_page(404, 'Not found');
    if (is_post()) {
        require_csrf();
        $motif = (int)($_POST['motif'] ?? 0);
        $action = $_POST['action'] ?? '';
        $taken = [];
        if ($action === 'link') {
            $taken = link_posters($id, $motif);
        } elseif (in_array($motif, motif_ids($poster), true)) {
            match ($action) {
                'forward' => move_motif_forward($motif),
                'remove' => remove_from_series($motif),
                'hide' => take_down_motif($motif),
                'show' => publish_motif_again($motif),
                default => null,
            };
        }
        flash(series_saved($taken));
        redirect('/poster/' . $id . '/series');
    }
    $motifs = series_motifs($poster);
    $o = flash() . '<p class="back-link"><a href="' . ($motifs ? poster_area($poster) . '">← ' . e(t(substr(poster_area($poster), 1))) : '/poster/' . $id . '">← ' . e(t('publish_back'))) . '</a></p><h1>' . e(t('series')) . '</h1>'
        . ($motifs ? '' : '<p>' . e(t('series_intro')) . '</p>');
    if ($motifs) {
        $o .= series_publishing_box($id, $motifs) . '<ol class="grid">';
        foreach ($motifs as $i => $m) {
            $o .= '<li>' . motif_link($m, ($i + 1) . ' / ' . count($motifs) . ($m['status'] === 'tagged' ? ' ✓' : ''))
                . motif_button($id, $m, 'forward', t('series_forward'), $i === 0) . motif_button($id, $m, 'remove', t('series_remove'))
                . ($m['entry_id'] === null ? '' : ($m['is_public'] ? motif_button($id, $m, 'hide', t('motif_hide'))
                    : motif_button($id, $m, 'show', t('motif_show')))) . '</li>';
        }
        $o .= '</ol>';
    }
    // Every other poster, newest first: motifs of a series are often uploaded together.
    $own = implode(',', motif_ids($poster));
    $total = (int)db()->query("SELECT COUNT(*) FROM posters WHERE id NOT IN ($own)")->fetchColumn();
    $page = list_page($total);
    $others = db()->query("SELECT p.*, f.storage_key AS thumb_key FROM posters p
        LEFT JOIN poster_files f ON f.poster_id = p.id AND f.kind = 'thumb' AND f.replaced_at IS NULL
        WHERE p.id NOT IN ($own) ORDER BY p.created_at DESC, p.id DESC
        LIMIT " . LIST_PAGE . ' OFFSET ' . ($page - 1) * LIST_PAGE)->fetchAll();
    // On a finished series the long list of other posters is in the way.
    $o .= '<details class="filter"' . (!$motifs || isset($_GET['page']) ? ' open' : '') . '><summary>' . e(t('series_add')) . '</summary>';
    if (!$others) {
        $o .= '<p>' . e(t('list_empty')) . '</p>';
    }
    $o .= '<ul class="grid">';
    foreach ($others as $m) {
        $o .= '<li>' . motif_link($m, $m['series_id'] !== null ? t('series') : '') . motif_button($id, $m, 'link', t('series_link')) . '</li>';
    }
    page(t('series'), $o . '</ul>' . pager('/poster/' . $id . '/series', [], $page, $total) . '</details>', true, poster_area($poster));
}

function motif_link(array $motif, string $note): string
{
    return '<a href="/poster/' . (int)$motif['id'] . '">'
        . ($motif['thumb_key'] ? '<img src="/file/' . e($motif['thumb_key']) . '" alt="" loading="lazy">' : '')
        . '<span>' . ($note !== '' ? e($note) . ' · ' : '') . e(poster_name($motif)) . '</span></a>';
}

function motif_button(int $posterId, array $motif, string $action, string $label, bool $disabled = false): string
{
    return '<form method="post" action="/poster/' . $posterId . '/series">' . csrf_field()
        . '<input type="hidden" name="action" value="' . $action . '"><input type="hidden" name="motif" value="' . (int)$motif['id'] . '">'
        . '<button class="secondary small"' . ($disabled ? ' disabled' : '') . ' aria-label="' . e($label . ': ' . poster_name($motif)) . '">'
        . e($label) . '</button></form>';
}

/** Button for the poster page, with the poster's place in its series. */
function series_button(array $poster): string
{
    $ids = motif_ids($poster);
    $place = count($ids) > 1 ? ' ' . ((int)array_search((int)$poster['id'], $ids, true) + 1) . ' / ' . count($ids) : ' …';
    return '<a class="button secondary" href="/poster/' . (int)$poster['id'] . '/series">' . e(t('series') . $place) . '</a>';
}
