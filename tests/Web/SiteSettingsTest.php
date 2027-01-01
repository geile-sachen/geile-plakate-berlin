<?php
// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace GeilePlakate\Tests\Web;

use GeilePlakate\Tests\Support\WebTestCase;
use PHPUnit\Framework\Attributes\TestDox;

/** Spec: public-website, the parts the owner sets */
final class SiteSettingsTest extends WebTestCase
{
    #[TestDox('Hide a group: its tags leave the public facts and stay on the poster')]
    public function testHideAGroup(): void
    {
        $csrf = $this->signedInOwner();
        $poster = self::givenPoster();
        self::givenConfirmedTag($poster, 'occasion');
        self::givenConfirmedTag($poster, 'typography');
        self::assertCount(2, poster_public_facts(find_poster($poster), 'de')['tags']);

        $this->post('/vocabulary/visible', ['csrf' => $csrf, 'shown[0]' => 'occasion', 'shown[1]' => 'typography', 'visible[0]' => 'occasion']);

        $tags = array_column(poster_public_facts(find_poster($poster), 'de')['tags'], 'key');
        self::assertCount(1, $tags);
        self::assertSame(2, self::countRows('poster_tags'));
        self::assertTrue(self::isPublic('occasion'));
        self::assertFalse(self::isPublic('typography'));
        self::assertTrue(self::isPublic('imagery'), 'a group that was not in the form stays as it was');
    }

    #[TestDox('New vocabulary file: the choice of visible groups stays')]
    public function testNewVocabularyKeepsTheChoice(): void
    {
        $csrf = $this->signedInOwner();
        $this->post('/vocabulary/visible', ['csrf' => $csrf, 'shown[0]' => 'imagery', 'shown[1]' => 'layout', 'visible[0]' => 'layout']);
        db()->exec("DELETE FROM settings WHERE name = 'seed_vocabulary'");

        seed_vocabulary();

        self::assertFalse(self::isPublic('imagery'));
        self::assertTrue(self::isPublic('layout'));
        self::assertMatchesRegularExpression('~value="layout" checked~', $this->get('/vocabulary')->body);
    }

    #[TestDox('Imprint and privacy texts: stored in both languages and shown again')]
    public function testLegalTexts(): void
    {
        $csrf = $this->signedInOwner();
        $texts = ['imprint_de' => "Angaben <b>\r\nMusterweg 1", 'imprint_en' => 'Imprint', 'privacy_de' => 'Datenschutz', 'privacy_en' => ' Privacy '];

        $this->post('/settings/site', ['csrf' => $csrf] + $texts);

        self::assertSame("Angaben <b>\nMusterweg 1", setting('imprint_de'));
        self::assertSame(['Imprint', 'Datenschutz', 'Privacy'], [setting('imprint_en'), setting('privacy_de'), setting('privacy_en')]);
        self::assertStringContainsString("Angaben &lt;b&gt;\nMusterweg 1</textarea>", $this->get('/settings/site')->body);
        self::assertStringContainsString('href="/settings/site"', $this->get('/settings')->body);
    }

    #[TestDox('About text: prefilled with the approved text and the contact address, stored in both languages, not needed for the beta')]
    public function testAboutText(): void
    {
        $csrf = $this->signedInOwner();
        save_setting('contact_email', 'hinweis@example.org');

        $page = $this->get('/settings/site')->body;
        self::assertMatchesRegularExpression('~<textarea name="about_de"[^>]*>Über geileplakate.berlin – Plakate, die positiv auffallen.\n\n~u', $page);
        self::assertStringContainsString('Schreib an hinweis@example.org, dann', $page);
        self::assertStringContainsString('[@geile tiefgaragen einfahrten](https://www.instagram.com/geile_tiefgaragen_einfahrten/)', $page);
        self::assertMatchesRegularExpression('~<textarea name="about_en"[^>]*>About geileplakate.berlin~', $page);

        $this->post('/settings/site', ['csrf' => $csrf, 'about_de' => "Über\r\n\r\nNeuer Text", 'about_en' => '']);
        self::assertSame("Über\n\nNeuer Text", setting('about_de'));
        self::assertStringContainsString("Über\n\nNeuer Text</textarea>", $this->get('/settings/site')->body);
        self::assertMatchesRegularExpression('~<textarea name="about_en"[^>]*>About geileplakate.berlin~', $this->get('/settings/site')->body, 'an empty field shows the approved text again');
    }

    #[TestDox('Operator and the parts of About: stored, shown again, prefilled with the approved wording')]
    public function testOperatorAndNote(): void
    {
        $csrf = $this->signedInOwner();

        $page = $this->get('/settings/site')->body;
        self::assertMatchesRegularExpression('~<textarea name="note_de"[^>]*>Wenn bekannt~', $page);
        self::assertMatchesRegularExpression('~<textarea name="disclaimer_de"[^>]*>geileplakate~', $page);
        self::assertMatchesRegularExpression('~<textarea name="greetings_de"[^>]*>Grüße~', $page);
        self::assertStringContainsString('<textarea name="operator"', $page);

        $this->post('/settings/site', ['csrf' => $csrf, 'operator' => "Max\r\nWeg 1", 'note_de' => 'Hinweis', 'note_en' => 'Note', 'disclaimer_de' => 'Privat', 'greetings_en' => 'Hi']);

        self::assertSame(["Max\nWeg 1", 'Hinweis', 'Note'], [setting('operator'), setting('note_de'), setting('note_en')]);
        self::assertSame(['Privat', 'Hi'], [setting('disclaimer_de'), setting('greetings_en')]);
    }

    #[TestDox('Visitor opens the site settings: sent to sign-in, nothing is stored')]
    public function testVisitor(): void
    {
        self::assertSame('/login', $this->get('/settings/site')->header('Location'));
        $this->post('/settings/site', ['imprint_de' => 'x']);
        $this->post('/vocabulary/visible', ['shown[0]' => 'imagery']);
        self::assertSame('', setting('imprint_de'));
        self::assertTrue(self::isPublic('imagery'));
    }

    private static function givenConfirmedTag(int $poster, string $family): void
    {
        db()->prepare("INSERT INTO poster_tags (poster_id, tag_id, source, confirmed, created_at)
            SELECT ?, MIN(id), 'owner', 1, UTC_TIMESTAMP() FROM tags WHERE family_key = ?")->execute([$poster, $family]);
    }

    private static function isPublic(string $family): bool
    {
        $st = db()->prepare('SELECT is_public FROM families WHERE family_key = ?');
        $st->execute([$family]);
        return (bool)$st->fetchColumn();
    }
}
