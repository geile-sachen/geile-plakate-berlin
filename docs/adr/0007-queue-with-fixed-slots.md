# 0007. Publishing queue with fixed slots, run by cron

- Status: Accepted
- Date: 2026-12-21
- Decided by: etarak-36

## Context

The project posts one or two posters a week from a backlog, automatically, and the owner wants to
be told when the backlog runs empty.

## Decision

- Each poster moves through the states Inbox, Done, Planned and Online. A poster that was taken down is
  Offline (updated 2026-12-27; before: Inbox, Ready for review, Queued, Published, Archived).
- Publishing uses fixed weekly slots, starting with Tuesday and Thursday at 18:30 Europe/Berlin.
  Slots are a setting.
- A cron job runs every 15 minutes. When a slot is due it publishes the next queued poster to the
  website and to the social networks and records the resulting links.
- Until the queue is built, the owner publishes to the website by hand (updated 2026-12-23). The queue
  will use the same publishing step.
- A finished poster joins the queue by itself and can be taken out again (added 2026-12-27). A series joins
  once all its motifs are finished, and takes one slot. A motif found later appears on the website but is not
  added to the old post (added 2026-12-28).
- Queue order is newest photo first, by the day of the photo and not by when it was tagged, so the website shows posters close to the time they hang in the street,
  and older ones fill the gaps. The owner can reorder by dragging, which wins over the date (updated 2026-12-27; before: first in,
  first out).
- Website and social network are filled together in the slots, in a beta of at least ten weeks, which makes
  about 20 posts. The official start comes after that (updated 2026-12-28; before: the website starts with
  about 20 posters at once).
- Email notifications go out when two posters are left, when the queue is empty (the slot is then
  skipped), and when posting fails (retried at the next run).
- As built (added 2026-12-31, change `publish-from-queue`): the queue is every finished entry without a number,
  so it always matches the Collection's "Done". The owner's choices (a fixed date, taken out) are stored apart.
  Automatic publishing is a switch, off until the beta. A date is marked as handled before anything is
  published, so a run that stops halfway cannot publish twice. A date the timer missed is caught up the
  same day, later it is skipped. If an entry cannot be published, the next one goes out and the owner is told.
- Two days after each post the app fetches likes, boosts and replies, to compare slots.

## Options considered

- **Own queue (chosen)**: the app already knows what to publish and when.
- **Buffer, Fedica or similar**: monthly fee and another account.
- **ntfy, Signal or Telegram notifications**: possible later; email is simplest.

## Consequences

- Publishing must be safe to retry: a poster must never be posted twice if a run fails halfway.
- Slots are reviewed after two to three months of data.
