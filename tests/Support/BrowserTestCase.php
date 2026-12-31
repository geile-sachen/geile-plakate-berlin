<?php
// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace GeilePlakate\Tests\Support;

use RuntimeException;

/**
 * Base for the few tests that need a real browser, because the behaviour is in
 * public/assets/*.js. Drives Chrome through ChromeDriver, which speaks the
 * WebDriver protocol (JSON over HTTP). Set CHROMEDRIVER and CHROME_BINARY when
 * they are not found by themselves.
 */
abstract class BrowserTestCase extends WebTestCase
{
    private const ELEMENT = 'element-6066-11e4-a52e-4f735466cecf';
    private const WAIT_SECONDS = 10;

    private static ?string $driver = null;
    private ?string $session = null;

    protected function setUp(): void
    {
        parent::setUp();
        self::$driver ??= self::startDriver();
        $options = ['args' => ['--headless=new', '--no-sandbox', '--no-proxy-server', '--window-size=390,844']];
        if (($binary = getenv('CHROME_BINARY')) !== false) {
            $options['binary'] = $binary;
        }
        $this->session = '/session/' . self::call('POST', '/session', ['capabilities' => ['alwaysMatch' => [
            'browserName' => 'chrome', 'goog:chromeOptions' => $options]]])['sessionId'];
    }

    protected function tearDown(): void
    {
        if ($this->session !== null) {
            self::call('DELETE', $this->session);
            $this->session = null;
        }
        parent::tearDown();
    }

    private static function startDriver(): string
    {
        [$address, $process] = self::startOnFreePort(static fn($host, $port) => [getenv('CHROMEDRIVER') ?: 'chromedriver', "--port=$port"],
            TEST_DIR . '/chromedriver.log');
        register_shutdown_function(static function () use ($process): void {
            proc_terminate($process);
            proc_close($process);
        });
        return "http://$address";
    }

    /** One WebDriver command; returns its value. */
    private static function call(string $method, string $path, array $body = []): mixed
    {
        $curl = curl_init(self::$driver . $path);
        curl_setopt_array($curl, [CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 60, CURLOPT_PROXY => '', CURLOPT_CUSTOMREQUEST => $method]);
        if ($method === 'POST') {
            curl_setopt($curl, CURLOPT_HTTPHEADER, ['Content-Type: application/json']);
            curl_setopt($curl, CURLOPT_POSTFIELDS, json_encode($body ?: (object)[], JSON_THROW_ON_ERROR));
        }
        $answer = json_decode((string)curl_exec($curl), true);
        if (!is_array($answer) || isset($answer['value']['error'])) {
            throw new RuntimeException("Browser: $method $path failed: " . ($answer['value']['message'] ?? curl_error($curl)));
        }
        return $answer['value'];
    }

    /** Opens a page of the app as the signed-in owner. */
    protected function visit(string $path): void
    {
        // Cookies can only be set on a page of the same site.
        self::call('POST', $this->session . '/url', ['url' => self::baseUrl() . '/robots.txt']);
        foreach ($this->cookies() as $name => $value) {
            self::call('POST', $this->session . '/cookie', ['cookie' => ['name' => $name, 'value' => $value]]);
        }
        self::call('POST', $this->session . '/url', ['url' => self::baseUrl() . $path]);
    }

    /** Runs JavaScript in the page and returns its result. */
    protected function script(string $code): mixed
    {
        return self::call('POST', $this->session . '/execute/sync', ['script' => $code, 'args' => []]);
    }

    /** Clicks like a person: fails when the element is hidden or covered. */
    protected function click(string $selector): void
    {
        self::call('POST', $this->element($selector) . '/click');
    }

    protected function type(string $selector, string $text): void
    {
        $element = $this->element($selector);
        self::call('POST', "$element/clear");
        self::call('POST', "$element/value", ['text' => $text]);
    }

    /**
     * Presses on one element, moves to the middle of another in small steps and lets go,
     * with a mouse or a finger ("touch").
     */
    protected function drag(string $from, string $to, string $pointer = 'mouse'): void
    {
        // Pointer positions count from the top of the window, so the start goes to the top first.
        $box = fn(string $selector): array => $this->script('const r = document.querySelector(' . json_encode($selector)
            . ').getBoundingClientRect(); return {x: r.x, y: r.y, width: r.width, height: r.height};');
        $this->script('document.querySelector(' . json_encode($from) . ').closest("li, section, div").scrollIntoView({block: "start"});');
        [$a, $b] = [$box($from), $box($to)];
        $x = (int)($a['x'] + $a['width'] / 2);
        $y = (int)($a['y'] + $a['height'] / 2);
        // A little past the middle, in the direction of the move.
        $toY = (int)($b['y'] + $b['height'] / 2) + ($b['y'] > $a['y'] ? 5 : -5);
        $moves = [['type' => 'pointerMove', 'duration' => 0, 'x' => $x, 'y' => $y], ['type' => 'pointerDown', 'button' => 0]];
        for ($i = 1; $i <= 10; $i++) {
            $moves[] = ['type' => 'pointerMove', 'duration' => 30, 'x' => $x, 'y' => (int)($y + ($toY - $y) * $i / 10)];
        }
        $moves[] = ['type' => 'pointerUp', 'button' => 0];
        self::call('POST', $this->session . '/actions', ['actions' => [
            ['type' => 'pointer', 'id' => 'drag', 'parameters' => ['pointerType' => $pointer], 'actions' => $moves]]]);
    }

    private function element(string $selector): string
    {
        $found = self::call('POST', $this->session . '/element', ['using' => 'css selector', 'value' => $selector]);
        return $this->session . '/element/' . $found[self::ELEMENT];
    }

    /** Waits until the JavaScript expression is true. */
    protected function waitFor(string $expression, string $message): void
    {
        $end = microtime(true) + self::WAIT_SECONDS;
        while (!$this->script("return Boolean($expression);")) {
            self::assertLessThan($end, microtime(true), $message);
            usleep(50_000);
        }
        $this->addToAssertionCount(1);
    }
}
