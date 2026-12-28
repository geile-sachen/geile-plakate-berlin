<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
//
// Names and links of designers and organisers (spec: designer-credits).

declare(strict_types=1);

function page_designers(): void { page_credits('designers'); }
function page_designer(int $id): void { page_credit('designers', $id); }
function page_organisers(): void { page_credits('organisers'); }
function page_organiser(int $id): void { page_credit('organisers', $id); }

function page_credits(string $kind): void
{
    require_login();
    $o = '<h1>' . e(t($kind)) . '</h1><p>' . e(t($kind . '_intro')) . '</p>';
    $records = list_credits($kind);
    if (!$records) {
        $o .= '<p>' . e(t('list_empty')) . '</p>';
    } else {
        $o .= '<table class="vocab"><tr><th>' . e(t('designer_name')) . '</th><th>' . e(t('uses')) . '</th></tr>';
        foreach ($records as $d) {
            $o .= '<tr><td><a href="/' . $kind . '/' . (int)$d['id'] . '">' . e($d['name']) . '</a>'
                . (credit_links($d) ? '<br><small>' . e(implode(' · ', credit_links($d))) . '</small>' : '') . '</td><td>' . (int)$d['posters'] . '</td></tr>';
        }
        $o .= '</table>';
    }
    page(t($kind), flash() . $o);
}

function page_credit(string $kind, int $id): void
{
    require_login();
    $record = find_credit($kind, $id) ?? error_page(404, 'Not found');
    $error = null;
    if (is_post()) {
        require_csrf();
        $record['name'] = (string)($_POST['name'] ?? '');
        $links = is_array($_POST['links'] ?? null) ? array_values(array_filter($_POST['links'], is_string(...))) : [];
        $error = update_credit($kind, $id, $record['name'], $links);
        $record['url'] = implode("\n", $links);
        if ($error === null) {
            flash(t('saved'));
            redirect('/' . $kind);
        }
        http_response_code(422);
    }
    page(t($kind), '<p class="back-link"><a href="/' . $kind . '">← ' . e(t($kind)) . '</a></p><h1>' . e(find_credit($kind, $id)['name']) . '</h1>'
        . ($error !== null ? '<p class="error" role="alert">' . e($error) . '</p>' : '')
        . '<form method="post" action="/' . $kind . '/' . $id . '" class="stack">' . csrf_field()
        . '<label>' . e(t('designer_name')) . '<input name="name" maxlength="190" value="' . e($record['name']) . '" required></label>'
        . link_fields(explode("\n", $record['url'])) . '<button>' . e(t('save')) . '</button></form>' . credit_poster_list($kind, $id));
}

/** The posters of a designer or organiser, to check them: the picture opens full screen, the name opens the poster. */
function credit_poster_list(string $kind, int $id): string
{
    $posters = credit_posters($kind, $id);
    $o = '<h2>' . e(t('credit_posters', ['n' => (string)count($posters)])) . '</h2><ul class="grid">';
    foreach ($posters as $p) {
        $picture = $p['thumb_key'] ?? $p['large_key'];
        $o .= '<li>' . ($picture !== null ? '<a class="enlarge" href="/file/' . e((string)($p['large_key'] ?? $picture)) . '" title="' . e(t('enlarge')) . '"><img src="/file/'
            . e((string)$picture) . '" alt="" loading="lazy"></a>' : '')
            . '<span><a href="/poster/' . (int)$p['id'] . '">' . e(poster_name($p)) . '</a></span></li>';
    }
    return $o . '</ul>' . ($posters ? poster_viewer() : '');
}

/** One field per link and one empty field for another, up to the maximum. @param list<string> $links */
function link_fields(array $links): string
{
    $links = array_values(array_filter($links, static fn($l) => trim($l) !== ''));
    $o = '<fieldset><legend>' . e(t('designer_links')) . '</legend><div class="stack">';
    foreach (array_slice([...$links, ''], 0, MAX_CREDIT_LINKS) as $i => $link) {
        $o .= '<input name="links[' . $i . ']" inputmode="url" maxlength="500" value="' . e($link) . '" aria-label="'
            . e(t('designer_link_n', ['n' => (string)($i + 1)])) . '">';
    }
    return $o . '<small class="meta">' . e(t('designer_links_hint')) . '</small></div></fieldset>';
}

/** Designers on the review page. */
function designer_fields(int $posterId): string
{
    return credit_fields('designers', array_column(poster_designers($posterId), 'name'), null);
}

/** Organisers on the review page; what the AI read comes as a ticked suggestion. */
function organiser_fields(int $posterId): string
{
    $suggestion = organiser_suggestion($posterId);
    return ($suggestion !== null ? '<input type="hidden" name="suggested_organiser" value="' . e($suggestion) . '">' : '')
        . credit_fields('organisers', $suggestion !== null ? [$suggestion] : array_column(poster_organisers($posterId), 'name'), $suggestion);
}

/**
 * Names as ticked chips (unticking removes one) and a button that opens a field for another name.
 * @param list<string> $names
 */
function credit_fields(string $kind, array $names, ?string $suggestion): string
{
    $o = '<fieldset class="credits"><legend>' . e(t($kind)) . '</legend>';
    if ($names) {
        $o .= '<div class="chips">';
        foreach ($names as $i => $name) {
            $ai = $name === $suggestion;
            $o .= '<label class="chip' . ($ai ? ' ai' : '') . '"><input type="checkbox" name="' . $kind . '[' . $i . ']" value="' . e($name) . '" checked>'
                . '<span>' . e($name) . ($ai ? ' <i>AI</i>' : '') . '</span></label>';
        }
        $o .= '</div>';
    }
    if (count($names) < MAX_DESIGNERS) {
        $o .= '<details class="add"><summary>+ ' . e(t($kind . '_add')) . '</summary>'
            . '<input name="' . $kind . '[' . count($names) . ']" list="' . $kind . '" autocomplete="off" maxlength="190" aria-label="' . e(t($kind . '_add')) . '">'
            . '<small class="meta">' . e(t($kind . '_hint')) . ' <a href="/' . $kind . '">' . e(t('designers_edit')) . '</a></small></details>';
    }
    $o .= '<datalist id="' . $kind . '">';
    foreach (list_credits($kind) as $d) {
        $o .= '<option value="' . e($d['name']) . '">';
    }
    return $o . '</datalist></fieldset>';
}
