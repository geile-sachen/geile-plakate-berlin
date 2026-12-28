# Proposal

## Why

Phase 1 lets the owner collect and tag posters, but nobody else can see them. The website MVP
(roadmap phase 2, ADR-0008) shows them to visitors, so the site can be judged from a visitor's side
and later social posts have a page to link back to.

The audience is people who care about, or are curious about, graphic design. They mainly come to
scroll and discover. Searching becomes useful once there are many posters, so it comes later.

## What Changes

- **Publish button.** The owner publishes a reviewed poster by hand and can take it down again. Each
  poster or series gets a permanent number at its first publication. The queue with fixed times (ADR-0007)
  follows with social posting and will use the same step.
- **Designer credit.** The owner can add one or more designers or studios to a poster, each with an
  optional website link. The AI does not fill this in.
- **Stream.** The start page shows one large poster after another, most recently published first,
  with only title and place underneath.
- **Poster page.** Image, title, designer if known, Kiez and Ortsteil, date photographed and a few
  tags. No written text by the owner. If the designer is unknown, the page says so and offers a link for tips.
- **Series.** The owner can link posters whose motifs belong together, such as one campaign or event.
  Visitors see them as one entry with a slideshow. Each motif stays a poster of its own.
  The series has one address, and each motif can be linked directly. Old addresses lead on when a series changes.
- **Lists by tag and place.** Every tag, Kiez and Ortsteil on a poster page links to a list of the
  posters that share it.
- **Choice of visible tag groups.** The owner decides which tag families visitors see.
- **About page** in both languages: what the site is, how posters are chosen, and that showing a poster is
  not an endorsement of its message. It credits the project that inspired the site.
- **German and English**, imprint and privacy page, and a switch with three states: hidden, beta
  and live. The beta fills the site slot by slot; the official start follows after at least ten weeks.
- **Social captions** will be built from the same checked fields as the poster page instead of being
  written by hand. This change records the decision (ADR-0006, ADR-0010); the posting itself is a
  later change.

Not in this change: grid view, text search, combined filters, designer pages, RSS, a map, the queue,
Pixelfed posting, the launch design (the beta uses a preliminary one), and use for collections other than posters.

## Capabilities

### New Capabilities
- `poster-publishing`: making a reviewed poster public, its permanent number, taking it down, and keeping published content stable.
- `designer-credits`: recording designers and studios and crediting them on posters.
- `poster-series`: linking motifs that belong together and showing them as one entry.
- `public-website`: what visitors see: stream, poster page, lists by tag and place, languages, images, legal pages and the launch switch.

### Modified Capabilities
- None. The phase 1 specs are not archived yet and their requirements do not change.

## Impact

- New: public pages and their stylesheet, web-sized image copies, database columns and tables for
  publication and designers.
- Changed: poster review screen (Publish, designer, series), settings (launch switch, legal texts),
  vocabulary page (visible groups), start page.
- ADR-0006, ADR-0007, ADR-0008 and ADR-0010 get dated updates.
- The look depends on mock-ups made with about ten real posters. Everything without a visible design
  can be built before that.
