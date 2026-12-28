# 0004. Upload through a PWA, keep originals, edit images outside the app

- Status: Accepted
- Date: 2026-12-21
- Decided by: etarak-36

## Context

Poster photos are taken with a phone and live in its camera roll. Upload and tagging must work from
phone and computer. Photos are edited (crop, perspective, curves) in a photo editor before upload.

## Decision

- Upload happens in a private, logged-in web page that can be added to the phone's home screen
  (a progressive web app, PWA). Several photos can be picked at once; on a computer, drag and drop.
- On an iPhone, photos can also be sent from the share menu, through a shortcut with a key of its own that
  can be revoked (added 2026-12-27).
- Upload and tagging are separate steps: photos land in an Inbox and are tagged later.
- The page shrinks each photo to about 2,500 px on the long side before upload. The full-size
  original is uploaded too and kept privately.
- Date and GPS are read from the photo's metadata to prefill "spotted on" and the place (ADR-0011).
- Image editing is not part of the app. The app only does automatic steps: resizing, copies per
  network, and removing GPS from published files. A "replace image" action swaps in a re-edited
  photo and keeps its tags.

## Options considered

- **PWA (chosen)**: one code base for phone and computer, no app store.
- **Native phone app**: smoother camera roll access, but far more work and cost.
- **Watched cloud folder** (Nextcloud, Dropbox): zero-effort upload but an extra moving part.
  Possible later add-on.
- **Upload by email or messenger**: photos get compressed, fiddly on shared hosting.

## Consequences

- iPhones upload HEIC files as they are, with GPS (tested 2026-12-21). The browser makes the JPEG copy,
  because the server cannot read HEIC.
- Still to test: whether photo editors keep date and GPS on export. If not, the place is set by hand.
- Server upload limits were raised in the hosting control panel to allow full-size originals.
