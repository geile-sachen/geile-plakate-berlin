<?php
// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace GeilePlakate\Tests\Support;

use CURLFile;
use RuntimeException;

/**
 * Base for tests that open pages like a visitor does. The app runs in PHP's
 * built-in web server, with the same database and files as the test.
 */
abstract class WebTestCase extends DatabaseTestCase
{
    private static ?string $baseUrl = null;

    /** @var array<string, string> */
    private array $cookies = [];

    protected function setUp(): void
    {
        parent::setUp();
        self::$baseUrl ??= self::startServer();
    }

    private static function startServer(): string
    {
        $socket = stream_socket_server('tcp://127.0.0.1:0');
        $address = stream_socket_get_name($socket, false);
        fclose($socket);

        $root = dirname(__DIR__, 2);
        $log = ['file', TEST_DIR . '/server.log', 'a'];
        $process = proc_open(
            [PHP_BINARY, '-d', 'sendmail_path=true', '-d', 'upload_max_filesize=20M', '-d', 'post_max_size=40M',
                '-S', $address, '-t', $root . '/public', __DIR__ . '/router.php'],
            [['file', '/dev/null', 'r'], $log, $log],
            $pipes,
            $root,
            ['GEILEPLAKATE_TEST_DIR' => TEST_DIR] + getenv()
        );
        register_shutdown_function(static function () use ($process): void {
            proc_terminate($process);
            proc_close($process);
        });
        for ($i = 0; $i < 100; $i++) {
            if ($connection = @stream_socket_client("tcp://$address", $code, $message, 1)) {
                fclose($connection);
                return "http://$address";
            }
            usleep(50_000);
        }
        throw new RuntimeException('Test web server did not start: ' . file_get_contents(TEST_DIR . '/server.log'));
    }

    protected function get(string $path): Response
    {
        return $this->request('GET', $path);
    }

    /** @param array<string, string|CURLFile> $fields */
    protected function post(string $path, array $fields = []): Response
    {
        return $this->request('POST', $path, $fields);
    }

    /** Sends one request; cookies are kept for the rest of the test, redirects are not followed. */
    private function request(string $method, string $path, array $fields = []): Response
    {
        $headers = [];
        $curl = curl_init(self::$baseUrl . $path);
        curl_setopt_array($curl, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_TIMEOUT => 30,
            CURLOPT_PROXY => '',
            CURLOPT_COOKIE => implode('; ', array_map(
                static fn($name, $value) => "$name=$value",
                array_keys($this->cookies),
                $this->cookies
            )),
            CURLOPT_HEADERFUNCTION => function ($curl, string $line) use (&$headers): int {
                if (str_contains($line, ':')) {
                    [$name, $value] = array_map('trim', explode(':', $line, 2));
                    $headers[strtolower($name)] = $value;
                    if (strtolower($name) === 'set-cookie' && preg_match('~^([^=]+)=([^;]*)~', $value, $m)) {
                        $this->cookies[$m[1]] = $m[2];
                    }
                }
                return strlen($line);
            },
        ]);
        if ($method === 'POST') {
            curl_setopt($curl, CURLOPT_POSTFIELDS, $fields);
        }
        $body = curl_exec($curl);
        if ($body === false) {
            throw new RuntimeException("$method $path failed: " . curl_error($curl));
        }
        $status = curl_getinfo($curl, CURLINFO_RESPONSE_CODE);
        if ($status === 500) {
            throw new RuntimeException("$method $path crashed:\n" . @file_get_contents(TEST_DIR . '/log/app.log'));
        }
        return new Response($status, $headers, $body);
    }

    /** Signs the owner in without going through the sign-in form. Returns the token forms need. */
    protected function signedInOwner(): string
    {
        $now = gmdate('Y-m-d H:i:s');
        $userId = self::insert('users', ['email' => 'owner@example.org', 'password_hash' => 'unused',
            'totp_secret' => 'unused', 'created_at' => $now]);
        return $this->signedInAs($userId);
    }

    /** Starts a session for an existing user. Returns the token forms need. */
    protected function signedInAs(int $userId): string
    {
        $now = gmdate('Y-m-d H:i:s');
        $token = bin2hex(random_bytes(32));
        $csrf = bin2hex(random_bytes(32));
        self::insert('sessions', ['token_hash' => hash('sha256', $token), 'user_id' => $userId,
            'csrf_token' => $csrf, 'created_at' => $now, 'last_seen_at' => $now]);
        $this->cookies['gp_session'] = $token;
        return $csrf;
    }

    /** The hidden csrf field of the form on a page. */
    protected static function csrfFrom(Response $page): string
    {
        self::assertSame(1, preg_match('~name="csrf" value="([a-f0-9]{64})"~', $page->body, $m), 'Page has no form token');
        return $m[1];
    }
}
