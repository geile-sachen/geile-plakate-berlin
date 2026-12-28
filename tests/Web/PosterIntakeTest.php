<?php
// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace GeilePlakate\Tests\Web;

use CURLFile;
use GeilePlakate\Tests\Support\WebTestCase;
use PHPUnit\Framework\Attributes\TestDox;

/** Spec: poster-intake */
final class PosterIntakeTest extends WebTestCase
{
    #[TestDox('Same file again: the app links to the existing poster and creates nothing new')]
    public function testSameFileAgain(): void
    {
        $csrf = $this->signedInOwner();
        $photo = self::photo();

        $first = $this->post('/upload', ['csrf' => $csrf, 'original' => $photo])->json();
        $second = $this->post('/upload', ['csrf' => $csrf, 'original' => $photo])->json();

        self::assertTrue($first['ok']);
        self::assertFalse($first['duplicate']);
        self::assertTrue($second['duplicate']);
        self::assertSame($first['poster'], $second['poster']);
        self::assertSame(1, self::countRows('posters'));
    }

    #[TestDox('Same file sent twice at once: the second waits for the first and creates nothing new')]
    public function testSameFileTwiceAtOnce(): void
    {
        $csrf = $this->signedInOwner();
        $photo = self::photo();
        $sha = hash_file('sha256', $photo->getFilename());
        $first = 0;

        // The test plays the first upload: it holds the photo's lock and stores the poster while the second waits.
        db()->query('SELECT GET_LOCK(' . db()->quote(upload_lock($sha)) . ', 5)')->fetchColumn();
        $second = $this->postWhile('/upload', ['csrf' => $csrf, 'original' => $photo], function (bool $answered) use ($sha, &$first): void {
            self::assertFalse($answered, 'the second upload did not wait');
            $first = self::givenPoster();
            insert_file_rows($first, ['original' => [storage_new_key('jpg'), 'image/jpeg', 1, null, null, $sha]]);
            db()->query('SELECT RELEASE_LOCK(' . db()->quote(upload_lock($sha)) . ')')->fetchColumn();
        })->json();

        self::assertTrue($second['duplicate']);
        self::assertSame($first, $second['poster']);
        self::assertSame(1, self::countRows('posters'));
    }

    #[TestDox('Known photo: the app recognises it by its checksum, before it is sent')]
    public function testKnownPhoto(): void
    {
        $csrf = $this->signedInOwner();
        $photo = self::photo();
        $known = '/upload/known?sha256=' . hash_file('sha256', $photo->getFilename());
        self::assertSame(['poster' => null, 'url' => null], $this->get($known)->json());

        $poster = $this->post('/upload', ['csrf' => $csrf, 'original' => $photo])->json()['poster'];

        self::assertSame(['poster' => $poster, 'url' => "/poster/$poster"], $this->get($known)->json());
        db()->exec('DELETE FROM sessions');
        self::assertSame('/login', $this->get($known)->header('Location'));
    }

    #[TestDox('Leaving the upload page: every page of the app can continue the upload')]
    public function testEveryPageContinuesTheUpload(): void
    {
        self::assertStringNotContainsString('upload.js', $this->get('/login')->body);
        $this->signedInOwner();
        $poster = self::givenPoster();

        foreach (['/upload', '/inbox', '/collection', "/poster/$poster", '/vocabulary', '/settings', '/account'] as $path) {
            $page = $this->get($path);
            self::assertSame(200, $page->status, $path);
            self::assertStringContainsString('id="uploads"', $page->body, $path);
            self::assertMatchesRegularExpression('~<script src="/assets/upload\.js\?v=\w+"~', $page->body, $path);
        }
    }

    #[TestDox('Not an image: rejected with a message, nothing is stored')]
    public function testNotAnImage(): void
    {
        $csrf = $this->signedInOwner();
        $path = TEST_DIR . '/notes.jpg';
        file_put_contents($path, 'just text');

        $answer = $this->post('/upload', ['csrf' => $csrf, 'original' => new CURLFile($path, 'image/jpeg')]);

        self::assertSame(422, $answer->status);
        self::assertNotSame('', $answer->json()['error']);
        self::assertSame(0, self::countRows('posters'));
        self::assertSame(0, self::countRows('poster_files'));
    }

    #[TestDox('Undo a replacement: an earlier version of the photo can come back')]
    public function testUndoAReplacement(): void
    {
        $csrf = $this->signedInOwner();
        $poster = $this->post('/upload', ['csrf' => $csrf, 'original' => self::photo(10)])->json()['poster'];
        $replace = fn(int $red) => $this->post("/poster/$poster/replace", ['csrf' => $csrf, 'original' => self::photo($red)])->json();

        self::assertFalse($replace(200)['duplicate']);
        self::assertTrue($replace(200)['duplicate'], 'the current photo again');
        self::assertFalse($replace(10)['duplicate']);

        self::assertSame(hash_file('sha256', TEST_DIR . '/photo-10.jpg'), poster_file($poster, 'original')['sha256']);
        self::assertSame(3, (int)db()->query("SELECT COUNT(*) FROM poster_files WHERE kind = 'original'")->fetchColumn(), 'earlier originals are kept');
    }

    #[TestDox('Photo of another poster: it is not used as a replacement')]
    public function testPhotoOfAnotherPoster(): void
    {
        $csrf = $this->signedInOwner();
        $first = $this->post('/upload', ['csrf' => $csrf, 'original' => self::photo(10)])->json()['poster'];
        $second = $this->post('/upload', ['csrf' => $csrf, 'original' => self::photo(200)])->json()['poster'];

        $answer = $this->post("/poster/$second/replace", ['csrf' => $csrf, 'original' => self::photo(10)])->json();

        self::assertTrue($answer['duplicate']);
        self::assertSame($first, $answer['poster']);
    }

    #[TestDox('Guessing the file address: visitors get no image')]
    public function testGuessingTheFileAddress(): void
    {
        $csrf = $this->signedInOwner();
        $poster = $this->post('/upload', ['csrf' => $csrf, 'original' => self::photo()])->json()['poster'];
        $thumb = '/file/' . poster_file($poster, 'thumb')['storage_key'];
        self::assertSame('image/jpeg', $this->get($thumb)->header('Content-Type'));

        db()->exec('DELETE FROM sessions');

        self::assertSame('/login', $this->get($thumb)->header('Location'));
        self::assertSame('/login', $this->get("/poster/$poster/original")->header('Location'));
    }

    private static function photo(int $red = 200): CURLFile
    {
        $image = imagecreatetruecolor(400, 500);
        imagefill($image, 0, 0, imagecolorallocate($image, $red, 40, 40));
        $path = TEST_DIR . "/photo-$red.jpg";
        imagejpeg($image, $path);
        return new CURLFile($path, 'image/jpeg');
    }

    #[TestDox('Original photo with its GPS data: not under the address of the shown copies, only as a download')]
    public function testOriginalStaysApart(): void
    {
        $csrf = $this->signedInOwner();
        $poster = $this->post('/upload', ['csrf' => $csrf, 'original' => self::photo()])->json()['poster'];

        self::assertSame(200, $this->get('/file/' . poster_file($poster, 'large')['storage_key'])->status);
        self::assertSame(404, $this->get('/file/' . poster_file($poster, 'original')['storage_key'])->status);
    }

    #[TestDox('Delete a poster: only after confirming, and then its files are gone too')]
    public function testDelete(): void
    {
        $csrf = $this->signedInOwner();
        $poster = $this->post('/upload', ['csrf' => $csrf, 'original' => self::photo()])->json()['poster'];
        $files = array_map(storage_path(...), db()->query('SELECT storage_key FROM poster_files')->fetchAll(\PDO::FETCH_COLUMN));
        self::assertCount(3, $files);

        $this->post("/poster/$poster/delete", ['csrf' => $csrf]);
        self::assertNotNull(find_poster($poster));
        self::assertCount(3, array_filter($files, is_file(...)));

        $this->post("/poster/$poster/delete", ['csrf' => $csrf, 'confirm' => '1']);
        clearstatcache();
        self::assertNull(find_poster($poster));
        self::assertSame([], array_filter($files, is_file(...)));
    }
}
