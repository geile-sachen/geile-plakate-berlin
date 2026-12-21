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
and a privacy page are included. Its visual design is a separate phase, once real tagged posters exist.

## Options considered

- **Same app (chosen)**: one system, one database.
- **Separate static site**: faster and more secure, but two systems to keep in sync.
- **WordPress for the site only**: familiar editor, but a second system to update.
- **The website as its own fediverse account**: in the spirit of the project; a phase 4 goal.

## Consequences

- Permanent URLs must stay stable once published.
- The domain is registered only once the proof of concept (phase 1) works.
