<?php
// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace GeilePlakate\Tests\Web;

use GeilePlakate\Tests\Support\WebTestCase;
use PHPUnit\Framework\Attributes\TestDox;

/** Spec: public-website, "Addresses that stay", "German and English", "Link previews" and the legal pages. */
final class PublicAddressTest extends WebTestCase
{
    private static function site(): void
    {
        foreach (['imprint_de', 'imprint_en', 'privacy_de', 'privacy_en'] as $name) {
            save_setting($name, 'Text');
        }
        save_setting('site_state', 'beta');
    }

    private static function published(array $columns = []): int
    {
        $poster = self::givenReviewedPoster($columns);
        publish_poster($poster);
        return $poster;
    }

    private static function meta(string $page, string $property): string
    {
        return preg_match('~<meta (?:property|name)="' . preg_quote($property, '~') . '" content="([^"]*)">~', $page, $m)
            ? html_entity_decode($m[1], ENT_QUOTES) : '';
    }

    #[TestDox('Switch language: the German page of a poster links the English page of the same poster, and search engines learn both')]
    public function testSwitchLanguage(): void
    {
        self::site();
        self::published();

        $page = $this->get('/de/1')->body;

        self::assertStringContainsString('<a href="/en/1" lang="en" hreflang="en">', $page);
        self::assertStringContainsString('<link rel="canonical" href="' . self::baseUrl() . '/de/1">', $page);
        foreach (['de', 'en'] as $lang) {
            self::assertStringContainsString('<link rel="alternate" hreflang="' . $lang . '" href="' . self::baseUrl() . "/$lang/1\">", $page);
        }
    }

    #[TestDox('Older pages and views name themselves as the one address, not the first page')]
    public function testCanonicalOfOlderPages(): void
    {
        self::site();
        for ($i = 0; $i < 11; $i++) {
            self::published();
        }

        $page = $this->get('/de/?view=feed&before=2')->body;

        self::assertStringContainsString('<link rel="canonical" href="' . self::baseUrl() . '/de/?view=feed&amp;before=2">', $page);
        self::assertStringContainsString('href="/en/?view=feed&amp;before=2" lang="en"', $page);
    }

    #[TestDox('A page that is not there names no address')]
    public function testNotFoundHasNoCanonical(): void
    {
        self::site();

        self::assertStringNotContainsString('rel="canonical"', $this->get('/de/99')->body);
    }

    #[TestDox('Title corrected during the beta: the address still shows the poster, and capitals or a slash lead to it')]
    public function testAddressStays(): void
    {
        self::site();
        $poster = self::published(['title' => 'Alter Titel']);
        db()->prepare('UPDATE posters SET title = ? WHERE id = ?')->execute(['Neuer Titel', $poster]);

        self::assertStringContainsString('Neuer Titel', $this->get('/en/1')->body);
        $other = $this->get('/EN/1/');
        self::assertSame([301, '/en/1'], [$other->status, $other->header('Location')]);
    }

    #[TestDox('Shared link: the preview has the poster\'s image, title and description')]
    public function testSharedLink(): void
    {
        self::site();
        $poster = self::published(['title' => 'Nacht "und" <Nebel>', 'alt_text' => 'Rotes Plakat']);
        $image = poster_file($poster, 'web_l');

        $page = $this->get('/de/1')->body;

        self::assertSame('Nacht "und" <Nebel>', self::meta($page, 'og:title'));
        self::assertSame('Rotes Plakat', self::meta($page, 'og:description'));
        self::assertSame(self::baseUrl() . '/media/' . $image['storage_key'], self::meta($page, 'og:image'));
        self::assertSame((string)$image['width'], self::meta($page, 'og:image:width'));
        self::assertSame(self::baseUrl() . '/de/1', self::meta($page, 'og:url'));
        self::assertSame('summary_large_image', self::meta($page, 'twitter:card'));
    }

    #[TestDox('Shared link without an image description: the preview describes the poster by client, place and date')]
    public function testSharedLinkWithoutDescription(): void
    {
        self::site();
        self::published(['spotted_on' => '2026-03-05']);

        self::assertSame('Poster, photographed in Berlin, March 5, 2026', self::meta($this->get('/en/1')->body, 'og:description'));
    }

    #[TestDox('Change the address, owner changes the imprint: the new text shows and the credit for the place data stays')]
    public function testImprint(): void
    {
        self::site();
        save_setting('imprint_de', "Neue Straße 2");

        $page = $this->get('/de/impressum')->body;

        self::assertStringContainsString('Neue Straße 2', $page);
        self::assertStringContainsString('CC BY 3.0 DE', $page);
        self::assertStringContainsString('<link rel="canonical" href="' . self::baseUrl() . '/de/impressum">', $page);
        self::assertStringContainsString('<link rel="alternate" hreflang="en" href="' . self::baseUrl() . '/en/imprint">', $page);
    }
}
