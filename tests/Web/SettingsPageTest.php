<?php
// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace GeilePlakate\Tests\Web;

use GeilePlakate\Tests\Support\WebTestCase;
use PHPUnit\Framework\Attributes\TestDox;

/** Spec: admin-interface, the settings */
final class SettingsPageTest extends WebTestCase
{
    /** Text of the state shown in the row that leads to $path, and whether it is a hint. */
    private static function state(string $page, string $path): array
    {
        self::assertSame(1, preg_match('~<a href="' . preg_quote($path, '~') . '"><b>[^<]*</b><span( class="hint")?>([^<]*)</span>~', $page, $m), "row for $path");
        return [html_entity_decode($m[2]), $m[1] !== ''];
    }

    #[TestDox('Settings in groups: four groups list the settings in order, and the page has no form')]
    public function testSettingsInGroups(): void
    {
        $this->signedInOwner();
        $page = $this->get('/settings')->body;
        $main = substr($page, (int)strpos($page, '<main>'));

        preg_match_all('~<h2[^>]*>([^<]+)</h2>~', $main, $groups);
        self::assertSame(['Plakate erfassen', 'Veröffentlichen', 'Du', 'Technik'], $groups[1]);
        preg_match_all('~<li><a href="([^"]+)"~', $main, $rows);
        self::assertSame(['/settings/ai', '/shortcut', '/settings/site', '/settings/channels', '/account', '/backup', '/settings/log', '/design'], $rows[1]);
        self::assertStringContainsString('href="/lang?to=en&amp;back=%2Fsettings"', $main);
        self::assertLessThan(strpos($main, '/settings/log'), strpos($main, '/lang?to=en'), 'language comes before the technical group');
        self::assertStringNotContainsString('<form', $main);
    }

    #[TestDox('State at a glance: AI spending, website state and the last use of the shortcut')]
    public function testStateAtAGlance(): void
    {
        $this->signedInOwner();
        $user = (int)db()->query('SELECT id FROM users')->fetchColumn();
        save_setting('ai_monthly_limit', '5');
        self::givenAiAnswer(self::givenPoster(), ['title' => 'Laut'], 1.84);
        save_setting('site_state', 'hidden');
        new_upload_key($user);
        db()->exec("UPDATE upload_keys SET last_used_at = '2026-12-28 12:00:00'");

        $page = $this->get('/settings')->body;

        // The tests have no AI key, so the page itself shows that hint; the state without it is checked directly.
        self::assertSame(['Angehalten', true], self::state($page, '/settings/ai'));
        self::assertSame(['An · 1,84 $ von 5 $', false], ai_state(needsKey: false));
        self::assertSame(['Versteckt', false], self::state($page, '/settings/site'));
        self::assertSame(['Zuletzt 28.12.', false], self::state($page, '/shortcut'));
    }

    #[TestDox('AI has stopped: "Angehalten" as a hint when the spending stop is reached, the AI page says why, just "Aus" when switched off')]
    public function testAiHasStopped(): void
    {
        $this->signedInOwner();
        save_setting('ai_monthly_limit', '1');
        self::givenAiAnswer(self::givenPoster(), ['title' => 'Laut'], 1.20);

        self::assertSame(['Angehalten', true], ai_state(needsKey: false));
        // Without a key in the tests the page names that reason first.
        self::assertStringContainsString('<p class="hint">' . t('ai_no_key') . '</p>', $this->get('/settings/ai')->body, 'the AI page says why');

        save_setting('ai_enabled', '0');
        self::assertSame(['Aus', false], self::state($this->get('/settings')->body, '/settings/ai'));
    }

    #[TestDox('Backup too old: a hint after 30 days or when there never was one, the date otherwise')]
    public function testBackupTooOld(): void
    {
        $this->signedInOwner();
        self::assertSame(['Noch nie', true], self::state($this->get('/settings')->body, '/backup'));

        save_setting('backup_downloaded_at', (string)strtotime('2026-11-01 12:00:00 UTC'));
        $old = self::state($this->get('/settings')->body, '/backup');
        self::assertTrue($old[1]);

        $lastWeek = time() - 7 * 86400;
        save_setting('backup_downloaded_at', (string)$lastWeek);
        self::assertSame(['Zuletzt ' . date('d.m.', $lastWeek), false], self::state($this->get('/settings')->body, '/backup'));
    }

    #[TestDox('Switch the AI on again: posters in the Inbox get suggestions, finished posters are left alone')]
    public function testSwitchOnAgain(): void
    {
        $csrf = $this->signedInOwner();
        save_setting('ai_enabled', '0');
        $inbox = self::givenPoster(['ai_status' => 'off']);
        $finished = self::givenReviewedPoster(['ai_status' => 'off']);

        $this->post('/settings/ai', ['csrf' => $csrf, 'ai_model' => ai_model(), 'ai_enabled' => '1', 'ai_monthly_limit' => '5']);

        self::assertSame('waiting', find_poster($inbox)['ai_status']);
        self::assertSame('off', find_poster($finished)['ai_status']);
    }

    #[TestDox('Change the model: used from then on, a pause ends, the page says so, the menu marks Settings')]
    public function testChangeTheModel(): void
    {
        $csrf = $this->signedInOwner();
        save_setting('ai_paused_model', ai_model());

        $answer = $this->post('/settings/ai', ['csrf' => $csrf, 'ai_model' => 'test/other', 'ai_enabled' => '1', 'ai_monthly_limit' => '7,5']);

        self::assertSame('/settings/ai', $answer->header('Location'));
        self::assertSame(['test/other', '', '7.5'], [ai_model(), setting('ai_paused_model'), setting('ai_monthly_limit')]);
        $page = $this->get('/settings/ai')->body;
        self::assertStringContainsString('Gespeichert', $page);
        self::assertStringContainsString('value="test/other"', $page);
        self::assertStringContainsString('<p class="back-link"><a href="/settings">', $page);
        self::assertMatchesRegularExpression('~<a href="/settings" aria-current="true">~', $page);
    }
}
