# Proposal

## Why

Posters are published by hand so far. The roadmap (phase 3, ADR-0007, ADR-0010) wants one or two posts a
week from a queue, on the website and on Pixelfed together, without the owner having to think of it. The
owner approved building this part now, behind switches, before a Pixelfed account exists
(etarak-36, 2026-12-31).

## What Changes

- **"Geplant".** A new menu entry lists every finished poster and series that is not online yet, each
  with its date and time. Finished posters join by themselves, newest photo first. The owner can move one
  to the top, put it on another date, take it out and put it back. On the phone and the computer the
  owner can also drag an entry to another date. A dragged entry keeps its date, the others arrange
  around it.
- **Fixed dates.** Tuesday and Thursday at 18:30 Berlin time, changeable in the settings. The
  timer runs every 15 minutes, so a post appears by about 18:45. A date missed because the timer did
  not run is caught up the same day, later it is skipped.
- **Switch for automatic publishing.** Off until the owner turns it on for the beta. While it is off,
  "Geplant" shows what would happen, and nothing is published.
- **Pixelfed caption.** The app writes the English caption from the checked fields of the website:
  title, the owner's sentence, designer or "Know the designer? Let us know:", organiser, place and
  date, the link to the poster's page and hashtags from the fixed table (`data/hashtags.json`).
  "Geplant" shows it for every entry. No AI writes it.
- **Emails.** The owner gets an email when only two entries are left, when a date passes with an
  empty queue (the date is skipped), and when publishing fails.
- **"Kanäle" in the settings.** The address of the website for links, the switch for Pixelfed, and
  later the connection to the account. Taking a poster down also deletes its Pixelfed post, after
  asking, because likes and replies are lost with it.

Not in this change: connecting the real Pixelfed account and the first post (needs the account), likes
and replies two days later, mentions of designers, editing a post after a credit is added, other
networks.

## Capabilities

### New Capabilities
- `publishing-queue`: the queue, its order, the dates, automatic publishing and the emails.
- `social-captions`: the caption and hashtags of a post, built from checked fields.
- `publishing-channels`: the networks a post goes to, their switches, and removing a post.

### Modified Capabilities
- None. `poster-publishing` (change `publish-website-mvp`) keeps working as it is; the queue uses the
  same step.

## Impact

- New: page `/planned`, page `/settings/channels`, a cron step, tables for queue choices and posts on
  networks, settings for dates and switches.
- Changed: menu, settings list, taking a poster down, cron job.
- ADR-0007 and ADR-0010 get dated updates.
