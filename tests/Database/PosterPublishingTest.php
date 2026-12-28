<?php
// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace GeilePlakate\Tests\Database;

use GeilePlakate\Tests\Support\DatabaseTestCase;
use PHPUnit\Framework\Attributes\TestDox;
use PublishError;

/** Spec: poster-publishing */
final class PosterPublishingTest extends DatabaseTestCase
{
    #[TestDox('Publish: recorded as published with the current time')]
    public function testPublish(): void
    {
        $poster = self::givenReviewedPoster();

        self::assertSame(1, publish_poster($poster));

        $p = find_poster($poster);
        self::assertSame(1, (int)$p['is_public']);
        self::assertSame(1, (int)$p['public_no']);
        self::assertEqualsWithDelta(time(), strtotime($p['published_at'] . ' UTC'), 10);
    }

    #[TestDox('Still in the Inbox: refused')]
    public function testStillInTheInbox(): void
    {
        $poster = self::givenPoster();
        self::givenImage($poster, 400, 500);

        $this->assertRefused($poster);
    }

    #[TestDox('No image: refused')]
    public function testNoImage(): void
    {
        $this->assertRefused(self::givenPoster(['status' => 'tagged']));
    }

    #[TestDox('Pressed twice: first number and first publication time stay')]
    public function testPressedTwice(): void
    {
        $poster = self::givenReviewedPoster();
        publish_poster($poster);
        $this->publishedLongAgo($poster);

        self::assertSame(1, publish_poster($poster));

        self::assertSame('2026-01-01 10:00:00', find_poster($poster)['published_at']);
        self::assertSame(2, publish_poster(self::givenReviewedPoster()), 'no number is skipped');
    }

    #[TestDox('Title corrected later: the number stays the same')]
    public function testTitleCorrectedLater(): void
    {
        $poster = self::givenReviewedPoster();
        publish_poster($poster);

        save_review($poster, [], ['title' => 'Macht'], done: true);

        self::assertSame(1, (int)find_poster($poster)['public_no']);
        self::assertSame('Macht', poster_public_facts(find_poster($poster), 'de')['title']);
    }

    #[TestDox('Latest poster deleted: its number is not given away again')]
    public function testLatestPosterDeleted(): void
    {
        publish_poster(self::givenReviewedPoster());
        $latest = self::givenReviewedPoster();
        publish_poster($latest);
        delete_poster($latest);

        self::assertSame(3, publish_poster(self::givenReviewedPoster()));
    }

    #[TestDox('Publish again: same number and original publication time')]
    public function testPublishAgain(): void
    {
        $poster = self::givenReviewedPoster();
        publish_poster($poster);
        $this->publishedLongAgo($poster);

        take_down_poster($poster);
        self::assertSame(0, (int)find_poster($poster)['is_public']);

        self::assertSame(1, publish_poster($poster));
        self::assertSame(1, (int)find_poster($poster)['is_public']);
        self::assertSame('2026-01-01 10:00:00', find_poster($poster)['published_at']);
    }

    #[TestDox('New suggestions for a published poster: public texts and tags stay')]
    public function testNewSuggestions(): void
    {
        $poster = self::givenReviewedPoster();
        self::givenTag($poster, 'occasion.music', confirmed: true);
        publish_poster($poster);
        $before = poster_public_facts(find_poster($poster), 'en');

        self::givenAiAnswer($poster, ['title' => 'Macht', 'alt_text' => 'Something else']);
        self::givenTag($poster, 'occasion.art', confirmed: false);

        self::assertSame($before, poster_public_facts(find_poster($poster), 'en'));
    }

    #[TestDox('Web images: two sizes, without metadata')]
    public function testWebImages(): void
    {
        $poster = self::givenPoster(['status' => 'tagged']);
        self::givenImage($poster, 2000, 2500);

        publish_poster($poster);

        foreach (['web_s' => [720, 900], 'web_l' => [1440, 1800]] as $kind => $size) {
            $file = poster_file($poster, $kind);
            self::assertSame($size, array_slice(getimagesize(storage_path($file['storage_key'])), 0, 2));
            self::assertSame($size, [(int)$file['width'], (int)$file['height']]);
            self::assertArrayNotHasKey('GPSLatitude', exif_read_data(storage_path($file['storage_key'])));
        }
    }

    #[TestDox('Web images fail: the poster stays unpublished')]
    public function testWebImagesFail(): void
    {
        $poster = self::givenPoster(['status' => 'tagged']);
        file_put_contents(storage_path(self::givenImage($poster, 400, 500)), 'broken');

        $this->assertRefused($poster);
        self::assertNull(poster_file($poster, 'web_s'));
        self::assertSame(1, publish_poster(self::givenReviewedPoster()), 'no number is lost');
    }

    #[TestDox('Only the upload date is known: no date is public')]
    public function testOnlyTheUploadDate(): void
    {
        $upload = self::givenReviewedPoster(['spotted_source' => 'upload']);
        $photo = self::givenReviewedPoster(['spotted_on' => '2026-03-05']);

        self::assertNull(poster_public_facts(find_poster($upload), 'de')['date']);
        self::assertSame('5. März 2026', poster_public_facts(find_poster($photo), 'de')['date']);
        self::assertSame('March 5, 2026', poster_public_facts(find_poster($photo), 'en')['date']);
    }

    #[TestDox('Place: Kiez and Ortsteil are public, the position is not')]
    public function testPlace(): void
    {
        $poster = self::givenReviewedPoster(['gps_lat' => 52.123456, 'gps_lng' => 13.654321]);
        set_poster_place($poster, find_place_choice('Reuterplatz (Neukölln)'));
        db()->prepare('UPDATE posters SET gps_lat = 52.123456, gps_lng = 13.654321 WHERE id = ?')->execute([$poster]);

        $facts = poster_public_facts(find_poster($poster), 'de');

        self::assertSame(['Reuterplatz', 'Neukölln'], [$facts['place']['name'], $facts['place']['ortsteil']]);
        self::assertStringNotContainsString('123456', json_encode($facts));
    }

    private function assertRefused(int $poster): void
    {
        try {
            publish_poster($poster);
            self::fail('The poster was published');
        } catch (PublishError $e) {
            self::assertNotSame('', $e->getMessage());
        }
        self::assertSame(0, (int)find_poster($poster)['is_public']);
        self::assertNull(find_poster($poster)['public_no']);
    }

    private function publishedLongAgo(int $poster): void
    {
        db()->prepare("UPDATE posters SET published_at = '2026-01-01 10:00:00' WHERE id = ?")->execute([$poster]);
    }

    #[TestDox('A second press waits for the first one and then reads what it saved, also on servers that check snapshots (error 1020)')]
    public function testLockingReadsSeeTheNewestRows(): void
    {
        // Under READ COMMITTED a locking read never fails because a row changed since the transaction began.
        self::assertSame('READ-COMMITTED', db()->query('SELECT @@SESSION.tx_isolation')->fetchColumn());
    }
}
