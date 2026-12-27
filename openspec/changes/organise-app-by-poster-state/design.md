## Context

`posters.status` is `inbox` or `tagged`; publication is in `is_public` and `public_no`. A series is one
entry in the list of finished posters. The specs `poster-tagging`, `poster-series` and `admin-interface` are not
archived yet. Where they say "Tagged" list, this change means the Collection.

## Decisions

- **The state is worked out, not stored.** Online: at least one motif is public. Offline: none is public, but
  one has a number. Done: no motif was ever public. So nothing can contradict the publication columns. The
  queue will add "planned" with its own table.
- **One list with filters instead of one page per state.** State, search and tags combine, and all are in
  the address, so going back keeps them.
- **Search is plain SQL `LIKE`.** Each word has to be found somewhere: title, venue, organiser, text on the
  poster, Kiez, Ortsteil or designer. A number only looks at the public number and the title, because dates on
  posters would match almost everything. Fast enough for thousands of posters.
- **View and form have separate addresses.** `/poster/{id}` shows a finished poster, `/poster/{id}/edit` the form. A
  poster in the Inbox opens the form at once, because it still needs the work.
- **The full-screen viewer is its own script,** because both pages use it.

## Risks

- One more tap to correct a finished poster. Accepted: looking is more common than changing.
