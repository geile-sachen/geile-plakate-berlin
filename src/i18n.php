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
