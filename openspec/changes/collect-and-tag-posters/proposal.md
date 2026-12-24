# Proposal

## Why

Phase 0 showed that the hosting, the deploy and the AI model work. Phase 1 is the proof of concept:
the owner collects poster photos from the phone and tags them with help from AI, so the archive
grows and the vocabulary can be tested on real posters before anything is published
(roadmap phase 1, ADR-0004, ADR-0005, ADR-0006).

## What Changes

- A private, logged-in area of the app. One owner account with password and a code from an
  authenticator app; it locks after repeated failed attempts (ADR-0012).
- Upload from the phone or computer: pick several photos at once. Each lands in an **Inbox**.
  The full-size original is kept privately; a cleaned copy (resized, metadata removed) is made for
  viewing and for the AI (ADR-0004).
- The tag vocabulary (taxonomy draft 2: families, tags with German and English names and short
  definitions) is loaded into the app and can be edited there: rename, add, retire, merge (ADR-0005).
- For every new photo the app asks the AI model for tag suggestions, the poster text, title, dates,
  venue, organiser, languages and a draft alt text. The model is a setting; the first choice is
  Claude Sonnet 5.5, recorded in ADR-0006.
- A tagging screen per poster: the photo, the AI suggestions marked as suggestions, and controls
  to confirm, remove or add tags and to correct the text fields. AI ideas for new tags are listed
  for the owner to accept into the vocabulary or reject.
- Place: date and GPS are read from the photo when present. GPS is stored privately; the app works
  out the Kiez and Ortsteil from Berlin's open planning-area data, and the place can be set by hand
  (ADR-0011).
- Poster lists: Inbox (not yet tagged), Tagged, and a simple filter by tag.
- The model test page is removed. The status page stays, because it helps when sign-in is broken.

Not in this change: publishing, the queue and posting times, Pixelfed, the public website,
and designer records and credits. They follow in later phases.

## Capabilities

### New Capabilities
- `owner-access`: signing in to the private area with password and second factor, lockout, sign out.
- `poster-intake`: uploading photos into the Inbox, keeping originals private, making cleaned copies, replacing an image while keeping its tags.
- `tag-vocabulary`: families and tags with German and English names, loading the first vocabulary, editing, retiring and merging tags, accepting proposed new tags.
- `ai-tag-suggestions`: asking the configured model for tag suggestions and text fields per poster, keeping them as suggestions, coping with failures and model changes.
- `poster-tagging`: reviewing a poster, confirming or correcting tags and text fields, and finding posters by status and tag.
- `poster-location`: reading date and position from photos, keeping GPS private, working out Kiez and Ortsteil, setting the place by hand.
- `backup-export`: downloading the database and all photos for a second place, and a monthly reminder.

### Modified Capabilities
- None (no specs exist yet).

## Impact

- New: database tables, private storage folder for originals, login, upload and tagging pages,
  a cron step for AI suggestions, bundled Berlin planning-area data.
- Changed: deploy workflow (database settings, new folders), ADR-0006 (model choice),
  ADR-0012 (images are re-encoded with GD because ImageMagick is not available on the hosting).
- Costs: about 2 cents per photo for AI suggestions with the chosen model.
- The owner needs to create a database and add its settings as GitHub secrets.
