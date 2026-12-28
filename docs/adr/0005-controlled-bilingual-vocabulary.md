# 0005. Controlled bilingual tag vocabulary

- Status: Accepted
- Date: 2026-12-21
- Decided by: etarak-36

## Context

Tagging posters by graphic design attributes is the core of the collection. The vocabulary is a big,
collaborative task that will be refined over time. The website is bilingual (ADR-0009).

## Decision

Tags come from a controlled vocabulary that the project owner maintains and edits in the app.

- Tags are grouped into families, listed in `data/vocabulary.json` (updated 2026-12-28). Designer,
  organiser, place and date are fields of their own, not tags.
- Each tag has a German and an English name, a short description, and example posters.
- Tags can be added, renamed and merged at any time; every poster follows.
- The text printed on the poster is stored as well, read by AI and corrected by hand.
- Designers and studios are their own records with links to website and fediverse account.
  Credits can be added later. Clients ("Auftraggeber", who commissioned the poster) work the same way (added 2026-12-27, renamed from organisers 2026-12-28). They replace a tag group for the kind of
  sender, which asked for an interpretation; larger groups can be formed once there is enough data.
- A new tag proposed by AI is marked as a proposal until a person accepts or rejects it.

## Consequences

- The data model needs tags, families, translations, merge history and designers from the start.
- The first vocabulary is settled in phase 1 by running AI over the existing photo collection and reviewing
  what it proposes.
