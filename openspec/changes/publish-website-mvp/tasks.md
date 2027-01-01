# Tasks

Every task that changes behaviour starts with failing tests for the scenarios it names (ADR-0015).
Scenario names refer to the specs `poster-publishing`, `designer-credits` and `public-website`.
The repairs from the project check come first. Groups 1 to 3 have no public design and come before the mock-ups. Group 5 needs the chosen mock-up.

## 1. Publishing

- [x] 1.1 Migration `003` (after the repairs, which take `002`): publication columns, number counter, designer tables, `families.is_public`, new file kinds; test first that it applies to a database that already holds phase 1 data and can be run again after stopping halfway; verify that the tests pass
- [x] 1.2 Tests first for "Publish", "Still in the Inbox", "Pressed twice", "Title corrected later", "Latest poster deleted", "Publish again" and "New suggestions for a published poster"; then publishing, take-down and number counter; verify that they pass
- [x] 1.3 Tests first for web image sizes: made on publishing without metadata, made again when the image is replaced, and a failure leaves the poster unpublished; then the code; verify that they pass
- [x] 1.4 Web tests first for "Missing facts", "Very recent photo" and a refused direct request for an Inbox poster; then the page that shows what visitors will see, with Publish and Take down; verify that they pass

## 2. Review screen additions

- [x] 2.1 Tests first for "Two designers", "Remove a designer", "Known name", "Credit added later", "Corrected spelling", "Name already taken", "Unsafe link" and "AI suggestions arrive"; then the designer fields and the page to edit name and link; verify that they pass
- [x] 2.2 Tests first for "Enter a missing date", "Save something else" and "Clear a wrong date"; then the date field; verify that they pass
- [x] 2.3 Tests first for "Two spellings" and "Merge with itself"; then "Zusammenlegen" on the page of a designer or client; verify that they pass

## 3. Settings

- [x] 3.1 Tests first for "Hide a group" on the poster's public facts, and for a new vocabulary seed keeping the choice; then the choice of visible groups on the vocabulary page; verify that they pass
- [x] 3.2 Tests first for storing imprint and privacy texts in both languages; then the form in the settings; verify that they pass
- [x] 3.3 Describe publishing, designers, visible groups and legal texts in `docs/setup.md` without personal details; verify that every button named there exists

## 4. Mock-ups

- [ ] 4.1 Functional mock-up without visual design: stream, poster page, series, lists, phone and computer. Manual check by the owner: pages and functions for the beta are agreed
- [ ] 4.2 Settle visible tag families and simplify tag names where the mock-ups show a need. Manual check by the owner: the choices are entered in the app

- [ ] 4.3 Clean up tags before the beta: the owner gives posters with a retired tag a new one, then retired and merged tags are deleted; test first that no confirmed tag of an active group is lost (button on the vocabulary page built; the owner runs it)
- [x] 4.4 US English in tag names, tag keys that appear in addresses (`colour.…` to `color.…`, `layout.centred` to `layout.centered`), family keys and the hashtag rules; test first that posters keep their tags when a key is renamed (scenarios of "US English" in tag-vocabulary)
- [x] 4.4a US English in the remaining interface texts and US dates on the English pages
- [x] 4.5 Once the owner has chosen one of the two design drafts under `/entwurf/` (built 2026-12-30), remove both drafts with their route, data script, files and tests; verify that `/entwurf/1/` answers 404

## 5. Public pages

- [x] 5.1 Web tests first for "Before the beta", "Beta", "Official start", "Imprint missing", "Hide again", "Unpublished poster", "Take down" and both "First visit" scenarios (language, no cookies); then the public query module, address-based language, launch switch and `/media/` route; verify that they pass
- [x] 5.2 Web tests first for "New poster", "More than one page", "Nothing published", "Facts missing", "No title" and "Only the upload date is known"; then the stream and the poster page; verify that they pass
- [x] 5.2a Web tests first for "Designer unknown", "Designer known", "Series with one unknown designer" and "No contact address"; then the contact address in the settings and the link; verify that they pass
- [x] 5.3 Web tests first for "Browse by tag", "Browse by Ortsteil", "Merged tag", "Retired tag", "Empty or hidden list" and "Hide a group"; then the lists; verify that they pass
- [x] 5.4 Web tests first for "Switch language", all scenarios of "Addresses that stay", "Shared link", "Change the address", "Owner changes the imprint", "Read about the site" and "Text missing"; then the About page and the legal pages with the credit for the place data, language switch, `canonical`, `hreflang` and link previews; verify that they pass
- [x] 5.4a Web tests first for every scenario of "Three ways to view the stream", "Frame of every public page", "Series", "Text pages as a window", "Read about the site" and "Text missing"; then the public pages in layout 2 of the design drafts (chosen by etarak-36, 2026-12-31), served complete from the server, with site.js only for the window, the menu, the keys and the list preview; verify that they pass
- [x] 5.4b Title card of draft 1 on the first page of the grid: its words fly into the name at the top left while the page scrolls (scroll timeline, fallback without layout per frame, lands on the name on iPhone); skipped with reduced motion and after a page of the site
- [x] 5.5 Leak test over all public pages for a poster with known GPS, original key, unconfirmed tag, AI text and model name: web tests first for "Image download", "Nothing private on any public page", "Private copies", "Owner looks at the site", "Security headers", "Nothing stored in the browser" and "Request for another host name"; then public answers that never renew the session, images for the owner kept private, the tip address from the configured site address; verify that it fails when a leak is put in on purpose and passes without it
- [x] 5.6 Scripted browser check for "Phone", keyboard use, contrast, no JavaScript and no outside requests; verify that the script reports no finding

- [x] 5.7 Web and browser tests first for "Open About", "Imprint from the About page", "Short imprint", "Note and disclaimer in both places", "Greetings" and "Imprint missing"; then About as a full page with the short imprint beside it, and the fields for operator, note, disclaimer and greetings; verify that they pass

- [x] 5.8 Web tests first for "Where the visitor is" and "Frame of every public page"; then the menu Posters, About, view icon, languages; verify that they pass

- [x] 5.9 Web and browser tests first for "Start page without a chosen view", "Grid on a phone", "Choose dark" and "Nothing stored in the browser"; then the feed as default on phones, the light and dark choice and the menu order; verify that they pass

## 6. Series

- [x] 6.1 Tests first for "Link two posters", "Link two series", "Change the order", "Remove a motif", "Last motif left" and "Poster deleted"; then the migration and the page to link motifs, reached from the review page; verify that they pass
- [x] 6.1a Tests first for "Shared facts", "Own facts stay", "Linked before the review" and "Field emptied on purpose"; then copying the shared facts; verify that they pass
- [x] 6.1b Tests first for "Select several in the Inbox", "Series in the Collection", "Series and tag filter", "Next motif first" and every scenario of "Publish a series as a whole"; then the lists and the publishing of whole series; verify that they pass
- [x] 6.1c Before 5.2: tests first for "Poster and series share the count", "Take one motif down", "Order changed after publishing", "Motif found later" and every scenario of "Addresses follow a changed series"; then the tables for entries and old addresses, the numbers per entry and a migration that starts the count at 1; verify that they pass
- [x] 6.2 Web tests first for "Open the series", "Motif number on a single poster", "Series in the stream", "New motif", "Unpublished motif", "Open one motif", "Series in a list" and "Without JavaScript"; then the slideshow; verify that they pass
- [x] 6.3 Scripted browser check: swipe, buttons and keyboard move through a series and the counter follows; verify that the script reports no finding

## 7. Integration

- [ ] 7.1 Manual check by the owner: publish the test posters on the hidden site and try it on a phone; problems are listed as follow-up tasks
- [x] 7.2 Security review of the public pages (ADR-0012); verify that no finding is open

## Workflow follow-up

- Before the beta, the owner decides about domain and legal texts, and the queue is built (own change). Then the owner switches the site to beta.
- During the beta: the launch design (own change), in two or three directions with real posters and one series, and any further functions the owner wants for the official start.
- Official start after at least ten weeks of beta, by the owner, with the launch design.
- Archive the change once the beta runs.
