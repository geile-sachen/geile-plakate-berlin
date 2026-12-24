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
}
