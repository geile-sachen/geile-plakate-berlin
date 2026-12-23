# 0008. The app serves the website, the website is the original (POSSE)

- Status: Accepted
- Date: 2026-12-21
- Decided by: etarak-36

## Context

Social networks change rules and servers shut down. The project favours the open web.

## Decision

The same app serves the public website (planned domain geileplakate.berlin). Every poster has its own
permanent page, which is the original. Social posts are copies that link back to it
("publish on your own site, syndicate elsewhere", POSSE).

The website offers a stream of posters, a page per poster, browsing by tag, designer and Kiez, a page
per designer, and an RSS feed. Pages are rendered on the server and cached. An imprint (Impressum)
and a privacy page are included. A plain website MVP (overview, a page per poster, filter by tag and
Kiez, imprint and privacy page, in German and English) goes up before posting to social networks starts, so every post has a page to
link back to and the site can be tried from a visitor's side. Its full visual design is a later phase
that builds on what the MVP shows.

In the MVP (updated 2026-12-23) the overview is a stream of large posters, most recently published
first. Filtering means following a tag, Kiez or Ortsteil from a poster page to a list. A grid view,
search and combined filters follow once there are enough posters.

## Options considered

- **Same app (chosen)**: one system, one database.
- **Separate static site**: faster and more secure, but two systems to keep in sync.
- **WordPress for the site only**: familiar editor, but a second system to update.
- **The website as its own fediverse account**: in the spirit of the project; a phase 5 goal.

## Consequences

- Permanent URLs must stay stable once published.
- The domain is registered only once the proof of concept (phase 1) works, for the website MVP
  (phase 2).
- Roadmap order (updated 2026-12-22): 1 collect and tag, 2 website MVP, 3 publish to Pixelfed,
  4 website design, 5 more networks.
