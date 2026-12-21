<?php
// SPDX-License-Identifier: AGPL-3.0-or-later
//
// German and English interface texts (ADR-0009). The language comes from a
// cookie set by the switch in the page footer; German is the default.

declare(strict_types=1);

function lang(): string
{
    $l = (string)($_COOKIE['gp_lang'] ?? 'de');
    return in_array($l, ['de', 'en'], true) ? $l : 'de';
}

/** Interface text by key, with optional {name} placeholders. */
function t(string $key, array $vars = []): string
{
    static $texts = [
        'sign_in' => ['Anmelden', 'Sign in'],
        'sign_out' => ['Abmelden', 'Sign out'],
        'email' => ['E-Mail', 'Email'],
        'password' => ['Passwort', 'Password'],
        'password_repeat' => ['Passwort wiederholen', 'Repeat password'],
        'code' => ['Code aus der Authenticator-App', 'Code from the authenticator app'],
        'code_hint' => ['Oder einen Wiederherstellungscode.', 'Or a recovery code.'],
        'sign_in_failed' => ['Anmeldung fehlgeschlagen. Bitte Eingaben prüfen.', 'Sign-in failed. Please check your input.'],
        'locked' => ['Zu viele Fehlversuche. Bitte in 15 Minuten erneut versuchen.', 'Too many failed attempts. Please try again in 15 minutes.'],
        'form_expired' => ['Das Formular ist abgelaufen. Bitte noch einmal senden.', 'The form has expired. Please send it again.'],
        'setup' => ['Einrichtung', 'Setup'],
        'setup_intro' => ['Lege dein Konto an. Diese Seite schließt sich danach.', 'Create your account. This page closes afterwards.'],
        'setup_step_app' => ['Authenticator-App verbinden: Link antippen (auf dem Handy) oder den Schlüssel von Hand eingeben.', 'Connect your authenticator app: tap the link (on the phone) or enter the key by hand.'],
        'setup_open_app' => ['In Authenticator-App öffnen', 'Open in authenticator app'],
        'setup_key' => ['Schlüssel', 'Key'],
        'setup_password_rule' => ['Mindestens 12 Zeichen.', 'At least 12 characters.'],
        'setup_create' => ['Konto anlegen', 'Create account'],
        'setup_error_password' => ['Passwörter stimmen nicht überein oder sind zu kurz.', 'Passwords do not match or are too short.'],
        'setup_error_code' => ['Der Code passt nicht. Uhrzeit des Handys prüfen und neuen Code eingeben.', 'The code does not match. Check the phone clock and enter a new code.'],
        'setup_error_email' => ['Bitte eine gültige E-Mail-Adresse eingeben.', 'Please enter a valid email address.'],
        'setup_done' => ['Konto angelegt', 'Account created'],
        'setup_recovery' => ['Wiederherstellungscodes: sicher aufbewahren (z. B. im Passwortmanager). Jeder funktioniert einmal, falls das Handy verloren geht. Sie werden nur jetzt angezeigt.', 'Recovery codes: keep them safe (e.g. in a password manager). Each works once if the phone is lost. They are shown only now.'],
        'continue' => ['Weiter', 'Continue'],
        'upload' => ['Hochladen', 'Upload'],
        'upload_pick' => ['Fotos auswählen (mehrere möglich) oder hierher ziehen', 'Choose photos (several at once) or drop them here'],
        'upload_pick_one' => ['Neue Version des Fotos auswählen', 'Choose the new version of the photo'],
        'upload_needs_js' => ['Das Hochladen braucht JavaScript.', 'Uploading needs JavaScript.'],
        'upload_too_large' => ['Die Datei ist größer als das Upload-Limit.', 'The file is larger than the upload limit.'],
        'upload_waiting' => ['wartet', 'waiting'],
        'upload_preparing' => ['wird vorbereitet', 'preparing'],
        'upload_sending' => ['wird gesendet', 'sending'],
        'upload_done' => ['fertig', 'done'],
        'upload_duplicate' => ['schon vorhanden', 'already uploaded'],
        'upload_failed' => ['fehlgeschlagen', 'failed'],
        'upload_retry' => ['Nochmal', 'Retry'],
        'upload_open' => ['öffnen', 'open'],
        'replace_image' => ['Foto ersetzen', 'Replace image'],
        'tagged' => ['Getaggt', 'Tagged'],
        'list_empty' => ['Hier ist noch nichts.', 'Nothing here yet.'],
        'spotted_on' => ['Gesehen am', 'Spotted on'],
        'date_from_upload' => ['Upload-Datum, kein Datum im Foto', 'upload date, no date in the photo'],
        'place' => ['Ort', 'Place'],
        'place_pending' => ['Position bekannt, Kiez folgt', 'position known, Kiez follows'],
        'place_missing' => ['Ort festlegen', 'set place'],
        'download_original' => ['Original laden', 'Download original'],
        'delete' => ['Plakat löschen', 'Delete poster'],
        'delete_confirm' => ['Ja, Plakat mit allen Dateien löschen', 'Yes, delete this poster and all its files'],
        'saved' => ['Gespeichert.', 'Saved.'],
        'ai_done' => ['KI-Vorschläge von {model}, Sicherheit: {confidence}', 'AI suggestions by {model}, confidence: {confidence}'],
        'ai_done_short' => ['KI-Vorschläge sind da.', 'AI suggestions are in.'],
        'ai_failed' => ['KI-Vorschläge fehlgeschlagen', 'AI suggestions failed'],
        'ai_off' => ['KI ist ausgeschaltet.', 'AI is switched off.'],
        'ai_waiting' => ['KI-Vorschläge kommen in den nächsten 15 Minuten.', 'AI suggestions arrive within 15 minutes.'],
        'ai_last_error' => ['letzter Fehler', 'last error'],
        'ai_now' => ['Jetzt vorschlagen', 'Suggest now'],
        'ai_again' => ['Neu vorschlagen', 'Suggest again'],
        'rule_hint' => ['Regel nicht erfüllt', 'Rule not met'],
        'review_intro' => ['KI-Vorschläge sind vorausgewählt (markiert mit AI). Abwählen, was nicht passt, ergänzen, dann „Fertig“.', 'AI suggestions are preselected (marked AI). Untick what does not fit, add what is missing, then "Done".'],
        'texts' => ['Texte', 'Texts'],
        'field_title' => ['Titel', 'Title'],
        'field_dates' => ['Daten', 'Dates'],
        'field_venue' => ['Ort auf dem Plakat', 'Venue'],
        'field_organiser' => ['Veranstalter', 'Organiser'],
        'field_languages' => ['Sprachen', 'Languages'],
        'field_poster_text' => ['Text auf dem Plakat', 'Poster text'],
        'field_alt_text' => ['Bildbeschreibung (Alt-Text)', 'Image description (alt text)'],
        'owner_version' => ['Deine Fassung (KI-Fassung bleibt gespeichert)', 'Your version (the AI version is kept)'],
        'save' => ['Speichern', 'Save'],
        'done_next' => ['Fertig, nächstes', 'Done, next'],
        'filter' => ['Filtern nach Tags', 'Filter by tags'],
        'filter_apply' => ['Filtern', 'Filter'],
        'filter_reset' => ['Zurücksetzen', 'Reset'],
        'vocabulary' => ['Vokabular', 'Vocabulary'],
        'proposals' => ['Vorschläge', 'Proposals'],
        'tag' => ['Tag', 'Tag'],
        'uses' => ['Plakate', 'Posters'],
        'name_de' => ['Name deutsch', 'German name'],
        'name_en' => ['Name englisch', 'English name'],
        'definition' => ['Definition', 'Definition'],
        'add_tag' => ['Tag hinzufügen', 'Add tag'],
        'merge_history' => ['Zusammengeführt', 'Merge history'],
        'merged' => ['Zusammengeführt, {n} Plakate umgehängt.', 'Merged, {n} posters moved.'],
        'was_merged' => ['Dieser Tag wurde zusammengeführt.', 'This tag was merged.'],
        'retired' => ['Stillgelegt (bleibt an Plakaten, wird nicht mehr angeboten)', 'Retired (stays on posters, no longer offered)'],
        'merge_into' => ['Zusammenführen mit', 'Merge into'],
        'merge_explain' => ['Alle Plakate mit diesem Tag bekommen den gewählten Tag. Dieser Tag verschwindet.', 'All posters with this tag get the chosen tag. This tag disappears.'],
        'merge' => ['Zusammenführen', 'Merge'],
        'proposal_incomplete' => ['Bitte alle Felder ausfüllen.', 'Please fill in all fields.'],
        'proposal_posters' => ['{n} Plakate', '{n} posters'],
        'proposal_accept' => ['Als neuen Tag aufnehmen', 'Accept as new tag'],
        'proposal_map' => ['Vorhandenem Tag zuordnen', 'Map to existing tag'],
        'proposal_reject' => ['Ablehnen', 'Reject'],
        'family' => ['Familie', 'Family'],
        'settings' => ['Einstellungen', 'Settings'],
        'ai_enabled' => ['KI-Vorschläge eingeschaltet', 'AI suggestions switched on'],
        'ai_model' => ['KI-Modell (OpenRouter-ID)', 'AI model (OpenRouter id)'],
        'ai_model_hint' => ['Zum Beispiel anthropic/claude-sonnet-5.5 oder google/gemma-4-31b-it.', 'For example anthropic/claude-sonnet-5.5 or google/gemma-4-31b-it.'],
        'ai_limit' => ['Monatliches Ausgabenlimit (US-Dollar)', 'Monthly spending stop (US dollars)'],
        'ai_spent' => ['Diesen Monat ausgegeben: {usd} $', 'Spent this month: {usd} $'],
        'place_outside' => ['außerhalb Berlins', 'outside Berlin'],
        'place_set' => ['Kiez festlegen', 'Set Kiez'],
        'place_private' => ['Die genaue Position bleibt privat; veröffentlicht wird nur der Kiez.', 'The exact position stays private; only the Kiez is published.'],
        'inbox' => ['Eingang', 'Inbox'],
        'inbox_empty' => ['Noch keine Plakate. Upload folgt im nächsten Schritt.', 'No posters yet. Upload comes in the next step.'],
        'lockout_mail_subject' => ['geileplakate: Anmeldung gesperrt', 'geileplakate: sign-in locked'],
        'lockout_mail_body' => ["Es gab 5 fehlgeschlagene Anmeldeversuche in 15 Minuten. Die Anmeldung ist für 15 Minuten gesperrt.\nWarst du das nicht, ändere bald dein Passwort.", "There were 5 failed sign-in attempts within 15 minutes. Sign-in is blocked for 15 minutes.\nIf this was not you, change your password soon."],
    ];
    $i = lang() === 'en' ? 1 : 0;
    $s = $texts[$key][$i] ?? $key;
    foreach ($vars as $k => $v) {
        $s = str_replace('{' . $k . '}', (string)$v, $s);
    }
    return $s;
}
