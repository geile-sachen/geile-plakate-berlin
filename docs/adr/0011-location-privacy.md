# 0011. Publish location at Kiez level, keep GPS private

- Status: Accepted
- Date: 2026-12-21
- Decided by: etarak-36

## Context

Where a poster was spotted is useful, but exact positions over time reveal where the photographer walks
and lives. Bezirk level is too coarse.

## Decision

- Exact GPS from the photo is stored privately and never published.
- Published location is the Kiez (Berlin LOR planning area, about 540 areas) plus the Ortsteil, for
  example "Reuterkiez, Neukölln". On a map, points sit at the Kiez centre.
- The Kiez is worked out by the app from Berlin's open LOR boundary data, without an outside service.
- GPS and other location metadata are removed from every published image file.
- The place can be set or corrected by hand.

## Consequences

- The LOR boundary data must be bundled and kept up to date when Berlin revises it.
- Posts go out days or weeks after the photo, so they never reveal the photographer's current position.
- Posters are in public space; no blurring of faces or phones is needed.
