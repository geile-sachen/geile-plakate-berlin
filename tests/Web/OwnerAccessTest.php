<?php
// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace GeilePlakate\Tests\Web;

use GeilePlakate\Tests\Support\WebTestCase;
use PHPUnit\Framework\Attributes\TestDox;

/** Spec: owner-access */
final class OwnerAccessTest extends WebTestCase
{
    #[TestDox('Visitor opens the Inbox: the sign-in page is shown')]
    public function testVisitorOpensTheInbox(): void
    {
        $answer = $this->get('/inbox');

        self::assertSame(302, $answer->status);
        self::assertSame('/login', $answer->header('Location'));
        self::assertSame('', $answer->body);
    }

    #[TestDox('Action without session: refused, nothing changes')]
    public function testActionWithoutSession(): void
    {
        $poster = self::givenPoster();

        self::assertSame(403, $this->post("/poster/$poster/delete")->status);
        self::assertNotNull(find_poster($poster));
    }

    #[TestDox('Correct password and code: the owner is signed in and sees the Inbox')]
    public function testCorrectPasswordAndCode(): void
    {
        $secret = totp_new_secret();
        create_owner('owner@example.org', 'a long password', $secret, 0);

        $answer = $this->post('/login', [
            'csrf' => self::csrfFrom($this->get('/login')),
            'email' => 'owner@example.org',
            'password' => 'a long password',
            'code' => totp_code($secret, intdiv(time(), 30)),
        ]);

        self::assertSame('/inbox', $answer->header('Location'));
        self::assertSame(200, $this->get('/inbox')->status);
    }

    #[TestDox('Repeated wrong passwords: the sixth attempt is refused even when it is right')]
    public function testRepeatedWrongPasswords(): void
    {
        $secret = $this->givenOwner();
        for ($i = 0; $i < 5; $i++) {
            self::assertSame(401, $this->signIn('wrong', '000000')->status);
        }

        self::assertSame(429, $this->signIn(self::PASSWORD, self::codeFor($secret))->status);
        self::assertNotSame('', setting('lockout_mailed_at'));
    }

    #[TestDox('Someone else fails: the owner can still sign in')]
    public function testSomeoneElseFails(): void
    {
        $secret = $this->givenOwner();
        self::givenFailedAttempts(20, 'someone else');

        self::assertSame('/inbox', $this->signIn(self::PASSWORD, self::codeFor($secret))->header('Location'));
    }

    #[TestDox('Attack from many addresses: sign-in is blocked for everyone')]
    public function testAttackFromManyAddresses(): void
    {
        $secret = $this->givenOwner();
        self::givenFailedAttempts(100, 'many');

        self::assertSame(429, $this->signIn(self::PASSWORD, self::codeFor($secret))->status);
    }

    #[TestDox('Change the password: the new one works, other devices are signed out')]
    public function testChangeThePassword(): void
    {
        $csrf = $this->ownerOnTwoDevices();

        $answer = $this->account($csrf, ['action' => 'password', 'password' => self::PASSWORD,
            'new_password' => 'another long one', 'new_password2' => 'another long one']);

        self::assertSame('/account', $answer->header('Location'));
        self::assertTrue(password_verify('another long one', self::owner()['password_hash']));
        self::assertSame(1, self::countRows('sessions'));
        self::assertSame(200, $this->get('/inbox')->status, 'this device stays signed in');
    }

    #[TestDox('Wrong current password: nothing on the account changes')]
    public function testWrongCurrentPassword(): void
    {
        $csrf = $this->ownerOnTwoDevices();
        $before = self::owner();
        $secret = totp_new_secret();

        foreach ([['action' => 'password', 'new_password' => 'another long one', 'new_password2' => 'another long one'],
            ['action' => 'authenticator', 'secret' => $secret, 'code' => self::codeFor($secret)],
            ['action' => 'recovery']] as $fields) {
            self::assertSame(422, $this->account($csrf, $fields + ['password' => 'wrong'])->status);
        }

        self::assertSame($before, self::owner());
        self::assertSame(2, self::countRows('sessions'));
        self::assertSame(10, self::countRows('recovery_codes'));
    }

    #[TestDox('New phone: the new app is connected once its code is right')]
    public function testNewPhone(): void
    {
        $csrf = $this->ownerOnTwoDevices();
        $old = self::owner()['totp_secret'];
        $secret = totp_new_secret();
        $fields = ['action' => 'authenticator', 'password' => self::PASSWORD, 'secret' => $secret];

        self::assertSame(422, $this->account($csrf, $fields + ['code' => 'abc'])->status);
        self::assertSame($old, self::owner()['totp_secret']);

        self::assertSame('/account', $this->account($csrf, $fields + ['code' => self::codeFor($secret)])->header('Location'));
        self::assertSame($secret, self::owner()['totp_secret']);
    }

    #[TestDox('New recovery codes: ten new ones replace the old')]
    public function testNewRecoveryCodes(): void
    {
        $csrf = $this->ownerOnTwoDevices();
        $before = db()->query('SELECT code_hash FROM recovery_codes')->fetchAll(\PDO::FETCH_COLUMN);

        $answer = $this->account($csrf, ['action' => 'recovery', 'password' => self::PASSWORD]);

        self::assertSame(10, substr_count($answer->body, '<li><code>'));
        $after = db()->query('SELECT code_hash FROM recovery_codes')->fetchAll(\PDO::FETCH_COLUMN);
        self::assertCount(10, $after);
        self::assertSame([], array_intersect($before, $after));
    }

    #[TestDox('Switch language: the same page is shown again')]
    public function testSwitchLanguage(): void
    {
        $this->signedInOwner();
        self::assertStringContainsString('href="/lang?to=en&amp;back=%2Fsettings"', $this->get('/settings')->body);

        self::assertSame('/settings', $this->get('/lang?to=en&back=%2Fsettings')->header('Location'));
        self::assertStringContainsString('<h1>Settings</h1>', $this->get('/settings')->body);
        foreach (['//evil.example', '/\\evil.example', 'https://evil.example', "/\tevil"] as $elsewhere) {
            self::assertSame('/', $this->get('/lang?to=en&back=' . rawurlencode($elsewhere))->header('Location'));
        }
    }

    private const PASSWORD = 'a long password';

    private function givenOwner(): string
    {
        $secret = totp_new_secret();
        create_owner('owner@example.org', self::PASSWORD, $secret, 0);
        return $secret;
    }

    private function signIn(string $password, string $code): \GeilePlakate\Tests\Support\Response
    {
        return $this->post('/login', ['csrf' => self::csrfFrom($this->get('/login')),
            'email' => 'owner@example.org', 'password' => $password, 'code' => $code]);
    }

    /** Signed in here and on another device. Returns the token forms need. */
    private function ownerOnTwoDevices(): string
    {
        $this->givenOwner();
        $id = (int)self::owner()['id'];
        $now = gmdate('Y-m-d H:i:s');
        self::insert('sessions', ['token_hash' => str_repeat('0', 64), 'user_id' => $id, 'csrf_token' => str_repeat('0', 64),
            'created_at' => $now, 'last_seen_at' => $now]);
        return $this->signedInAs($id);
    }

    private function account(string $csrf, array $fields): \GeilePlakate\Tests\Support\Response
    {
        return $this->post('/account', $fields + ['csrf' => $csrf]);
    }

    private static function owner(): array
    {
        return db()->query('SELECT * FROM users')->fetch();
    }

    private static function codeFor(string $secret): string
    {
        return totp_code($secret, intdiv(time(), 30));
    }

    private static function givenFailedAttempts(int $n, string $from): void
    {
        for ($i = 0; $i < $n; $i++) {
            self::insert('login_attempts', ['attempted_at' => gmdate('Y-m-d H:i:s'), 'success' => 0,
                'ip_hash' => hash('sha256', $from === 'many' ? "$from $i" : $from)]);
        }
    }

    #[TestDox('Thirty days without a visit: the owner has to sign in again')]
    public function testSessionExpires(): void
    {
        $this->signedInOwner();
        $lastSeen = db()->prepare('UPDATE sessions SET last_seen_at = ?');

        $lastSeen->execute([gmdate('Y-m-d H:i:s', time() - 29 * 86400)]);
        self::assertSame(200, $this->get('/inbox')->status);
        $lastSeen->execute([gmdate('Y-m-d H:i:s', time() - 31 * 86400)]);
        self::assertSame('/login', $this->get('/inbox')->header('Location'));
    }

    #[TestDox('Sign out: the session ends on the server too')]
    public function testSignOut(): void
    {
        $csrf = $this->signedInOwner();

        self::assertSame('/login', $this->post('/logout', ['csrf' => $csrf])->header('Location'));

        self::assertSame(0, self::countRows('sessions'));
    }

    #[TestDox('Recovery code: it works once')]
    public function testRecoveryCodeWorksOnce(): void
    {
        $user = self::insert('users', ['email' => 'owner@example.org', 'password_hash' => 'unused', 'totp_secret' => 'unused',
            'created_at' => gmdate('Y-m-d H:i:s')]);
        self::insert('recovery_codes', ['user_id' => $user, 'code_hash' => password_hash('abcdefghjk', PASSWORD_BCRYPT, ['cost' => 4])]);

        self::assertTrue(use_recovery_code($user, 'ABCDE-fghjk'));
        self::assertFalse(use_recovery_code($user, 'ABCDE-fghjk'));
    }

    #[TestDox('Setup page: open with the token until there is an owner, then gone')]
    public function testSetupClosesAfterwards(): void
    {
        $setup = '/setup?token=' . config('setup_token');
        self::assertSame(200, $this->get($setup)->status);
        self::assertSame(404, $this->get('/setup?token=wrong')->status);

        $this->signedInOwner();
        self::assertSame(404, $this->get($setup)->status);
    }

    #[TestDox('Lockouts again and again: the owner is told at most once a day')]
    public function testOneLockoutMailADay(): void
    {
        $recently = (string)(time() - 3600);
        save_setting('lockout_mailed_at', $recently);
        notify_lockout();
        self::assertSame($recently, setting('lockout_mailed_at'));

        save_setting('lockout_mailed_at', (string)(time() - 2 * 86400));
        notify_lockout();
        self::assertGreaterThanOrEqual(time() - 60, (int)setting('lockout_mailed_at'));
    }

    #[TestDox('Every page: the browser is told to run only the app\'s own scripts and never to frame it')]
    public function testSecurityHeaders(): void
    {
        $this->signedInOwner();
        foreach (['/inbox', '/nothing-here'] as $path) {
            $page = $this->get($path);
            self::assertStringContainsString("script-src 'self';", $page->header('Content-Security-Policy'), $path);
            self::assertStringContainsString("frame-ancestors 'none'", $page->header('Content-Security-Policy'), $path);
            self::assertSame('nosniff', $page->header('X-Content-Type-Options'), $path);
            self::assertSame('no-referrer', $page->header('Referrer-Policy'), $path);
        }
    }
}
