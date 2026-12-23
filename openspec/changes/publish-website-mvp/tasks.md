# Tasks

Groups 1 to 3 have no public design and can start before the mock-ups. Group 5 needs the chosen mock-up.

## 1. Publishing

- [ ] 1.1 Migration `002`: publication columns, number counter, designer tables, `families.is_public`, new file kinds; verify on a local MariaDB that it applies to a fresh and to an existing database
- [ ] 1.2 `publish_poster()` and take-down with number counter and frozen texts; `save_review()` keeps texts explicit for numbered posters; verify with tests for double publishing, deletion of the newest poster, republishing, and an AI run after publishing
- [ ] 1.3 Web image sizes on publish and on replacing the image; verify size, missing metadata, and that a failure leaves the poster unpublished
- [ ] 1.4 Publish and take-down controls on the poster screen with the list of missing facts and the recent-photo reminder; verify that an Inbox poster cannot be published by a direct request

## 2. Review screen additions

- [ ] 2.1 Designer field with known names, several designers in order, and a page to edit name and link; verify that a renamed designer changes on all posters and that a `javascript:` link is refused
- [ ] 2.2 Editable date photographed; verify that an upload date is marked as unconfirmed until it is saved

## 3. Settings

- [ ] 3.1 Switch per tag family on the vocabulary page; verify that a new vocabulary seed keeps the choice
- [ ] 3.2 Launch switch and legal texts in the settings; verify that the site cannot be switched on with an empty text
- [ ] 3.3 Add publishing, launch and legal texts to `docs/setup.md`, without any personal details; verify by following the steps on a fresh local install

## 4. Mock-ups

- [ ] 4.1 Mock up stream and poster page, phone and computer, in two or three directions with about ten real posters; verify that the owner has chosen one
- [ ] 4.2 Settle visible tag families and simplify tag names where the mock-ups show a need; verify that the choices are entered in the app

## 5. Public pages

- [ ] 5.1 Public query module, address-based language, launch gate and `/media/` route; verify with tests that a hidden site, an unpublished poster and a replaced image reveal nothing
- [ ] 5.2 Stream with paging and poster page with newer and older links; verify missing facts, no title, long titles, and an empty stream
- [ ] 5.3 Lists by tag, Kiez and Ortsteil, including merged and hidden tags; verify against each scenario in the spec
- [ ] 5.4 Imprint, privacy page, language switch, `canonical`, `hreflang` and link previews; verify each page in both languages
- [ ] 5.5 Leak test on all rendered pages (GPS, original keys, unconfirmed tags, AI texts, model name); verify that it runs in the Test workflow
- [ ] 5.6 Check phone and computer sizes, keyboard use, contrast, no JavaScript, no cookies and no outside requests; verify with a scripted browser run

## 6. Integration

- [ ] 6.1 The owner publishes the test posters on the hidden site and tries it on a phone; verify that problems are listed as follow-up tasks
- [ ] 6.2 Security review of the public pages (ADR-0012); verify that no finding is open

## Workflow follow-up

- The owner decides about launch, domain and legal texts, then switches the site on.
- Archive the change after launch.
