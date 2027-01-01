<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
//
// The settings: one list that leads to every setting and shows its state (spec: admin-interface).

declare(strict_types=1);

/** A backup older than this many days is shown as a hint. */
const BACKUP_WARN_DAYS = 30;

function page_settings(): void
{
    $user = require_login();
    $row = static fn(string $path, string $name, array $state): string => '<li><a href="' . $path . '"><b>' . e(t($name)) . '</b><span'
        . ($state[1] ? ' class="hint"' : '') . '>' . e($state[0]) . '</span></a></li>';
    $group = static fn(string $name, string $rows): string => '<h2 class="group">' . e(t($name)) . '</h2><ul class="rows">' . $rows . '</ul>';

    $languages = '<li class="inline"><b>' . e(t('language')) . '</b><span class="chips states">';
    foreach (LANGUAGES as $code => $name) {
        $languages .= '<a class="chip" href="' . language_address($code, '/settings') . '" lang="' . $code . '"'
            . ($code === lang() ? ' aria-current="true"' : '') . '><span>' . $name . '</span></a>';
    }
    $languages .= '</span></li>';

    $o = flash() . '<h1>' . e(t('settings')) . '</h1>'
        . $group('settings_collecting', $row('/settings/ai', 'ai_suggestions', ai_state()) . $row('/shortcut', 'shortcut', shortcut_state((int)$user['id'])))
        . $group('settings_publishing', $row('/settings/site', 'website', [t('site_state_short_' . site_state()), false]) . $row('/settings/channels', 'channels', channels_state()))
        . $group('settings_you', $row('/account', 'account', [t('account_state'), false]) . $row('/backup', 'backup', backup_state()) . $languages)
        . $group('settings_technical', $row('/settings/log', 'error_log', [t('error_log_state'), false]) . $row('/design', 'design', [t('design_state'), false]));
    page(t('settings'), $o);
}

/** State of the AI suggestions for the settings: text, and whether it needs attention. $needsKey as in ai_blocked_reason(). */
function ai_state(bool $needsKey = true): array
{
    if (setting('ai_enabled', '1') !== '1') {
        return [t('ai_state_off'), false];
    }
    // The reason itself is long; the AI page says it.
    if (ai_blocked_reason($needsKey) !== null) {
        return [t('ai_state_stopped'), true];
    }
    $money = static fn(float $usd): string => number_format($usd, round($usd, 2) == floor($usd) ? 0 : 2, lang() === 'de' ? ',' : '.', '');
    return [t('ai_state_on', ['spent' => $money(ai_month_cost()), 'limit' => $money((float)setting('ai_monthly_limit', AI_DEFAULT_MONTHLY_LIMIT))]), false];
}

/** State of the iPhone shortcut for the settings. */
function shortcut_state(int $userId): array
{
    $info = upload_key_info($userId);
    return match (true) {
        $info === null => [t('shortcut_state_none'), false],
        $info['last_used_at'] === null => [t('shortcut_state_unused'), false],
        default => [t('state_last', ['date' => short_date((int)strtotime($info['last_used_at'] . ' UTC'), false)]), false],
    };
}

/** State of the backup for the settings: a hint when there never was one or it is old. */
function backup_state(): array
{
    $last = (int)setting('backup_downloaded_at');
    if ($last <= 0) {
        return [t('backup_state_never'), true];
    }
    return [t('state_last', ['date' => short_date($last, false)]), $last < time() - BACKUP_WARN_DAYS * 86400];
}

/** Switch, model and monthly spending stop for the AI suggestions. */
function page_ai_settings(): void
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
        redirect('/settings/ai');
    }
    $blocked = ai_blocked_reason();
    $o = flash() . '<p class="back-link"><a href="/settings">← ' . e(t('settings')) . '</a></p><h1>' . e(t('ai_suggestions')) . '</h1>'
        . '<form method="post" action="/settings/ai" class="stack">' . csrf_field()
        . '<label class="check"><input type="checkbox" name="ai_enabled" value="1"' . (setting('ai_enabled', '1') === '1' ? ' checked' : '') . '> '
        . e(t('ai_enabled')) . '</label>'
        . '<label>' . e(t('ai_model')) . '<input name="ai_model" value="' . e(ai_model()) . '" required><small>' . e(t('ai_model_hint')) . '</small></label>'
        . '<label>' . e(t('ai_limit')) . '<input name="ai_monthly_limit" inputmode="decimal" value="' . e(setting('ai_monthly_limit', AI_DEFAULT_MONTHLY_LIMIT)) . '"></label>'
        . '<p class="meta">' . e(t('ai_spent', ['usd' => number_format(ai_month_cost(), 2, lang() === 'de' ? ',' : '.', '')])) . '</p>'
        . ($blocked !== null ? '<p class="hint">' . e($blocked) . '</p>' : '')
        . '<button>' . e(t('save')) . '</button></form>';
    page(t('ai_suggestions'), $o, area: '/settings');
}
