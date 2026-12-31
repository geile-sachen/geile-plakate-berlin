<?php
// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace GeilePlakate\Tests\Web;

use DateTimeImmutable;
use GeilePlakate\Tests\Support\WebTestCase;
use PHPUnit\Framework\Attributes\TestDox;

/** Spec: publishing-channels, "Connect the account", against a stand-in for Pixelfed */
final class PixelfedConnectTest extends WebTestCase
{
    private static ?string $fake = null;

    protected function setUp(): void
    {
        parent::setUp();
        if (self::$fake === null) {
            [$address, $process] = self::startOnFreePort(static fn($host, $port) => [PHP_BINARY, '-S', "$host:$port",
                dirname(__DIR__) . '/Support/fake-pixelfed.php'], TEST_DIR . '/fake-pixelfed.log');
            register_shutdown_function(static function () use ($process): void {
                proc_terminate($process);
                proc_close($process);
            });
            self::$fake = "http://$address";
        }
        @unlink(TEST_DIR . '/pixelfed-requests.json');
        @unlink(TEST_DIR . '/pixelfed-mode.txt');
    }

    /** @return list<array<string, mixed>> */
    private static function requests(string $path): array
    {
        $file = TEST_DIR . '/pixelfed-requests.json';
        $all = is_file($file) ? json_decode((string)file_get_contents($file), true) : [];
        return array_values(array_filter($all, static fn($r) => $r['path'] === $path));
    }

    /** Presses "Verbinden" and returns the query of the link to Pixelfed. */
    private function start(string $csrf): array
    {
        $page = $this->post('/settings/channels/pixelfed/start', ['csrf' => $csrf, 'server' => (string)self::$fake])->body;
        self::assertSame(1, preg_match('~href="(' . preg_quote((string)self::$fake, '~') . '/oauth/authorize\?[^"]+)"~', $page, $m), $page);
        parse_str((string)parse_url(html_entity_decode($m[1]), PHP_URL_QUERY), $query);
        return $query;
    }

    #[TestDox('Connect: the app registers at the server and links to its consent page')]
    public function testStart(): void
    {
        $query = $this->start($this->signedInOwner());

        $callback = self::baseUrl() . '/settings/channels/pixelfed';
        self::assertSame($callback, self::requests('/api/v1/apps')[0]['post']['redirect_uris']);
        self::assertSame('code', $query['response_type']);
        self::assertSame('client-1', $query['client_id']);
        self::assertSame($callback, $query['redirect_uri']);
        self::assertSame('read write', $query['scope']);
        self::assertNotEmpty($query['state']);
        self::assertFalse(channel_connected('pixelfed'));
    }

    #[TestDox('Allowed on Pixelfed: the account is connected, and its switch stays off')]
    public function testAllowed(): void
    {
        $query = $this->start($this->signedInOwner());

        $this->get('/settings/channels/pixelfed?code=abc&state=' . $query['state']);

        $token = self::requests('/oauth/token')[0]['post'];
        self::assertSame(['authorization_code', 'abc', 'client-1', 'secret-1'],
            [$token['grant_type'], $token['code'], $token['client_id'], $token['client_secret']]);
        self::assertTrue(channel_connected('pixelfed'));
        self::assertSame('token-1', setting('pixelfed_token'));
        self::assertSame('geileplakate', setting('pixelfed_account'));
        self::assertFalse(channel_enabled('pixelfed', 'https://example.org'));
        self::assertStringContainsString('Verbunden als geileplakate', $this->get('/settings/channels')->body);
    }

    #[TestDox('An answer that does not belong to the request connects nothing')]
    public function testWrongState(): void
    {
        $this->start($this->signedInOwner());

        $this->get('/settings/channels/pixelfed?code=abc&state=nope');

        self::assertSame([], self::requests('/oauth/token'));
        self::assertFalse(channel_connected('pixelfed'));
    }

    #[TestDox('Refused on Pixelfed: nothing is connected and the page says so')]
    public function testRefused(): void
    {
        $query = $this->start($this->signedInOwner());

        $this->get('/settings/channels/pixelfed?error=access_denied&state=' . $query['state']);

        self::assertFalse(channel_connected('pixelfed'));
        self::assertStringContainsString('nicht geklappt', $this->get('/settings/channels')->body);
    }

    #[TestDox('The server does not answer: the page says so')]
    public function testServerDown(): void
    {
        $csrf = $this->signedInOwner();
        file_put_contents(TEST_DIR . '/pixelfed-mode.txt', 'down');

        $this->post('/settings/channels/pixelfed/start', ['csrf' => $csrf, 'server' => (string)self::$fake]);

        self::assertStringContainsString('nicht geklappt', $this->get('/settings/channels')->body);
    }

    #[TestDox('Server address: a bare name means https, other addresses are refused')]
    public function testServerAddress(): void
    {
        self::assertSame('https://pixelfed.social', pixelfed_server_address(' Pixelfed.social '));
        self::assertSame('https://pixelfed.social', pixelfed_server_address('https://pixelfed.social/'));
        self::assertNull(pixelfed_server_address('http://pixelfed.social'));
        self::assertNull(pixelfed_server_address('https://pixelfed.social/@someone'));
        self::assertNull(pixelfed_server_address('https://user@pixelfed.social'));
        self::assertNull(pixelfed_server_address(''));
    }

    #[TestDox('The access is renewed before it runs out')]
    public function testRefresh(): void
    {
        $query = $this->start($this->signedInOwner());
        $this->get('/settings/channels/pixelfed?code=abc&state=' . $query['state']);

        pixelfed_refresh_if_due(new DateTimeImmutable('+300 days'));
        self::assertCount(1, self::requests('/oauth/token'));

        pixelfed_refresh_if_due(new DateTimeImmutable('+340 days'));
        $refresh = self::requests('/oauth/token')[1]['post'];
        self::assertSame(['refresh_token', 'refresh-1'], [$refresh['grant_type'], $refresh['refresh_token']]);
        self::assertSame('token-2', setting('pixelfed_token'));
    }

    #[TestDox('Disconnect: the access is forgotten and the switch is off')]
    public function testDisconnect(): void
    {
        $csrf = $this->signedInOwner();
        $query = $this->start($csrf);
        $this->get('/settings/channels/pixelfed?code=abc&state=' . $query['state']);
        save_setting('pixelfed_enabled', '1');

        $this->post('/settings/channels/pixelfed/disconnect', ['csrf' => $csrf]);

        self::assertFalse(channel_connected('pixelfed'));
        self::assertSame('', setting('pixelfed_token'));
        self::assertSame('', setting('pixelfed_refresh_token'));
        self::assertSame('0', setting('pixelfed_enabled'));
    }
}
