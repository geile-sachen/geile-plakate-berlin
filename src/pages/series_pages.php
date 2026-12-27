<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
//
// Linking the motifs of a series (spec: poster-series).

declare(strict_types=1);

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
                default => null,
            };
        }
        $names = ['occasion' => t('series_occasion'), 'designers' => t('designers'), 'venue' => t('field_venue'), 'organiser' => t('field_organiser')];
        flash(t('saved') . ($taken ? ' ' . t('series_taken', ['facts' => implode(', ', array_map(static fn($name) => $names[$name], $taken))]) : ''));
        redirect('/poster/' . $id . '/series');
    }
    $motifs = series_motifs($poster);
    $o = flash() . '<p><a href="/poster/' . $id . '">← ' . e(t('publish_back')) . '</a></p><h1>' . e(t('series')) . '</h1><p>' . e(t('series_intro')) . '</p>';
    if ($motifs) {
        $o .= '<ol class="grid">';
        foreach ($motifs as $i => $m) {
            $o .= '<li>' . motif_link($m, ($i + 1) . ' / ' . count($motifs))
                . motif_button($id, $m, 'forward', t('series_forward'), $i === 0) . motif_button($id, $m, 'remove', t('series_remove')) . '</li>';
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
    $o .= '<h2>' . e(t('series_add')) . '</h2>';
    if (!$others) {
        $o .= '<p>' . e(t('list_empty')) . '</p>';
    }
    $o .= '<ul class="grid">';
    foreach ($others as $m) {
        $o .= '<li>' . motif_link($m, $m['series_id'] !== null ? t('series') : '') . motif_button($id, $m, 'link', t('series_link')) . '</li>';
    }
    page(t('series'), $o . '</ul>' . pager('/poster/' . $id . '/series', [], $page, $total));
}

function motif_link(array $motif, string $note): string
{
    return '<a href="/poster/' . (int)$motif['id'] . '">'
        . ($motif['thumb_key'] ? '<img src="/file/' . e($motif['thumb_key']) . '" alt="" loading="lazy">' : '')
        . '<span>' . ($note !== '' ? e($note) . ' · ' : '') . e($motif['title'] ?: '#' . $motif['id']) . '</span></a>';
}

function motif_button(int $posterId, array $motif, string $action, string $label, bool $disabled = false): string
{
    return '<form method="post" action="/poster/' . $posterId . '/series">' . csrf_field()
        . '<input type="hidden" name="action" value="' . $action . '"><input type="hidden" name="motif" value="' . (int)$motif['id'] . '">'
        . '<button class="secondary small"' . ($disabled ? ' disabled' : '') . ' aria-label="' . e($label . ': ' . ($motif['title'] ?: '#' . $motif['id'])) . '">'
        . e($label) . '</button></form>';
}

/** Button for the poster page, with the poster's place in its series. */
function series_button(array $poster): string
{
    $ids = motif_ids($poster);
    $place = count($ids) > 1 ? ' ' . ((int)array_search((int)$poster['id'], $ids, true) + 1) . ' / ' . count($ids) : ' …';
    return '<a class="button secondary" href="/poster/' . (int)$poster['id'] . '/series">' . e(t('series') . $place) . '</a>';
}
