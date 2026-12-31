<?php
// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace GeilePlakate\Tests\Support;

use CURLFile;
use CurlHandle;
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
        $root = dirname(__DIR__, 2);
        [$address, $process] = self::startOnFreePort(static function (string $host, string $port) use ($root): array {
            self::withSiteAddress("http://$host:$port");
            return [PHP_BINARY, '-d', 'sendmail_path=true', '-d', 'upload_max_filesize=20M', '-d', 'post_max_size=40M',
                '-S', "$host:$port", '-t', $root . '/public', __DIR__ . '/router.php'];
        }, TEST_DIR . '/server.log');
        register_shutdown_function(static function () use ($process): void {
            proc_terminate($process);
            proc_close($process);
        });
        return "http://$address";
    }

    /** Puts the test server's address into the config as the site's own address, as the deploy does. */
    private static function withSiteAddress(string $address): void
    {
        $config = require APP_CONFIG_FILE;
        file_put_contents(APP_CONFIG_FILE, "<?php\nreturn " . var_export(['site_url' => $address] + $config, true) . ";\n");
    }

    /**
     * Starts a program that listens on a free port and waits until it answers.
     *
     * @param callable(string, string): list<string> $command from host and port
     * @return array{string, resource} its address and process
     */
    protected static function startOnFreePort(callable $command, string $logFile): array
    {
        $socket = stream_socket_server('tcp://127.0.0.1:0');
        $address = stream_socket_get_name($socket, false);
        fclose($socket);

        $log = ['file', $logFile, 'a'];
        $process = proc_open($command(...explode(':', $address)), [['file', '/dev/null', 'r'], $log, $log], $pipes,
            dirname(__DIR__, 2), ['GEILEPLAKATE_TEST_DIR' => TEST_DIR] + getenv());
        for ($i = 0; $process !== false && $i < 100; $i++) {
            if ($connection = @stream_socket_client("tcp://$address", $code, $message, 1)) {
                fclose($connection);
                return [$address, $process];
            }
            usleep(50_000);
        }
        throw new RuntimeException(basename($logFile, '.log') . ' did not start: ' . file_get_contents($logFile));
    }

    protected static function baseUrl(): string
    {
        return (string)self::$baseUrl;
    }

    /** @return array<string, string> */
    protected function cookies(): array
    {
        return $this->cookies;
    }

    /** @param list<string> $headers extra request headers, such as "Accept-Language: fr" */
    protected function get(string $path, array $headers = []): Response
    {
        return $this->request('GET', $path, headers: $headers);
    }

    /** @param array<string, string|CURLFile> $fields */
    protected function post(string $path, array $fields = []): Response
    {
        return $this->request('POST', $path, $fields);
    }

    /**
     * Sends a form and, while the app is working on it, runs $meanwhile (which
     * is told whether the app has answered already).
     *
     * @param array<string, string|CURLFile> $fields
     * @param callable(bool): void $meanwhile
     */
    protected function postWhile(string $path, array $fields, callable $meanwhile): Response
    {
        return $this->request('POST', $path, $fields, $meanwhile);
    }

    /** Sends one request; cookies are kept for the rest of the test, redirects are not followed. */
    private function request(string $method, string $path, array $fields = [], ?callable $meanwhile = null, array $headers = []): Response
    {
        $curl = curl_init(self::$baseUrl . $path);
        curl_setopt($curl, CURLOPT_HTTPHEADER, $headers);
        $headers = [];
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
        $body = $meanwhile === null ? curl_exec($curl) : self::execWhile($curl, $meanwhile);
        if ($body === false) {
            throw new RuntimeException("$method $path failed: " . curl_error($curl));
        }
        $status = curl_getinfo($curl, CURLINFO_RESPONSE_CODE);
        if ($status === 500) {
            throw new RuntimeException("$method $path crashed:\n" . @file_get_contents(TEST_DIR . '/log/app.log'));
        }
        return new Response($status, $headers, $body);
    }

    private static function execWhile(CurlHandle $curl, callable $meanwhile): string|false
    {
        $multi = curl_multi_init();
        curl_multi_add_handle($multi, $curl);
        $run = static function (float $seconds) use ($multi): bool {
            $end = microtime(true) + $seconds;
            do {
                curl_multi_exec($multi, $running);
                curl_multi_select($multi, 0.05);
            } while ($running && microtime(true) < $end);
            return !$running;
        };
        $meanwhile($run(1));
        $done = $run(30);
        $body = $done && curl_errno($curl) === 0 ? curl_multi_getcontent($curl) : false;
        curl_multi_remove_handle($multi, $curl);
        return $body;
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

    protected function signOut(): void
    {
        unset($this->cookies['gp_session']);
    }

    /** The hidden csrf field of the form on a page. */
    protected static function csrfFrom(Response $page): string
    {
        self::assertSame(1, preg_match('~name="csrf" value="([a-f0-9]{64})"~', $page->body, $m), 'Page has no form token');
        return $m[1];
    }
}
