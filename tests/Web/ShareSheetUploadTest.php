<?php
// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace GeilePlakate\Tests\Web;

use CURLFile;
use GeilePlakate\Tests\Support\Response;
use GeilePlakate\Tests\Support\WebTestCase;
use PHPUnit\Framework\Attributes\TestDox;

/** Spec: share-sheet-upload */
final class ShareSheetUploadTest extends WebTestCase
{
    #[TestDox('Create a key: it is shown once, and only its hash is stored')]
    public function testCreateAKey(): void
    {
        $key = $this->givenKey();

        self::assertSame([hash('sha256', $key)], db()->query('SELECT key_hash FROM upload_keys')->fetchAll(\PDO::FETCH_COLUMN));
        self::assertStringNotContainsString($key, $this->get('/shortcut')->body);
    }

    #[TestDox('Not signed in: the page leads to the sign-in and no key is created')]
    public function testNotSignedIn(): void
    {
        self::assertSame('/login', $this->get('/shortcut')->header('Location'));
        self::assertSame(403, $this->post('/shortcut', ['action' => 'create'])->status);
        self::assertSame(0, self::countRows('upload_keys'));
    }

    #[TestDox('Share a photo: it is in the Inbox, without a sign-in')]
    public function testShareAPhoto(): void
    {
        $key = $this->givenKey();
        $this->signOut();

        $answer = $this->send($key, self::jpeg());

        self::assertSame(200, $answer->status);
        self::assertStringStartsWith('text/plain', $answer->header('Content-Type'));
        self::assertSame('Hochgeladen', $answer->body);
        self::assertSame(1, count_posters('inbox'));
        self::assertNotNull(db()->query('SELECT last_used_at FROM upload_keys')->fetchColumn());
    }

    #[TestDox('Share a photo twice: the second time the app says it has it already')]
    public function testShareTwice(): void
    {
        $key = $this->givenKey();
        $this->send($key, self::jpeg());

        self::assertSame('Schon vorhanden', $this->send($key, self::jpeg())->body);
        self::assertSame(1, self::countRows('posters'));
    }

    #[TestDox('HEIC photo: the original is kept, copies, date and position come from the JPEG version')]
    public function testHeicPhoto(): void
    {
        $key = $this->givenKey();
        $heic = TEST_DIR . '/photo.heic';
        file_put_contents($heic, "\0\0\0\x18ftypheic\0\0\0\0mif1heic" . random_bytes(200));

        $answer = $this->send($key, new CURLFile($heic, 'image/heic'), self::jpegWithExif());

        self::assertSame('Hochgeladen', $answer->body);
        $poster = find_poster((int)db()->query('SELECT id FROM posters')->fetchColumn());
        self::assertSame('2026-12-20', $poster['spotted_on']);
        self::assertSame('photo', $poster['spotted_source']);
        self::assertEqualsWithDelta(52.5, (float)$poster['gps_lat'], 0.001);
        self::assertEqualsWithDelta(13.425, (float)$poster['gps_lng'], 0.001);
        $id = (int)$poster['id'];
        self::assertSame(hash_file('sha256', $heic), poster_file($id, 'original')['sha256']);
        self::assertSame([400, 500], [(int)poster_file($id, 'large')['width'], (int)poster_file($id, 'large')['height']]);
        self::assertArrayNotHasKey('GPSLatitude', (array)@exif_read_data(storage_path(poster_file($id, 'large')['storage_key'])));
    }

    #[TestDox('HEIC photo without JPEG version: refused with a hint about the shortcut, nothing is stored')]
    public function testHeicWithoutJpeg(): void
    {
        $key = $this->givenKey();
        $heic = TEST_DIR . '/alone.heic';
        file_put_contents($heic, "\0\0\0\x18ftypheic\0\0\0\0mif1heic");

        $answer = $this->send($key, new CURLFile($heic, 'image/heic'));

        self::assertSame(422, $answer->status);
        self::assertStringContainsString('Konvertiertes Bild', $answer->body);
        self::assertSame(0, self::countRows('posters'));
    }

    #[TestDox('Field name typed with a capital letter or a space: the photo is uploaded')]
    public function testForgivingNames(): void
    {
        $key = $this->givenKey();

        self::assertSame('Hochgeladen', $this->post('/shortcut/upload', ['Key ' => $key, 'Original ' => self::jpeg()])->body);
    }

    #[TestDox('No file in the field: the answer says what is wrong')]
    public function testNoFile(): void
    {
        $key = $this->givenKey();
        $empty = TEST_DIR . '/empty.jpg';
        file_put_contents($empty, '');

        foreach ([
            'Angekommen sind nur: key, bild' => ['bild' => self::jpeg()],
            'Das Foto steckt im Namen des Feldes' => ['originalBild IMG_0412' => ''],
            'kam als Text an' => ['original' => 'IMG_0412'],
            'kam leer an' => ['original' => new CURLFile($empty, 'image/jpeg')],
        ] as $expected => $fields) {
            $answer = $this->post('/shortcut/upload', ['key' => $key] + $fields);
            self::assertSame(422, $answer->status);
            self::assertStringContainsString($expected, $answer->body);
            self::assertStringNotContainsString($key, $answer->body);
        }
        self::assertStringContainsString('kam leer an', $this->post('/shortcut/upload', ['key' => $key, 'original' => ''])->body);
        self::assertSame(0, self::countRows('posters'));
    }

    #[TestDox('Look up the last attempts: the page shows each result, with a link to the poster')]
    public function testLastAttempts(): void
    {
        $key = $this->givenKey();
        $this->send($key, self::jpeg());
        $this->post('/shortcut/upload', ['key' => $key, 'original' => '<b>text']);
        $this->send($key, self::jpeg());

        $page = $this->get('/shortcut')->body;

        $poster = (int)db()->query('SELECT id FROM posters')->fetchColumn();
        self::assertCount(3, shortcut_log(), 'each attempt once, the note "broken off" replaced by its result');
        self::assertMatchesRegularExpression("~Schon vorhanden · <a href=\"/poster/$poster\".*kam als Text an.*keine Datei.*Hochgeladen · <a href=\"/poster/$poster\".*image/jpeg, 0,0 MB~s", $page);
        for ($i = 0; $i < 12; $i++) {
            log_shortcut("test$i", '', 'x');
        }
        self::assertCount(10, shortcut_log());
    }

    #[TestDox('Upload breaks off: the attempt is listed as broken off')]
    public function testUploadBreaksOff(): void
    {
        log_shortcut('a', 'image/jpeg, 3,0 MB', t('shortcut_answer_broken'));
        $this->signedInOwner();
        self::assertStringContainsString('Abgebrochen', $this->get('/shortcut')->body);
    }

    #[TestDox('Method left on GET: the answer says that nothing was uploaded')]
    public function testMethodLeftOnGet(): void
    {
        $answer = $this->get('/shortcut/upload');

        self::assertSame(405, $answer->status);
        self::assertStringContainsString('Nichts hochgeladen', $answer->body);
    }

    #[TestDox('Wrong or missing key: refused, nothing is stored')]
    public function testWrongKey(): void
    {
        $this->givenKey();

        foreach ([str_repeat('a', 64), ''] as $wrong) {
            self::assertSame(403, $this->send($wrong, self::jpeg())->status);
        }
        self::assertSame(0, self::countRows('posters'));
    }

    #[TestDox('Block the key: the shortcut stops working')]
    public function testBlockTheKey(): void
    {
        $key = $this->givenKey();
        $this->post('/shortcut', ['csrf' => self::csrfFrom($this->get('/shortcut')), 'action' => 'block']);

        self::assertSame(403, $this->send($key, self::jpeg())->status);
        self::assertSame(0, self::countRows('posters'));
    }

    #[TestDox('New key: the old one stops working')]
    public function testNewKey(): void
    {
        $old = $this->givenKey();
        $new = $this->createKey();

        self::assertSame(403, $this->send($old, self::jpeg())->status);
        self::assertSame(200, $this->send($new, self::jpeg())->status);
    }

    #[TestDox('Key is for uploads only: it opens no page')]
    public function testUploadsOnly(): void
    {
        $key = $this->givenKey();
        $this->signOut();

        self::assertSame('/login', $this->get('/inbox?key=' . $key)->header('Location'));
        self::assertSame(405, $this->get('/shortcut/upload?key=' . $key)->status);
        self::assertSame(403, $this->post('/upload', ['key' => $key, 'original' => self::jpeg()])->status);
    }

    #[TestDox('Backup: the key is left out')]
    public function testBackup(): void
    {
        $key = $this->givenKey();
        $sql = '';
        backup_database(static function (string $part) use (&$sql): void {
            $sql .= $part;
        });

        self::assertStringNotContainsString(hash('sha256', $key), $sql);
    }

    private function givenKey(): string
    {
        $this->signedInOwner();
        return $this->createKey();
    }

    private function createKey(): string
    {
        $page = $this->post('/shortcut', ['csrf' => self::csrfFrom($this->get('/shortcut')), 'action' => 'create']);
        self::assertSame(1, preg_match('~<code class="key" id="key">([a-f0-9]{64})</code>~', $page->body, $m), 'No key on the page');
        return $m[1];
    }

    private function send(string $key, CURLFile $original, ?CURLFile $jpeg = null): Response
    {
        return $this->post('/shortcut/upload', ['key' => $key, 'original' => $original] + ($jpeg ? ['jpeg' => $jpeg] : []));
    }

    private static function jpeg(): CURLFile
    {
        $image = imagecreatetruecolor(400, 500);
        imagefill($image, 0, 0, imagecolorallocate($image, 200, 40, 40));
        $path = TEST_DIR . '/shared.jpg';
        imagejpeg($image, $path);
        return new CURLFile($path, 'image/jpeg');
    }

    /** A JPEG taken on 2026-12-20 at 52.5 N, 13.425 E, as the iPhone writes it. */
    private static function jpegWithExif(): CURLFile
    {
        $entry = static fn(int $tag, int $type, int $count, string $value): string => pack('vvV', $tag, $type, $count) . str_pad($value, 4, "\0");
        $degrees = static fn(int $d, int $m, int $s): string => pack('V6', $d, 1, $m, 1, $s, 1);
        // Offsets count from "II": main directory at 8, date directory at 38, position directory at 56, long values from 110.
        $tiff = 'II' . pack('vV', 42, 8)
            . pack('v', 2) . $entry(0x8769, 4, 1, pack('V', 38)) . $entry(0x8825, 4, 1, pack('V', 56)) . pack('V', 0)
            . pack('v', 1) . $entry(0x9003, 2, 20, pack('V', 110)) . pack('V', 0)
            . pack('v', 4) . $entry(1, 2, 2, 'N') . $entry(2, 5, 3, pack('V', 130)) . $entry(3, 2, 2, 'E') . $entry(4, 5, 3, pack('V', 154)) . pack('V', 0)
            . "2026:12:20 15:00:00\0" . $degrees(52, 30, 0) . $degrees(13, 25, 30);
        $plain = (string)file_get_contents(self::jpeg()->getFilename());
        $path = TEST_DIR . '/shared-exif.jpg';
        file_put_contents($path, "\xFF\xD8\xFF\xE1" . pack('n', strlen($tiff) + 8) . "Exif\0\0" . $tiff . substr($plain, 2));
        return new CURLFile($path, 'image/jpeg');
    }
}
