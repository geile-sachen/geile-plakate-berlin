# Tasks

## 1. Foundation: database, storage, front controller

- [x] 1.1 (built; the server check is open) Add `src/` (locked with `.htaccess`), front controller with route table, error page, security headers; verify `/` still shows the placeholder and `src/` answers 403 on the server (owner checked on 2026-12-30: /src/ answers "Not found", so the folder is not reachable from the web at all)
- [x] 1.2 Add PDO connection and the migration runner with `GET_LOCK`; first migration creates all tables from design.md; verify on a local MariaDB that a fresh database migrates and a second run changes nothing
- [x] 1.3 (built; the server check is open) Add storage folder setting with home-directory preference and locked fallback; extend the status page with "storage writable" and "storage not reachable from the web"; verify both rows on the server (2026-12-30: uploads, backups and the photo pages work on the server every day; the status page rows were not looked at again)
- [x] 1.4 Extend the deploy to ship `src/`, `migrations/`, `data/` and the setup token; document the new secrets in `docs/setup.md`; verify a deploy run succeeds

## 2. Owner access

- [x] 2.1 Implement setup page (token, password, TOTP enrolment by link and key, recovery codes) and verify it disappears once an account exists
- [x] 2.2 Implement sign-in with password + TOTP or recovery code, sessions, sign out, CSRF on all forms; verify with automated tests for TOTP codes (RFC 6238 test vectors) and manual sign-in on a phone
- [x] 2.3 (built and tested; the email on the server is not checked) Implement lockout and the notification email; verify the sixth failed attempt is refused and one email arrives (owner agreed on 2026-12-30 to rely on the automatic tests, because a real try locks the owner out for a while)

## 3. Upload and Inbox

- [x] 3.1 Upload page: multi-select, browser-made 2,500 px copy and thumbnail, exifr metadata, per-photo progress, retry; the owner's check is 3.7
- [x] 3.2 Server side: validate, re-encode with GD, store original privately, duplicate check by SHA-256; verify copies have no metadata (`exif_read_data` on a copy returns nothing) and a repeated upload is reported
- [x] 3.3 Inbox and list of finished posters (now the Collection) with thumbnails, protected file delivery; verify files are not reachable without a session
- [x] 3.4 Replace image and delete poster; verify tags remain after replace and files are gone after delete
- [x] 3.5 Check on the owner's phone whether GPS survives the browser upload and record the result in `docs/setup.md`
- [x] 3.6 Keep the upload going across pages, with total progress at the top (scenarios "Leaving the upload page", "Known photo", "Same file sent twice at once"); browser behaviour checked by hand in Chromium and WebKitGTK
- [x] 3.7 Manual check by the owner: upload a batch on the iPhone and on the Mac, open other pages meanwhile, close and reopen the app (owner checked it on 2026-12-30)

## 4. Vocabulary

- [x] 4.1 Seed migration that loads taxonomy draft 2 (now `data/vocabulary.json`) without overwriting edited tags; verify 14 families after a fresh install (15 until the Details family was dropped)
- [x] 4.2 Vocabulary page: list with usage counts, add, rename, change definition, retire, merge with history; verify a merge moves all posters to the target tag

## 5. AI suggestions

- [x] 5.1 Prompt builder from the active vocabulary and answer checker (known ids only, family rules, text fields as plain text); verify with unit tests using saved answers from the model test, including an invented id and a mangled answer
- [x] 5.2 Cron job (all waiting posters, five at a time) and "Suggest now"; settings for model, on/off and monthly stop; retries and error display; the owner's check is part of 8.1
- [x] 5.3 Tag proposals list with accept, map to existing tag, reject; verify an accepted proposal becomes a suggestion on its posters
- [x] 5.4 Update ADR-0012 with GD re-encoding (ADR-0006 model choice already recorded); verify the ADR text matches the implementation

## 6. Review screen

- [x] 6.1 Poster page: photo, suggestions per family, confirm/remove/add tags, accept all, Done → next in Inbox, rule hints; the owner's check is 6.5
- [x] 6.2 Editable text fields with AI version kept; verify a corrected text survives a new AI run
- [x] 6.3 Tag filter on the Tagged list; verify filtering by two tags
- [x] 6.4 Tests first for confirming one category; then the step-by-step review with the poster in view and the full-screen view. Browser behaviour ("Come back later", "Last category", "Check a detail") is checked by hand in Chromium and WebKit
- [x] 6.5 Manual check by the owner on the phone: step through one poster, enlarge it with two fingers (owner checked it on 2026-12-30)
- [x] 6.6 Tests first for "Leave without moving on"; then every change on the review page is saved at once; verify that they pass

## 7. Location

- [x] 7.1 Fetch and simplify LOR planning areas and Ortsteile, commit to `data/` with licence note; verify about 540 areas load
- [x] 7.2 Point-in-polygon lookup, "outside Berlin", hand-set Kiez with searchable list; verify with known coordinates (e.g. a point in Reuterkiez) in a unit test

## 8. Integration

- [x] 8.1 Owner runs the whole flow on the phone with 10 new photos: upload, suggestions arrive, review, filter; collect problems as follow-up tasks (owner confirmed on 2026-12-30 after tagging the first posters)
- [x] 8.2 Remove the model test page and its docs (before 8.1, decided by the owner on 2026-12-24)

## 9. Backup export

- [x] 9.1 Tests first for the scenarios in `backup-export`; then the backup page, the restore steps in `docs/setup.md` and the reminder; verify that a restored copy equals the original
- [x] 9.2 Manual check by the owner (confirmed 2026-12-27): download the database and one month of photos from the live app

## Workflow follow-up

- Archive the change after the owner confirms the proof of concept works.
