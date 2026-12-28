<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
//
// Poster review screen, vocabulary, proposals, settings.

declare(strict_types=1);

function is_post(): bool
{
    return ($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST';
}

function flash(?string $set = null): string
{
    if ($set !== null) {
        set_cookie('gp_flash', $set, 0);
        return '';
    }
    $m = (string)($_COOKIE['gp_flash'] ?? '');
    if ($m !== '') {
        set_cookie('gp_flash', '', time() - 3600);
        return '<p class="flash" role="status">' . e(mb_substr($m, 0, 300)) . '</p>';
    }
    return '';
}

/** The AI answer the review form showed, 0 for none; null when the form does not say. */
function shown_ai_run(): ?int
{
    return isset($_POST['ai_run']) ? (int)$_POST['ai_run'] : null;
}

/** Saves place and date from the review form, as far as they were sent. Returns what is wrong with them, or null. */
function save_place_and_date(array $p, array $given): ?string
{
    $problem = null;
    if (isset($given['place']) && places_loaded()) {
        $wanted = trim((string)$given['place']);
        $newPlace = find_place_choice($wanted);
        if ($wanted !== '' && $newPlace === null) {
            $problem = t('place_unknown', ['place' => mb_substr($wanted, 0, 100)]);
        } elseif ($newPlace !== ($p['place_id'] !== null ? (int)$p['place_id'] : null)) {
            set_poster_place((int)$p['id'], $newPlace);
        }
    }
    if (isset($given['spotted_on']) && !save_photo_date($p, trim((string)$given['spotted_on']))) {
        $problem = t('date_impossible');
    }
    return $problem;
}

/** Saves designers, clients and the owner's sentence from the review form, as far as they were sent. */
function save_credits_and_note(array $p, array $given, bool $done): void
{
    if (is_array($given['designers'] ?? null)) {
        save_poster_designers((int)$p['id'], $given['designers']);
    }
    if (is_array($given['clients'] ?? null)) {
        save_reviewed_clients($p, $given['clients'], (string)($given['suggested_client'] ?? ''), $done);
    }
    save_poster_note((int)$p['id'], $given);
}

/** Saves the review. Shows a finished poster (collection_pages.php), or the form: always for one in the Inbox, otherwise on request. */
function page_poster(int $id, bool $edit = false): void
{
    require_login();
    $p = find_poster($id) ?? error_page(404, 'Not found');
    if (is_post()) {
        require_csrf();
        $done = isset($_POST['done']);
        $suggest = isset($_POST['suggest']);
        $form = '/poster/' . $id . ($p['status'] === 'tagged' ? '/edit' : '');
        $shownRun = shown_ai_run();
        // The AI answered while the form was open: its suggestions have to be seen before they count.
        $arrived = $p['reviewed_at'] === null && $shownRun !== null && (int)(ai_latest($id)['id'] ?? 0) > $shownRun;
        $problem = save_place_and_date($p, $_POST);
        $done = $done && $problem === null && !$arrived;
        save_credits_and_note($p, $_POST, $done);
        save_review($id, (array)($_POST['tags'] ?? []), $_POST, $done, $suggest || $arrived, $shownRun);
        if ($problem !== null || $arrived) {
            flash($problem ?? t('ai_arrived'));
            redirect($form);
        }
        // Only the first time, so that a field emptied on another motif later stays empty.
        if ($done && $p['reviewed_at'] === null) {
            pass_facts_on($id);
        }
        if ($suggest) {
            // Only what this page showed counts as unticked; newer suggestions may have arrived since. Confirming
            // a category has already removed its unticked ones, so the page is asked and not the database.
            suggest_again($id, array_diff(array_map('intval', (array)($_POST['suggested'] ?? [])),
                array_map('intval', (array)($_POST['tags'] ?? []))));
            redirect($form);
        }
        if ($done) {
            $next = next_inbox_poster($id);
            redirect($next !== null ? '/poster/' . $next : '/inbox');
        }
        flash(t('saved'));
        redirect('/poster/' . $id);
    }
    $finished = $p['status'] === 'tagged';
    if ($finished && !$edit) {
        show_finished_poster($p);
        return;
    }
    $vocab = vocabulary();
    $state = poster_tag_state($id);
    $ai = ai_latest($id);
    $large = poster_file($id, 'large');
    $reviewed = $p['reviewed_at'] !== null;

    $o = flash() . '<p class="back-link"><a href="' . ($finished ? '/poster/' . $id : '/inbox') . '">← '
        . e(t($finished ? 'publish_back' : 'inbox')) . '</a></p>'
        . '<h1>' . e(poster_text_value($p, $ai, 'title') ?: ('#' . $id)) . '</h1>';

    $aiBox = '<div class="ai">';
    $status = match ($p['ai_status']) {
        'done' => t('ai_done', ['model' => (string)($ai['model'] ?? ''), 'confidence' => (string)($ai['confidence'] ?? '–')]),
        'failed' => t('ai_failed') . ': ' . (string)$p['ai_error'],
        'off' => t('ai_off'),
        default => $finished ? t('ai_not_used') : ai_wait_text($p, ai_blocked_reason()),
    };
    // The button sends the review form, so open changes are saved first. The hidden one before it keeps
    // the Enter key on "Save": browsers use a form's first button.
    $aiBox .= '<p>' . e($status) . '</p><button form="review" name="save" value="1" hidden></button>'
        . '<button form="review" name="suggest" value="1" class="secondary small" data-busy="' . e(t('ai_busy')) . '">'
        . e(t($p['ai_status'] === 'done' ? 'ai_again' : 'ai_now'))
        . '</button></div><script src="' . e(asset('busy.js')) . '" defer></script>';

    // Once the suggestions are in, the poster and its tags come first.
    $aiBelow = $p['ai_status'] === 'done';
    $o .= $aiBelow ? '' : $aiBox;

    $hints = $reviewed ? rule_hints($id, $vocab) : [];
    if ($hints) {
        $o .= '<p class="hint">' . e(t('rule_hint')) . ': ' . e(implode(', ', array_map('family_name', $hints))) . '</p>';
    }
    // After the first review, new suggestions are an offer: unticked, and named here so they are not missed.
    $offered = $reviewed ? array_filter($vocab, static fn($f) => array_filter($f['tags'],
        static fn($t) => ($state[(int)$t['id']]['source'] ?? '') === 'ai' && !$state[(int)$t['id']]['confirmed'])) : [];
    if ($offered) {
        $o .= '<p class="hint">' . e(t('ai_offered', ['families' => implode(', ', array_map('family_name', $offered))])) . '</p>';
    }

    // assets/review.js turns the <section>s into steps; without it they are one long form.
    $o .= '<form method="post" action="/poster/' . $id . '" class="review" id="review" data-confirm="/poster/' . $id . '/confirm" data-not-saved="' . e(t('step_not_saved')) . '"'
        . ($reviewed ? '' : ' data-steps') . '>' . csrf_field() . '<input type="hidden" name="ai_run" value="' . (int)($ai['id'] ?? 0) . '">'
        . '<div class="stage">' . ($large ? '<a class="enlarge" href="/file/' . e($large['storage_key']) . '" title="' . e(t('enlarge')) . '">'
            . '<img class="poster" src="/file/' . e($large['storage_key']) . '" alt="' . e(poster_text_value($p, $ai, 'alt_text') ?: t('enlarge')) . '"></a>' : '')
        . '<div class="where" hidden><div class="step"><p class="count" role="status"></p><progress value="0"></progress>'
        . '<select aria-label="' . e(t('step_category')) . '"></select><p class="rule"></p></div>'
        . '<button type="button" class="link mode" data-all="' . e(t('steps_all')) . '" data-single="' . e(t('steps_single')) . '"></button></div>'
        . '</div><div class="fields"><p class="error not-saved" role="alert" hidden></p>';
    if (!$reviewed && $ai !== null) {
        $o .= '<p class="meta">' . e(t('review_intro')) . '</p>';
    }
    $retired = retired_tags_on_poster($id);
    foreach ($vocab as $f) {
        $o .= '<section data-name="' . e(family_name($f)) . '" data-family="' . e($f['family_key']) . '" data-rule="' . e(family_rule_label($f))
            . '" data-min="' . (int)$f['min_tags'] . '" data-max="' . e((string)$f['max_tags']) . '">'
            . '<fieldset><legend>' . e(family_name($f)) . ' <small>' . e(family_rule_label($f)) . '</small></legend><div class="chips">';
        foreach ($f['tags'] as $t) {
            $s = $state[(int)$t['id']] ?? null;
            // Before the first review, AI suggestions start ticked: "accept all" is one tap on Done.
            $checked = $s !== null && ($s['confirmed'] || !$reviewed);
            $isAi = $s !== null && $s['source'] === 'ai' && !$s['confirmed'];
            $o .= ($isAi && !$reviewed ? '<input type="hidden" name="suggested[]" value="' . (int)$t['id'] . '">' : '')
                . '<label class="chip' . ($isAi ? ' ai' : '') . '" title="' . e($t['definition']) . '">'
                . '<input type="checkbox" name="tags[]" value="' . (int)$t['id'] . '"' . ($checked ? ' checked' : '') . '>'
                . '<span>' . e(tag_name($t)) . ($isAi ? ' <i>AI</i>' : '') . '</span></label>';
        }
        $o .= '</div>';
        if (isset($retired[$f['family_key']])) {
            $o .= '<p class="hint">' . e(t('retired_on_poster', ['tags' => implode(', ', array_map('tag_name', $retired[$f['family_key']]))])) . '</p>';
        }
        $o .= '</fieldset></section>';
    }
    // The AI's reading, where it differs from the text that counts.
    $aiVersion = static function (string $field) use ($p, $ai): string {
        $text = (string)($ai['checked']['text'][$field] ?? '');
        return $text !== '' && $text !== poster_text_value($p, $ai, $field) ? '<small>' . e(t('ai_version', ['text' => $text]))
            . ' <button type="button" class="link" data-take="' . e($field) . '" data-text="' . e($text) . '">' . e(t('ai_take')) . '</button></small>' : '';
    };
    $o .= '<section data-name="' . e(t('texts')) . '"><fieldset><legend>' . e(t('texts')) . '</legend><div class="stack">';
    foreach (['title', 'dates', 'venue', 'languages'] as $field) {
        $o .= '<label>' . e(t('field_' . $field)) . '<input name="' . $field . '" value="' . e(poster_text_value($p, $ai, $field)) . '">' . $aiVersion($field) . '</label>';
    }
    foreach (['poster_text', 'alt_text'] as $field) {
        $o .= '<label>' . e(t('field_' . $field)) . '<textarea name="' . $field . '" rows="' . ($field === 'poster_text' ? 6 : 3) . '">'
            . e(poster_text_value($p, $ai, $field)) . '</textarea>'
            . $aiVersion($field) . '</label>';
    }
    $o .= '</div></fieldset></section>' . observation_fields($p, $ai) . '<section data-name="' . e(t('credits_place')) . '">' . designer_fields($id) . client_fields($id)
        . '<label>' . e(t('date_photographed')) . '<input type="date" name="spotted_on" value="'
        . e($p['spotted_source'] === 'upload' ? '' : $p['spotted_on']) . '">'
        . ($p['spotted_source'] === 'upload' ? '<small>' . e(t('date_unknown', ['date' => format_date($p['spotted_on'], lang())])) . '</small>' : '')
        . '</label><dl class="facts"><dt>' . e(t('place')) . '</dt><dd>' . e(place_label($p)) . '</dd></dl>'
        . (places_loaded() ? '<label>' . e(t('place_set')) . '<input name="place" list="places" autocomplete="off" value="'
            . e(place_choice_by_id($p['place_id'] !== null ? (int)$p['place_id'] : null)) . '"><small>' . e(t('place_private')) . '</small></label>' . place_datalist() : '')
        . '</section><div class="savebar"><button type="button" class="secondary back" hidden>' . e(t('step_back')) . '</button>'
        . '<button type="button" class="next" hidden>' . e(t('step_next')) . '</button><button name="save" value="1"' . ($finished ? '' : ' class="secondary"') . '>' . e(t('save')) . '</button>'
        . ($finished ? '' : '<button name="done" value="1">' . e(t('done_next')) . '</button>') . '</div></div></form>'
        . poster_viewer() . '<script src="' . e(asset('review.js')) . '" defer></script><script src="' . e(asset('take.js')) . '" defer></script>'
        . ($aiBelow ? $aiBox : '') . ($finished ? '' : more_actions($p));
    page('#' . $id, $o, true, poster_area($p));
}

/** The AI's observations and the owner's optional sentence written from them. */
function observation_fields(array $p, ?array $ai): string
{
    $observations = (array)($ai['checked']['observations'] ?? []);
    $o = '<section data-name="' . e(t('observations')) . '"><fieldset><legend>' . e(t('observations')) . '</legend>'
        . ($observations ? '<ul class="observations">' . implode('', array_map(static fn($x) => '<li>' . e((string)$x) . '</li>', $observations)) . '</ul>'
            : '<p class="meta">' . e(t('observations_none')) . '</p>')
        . '<div class="stack">';
    foreach (['note_de', 'note_en'] as $field) {
        $o .= '<label>' . e(t($field)) . '<textarea name="' . $field . '" rows="2" maxlength="' . POSTER_NOTE_LENGTH . '">'
            . e((string)$p[$field]) . '</textarea></label>';
    }
    return $o . '<small>' . e(t('note_hint')) . '</small></div></fieldset></section>';
}

/** Saves one step while going through the review: a category, or the fields sent (JSON answer, sent by assets/review.js). */
function page_poster_confirm(int $id): void
{
    require_login();
    if (!is_post()) {
        error_page(405, 'Method not allowed');
    }
    if (!csrf_valid()) {
        json_reply(['ok' => false], 400);
    }
    $poster = find_poster($id);
    $family = $_POST['family'] ?? null;
    if ($poster === null || ($family !== null && !in_array($family, array_column(vocabulary(), 'family_key'), true))) {
        json_reply(['ok' => false], 404);
    }
    if ($family !== null) {
        confirm_family($id, $family, (array)($_POST['tags'] ?? []), shown_ai_run());
        json_reply(['ok' => true]);
    }
    $problem = save_place_and_date($poster, $_POST);
    save_credits_and_note($poster, $_POST, false);
    save_review_texts($poster, $_POST, $poster['reviewed_at'] !== null, shown_ai_run());
    json_reply(['ok' => $problem === null, 'error' => $problem], $problem === null ? 200 : 422);
}

/** Asks the AI again about a finished poster; confirmed tags and texts stay, new suggestions show in the form. */
function page_poster_suggest(int $id): void
{
    require_login();
    if (!is_post()) {
        error_page(405, 'Method not allowed');
    }
    require_csrf();
    find_poster($id) ?? error_page(404, 'Not found');
    suggest_again($id, []);
    redirect('/poster/' . $id . '/edit');
}

/** Asks the AI while the owner waits, without the suggestions they just unticked. */
function suggest_again(int $id, array $unticked): void
{
    @set_time_limit(150);
    db()->prepare('UPDATE posters SET ai_tries = 0 WHERE id = ?')->execute([$id]);
    $err = ai_suggest($id, null, $unticked);
    flash($err === null ? t('ai_done_short') : t('ai_failed') . ': ' . $err);
}

function page_vocabulary(): void
{
    require_login();
    if (is_post()) {
        require_csrf();
        $fam = (string)($_POST['family'] ?? '');
        $de = trim((string)($_POST['name_de'] ?? ''));
        $en = trim((string)($_POST['name_en'] ?? ''));
        if (in_array($fam, array_column(vocabulary(), 'family_key'), true) && $de !== '' && $en !== '') {
            add_tag($fam, mb_substr($de, 0, 100), mb_substr($en, 0, 100), mb_substr(trim((string)($_POST['definition'] ?? '')), 0, 1000));
            flash(t('saved'));
        }
        redirect('/vocabulary');
    }
    $proposals = count(open_proposals());
    $o = flash() . taxonomy_head('vocabulary')
        . '<p class="actions"><a class="button secondary small" href="/vocabulary/proposals">' . e(t('proposals')) . ' (' . $proposals . ')</a></p>';
    $o .= '<details class="family"><summary><b>' . e(t('visible_groups')) . '</b></summary><p>' . e(t('visible_groups_hint')) . '</p>'
        . '<form method="post" action="/vocabulary/visible" class="stack">' . csrf_field() . '<div class="chips">';
    foreach (vocabulary() as $f) {
        $key = e($f['family_key']);
        $o .= '<input type="hidden" name="shown[]" value="' . $key . '"><label class="chip"><input type="checkbox" name="visible[]" value="' . $key . '"'
            . ($f['is_public'] ? ' checked' : '') . '><span>' . e(family_name($f)) . '</span></label>';
    }
    $o .= '</div><button>' . e(t('save')) . '</button></form></details>';
    $active = array_column(vocabulary(), 'family_key');
    foreach (vocabulary(true) as $f) {
        $dropped = !in_array($f['family_key'], $active, true);
        $o .= '<details class="family"><summary><b>' . e(family_name($f)) . '</b> <small>' . e($dropped ? t('retired_short') : family_rule_label($f)) . ' · '
            . count($f['tags']) . '</small></summary><table class="vocab"><tr><th>' . e(t('tag')) . '</th><th>DE / EN</th><th>'
            . e(t('uses')) . '</th></tr>';
        foreach ($f['tags'] as $t) {
            $o .= '<tr' . ($t['retired_at'] ? ' class="retired"' : '') . '><td><a href="/vocabulary/tag/' . (int)$t['id'] . '"><code>'
                . e($t['tag_key']) . '</code></a></td><td>' . e($t['name_de']) . ' / ' . e($t['name_en'])
                . '<br><small>' . e($t['definition']) . '</small></td><td>' . (int)$t['uses'] . '</td></tr>';
        }
        if ($dropped) {
            $o .= '</table></details>';
            continue;
        }
        $o .= '</table><form method="post" action="/vocabulary" class="inline">' . csrf_field()
            . '<input type="hidden" name="family" value="' . e($f['family_key']) . '">'
            . '<input name="name_de" placeholder="' . e(t('name_de')) . '" required><input name="name_en" placeholder="' . e(t('name_en')) . '" required>'
            . '<input name="definition" placeholder="' . e(t('definition')) . '"><button class="small">' . e(t('add_tag')) . '</button></form></details>';
    }
    $o .= tag_cleanup_box();
    $hist = merge_history();
    if ($hist) {
        $o .= '<h2>' . e(t('merge_history')) . '</h2><ul>';
        foreach ($hist as $m) {
            $o .= '<li><code>' . e($m['from_tag_key']) . '</code> → <code>' . e($m['to_key']) . '</code> (' . (int)$m['posters_moved'] . ') ' . e($m['merged_at']) . '</li>';
        }
        $o .= '</ul>';
    }
    page(t('vocabulary'), $o);
}

/** Clean-up of retired tags, once no poster waits for a new choice (spec: tag-vocabulary). */
function tag_cleanup_box(): string
{
    $count = retired_tag_count();
    if ($count === 0) {
        return '';
    }
    $waiting = retired_tags_waiting();
    if ($waiting) {
        $posters = array_sum(array_column($waiting, 'posters'));
        return '<p class="hint">' . e(t($posters === 1 ? 'cleanup_waiting_one' : 'cleanup_waiting', ['n' => $posters,
            'tags' => implode(', ', array_map('tag_name', $waiting))])) . '</p>';
    }
    return '<form method="post" action="/vocabulary/cleanup" class="danger">' . csrf_field()
        . '<p>' . e(t('cleanup_intro')) . '</p>'
        . '<label class="check"><input type="checkbox" name="confirm" value="1" required> ' . e(t('cleanup_confirm')) . '</label>'
        . '<button class="danger">' . e(t('cleanup_button', ['n' => $count])) . '</button></form>';
}

function page_tag_cleanup(): void
{
    require_login();
    if (!is_post()) {
        error_page(405, 'Method not allowed');
    }
    require_csrf();
    if (($_POST['confirm'] ?? '') === '1') {
        $n = delete_retired_tags();
        flash(t('cleanup_done', ['n' => $n]));
    }
    redirect('/vocabulary');
}

/** Stores which tag groups visitors see (spec: public-website). */
function page_visible_families(): void
{
    require_login();
    if (is_post()) {
        require_csrf();
        set_visible_families((array)($_POST['shown'] ?? []), (array)($_POST['visible'] ?? []));
        flash(t('saved'));
    }
    redirect('/vocabulary');
}

function page_vocabulary_tag(int $id): void
{
    require_login();
    $t = find_tag($id) ?? error_page(404, 'Not found');
    if (is_post()) {
        require_csrf();
        if (($_POST['action'] ?? '') === 'merge') {
            $to = (int)($_POST['into'] ?? 0);
            $target = find_tag($to);
            if ($target !== null && $target['merged_into'] === null && $to !== $id) {
                $n = merge_tags($id, $to);
                flash(t('merged', ['n' => $n]));
                redirect('/vocabulary/tag/' . $to);
            }
        } else {
            update_tag($id, mb_substr(trim((string)$_POST['name_de']), 0, 100) ?: $t['name_de'],
                mb_substr(trim((string)$_POST['name_en']), 0, 100) ?: $t['name_en'],
                mb_substr(trim((string)($_POST['definition'] ?? '')), 0, 1000), isset($_POST['retired']));
            flash(t('saved'));
        }
        redirect('/vocabulary/tag/' . $id);
    }
    $o = flash() . '<p class="back-link"><a href="/vocabulary">← ' . e(t('vocabulary')) . '</a></p><h1><code>' . e($t['tag_key']) . '</code></h1>';
    if ($t['merged_into'] !== null) {
        $o .= '<p class="hint">' . e(t('was_merged')) . ' <a href="/vocabulary/tag/' . (int)$t['merged_into'] . '">→</a></p>';
        page($t['tag_key'], $o);
        return;
    }
    $o .= '<form method="post" class="stack">' . csrf_field()
        . '<label>' . e(t('name_de')) . '<input name="name_de" value="' . e($t['name_de']) . '" required></label>'
        . '<label>' . e(t('name_en')) . '<input name="name_en" value="' . e($t['name_en']) . '" required></label>'
        . '<label>' . e(t('definition')) . '<textarea name="definition" rows="3">' . e($t['definition']) . '</textarea></label>'
        . '<label class="check"><input type="checkbox" name="retired" value="1"' . ($t['retired_at'] ? ' checked' : '') . '> ' . e(t('retired')) . '</label>'
        . '<button>' . e(t('save')) . '</button></form>'
        . '<h2>' . e(t('merge_into')) . '</h2><form method="post" class="stack">' . csrf_field() . '<input type="hidden" name="action" value="merge">'
        . '<select name="into" required><option value="">–</option>';
    foreach (vocabulary() as $f) {
        $o .= '<optgroup label="' . e(family_name($f)) . '">';
        foreach ($f['tags'] as $x) {
            if ((int)$x['id'] !== $id) {
                $o .= '<option value="' . (int)$x['id'] . '">' . e(tag_name($x)) . ' (' . e($x['tag_key']) . ')</option>';
            }
        }
        $o .= '</optgroup>';
    }
    $o .= '</select><p class="meta">' . e(t('merge_explain')) . '</p><button class="secondary">' . e(t('merge')) . '</button></form>';
    page($t['tag_key'], $o);
}

function page_proposals(): void
{
    require_login();
    if (is_post()) {
        require_csrf();
        $id = (int)($_POST['proposal'] ?? 0);
        $action = (string)($_POST['action'] ?? '');
        try {
            if ($action === 'accept') {
                $fam = (string)($_POST['family'] ?? '');
                $de = trim((string)($_POST['name_de'] ?? ''));
                $en = trim((string)($_POST['name_en'] ?? ''));
                if ($fam === '' || $de === '' || $en === '') {
                    throw new InvalidArgumentException('missing');
                }
                $tagId = add_tag($fam, mb_substr($de, 0, 100), mb_substr($en, 0, 100), mb_substr(trim((string)($_POST['definition'] ?? '')), 0, 1000));
                resolve_proposal($id, 'accept', $tagId);
            } elseif ($action === 'map') {
                resolve_proposal($id, 'map', (int)($_POST['tag'] ?? 0));
            } elseif ($action === 'reject') {
                resolve_proposal($id, 'reject', null);
            }
            flash(t('saved'));
        } catch (Throwable) {
            flash(t('proposal_incomplete'));
        }
        redirect('/vocabulary/proposals');
    }
    $vocab = vocabulary();
    $famOpts = '';
    foreach ($vocab as $f) {
        $famOpts .= '<option value="' . e($f['family_key']) . '">' . e(family_name($f)) . '</option>';
    }
    $tagOpts = '';
    foreach ($vocab as $f) {
        $tagOpts .= '<optgroup label="' . e(family_name($f)) . '">';
        foreach ($f['tags'] as $x) {
            $tagOpts .= '<option value="' . (int)$x['id'] . '">' . e(tag_name($x)) . '</option>';
        }
        $tagOpts .= '</optgroup>';
    }
    $o = flash() . '<p class="back-link"><a href="/vocabulary">← ' . e(t('vocabulary')) . '</a></p><h1>' . e(t('proposals')) . '</h1>';
    $list = open_proposals();
    if (!$list) {
        $o .= '<p>' . e(t('list_empty')) . '</p>';
    }
    foreach ($list as $pr) {
        $sel = static fn(string $opts, ?string $v) => $v === null ? $opts
            : str_replace('value="' . e($v) . '"', 'value="' . e($v) . '" selected', $opts);
        $o .= '<section class="proposal"><h2>' . e($pr['text']) . '</h2><p class="meta">'
            . e($pr['family_key'] ?? '?') . ' · ' . t('proposal_posters', ['n' => (int)$pr['posters']]) . '</p>'
            . '<details><summary>' . e(t('proposal_accept')) . '</summary><form method="post" class="stack">' . csrf_field()
            . '<input type="hidden" name="proposal" value="' . (int)$pr['id'] . '"><input type="hidden" name="action" value="accept">'
            . '<label>' . e(t('family')) . '<select name="family">' . $sel($famOpts, $pr['family_key']) . '</select></label>'
            . '<label>' . e(t('name_de')) . '<input name="name_de" required></label>'
            . '<label>' . e(t('name_en')) . '<input name="name_en" value="' . e(preg_replace('~\s+-\s+.*$~', '', (string)$pr['text'])) . '" required></label>'
            . '<label>' . e(t('definition')) . '<input name="definition"></label><button>' . e(t('proposal_accept')) . '</button></form></details>'
            . '<details><summary>' . e(t('proposal_map')) . '</summary><form method="post" class="stack">' . csrf_field()
            . '<input type="hidden" name="proposal" value="' . (int)$pr['id'] . '"><input type="hidden" name="action" value="map">'
            . '<select name="tag">' . $tagOpts . '</select><button class="secondary">' . e(t('proposal_map')) . '</button></form></details>'
            . '<form method="post">' . csrf_field() . '<input type="hidden" name="proposal" value="' . (int)$pr['id'] . '">'
            . '<input type="hidden" name="action" value="reject"><button class="link">' . e(t('proposal_reject')) . '</button></form></section>';
    }
    page(t('proposals'), $o);
}

function page_settings(): void
{
    require_login();
    if (is_post()) {
        require_csrf();
        $model = trim((string)($_POST['ai_model'] ?? ''));
        if (preg_match('~^[a-z0-9._-]+/[a-z0-9._:-]+$~i', $model)) {
            if ($model !== ai_model()) {
                save_setting('ai_paused_model', '');
            }
            save_setting('ai_model', $model);
        }
        save_setting('ai_enabled', isset($_POST['ai_enabled']) ? '1' : '0');
        $limit = (float)str_replace(',', '.', (string)($_POST['ai_monthly_limit'] ?? AI_DEFAULT_MONTHLY_LIMIT));
        save_setting('ai_monthly_limit', (string)max(0, min(1000, $limit)));
        if (isset($_POST['ai_enabled'])) {
            db()->exec("UPDATE posters SET ai_status = 'waiting', ai_tries = 0, ai_next_try_at = NULL
                WHERE ai_status = 'off' AND status = 'inbox'");
        }
        flash(t('saved'));
        redirect('/settings');
    }
    $blocked = ai_blocked_reason();
    $o = flash() . '<h1>' . e(t('settings')) . '</h1>'
        . '<p class="actions"><a class="button secondary small" href="/account">' . e(t('account')) . '</a>'
        . ' <a class="button secondary small" href="/settings/site">' . e(t('website')) . '</a> <a class="button secondary small" href="/backup">' . e(t('backup')) . '</a>'
        . ' <a class="button secondary small" href="/shortcut">' . e(t('shortcut')) . '</a> <a class="button secondary small" href="/design">' . e(t('design')) . '</a>'
        . ' <a class="button secondary small" href="/settings/log">' . e(t('error_log')) . '</a></p>'
        . '<h2>' . e(t('language')) . '</h2><div class="chips states">';
    foreach (LANGUAGES as $code => $name) {
        $o .= '<a class="chip" href="' . language_address($code, '/settings') . '" lang="' . $code . '"' . ($code === lang() ? ' aria-current="true"' : '') . '><span>' . $name . '</span></a>';
    }
    $o .= '</div><h2>' . e(t('ai_suggestions')) . '</h2><form method="post" class="stack">' . csrf_field()
        . '<label class="check"><input type="checkbox" name="ai_enabled" value="1"' . (setting('ai_enabled', '1') === '1' ? ' checked' : '') . '> '
        . e(t('ai_enabled')) . '</label>'
        . '<label>' . e(t('ai_model')) . '<input name="ai_model" value="' . e(ai_model()) . '" required><small>' . e(t('ai_model_hint')) . '</small></label>'
        . '<label>' . e(t('ai_limit')) . '<input name="ai_monthly_limit" inputmode="decimal" value="' . e(setting('ai_monthly_limit', AI_DEFAULT_MONTHLY_LIMIT)) . '"></label>'
        . '<p class="meta">' . e(t('ai_spent', ['usd' => number_format(ai_month_cost(), 2)])) . '</p>'
        . ($blocked !== null ? '<p class="hint">' . e($blocked) . '</p>' : '')
        . '<button>' . e(t('save')) . '</button></form>';
    page(t('settings'), $o);
}
