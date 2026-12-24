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

    private static function photo(): CURLFile
    {
        $image = imagecreatetruecolor(400, 500);
        imagefill($image, 0, 0, imagecolorallocate($image, 200, 40, 40));
        $path = TEST_DIR . '/photo.jpg';
        imagejpeg($image, $path);
        return new CURLFile($path, 'image/jpeg');
    }
}
