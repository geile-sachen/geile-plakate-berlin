## Why

The private app shows posters as "Inbox" and "Tagged". Published posters hide among the tagged ones,
and there is no place for the coming queue. With dozens of posters, finding one again means scrolling.

## What Changes

- The menu follows the way of a poster: **Inbox**, **Collection**, and "More" for everything rare. A plus
  button for uploading is on every page. Vocabulary moves under "More", and designers get an entry there.
- The Collection replaces "Tagged". Every poster shows its state: done, online or offline. The list can be
  narrowed by state and searched by title, number, Kiez, designer and more.
- A finished poster opens as a calm page with its state and facts. The long form is behind "Edit".
- "Continue tagging" in the Inbox opens the next poster that is ready.

Later changes add "Planned" (the queue, ADR-0007) and the channels, with the social posting. Their
decisions from 2026-12-27 are recorded in ADR-0007 now.

## Capabilities

### New Capabilities
- `poster-collection`: finding finished posters again and seeing their state.

### Modified Capabilities

- `admin-interface`: the entries of the menu.

## Impact

`/tagged` leads to `/collection`. No database change, no new dependency.
