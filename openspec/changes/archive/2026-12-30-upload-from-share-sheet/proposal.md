# Send photos from the iPhone's share menu

## Why

Photos of posters are in the iPhone's Photos app. To upload them, the owner opens the app, signs in if needed
and picks the photos again. Sharing them directly from Photos is quicker for one or a few photos.

## What Changes

- The owner builds a shortcut once in Apple's Shortcuts app. It then appears in the share menu and sends the
  selected photos to the Inbox. Safari does not let web apps appear in the share menu themselves.
- A new page, **iPhone shortcut**, creates the upload key for it, explains each step and can block the key.
- The key can only upload photos. It opens no page and shows no data.
- Copies made on the server keep the colours of iPhone photos.

## Impact

- New capability: `share-sheet-upload`. Uploads in the browser work as before.
- Relies on ADR-0004 (upload and image handling) and ADR-0012 (security baseline).
- One new database table.
