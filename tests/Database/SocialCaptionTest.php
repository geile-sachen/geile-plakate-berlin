<?php
// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace GeilePlakate\Tests\Database;

use GeilePlakate\Tests\Support\DatabaseTestCase;
use PHPUnit\Framework\Attributes\TestDox;

/** Spec: social-captions */
final class SocialCaptionTest extends DatabaseTestCase
{
    private const LINK = 'https://example.org/en/42';

    private static function place(string $code): int
    {
        $st = db()->prepare('SELECT id FROM places WHERE code = ?');
        $st->execute([$code]);
        return (int)$st->fetchColumn();
    }

    /** Hasenheide, Neukölln */
    private static function hasenheide(): int
    {
        return self::place('08100101');
    }

    private static function fullPoster(): int
    {
        $poster = self::givenReviewedPoster(['title' => 'Nachtfalter Festival', 'note_en' => 'The moth is built from the letters of its own name.',
            'note_de' => 'Die Motte besteht aus den Buchstaben ihres Namens.', 'spotted_on' => '2026-11-14', 'place_id' => self::hasenheide(),
            'alt_text' => 'A moth made of black letters on a pink poster.']);
        save_poster_designers($poster, ['Studio Beispiel']);
        save_poster_clients($poster, ['Kulturhaus Beispiel']);
        return $poster;
    }

    #[TestDox('Single poster: every line in order, with the link')]
    public function testSinglePoster(): void
    {
        $poster = self::fullPoster();
        self::givenTag($poster, 'occasion.music', confirmed: true);

        self::assertSame("Nachtfalter Festival\n\nThe moth is built from the letters of its own name.\n\n"
            . "Design: Studio Beispiel\nFor: Kulturhaus Beispiel\nSeen: Hasenheide, Neukölln, Berlin, November 14, 2026\n\n"
            . self::LINK . "\n\n#Poster #PosterDesign #GraphicDesign #Berlin #Neukölln #GigPoster", social_caption([$poster], self::LINK));
    }

    #[TestDox('Designer unknown: the line stands directly before the link, and there is no "Design:" line')]
    public function testDesignerUnknown(): void
    {
        $poster = self::givenReviewedPoster(['title' => 'Nachtfalter', 'spotted_on' => '2026-11-14', 'place_id' => self::hasenheide()]);

        $caption = social_caption([$poster], self::LINK);

        self::assertStringContainsString("Seen: Hasenheide, Neukölln, Berlin, November 14, 2026\n\nDesigner unknown, tips welcome: " . self::LINK . "\n\n", $caption);
        self::assertStringNotContainsString('Design:', $caption);
    }

    #[TestDox('No title: "Poster for" and the organiser, or "Untitled poster"')]
    public function testNoTitle(): void
    {
        $poster = self::givenReviewedPoster(['title' => '']);
        self::assertStringStartsWith("Untitled poster\n\n", social_caption([$poster], self::LINK));

        save_poster_clients($poster, ['Kulturhaus Beispiel']);
        self::assertStringStartsWith("Poster for Kulturhaus Beispiel\n\n", social_caption([$poster], self::LINK));
    }

    #[TestDox('Only a German sentence: the caption has no sentence')]
    public function testOnlyAGermanSentence(): void
    {
        $poster = self::givenReviewedPoster(['title' => 'Nachtfalter', 'note_de' => 'Nur deutsch.', 'note_en' => '']);

        $caption = social_caption([$poster], self::LINK);

        self::assertStringNotContainsString('Nur deutsch', $caption);
        self::assertStringStartsWith("Nachtfalter\n\nSeen: ", $caption);
    }

    #[TestDox('Only the upload date: the "Seen:" line has the place and no date')]
    public function testOnlyTheUploadDate(): void
    {
        $poster = self::givenReviewedPoster(['spotted_source' => 'upload', 'spotted_on' => '2026-11-14', 'place_id' => self::hasenheide()]);

        self::assertStringContainsString("Seen: Hasenheide, Neukölln, Berlin\n", social_caption([$poster], self::LINK));
    }

    #[TestDox('No place: the "Seen:" line has only the date, and without either there is none')]
    public function testNoPlace(): void
    {
        $poster = self::givenReviewedPoster(['spotted_on' => '2026-11-14']);
        self::assertStringContainsString("Seen: November 14, 2026\n", social_caption([$poster], self::LINK));

        db()->exec("UPDATE posters SET spotted_source = 'upload'");
        self::assertStringNotContainsString('Seen:', social_caption([$poster], self::LINK));
    }

    #[TestDox('Two Ortsteile: a series of four in Neukölln and Wedding, October to November 2026')]
    public function testSeriesInTwoOrtsteile(): void
    {
        $wedding = self::place('01400937');
        $motifs = [];
        foreach ([['2026-10-02', self::hasenheide(), '', 'Insect alphabet.'], ['2026-10-20', $wedding, 'Second', 'Not this one.'],
            ['2026-11-03', self::hasenheide(), '', ''], ['2026-11-09', $wedding, '', '']] as $i => [$day, $place, $title, $note]) {
            $motifs[] = self::givenReviewedPoster(['title' => $i === 0 ? 'Nachtfalter' : $title, 'spotted_on' => $day, 'place_id' => $place, 'note_en' => $note]);
        }
        foreach (array_slice($motifs, 1) as $motif) {
            link_posters($motifs[0], $motif);
        }
        save_poster_designers($motifs[0], ['Studio A']);
        save_poster_designers($motifs[1], ['Studio B', 'Studio A']);

        $caption = social_caption(motif_ids(find_poster($motifs[0])), self::LINK);

        self::assertStringStartsWith("Nachtfalter (series of 4)\n\nInsect alphabet.\n\nDesign: Studio A, Studio B\n", $caption);
        self::assertStringContainsString("Seen: Neukölln and Wedding, Berlin, October to November 2026\n", $caption);
        self::assertStringContainsString('#Berlin #Neukölln #BerlinWedding', $caption);
    }

    #[TestDox('Series: one Kiez for all motifs is named, one day stays a day')]
    public function testSeriesInOneKiez(): void
    {
        [$a, $b] = [self::givenReviewedPoster(['spotted_on' => '2026-11-14', 'place_id' => self::hasenheide()]),
            self::givenReviewedPoster(['spotted_on' => '2026-11-14', 'place_id' => self::hasenheide()])];
        link_posters($a, $b);

        self::assertStringContainsString("Seen: Hasenheide, Neukölln, Berlin, November 14, 2026\n", social_caption([$a, $b], self::LINK));
    }

    #[TestDox('Series: months in two years, and more than three Ortsteile is Berlin')]
    public function testSeriesAcrossYears(): void
    {
        $codes = ['08100101', '01400937', '01100101'];
        $ids = [];
        foreach (['2025-12-30', '2026-01-02', '2026-01-03', '2026-01-04'] as $i => $day) {
            $ids[] = self::givenReviewedPoster(['spotted_on' => $day, 'place_id' => $i < 3 ? self::place($codes[$i]) : null]);
        }
        self::assertStringContainsString("Seen: Neukölln, Wedding and Tiergarten, Berlin, December 2025 to January 2026\n", social_caption($ids, self::LINK));

        $other = db()->query("SELECT id FROM places WHERE ortsteil NOT IN ('Neukölln', 'Wedding', 'Tiergarten') LIMIT 1")->fetchColumn();
        db()->prepare('UPDATE posters SET place_id = ? WHERE id = ?')->execute([$other, $ids[3]]);
        self::assertStringContainsString("Seen: Berlin, December 2025 to January 2026\n", social_caption($ids, self::LINK));
    }

    #[TestDox('Poster with tags: music, blackletter and drawing in Neukölln give eight hashtags')]
    public function testPosterWithTags(): void
    {
        $poster = self::givenReviewedPoster(['place_id' => self::hasenheide()]);
        foreach (['occasion.music', 'type.blackletter', 'img.drawing'] as $tag) {
            self::givenTag($poster, $tag, confirmed: true);
        }

        self::assertSame(['Poster', 'PosterDesign', 'GraphicDesign', 'Berlin', 'Neukölln', 'GigPoster', 'Blackletter', 'Illustration'], post_hashtags([$poster]));
    }

    #[TestDox('Too many: groups late in the order are left out, and a hashtag comes only once')]
    public function testTooMany(): void
    {
        $poster = self::givenReviewedPoster(['place_id' => self::hasenheide()]);
        foreach (['occasion.music', 'type.lettering', 'img.none', 'type.as_image', 'layout.whitespace', 'site.ad_column'] as $tag) {
            self::givenTag($poster, $tag, confirmed: true);
        }

        self::assertSame(['Poster', 'PosterDesign', 'GraphicDesign', 'Berlin', 'Neukölln', 'GigPoster', 'Lettering', 'Typography'], post_hashtags([$poster]));
    }

    #[TestDox('Unconfirmed tag: an AI suggestion gives no hashtag; an Ortsteil without hashtag gives none')]
    public function testUnconfirmedTag(): void
    {
        $poster = self::givenReviewedPoster(['place_id' => self::place('01100101')]);
        self::givenTag($poster, 'occasion.music', confirmed: false);

        self::assertSame(['Poster', 'PosterDesign', 'GraphicDesign', 'Berlin'], post_hashtags([$poster]));
    }

    #[TestDox('Series: the tag on more motifs comes first')]
    public function testSeriesTags(): void
    {
        [$a, $b, $c] = [self::givenReviewedPoster(), self::givenReviewedPoster(), self::givenReviewedPoster()];
        self::givenTag($a, 'img.collage', confirmed: true);
        foreach ([$b, $c] as $motif) {
            self::givenTag($motif, 'img.drawing', confirmed: true);
        }

        self::assertSame('Illustration', post_hashtags([$a, $b, $c])[4]);
    }

    #[TestDox('Long sentence: left out when the caption would be longer than 2000 characters')]
    public function testLongSentence(): void
    {
        $poster = self::givenReviewedPoster(['title' => 'Nachtfalter', 'note_en' => str_repeat('Very long. ', 190)]);

        $caption = social_caption([$poster], self::LINK);

        self::assertLessThanOrEqual(2000, mb_strlen($caption));
        self::assertStringNotContainsString('Very long', $caption);
        self::assertStringContainsString(self::LINK, $caption);
    }

    #[TestDox('Image descriptions: one per motif, cut at 1000 characters')]
    public function testImageDescriptions(): void
    {
        [$a, $b] = [self::givenReviewedPoster(['alt_text' => str_repeat('x', 1200)]), self::givenReviewedPoster(['alt_text' => 'Second.'])];

        $images = post_images([$a, $b]);

        self::assertSame([$a, $b], array_column($images, 'poster'));
        self::assertSame(1000, mb_strlen($images[0]['description']));
        self::assertSame('Second.', $images[1]['description']);
    }
}
