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
}
