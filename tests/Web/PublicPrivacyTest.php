<?php
// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace GeilePlakate\Tests\Web;

use GeilePlakate\Tests\Support\WebTestCase;
use PHPUnit\Framework\Attributes\TestDox;

/**
 * Spec: public-website, "Private data stays private", "No tracking" and the tip address.
 * Every public address is checked at once, so a new page or a redesign cannot leak by accident.
 */
final class PublicPrivacyTest extends WebTestCase
{
    /** Text that must never reach a visitor. */
    private const SECRETS = ['52.512345', '13.398765', 'GEHEIM-PLAKATTEXT', 'GEHEIM-ORT', 'GEHEIM-TERMINE',
        'GEHEIM-BEOBACHTUNG', 'GEHEIM-KI-BESCHREIBUNG', 'geheim/modell-name'];

    /** Every public address a visitor can open for poster $number, in both languages. */
    private const ADDRESSES = ['/de/', '/en/', '/de/1', '/en/1', '/de/1/2', '/en/1/1', '/de/999', '/en/nichts',
        '/de/kiez/01100101', '/en/district/mitte', '/de/tag/occasion.music'];

    private static function site(string $state): void
    {
        foreach (['operator', 'privacy_de', 'privacy_en'] as $name) {
            save_setting($name, 'Text');
        }
        save_setting('site_state', $state);
        save_setting('contact_email', 'tipps@example.org');
    }

    /** A JPEG with GPS in an Exif block, an XMP block and a comment, as a careless copy could carry them. */
    private static function jpegWithMetadata(string $path): void
    {
        $image = imagecreatetruecolor(400, 500);
        imagefill($image, 0, 0, imagecolorallocate($image, 30, 90, 200));
        imagejpeg($image, $path, 80);
        $segment = static fn(int $marker, string $data): string => "\xFF" . chr($marker) . pack('n', strlen($data) + 2) . $data;
        $metadata = $segment(0xE1, "Exif\0\0GPSLatitude 52.512345 GPSLongitude 13.398765")
            . $segment(0xE1, "http://ns.adobe.com/xap/1.0/\0<x:xmpmeta>GEHEIM-XMP</x:xmpmeta>")
            . $segment(0xFE, 'GEHEIM-KOMMENTAR');
        $jpeg = (string)file_get_contents($path);
        file_put_contents($path, substr($jpeg, 0, 2) . $metadata . substr($jpeg, 2));
    }

    /** Markers of the segments before the image data of a JPEG. */
    private static function jpegSegments(string $jpeg): array
    {
        $markers = [];
        for ($at = 2; $at + 4 <= strlen($jpeg) && $jpeg[$at] === "\xFF"; $at += 2 + unpack('n', substr($jpeg, $at + 2, 2))[1]) {
            $markers[] = ord($jpeg[$at + 1]);
            if (ord($jpeg[$at + 1]) === 0xDA) {
                break;
            }
        }
        return $markers;
    }

    /**
     * A published series of two motifs; the first carries every kind of private data.
     * @return array{int, int} the two posters
     */
    private static function publishedWithSecrets(): array
    {
        $place = db()->query('SELECT id FROM places ORDER BY id LIMIT 1')->fetchColumn();
        $series = self::insert('series', ['created_at' => gmdate('Y-m-d H:i:s')]);
        $first = self::givenReviewedPoster(['title' => 'Nachtflohmarkt', 'alt_text' => 'Rotes Plakat', 'place_id' => $place,
            'gps_lat' => 52.512345, 'gps_lng' => 13.398765, 'poster_text' => 'GEHEIM-PLAKATTEXT', 'venue' => 'GEHEIM-ORT',
            'dates' => 'GEHEIM-TERMINE', 'series_id' => $series, 'series_sort' => 1]);
        $second = self::givenReviewedPoster(['series_id' => $series, 'series_sort' => 2]);
        self::insert('ai_runs', ['poster_id' => $first, 'model' => 'geheim/modell-name', 'prompt_version' => 'test',
            'started_at' => gmdate('Y-m-d H:i:s'), 'cost' => 0.02, 'parsed' => json_encode(['tags' => [],
                'text' => ['alt_text' => 'GEHEIM-KI-BESCHREIBUNG'], 'observations' => ['GEHEIM-BEOBACHTUNG']])]);
        self::givenTag($first, 'occasion.music', confirmed: false);
        $hidden = db()->query("SELECT t.tag_key FROM tags t JOIN families f ON f.family_key = t.family_key
            WHERE f.is_public = 0 AND t.retired_at IS NULL ORDER BY t.id LIMIT 1")->fetchColumn();
        self::assertNotFalse($hidden, 'The vocabulary has a hidden group');
        self::givenTag($first, (string)$hidden, confirmed: true);
        self::jpegWithMetadata(storage_path(poster_file($first, 'large')['storage_key']));
        // The original and the thumbnail an upload also stores.
        $files = [];
        foreach (['original', 'thumb'] as $kind) {
            $key = storage_new_key('jpg');
            @mkdir(dirname(storage_path($key)), 0750, true);
            self::jpegWithMetadata(storage_path($key));
            $files[$kind] = [$key, 'image/jpeg', filesize(storage_path($key)), 400, 500, null];
        }
        insert_file_rows($first, $files);
        publish_poster($first);
        return [$first, $second];
    }

    /** Names a visitor must not see: tags not confirmed or in a hidden group. */
    private static function hiddenTagNames(int $poster): array
    {
        $st = db()->prepare('SELECT t.name_de, t.name_en FROM poster_tags pt JOIN tags t ON t.id = pt.tag_id
            JOIN families f ON f.family_key = t.family_key WHERE pt.poster_id = ? AND (pt.confirmed = 0 OR f.is_public = 0)');
        $st->execute([$poster]);
        return array_merge(...array_map('array_values', $st->fetchAll()));
    }

    #[TestDox('Nothing private on any public page: no GPS, texts or observations of the AI, hidden tags, storage keys or model name')]
    public function testNothingPrivateOnAnyPublicPage(): void
    {
        self::site('beta');
        [$poster] = self::publishedWithSecrets();
        $keys = array_map(static fn($kind) => poster_file($poster, $kind)['storage_key'], ['original', 'large', 'thumb']);
        $names = self::hiddenTagNames($poster);
        self::assertCount(4, $names);

        foreach (self::ADDRESSES as $address) {
            $page = $this->get($address);
            self::assertContains($page->status, [200, 404], $address);
            foreach ([...self::SECRETS, ...$keys] as $secret) {
                self::assertStringNotContainsString($secret, $page->body, "$address shows $secret");
            }
            foreach ($names as $name) {
                self::assertStringNotContainsString('>' . e($name) . '<', $page->body, "$address shows the tag $name");
                self::assertStringNotContainsString('"' . e($name) . '"', $page->body, "$address shows the tag $name");
            }
        }
        // The approved texts are there, so the pages above really showed the poster.
        self::assertStringContainsString('alt="Rotes Plakat"', $this->get('/de/1')->body);
    }

    #[TestDox('Image download: the website images carry no GPS, comment or XMP, even when their copy did')]
    public function testImageDownload(): void
    {
        self::site('beta');
        [$poster] = self::publishedWithSecrets();
        self::assertStringContainsString('GEHEIM-XMP', (string)file_get_contents(storage_path(poster_file($poster, 'large')['storage_key'])));

        foreach (['web_s', 'web_l'] as $kind) {
            $image = $this->get('/media/' . poster_file($poster, $kind)['storage_key']);
            self::assertSame(200, $image->status);
            self::assertSame('image/jpeg', $image->header('Content-Type'));
            foreach (['52.512345', 'GEHEIM', 'Exif', 'xmpmeta', 'ns.adobe.com'] as $trace) {
                self::assertStringNotContainsString($trace, $image->body, "$kind contains $trace");
            }
            // Only the JFIF header, tables and image data: no Exif/XMP (APP1) or Photoshop (APP13) segment.
            self::assertSame([], array_intersect(self::jpegSegments($image->body), [0xE1, 0xED]), $kind);
            // GD names itself in a comment; nothing else may be in one.
            preg_match_all('~\xFF\xFE..([^\xFF]*)~s', $image->body, $comments);
            foreach ($comments[1] as $comment) {
                self::assertMatchesRegularExpression('~^CREATOR: gd-jpeg v[\d.]+ \(using IJG JPEG v\d+\), quality = \d+\n?$~', $comment, $kind);
            }
        }
    }

    #[TestDox('Private copies: original, large copy and thumbnail are not found or need the sign-in, under every address')]
    public function testPrivateCopies(): void
    {
        self::site('live');
        [$poster] = self::publishedWithSecrets();

        foreach (['original', 'large', 'thumb'] as $kind) {
            $key = poster_file($poster, $kind)['storage_key'];
            self::assertSame(404, $this->get('/media/' . $key)->status, $kind);
            if ($kind !== 'original') {
                $file = $this->get('/file/' . $key);
                self::assertSame([302, '/login'], [$file->status, $file->header('Location')], $kind);
            }
        }
        $original = $this->get('/poster/' . $poster . '/original');
        self::assertSame([302, '/login'], [$original->status, $original->header('Location')]);
    }

    #[TestDox('Owner looks at the site: no public answer renews the session cookie, and images are kept by the owner\'s browser only')]
    public function testOwnerLooksAtTheSite(): void
    {
        self::site('beta');
        [$poster, $second] = self::publishedWithSecrets();
        take_down_motif($second);
        $this->signedInOwner();
        db()->exec('UPDATE sessions SET last_seen_at = UTC_TIMESTAMP() - INTERVAL 1 HOUR');

        $images = array_map(static fn($p) => '/media/' . poster_file($p, 'web_l')['storage_key'], [$poster, $second]);
        foreach ([...self::ADDRESSES, ...$images] as $address) {
            $answer = $this->get($address);
            self::assertSame('', $answer->header('Set-Cookie'), $address);
        }
        foreach ($images as $address) {
            $answer = $this->get($address);
            self::assertSame(200, $answer->status, $address);
            self::assertStringStartsWith('private', $answer->header('Cache-Control'), $address);
        }

        $this->signOut();
        self::assertStringStartsWith('public', $this->get($images[0])->header('Cache-Control'));
        self::assertSame(404, $this->get($images[1])->status);
    }

    #[TestDox('Security headers: every public page allows its own content only, refuses frames and file-type guessing')]
    public function testSecurityHeaders(): void
    {
        self::site('beta');
        [$poster] = self::publishedWithSecrets();

        foreach ([...self::ADDRESSES, '/', '/media/' . poster_file($poster, 'web_l')['storage_key']] as $address) {
            $answer = $this->get($address);
            $policy = $answer->header('Content-Security-Policy');
            self::assertMatchesRegularExpression("~default-src '(self|none)'~", $policy, $address);
            self::assertDoesNotMatchRegularExpression('~https?:|\*~', $policy, "$address allows other servers");
            self::assertSame('nosniff', $answer->header('X-Content-Type-Options'), $address);
            self::assertSame('DENY', $answer->header('X-Frame-Options'), $address);
        }
    }

    #[TestDox('Nothing stored in the browser: no cookies or lasting storage, session storage only for the chosen light or dark')]
    public function testNothingStoredInTheBrowser(): void
    {
        $page = $this->get('/');
        self::assertSame('', $page->header('Set-Cookie'));
        $scripts = glob(dirname(__DIR__, 2) . '/public/assets/{site,theme}*.js', GLOB_BRACE) ?: [];
        self::assertCount(2, $scripts);
        foreach ($scripts as $script) {
            $code = (string)file_get_contents($script);
            self::assertDoesNotMatchRegularExpression('~localStorage|indexedDB|document\.cookie|caches\.open~', $code, basename($script));
            preg_match_all('~sessionStorage\.\w+\(([^,)]*)~', $code, $keys);
            self::assertSame(substr_count($code, 'sessionStorage'), count($keys[1]), basename($script));
            self::assertSame(["'gp-modus'"], array_values(array_unique($keys[1])), basename($script));
        }
    }

    #[TestDox('Request for another host name: the tip email names the site\'s own address')]
    public function testRequestForAnotherHostName(): void
    {
        self::site('beta');
        self::publishedWithSecrets();

        $page = $this->get('/de/1/2', ['Host: fremd.example', 'Sec-Fetch-Site: none']);

        self::assertSame(1, preg_match('~class="knopf tip" href="(mailto:[^"]+)"~', $page->body, $link));
        $mail = rawurldecode(html_entity_decode($link[1]));
        self::assertStringContainsString(self::baseUrl() . '/de/1/2', $mail);
        self::assertStringNotContainsString('fremd.example', $mail);
    }
}
